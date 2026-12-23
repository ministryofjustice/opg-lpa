#!/usr/bin/env python3
"""
Secrets Manager secret lockdown.

Adds a deny-all inline policy to every secret in specified regions, except for the breakglass role.
This blocks all read and secret management operations on affected secrets.
"""

import argparse
import json
import sys

import boto3
from botocore.exceptions import ClientError

from common import confirm_account

LOCKDOWN_SID = "EmergencyLockdown"
DEFAULT_REGIONS = ["eu-west-1", "eu-west-2"]


class SecretsLockdown:
    def __init__(self, region: str, execute: bool, environment: str | None, role_arn: str) -> None:
        self.region = region
        self.execute = execute
        self.environment = environment
        self.role_arn = role_arn
        self.secrets = boto3.client("secretsmanager", region_name=region)

    def list_secrets(self, secrets: list[str] | None, exclude: list[str]) -> list[dict]:
        result = []
        for page in self.secrets.get_paginator("list_secrets").paginate():
            for secret in page["SecretList"]:
                name, arn = secret["Name"], secret["ARN"]
                if (secrets and name not in secrets and arn not in secrets) or name in exclude or arn in exclude:
                    continue
                if self.environment and not any(
                    t["Key"] == "environment-name" and t["Value"] == self.environment
                    for t in secret.get("Tags", [])
                ):
                    continue
                result.append(secret)
        return sorted(result, key=lambda secret: secret["ARN"])

    def get_policy(self, arn: str) -> dict:
        response = self.secrets.get_resource_policy(SecretId=arn)
        if response.get("ResourcePolicy"):
            policy = json.loads(response["ResourcePolicy"])
        else:
            policy = {"Version": "2012-10-17", "Statement": []}

        if isinstance(policy["Statement"], dict):
            policy["Statement"] = [policy["Statement"]]

        return policy

    def lockdown_statement(self) -> dict:
        return {
            "Sid": LOCKDOWN_SID,
            "Effect": "Deny",
            "Principal": "*",
            "Action": "secretsmanager:*",
            "Resource": "*",
            "Condition": {"ArnNotEquals": {"aws:PrincipalArn": self.role_arn}},
        }

    def without_lockdown(self, policy: dict) -> list[dict]:
        return [s for s in policy["Statement"] if s.get("Sid") != LOCKDOWN_SID]

    def is_locked(self, policy: dict) -> bool:
        return any(s.get("Sid") == LOCKDOWN_SID for s in policy["Statement"])

    def report(self, arn: str) -> None:
        policy = self.get_policy(arn)
        state = "LOCKED" if self.is_locked(policy) else "OPEN"
        print(f"{state:10} {arn}")

    def lock(self, arn: str) -> None:
        policy = self.get_policy(arn)
        policy["Statement"] = self.without_lockdown(policy)
        policy["Statement"].append(self.lockdown_statement())

        print(f"LOCK   {arn}")
        if self.execute:
            self.secrets.put_resource_policy(SecretId=arn, ResourcePolicy=json.dumps(policy))

    def unlock(self, arn: str) -> None:
        policy = self.get_policy(arn)
        if not self.is_locked(policy):
            return

        print(f"UNLOCK {arn}")
        if not self.execute:
            return

        remaining = self.without_lockdown(policy)
        if remaining:
            policy["Statement"] = remaining
            self.secrets.put_resource_policy(SecretId=arn, ResourcePolicy=json.dumps(policy))
        else:
            self.secrets.delete_resource_policy(SecretId=arn)


def main() -> None:
    parser = argparse.ArgumentParser(description="Lock or unlock Secrets Manager secrets.")
    parser.add_argument("command", choices=["report", "lock", "unlock"])
    parser.add_argument("--secrets", nargs="+", help="Only these secret names or full ARNs")
    parser.add_argument("--exclude", nargs="+", default=[], help="Secret names or full ARNs to skip")
    parser.add_argument("--environment", help="Only secrets tagged environment-name=<value>")
    parser.add_argument("--regions", nargs="+", default=DEFAULT_REGIONS)
    parser.add_argument("--execute", action="store_true", help="Make changes; otherwise run without writes")
    args = parser.parse_args()
    confirm_account(args.execute)
    role_arn = boto3.client("iam").get_role(RoleName="breakglass")["Role"]["Arn"]
    if args.command != "report" and not args.execute:
        print("DRY RUN - no changes will be made (pass --execute to apply)\n")

    failures = []
    matched = set()
    for region in args.regions:
        lockdown = SecretsLockdown(region, args.execute, args.environment, role_arn)
        for secret in lockdown.list_secrets(args.secrets, args.exclude):
            arn = secret["ARN"]
            matched.update((arn, secret["Name"]))
            try:
                if args.command == "report":
                    lockdown.report(arn)
                elif args.command == "lock":
                    lockdown.lock(arn)
                else:
                    lockdown.unlock(arn)
            except ClientError as err:
                print(f"  FAILED {arn}: {err}")
                failures.append(arn)
    for ref in set(args.secrets or []) - matched:
        print(f"  FAILED {ref}: no matching secret in the selected regions and scope")
        failures.append(ref)
    if failures:
        sys.exit(f"\n{len(failures)} secret(s) failed: {', '.join(failures)}")


if __name__ == "__main__":
    main()
