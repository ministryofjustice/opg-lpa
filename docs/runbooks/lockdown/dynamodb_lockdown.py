#!/usr/bin/env python3
"""
DynamoDB table lockdown.

Adds a deny-all inline policy to every DynamoDB table in specified regions, except for the breakglass role.
This blocks all read, write, and table management operations on affected tables.
"""

import argparse
import json
import sys

import boto3
from botocore.exceptions import ClientError

from common import confirm_account

LOCKDOWN_SID = "EmergencyLockdown"
DEFAULT_REGIONS = ["eu-west-1", "eu-west-2"]


class DynamoDBLockdown:
    def __init__(self, region: str, execute: bool, environment: str | None, role_arn: str) -> None:
        self.region = region
        self.execute = execute
        self.environment = environment
        self.role_arn = role_arn
        self.dynamodb = boto3.client("dynamodb", region_name=region)

    def list_resources(self, tables: list[str] | None, exclude: list[str]) -> list[str]:
        names = []
        for page in self.dynamodb.get_paginator("list_tables").paginate():
            names.extend(page["TableNames"])

        resources = []
        for name in sorted(names):
            if tables and not any(ref == name or ref.endswith(f":table/{name}") for ref in tables):
                continue
            if name in exclude:
                continue
            table = self.dynamodb.describe_table(TableName=name)["Table"]
            arn = table["TableArn"]
            if (tables and name not in tables and arn not in tables) or name in exclude or arn in exclude:
                continue
            if self.environment:
                tags = []
                for page in self.dynamodb.get_paginator("list_tags_of_resource").paginate(ResourceArn=arn):
                    tags.extend(page["Tags"])
                if not any(t["Key"] == "environment-name" and t["Value"] == self.environment for t in tags):
                    continue
            resources.append(arn)
        return resources

    def get_policy(self, arn: str) -> tuple[dict, str]:
        try:
            response = self.dynamodb.get_resource_policy(ResourceArn=arn)
            policy = json.loads(response["Policy"])
            revision = response["RevisionId"]
        except ClientError as err:
            if err.response["Error"]["Code"] != "PolicyNotFoundException":
                raise
            policy = {"Version": "2012-10-17", "Statement": []}
            revision = "NO_POLICY"

        if isinstance(policy["Statement"], dict):
            policy["Statement"] = [policy["Statement"]]

        return policy, revision

    def lockdown_statement(self, arn: str) -> dict:
        return {
            "Sid": LOCKDOWN_SID,
            "Effect": "Deny",
            "Principal": "*",
            "Action": "dynamodb:*",
            "Resource": [arn, f"{arn}/index/*"],
            "Condition": {"ArnNotEquals": {"aws:PrincipalArn": self.role_arn}},
        }

    def without_lockdown(self, policy: dict) -> list[dict]:
        return [s for s in policy["Statement"] if s.get("Sid") != LOCKDOWN_SID]

    def is_locked(self, policy: dict) -> bool:
        return any(s.get("Sid") == LOCKDOWN_SID for s in policy["Statement"])

    def report(self, arn: str) -> None:
        policy, _ = self.get_policy(arn)
        state = "LOCKED" if self.is_locked(policy) else "OPEN"
        print(f"{state:10} {arn}")

    def lock(self, arn: str) -> None:
        policy, revision = self.get_policy(arn)
        policy["Statement"] = self.without_lockdown(policy)
        policy["Statement"].append(self.lockdown_statement(arn))

        print(f"LOCK   {arn}")
        if self.execute:
            self.dynamodb.put_resource_policy(
                ResourceArn=arn, Policy=json.dumps(policy), ExpectedRevisionId=revision,
                ConfirmRemoveSelfResourceAccess=False,
            )

    def unlock(self, arn: str) -> None:
        policy, revision = self.get_policy(arn)
        if not self.is_locked(policy):
            return

        print(f"UNLOCK {arn}")
        if not self.execute:
            return

        remaining = self.without_lockdown(policy)
        if remaining:
            policy["Statement"] = remaining
            self.dynamodb.put_resource_policy(
                ResourceArn=arn, Policy=json.dumps(policy), ExpectedRevisionId=revision,
                ConfirmRemoveSelfResourceAccess=False,
            )
        else:
            self.dynamodb.delete_resource_policy(ResourceArn=arn, ExpectedRevisionId=revision)


def main() -> None:
    parser = argparse.ArgumentParser(description="Lock or unlock DynamoDB tables and indexes.")
    parser.add_argument("command", choices=["report", "lock", "unlock"])
    parser.add_argument("--tables", nargs="+", help="Only these table names or ARNs")
    parser.add_argument("--exclude", nargs="+", default=[], help="Table names or ARNs to skip")
    parser.add_argument("--environment", help="Only tables tagged environment-name=<value>")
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
        lockdown = DynamoDBLockdown(region, args.execute, args.environment, role_arn)
        for arn in lockdown.list_resources(args.tables, args.exclude):
            matched.update((arn, arn.rsplit("/", 1)[-1]))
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
    for ref in set(args.tables or []) - matched:
        print(f"  FAILED {ref}: no matching table in the selected regions and scope")
        failures.append(ref)
    if failures:
        sys.exit(f"\n{len(failures)} resource(s) failed: {', '.join(failures)}")


if __name__ == "__main__":
    main()
