# Emergency Lockdown

Scripts to quickly cut access to Use an LPA data stores and IAM roles in an account.

Use [account lockdown](#account-lockdown) to lock IAM, DynamoDB and Secrets Manager at once, or use the individual scripts below to lock services one at a time. KMS is a separate step.

Each individual service script:

- has `report`, `lock` and `unlock` commands
- is a **dry run unless `--execute` is passed**, and with `--execute` asks you to confirm before it makes any changes
- prints the account ID and caller ARN on every run so you can verify it's the intended account
- accepts `--environment <name>` to only act on resources tagged `environment-name=<name>`
- must be run as the `breakglass` role in the target account when making changes

The `lockdown_all.py` script also supports `--report` to generate a JSON report of resources that would be locked down.

## Prerequisites

- Install `uv` and run `uv sync` from this directory. Run the commands from this directory.
- Breakglass access, with aws-vault setup using [aws-vault-assumable-roles](../aws-vault-assumable-roles.md)

```shell
cd docs/runbooks/lockdown
uv sync
```

## Quick Start

**To lock down an entire account (most common):**

1. Preview what will be locked:
   ```shell
   aws-vault exec <profile> -- uv run python ./lockdown_all.py
   ```

2. If the account ID and caller are correct, apply the lockdown:
   ```shell
   aws-vault exec <profile> -- uv run python ./lockdown_all.py --execute
   ```

3. Confirm by typing `LOCKDOWN <account-id>` when prompted.

4. To restore, see [Restoring](#restoring).

## Account lockdown

Locks IAM roles, DynamoDB tables and Secrets Manager secrets in `eu-west-1` and `eu-west-2`. **It does not disable KMS keys.** If the incident requires this, use the [KMS script](#kms) separately.

KMS is separate because disabling keys can disrupt recovery, and the script does not record which keys were already disabled.

The script has no resource, environment or region filters. To exclude resources, use the individual scripts below instead.

### 1. Generate a report (optional)

To see what resources would be locked down without making any changes:

```shell
aws-vault exec <profile> -- uv run python ./lockdown_all.py --report
```

This outputs a JSON report with the account ID, caller ARN, and lists of:
- IAM roles to be locked
- DynamoDB tables by region
- Secrets Manager secrets by region

### 2. Check the account and preview

Run as the `breakglass` role in the target account:

```shell
aws-vault exec <profile> -- uv run python ./lockdown_all.py
```

Check the account ID and caller ARN in the output. **This is a dry run: no lockdown changes are made.** 

**If a preview error appears**, the full scope could not be checked. Common causes:
- Missing permissions (ensure you're using the breakglass role)
- Breakglass role lookup failed (the role may not exist in this account)
- Regional access issues (try checking specific regions with individual scripts)

Resolve preview errors before proceeding to the execute step.

### 3. Lock down the account

Only proceed if the account, caller and preview are correct:

```shell
aws-vault exec <profile> -- uv run python ./lockdown_all.py --execute
```

The script previews again. If the preview succeeds, it asks you to type `LOCKDOWN <account-id>` using the displayed account ID. **To cancel, press Enter without typing it.** A preview failure prevents any changes.

### 4. Check the result and restore

Review the output for failures. The script continues after handled resource failures; it does not roll back successful changes. If it reports failures, the account may be only partly locked down.

To restore access, follow [Restoring](#restoring).

## IAM

Attaches an inline `EmergencyLockdown` policy that denies `*` on `*` to every role apart from:

- `breakglass`
- service-linked roles (`/aws-service-role/`)
- SSO-reserved roles (`/aws-reserved/`)

```shell
aws-vault exec <profile> -- uv run python ./iam_lockdown.py report
aws-vault exec <profile> -- uv run python ./iam_lockdown.py lock --execute
aws-vault exec <profile> -- uv run python ./iam_lockdown.py lock --roles some-role --execute
aws-vault exec <profile> -- uv run python ./iam_lockdown.py unlock --execute
```

## DynamoDB

Adds a `Deny dynamodb:*` statement (Sid `EmergencyLockdown`) to each table policy for everyone except `breakglass` in `eu-west-1` and `eu-west-2` (override with `--regions`).
Other existing statements are kept. This does not block access to existing backups.

```shell
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py report
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py lock
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py lock --tables <table-name> --execute
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py unlock --execute
```

## Secrets Manager

Adds a `Deny secretsmanager:*` statement (Sid `EmergencyLockdown`) to each secret policy for everyone except `breakglass` in `eu-west-1` and `eu-west-2` (override with `--regions`).
Other existing statements are kept. Policy changes may also propagate to replicas in other regions.

```shell
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py report
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py lock
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py lock --secrets <secret-name> --execute
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py unlock --execute
```

## KMS

Disables every enabled customer-managed key in `eu-west-1` and `eu-west-2`. Anything encrypted with a disabled key, such as S3 objects or secrets, can't be decrypted until the key is re-enabled. AWS-managed keys (`aws/*`) can't be disabled, so anything encrypted with them isn't covered.

```shell
aws-vault exec <profile> -- uv run python ./kms_lockdown.py report
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --keys alias/some-key --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --exclude alias/backup-key --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py unlock --execute
```

- `--keys` and `--exclude` accept key IDs, key ARNs or alias names.
- `unlock` re-enables every disabled customer-managed key in scope, including any that were disabled before the lockdown. Run `report` before locking to note which keys are already disabled, then pass only the ones you locked to `unlock --keys`.
- Disabling keys used by AWS Backup or log delivery stops backups and logging too. Use `--exclude` to keep them running.

## Restoring

Run the `unlock` commands as breakglass, using the same resource and region filters as the lockdown:

1. `aws-vault exec <profile> -- uv run python ./iam_lockdown.py unlock --execute`
2. `aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py unlock --execute`
3. `aws-vault exec <profile> -- uv run python ./secrets_lockdown.py unlock --execute`
4. `aws-vault exec <profile> -- uv run python ./kms_lockdown.py unlock --keys <locked keys> --execute`

## What gets locked by each script

| Script | What it locks | What it excludes |
|--------|---------------|------------------|
| **IAM** | All roles | breakglass, service-linked roles (/aws-service-role/*), SSO-reserved roles (/aws-reserved/*) |
| **DynamoDB** | All tables in specified regions | None; breakglass gets deny-all policy but can still use the role |
| **Secrets Manager** | All secrets in specified regions | None; breakglass gets deny-all policy but can still use the role |
| **KMS** | Customer-managed keys in specified regions | AWS-managed keys (aws/*) cannot be disabled |
