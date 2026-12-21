#!/usr/bin/env python3
"""
IAM role lockdown.

Attaches a deny-all inline policy to every IAM role except:
- breakglass (emergency access)
- service-linked roles (/aws-service-role/*)
- SSO-reserved roles (/aws-reserved/*)

This blocks all API calls from affected roles.
"""

import argparse
import json
import sys

import boto3
from botocore.exceptions import ClientError

from common import confirm_account

POLICY_NAME = "EmergencyLockdown"
ENVIRONMENT_TAG = "environment-name"

EXCLUDED_ROLES = {"breakglass"}

# Roles under these paths are AWS-managed and cannot be modified
EXCLUDED_PATH_PREFIXES = ("/aws-service-role/", "/aws-reserved/")

LOCKDOWN_POLICY = {
    "Version": "2012-10-17",
    "Statement": [
        {
            "Sid": POLICY_NAME,
            "Effect": "Deny",
            "Action": "*",
            "Resource": "*",
        }
    ],
}


class IamLockdown:
    def __init__(self, execute: bool, environment: str | None) -> None:
        self.execute = execute
        self.environment = environment
        self.iam = boto3.client("iam")

    def list_roles(self, role_names: list[str] | None) -> list[dict]:
        if role_names:
            roles = [self.iam.get_role(RoleName=name)["Role"] for name in role_names]
        else:
            roles = []
            for page in self.iam.get_paginator("list_roles").paginate():
                roles.extend(page["Roles"])

        if self.environment:
            filtered = []
            for role in roles:
                if self.get_environment_tag(role["RoleName"]) == self.environment:
                    filtered.append(role)
            roles = filtered

        return sorted(roles, key=lambda r: r["RoleName"])

    def get_environment_tag(self, role_name: str) -> str | None:
        tags = self.iam.list_role_tags(RoleName=role_name)["Tags"]
        for tag in tags:
            if tag["Key"] == ENVIRONMENT_TAG:
                return tag["Value"]
        return None

    def is_excluded(self, role: dict) -> bool:
        if role["RoleName"] in EXCLUDED_ROLES:
            return True
        return role["Path"].startswith(EXCLUDED_PATH_PREFIXES)

    def is_locked(self, role_name: str) -> bool:
        try:
            self.iam.get_role_policy(RoleName=role_name, PolicyName=POLICY_NAME)
            return True
        except self.iam.exceptions.NoSuchEntityException:
            return False

    def report(self, role_names: list[str] | None) -> None:
        for role in self.list_roles(role_names):
            name = role["RoleName"]

            if self.is_excluded(role):
                state = "EXCLUDED"
            elif self.is_locked(name):
                state = "LOCKED"
            else:
                state = "OPEN"

            print(f"{state:10} {name}")

    def lock(self, role_names: list[str] | None) -> list[str]:
        failures = []

        for role in self.list_roles(role_names):
            name = role["RoleName"]

            if self.is_excluded(role):
                print(f"SKIP   {name}")
                continue

            print(f"LOCK   {name}")

            if not self.execute:
                continue

            try:
                self.iam.put_role_policy(
                    RoleName=name,
                    PolicyName=POLICY_NAME,
                    PolicyDocument=json.dumps(LOCKDOWN_POLICY),
                )
            except ClientError as err:
                print(f"  FAILED: {err}")
                failures.append(name)

        return failures

    def unlock(self, role_names: list[str] | None) -> list[str]:
        failures = []

        for role in self.list_roles(role_names):
            name = role["RoleName"]

            if self.is_excluded(role) or not self.is_locked(name):
                continue

            print(f"UNLOCK {name}")

            if not self.execute:
                continue

            try:
                self.iam.delete_role_policy(RoleName=name, PolicyName=POLICY_NAME)
            except ClientError as err:
                print(f"  FAILED: {err}")
                failures.append(name)

        return failures


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Attach (or remove) an explicit deny-all inline policy on IAM roles.",
    )
    parser.add_argument("command", choices=["report", "lock", "unlock"])
    parser.add_argument(
        "--roles",
        nargs="+",
        help="Only act on these roles (default: every role in the account)",
    )
    parser.add_argument(
        "--environment",
        help=f"Only act on roles tagged {ENVIRONMENT_TAG}=<value>",
    )
    parser.add_argument(
        "--execute",
        action="store_true",
        help="Make changes. Without this flag the script is a dry run.",
    )
    args = parser.parse_args()
    confirm_account(args.execute)

    lockdown = IamLockdown(execute=args.execute, environment=args.environment)

    if args.command == "report":
        lockdown.report(args.roles)
        return

    if not args.execute:
        print("DRY RUN - no changes will be made (pass --execute to apply)\n")

    if args.command == "lock":
        failures = lockdown.lock(args.roles)
    else:
        failures = lockdown.unlock(args.roles)

    if failures:
        print(f"\n{len(failures)} role(s) failed: {', '.join(failures)}")
        sys.exit(1)


if __name__ == "__main__":
    main()
