#!/usr/bin/env python3
"""
Locks IAM roles, DynamoDB tables, and Secrets Manager secrets at once

- Preview mode: dry-run to check what resources will be affected
- Report mode: JSON report of resources without making changes
- Execute mode: requires confirmation to apply lockdown

Does NOT disable KMS keys - use individual script for that and check recovery backup options before running.
"""

import argparse
import json
import sys

import boto3
from botocore.exceptions import ClientError

from dynamodb_lockdown import DynamoDBLockdown
from iam_lockdown import IamLockdown
from secrets_lockdown import SecretsLockdown

REGIONS = ("eu-west-1", "eu-west-2")
FAILURE_TYPES = (ClientError, ValueError)


def record_failure(failures: list[str], message: str, execute: bool) -> None:
    if execute:
        print(f"  FAILED: {message}")
    else:
        print(f"  FAILED preview: {message}")
    failures.append(message)


def lock_iam(iam: IamLockdown, roles: list[str], failures: list[str]) -> None:
    for role in roles:
        try:
            failed_roles = iam.lock([role])
        except FAILURE_TYPES as err:
            record_failure(failures, f"IAM {role}: {err}", iam.execute)
            continue
        for failed_role in failed_roles:
            record_failure(failures, f"IAM {failed_role}: action failed", iam.execute)


def lock_dynamodb(dynamodb: DynamoDBLockdown, tables: list[str], failures: list[str]) -> None:
    for table in tables:
        try:
            dynamodb.lock(table)
        except FAILURE_TYPES as err:
            record_failure(failures, f"DynamoDB ({dynamodb.region}) {table}: {err}", dynamodb.execute)


def lock_secrets(secrets: SecretsLockdown, arns: list[str], failures: list[str]) -> None:
    for arn in arns:
        try:
            secrets.lock(arn)
        except FAILURE_TYPES as err:
            record_failure(failures, f"Secrets Manager ({secrets.region}) {arn}: {err}", secrets.execute)


def preview_iam(failures: list[str]) -> tuple[IamLockdown, list[str]] | None:
    print("\nIAM")
    try:
        iam = IamLockdown(execute=False, environment=None)
        roles = [role["RoleName"] for role in iam.list_roles(None)]
    except FAILURE_TYPES as err:
        record_failure(failures, f"IAM role discovery: {err}", False)
        return None

    if not roles:
        print("  No roles found")
    lock_iam(iam, roles, failures)
    return iam, roles



def preview_dynamodb(
    role_arn: str | None, failures: list[str]
) -> list[tuple[DynamoDBLockdown, list[str]]]:
    plans = []
    for region in REGIONS:
        print(f"\nDynamoDB ({region})")
        if role_arn is None:
            continue
        try:
            dynamodb = DynamoDBLockdown(region, False, None, role_arn)
            tables = dynamodb.list_resources(None, [])
        except FAILURE_TYPES as err:
            record_failure(failures, f"DynamoDB ({region}) table discovery: {err}", False)
            continue

        if not tables:
            print("  No tables found")
        lock_dynamodb(dynamodb, tables, failures)
        plans.append((dynamodb, tables))
    return plans


def preview_secrets(
    role_arn: str | None, failures: list[str]
) -> list[tuple[SecretsLockdown, list[str]]]:
    plans = []
    for region in REGIONS:
        print(f"\nSecrets Manager ({region})")
        if role_arn is None:
            continue
        try:
            secrets = SecretsLockdown(region, False, None, role_arn)
            arns = [secret["ARN"] for secret in secrets.list_secrets(None, [])]
        except FAILURE_TYPES as err:
            record_failure(failures, f"Secrets Manager ({region}) secret discovery: {err}", False)
            continue

        if not arns:
            print("  No secrets found")
        lock_secrets(secrets, arns, failures)
        plans.append((secrets, arns))
    return plans


def run(execute: bool = False, report: bool = False) -> int:
    identity = boto3.client("sts", region_name="eu-west-1").get_caller_identity()
    print(f"Account: {identity['Account']}")
    print(f"Caller:  {identity['Arn']}")

    if report:
        print("\nGenerating lockdown report...")
    else:
        print("\nPreviewing IAM and data resource lockdown; no changes will be made yet.")

    preview_failures: list[str] = []
    iam_plan = preview_iam(preview_failures)
    try:
        role_arn = boto3.client("iam").get_role(RoleName="breakglass")["Role"]["Arn"]
    except FAILURE_TYPES as err:
        record_failure(preview_failures, f"Breakglass role lookup for DynamoDB and Secrets Manager: {err}", False)
        role_arn = None
    dynamodb_plans = preview_dynamodb(role_arn, preview_failures)
    secrets_plans = preview_secrets(role_arn, preview_failures)

    if preview_failures or iam_plan is None:
        print(f"\nPreview failed ({len(preview_failures)} issue(s)); no changes were made:")
        for failure in preview_failures:
            print(f"  - {failure}")
        return 1

    if report:
        report_data = {
            "account": identity['Account'],
            "caller": identity['Arn'],
            "resources": {
                "iam_roles": [],
                "dynamodb_tables": {},
                "secrets": {}
            }
        }

        if iam_plan:
            iam, roles = iam_plan
            report_data["resources"]["iam_roles"] = roles

        for region, (dynamodb, tables) in [(r, p) for r in REGIONS for p in dynamodb_plans if p[0].region == r]:
            report_data["resources"]["dynamodb_tables"][region] = tables

        for region, (secrets, arns) in [(r, p) for r in REGIONS for p in secrets_plans if p[0].region == r]:
            report_data["resources"]["secrets"][region] = arns

        print("\n" + json.dumps(report_data, indent=2))
        return 0

    if not execute:
        print("\nDry run complete; no changes were made.")
        return 0

    expected = f"LOCKDOWN {identity['Account']}"
    try:
        confirmation = input(f"\nType '{expected}' to apply this lockdown: ").strip()
    except EOFError:
        confirmation = ""
    if confirmation != expected:
        print("Confirmation did not match; no changes were made.")
        return 1

    failures: list[str] = []
    iam, roles = iam_plan
    iam.execute = True
    lock_iam(iam, roles, failures)
    for dynamodb, tables in dynamodb_plans:
        dynamodb.execute = True
        lock_dynamodb(dynamodb, tables, failures)
    for secrets, arns in secrets_plans:
        secrets.execute = True
        lock_secrets(secrets, arns, failures)
    if failures:
        print(f"\nLockdown finished with {len(failures)} failure(s):")
        for failure in failures:
            print(f"  - {failure}")
        return 1

    print("\nLockdown completed.")
    return 0


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Preview and lock down IAM, DynamoDB and Secrets Manager."
    )
    parser.add_argument(
        "--execute",
        action="store_true",
        help="Apply the previewed changes after one confirmation.",
    )
    parser.add_argument(
        "--report",
        action="store_true",
        help="Generate a JSON report of resources that would be locked down.",
    )
    args = parser.parse_args()
    sys.exit(run(execute=args.execute, report=args.report))


if __name__ == "__main__":
    main()

# TODO - Comment to run PR. REMOVE LATER
