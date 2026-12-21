import sys

import boto3


def prompt(message: str, expected: str) -> None:
    try:
        answer = input(message)
    except EOFError:
        answer = ""

    if answer.strip() != expected:
        sys.exit("Aborted")


def confirm_account(execute: bool) -> None:
    identity = boto3.client("sts", region_name="eu-west-1").get_caller_identity()
    print(f"Account: {identity['Account']}")
    print(f"Caller:  {identity['Arn']}\n")

    prompt("Is this the intended account? Type 'yes' to continue: ", "yes")

    if execute:
        prompt("This will make changes, ensure you have checked a dry run first. Type 'execute' to continue: ", "execute")

    print()
