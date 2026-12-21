#!/usr/bin/env python3
"""
KMS key lockdown.
Disables every enabled customer-managed key in specified regions

Disabling keys will block decryption of anything encrypted with them, including db snapshots, secrets.
"""

import argparse
import sys

import boto3
from botocore.exceptions import ClientError

from common import confirm_account

DEFAULT_REGIONS = ["eu-west-1", "eu-west-2"]
ENVIRONMENT_TAG = "environment-name"


class KmsLockdown:
    def __init__(self, region: str, execute: bool, environment: str | None) -> None:
        self.region = region
        self.execute = execute
        self.environment = environment
        self.kms = boto3.client("kms", region_name=region)

        self.aliases: dict[str, list[str]] = {}
        for page in self.kms.get_paginator("list_aliases").paginate():
            for alias in page["Aliases"]:
                if alias.get("TargetKeyId"):
                    self.aliases.setdefault(alias["TargetKeyId"], []).append(
                        alias["AliasName"]
                    )

    def get_key_ids(self, key_refs: list[str]) -> set[str]:
        # Accepts key IDs, key ARNs or alias names (in this region)
        ids = set()
        for ref in key_refs:
            try:
                ids.add(self.kms.describe_key(KeyId=ref)["KeyMetadata"]["KeyId"])
            except self.kms.exceptions.NotFoundException:
                pass
        return ids

    def list_keys(self, keys: list[str] | None, exclude: list[str]) -> list[dict]:
        if keys:
            key_ids = self.get_key_ids(keys)
        else:
            key_ids = set()
            for page in self.kms.get_paginator("list_keys").paginate():
                for key in page["Keys"]:
                    key_ids.add(key["KeyId"])

        key_ids -= self.get_key_ids(exclude)

        result = []
        for key_id in key_ids:
            metadata = self.kms.describe_key(KeyId=key_id)["KeyMetadata"]

            if metadata["KeyManager"] != "CUSTOMER":
                continue
            if self.environment and self.get_environment_tag(key_id) != self.environment:
                continue

            result.append(metadata)

        return sorted(result, key=lambda k: self.alias_text(k["KeyId"]))

    def get_environment_tag(self, key_id: str) -> str | None:
        tags = self.kms.list_resource_tags(KeyId=key_id)["Tags"]
        for tag in tags:
            if tag["TagKey"] == ENVIRONMENT_TAG:
                return tag["TagValue"]
        return None

    def alias_text(self, key_id: str) -> str:
        return ", ".join(sorted(self.aliases.get(key_id, []))) or "-"

    def report(self, keys: list[dict]) -> None:
        for key in keys:
            print(
                f"{self.region:10} "
                f"{key['KeyState']:16} "
                f"{self.alias_text(key['KeyId']):50} "
                f"{key['Arn']}"
            )

    def lock(self, key: dict) -> None:
        if key["KeyState"] != "Enabled":
            print(f"SKIP   {self.region} {self.alias_text(key['KeyId'])} ({key['KeyState']})")
            return

        print(f"LOCK   {self.region} {self.alias_text(key['KeyId'])} {key['Arn']}")
        if self.execute:
            self.kms.disable_key(KeyId=key["KeyId"])

    def unlock(self, key: dict) -> None:
        if key["KeyState"] != "Disabled":
            return

        print(f"UNLOCK {self.region} {self.alias_text(key['KeyId'])} {key['Arn']}")
        if self.execute:
            self.kms.enable_key(KeyId=key["KeyId"])


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Disable (or re-enable) customer-managed KMS keys.",
    )
    parser.add_argument("command", choices=["report", "lock", "unlock"])
    parser.add_argument(
        "--keys",
        nargs="+",
        help="Only act on these keys (ID, ARN or alias/name). Default: every customer-managed key",
    )
    parser.add_argument(
        "--exclude",
        nargs="+",
        default=[],
        help="Keys to skip (ID, ARN or alias/name)",
    )
    parser.add_argument(
        "--environment",
        help=f"Only act on keys tagged {ENVIRONMENT_TAG}=<value>",
    )
    parser.add_argument("--regions", nargs="+", default=DEFAULT_REGIONS)
    parser.add_argument(
        "--execute",
        action="store_true",
        help="Make changes. Without this flag the script is a dry run.",
    )
    args = parser.parse_args()
    confirm_account(args.execute)

    if args.command != "report" and not args.execute:
        print("DRY RUN - no changes will be made (pass --execute to apply)\n")

    failures = []

    for region in args.regions:
        lockdown = KmsLockdown(region, execute=args.execute, environment=args.environment)
        keys = lockdown.list_keys(args.keys, args.exclude)

        if args.command == "report":
            lockdown.report(keys)
            continue

        for key in keys:
            try:
                if args.command == "lock":
                    lockdown.lock(key)
                else:
                    lockdown.unlock(key)
            except ClientError as err:
                print(f"  FAILED {key['Arn']}: {err}")
                failures.append(key["Arn"])

    if failures:
        print(f"\n{len(failures)} key(s) failed: {', '.join(failures)}")
        sys.exit(1)


if __name__ == "__main__":
    main()
