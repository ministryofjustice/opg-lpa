module "aws_backup_cross_account_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Encryption keys for Make an LPA backups copied into the backup account"
  alias              = "opg-lpa-${local.account_name}-aws-backup-key"
  primary_region     = "eu-west-1"
  replicas_to_create = []
  providers = {
    aws = aws.backup
  }
  usage_services = ["backup.amazonaws.com"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  encryption_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  grant_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
}

module "aws_backup_source_account_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Encryption keys for Make an LPA backups copied into the backup account"
  alias              = "opg-lpa-${local.account_name}-aws-backup-source-account-key"
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]
  providers = {
    aws = aws.eu-west-1
  }
  usage_services = ["backup.*.amazonaws.com"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  encryption_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  grant_roles = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
}

module "aurora_database_encryption_key" {
  source      = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description = "Customer managed encryption key for Aurora RDS database"
  alias       = "opg-lpa-${local.account_name}-rds-encryption-key"
  usage_services = [
    "rds.*.amazonaws.com",
    "backup.*.amazonaws.com",
  ]
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    aws_iam_role.aurora_backup_role.arn,
  ]

  encryption_role_patterns = [
    "-seeding-task-role",
    "-api-task-role",
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  decryption_role_patterns = [
    "-seeding-task-role",
    "-api-task-role",
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.backup.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
    data.aws_caller_identity.backup.account_id
  ]
}

module "multi_region_db_snapshot_encryption_key" {
  source      = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description = "Customer managed encryption key for multi-region DB snapshots"
  alias       = "opg-lpa-${local.account_name}-multi-region-db-snapshot-encryption-key"
  usage_services = [
    "rds.*.amazonaws.com",
    "backup.*.amazonaws.com",
  ]
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    aws_iam_role.aurora_backup_role.arn,
  ]

  encryption_role_patterns = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/rds.amazonaws.com/AWSServiceRoleForRDS",
  ]
  decryption_role_patterns = [
    aws_iam_role.aurora_backup_role.arn,
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/backup.amazonaws.com/AWSServiceRoleForBackup",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/rds.amazonaws.com/AWSServiceRoleForRDS",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "secrets_manager_encryption_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Customer managed encryption key for Secrets Manager"
  alias              = "opg-lpa-${local.account_name}-secrets-manager-encryption-key"
  usage_services     = []
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    aws_iam_role.ip_blocker.arn
  ]
  decryption_role_patterns = [
    "proxy-assume-role-",
    "execution-role-ecs-cluster",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/ci",
    aws_iam_role.ip_blocker.arn
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "application_log_group_encryption_key" {
  source                      = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description                 = "Customer managed encryption key for application CloudWatch log groups"
  alias                       = "opg-lpa-${local.account_name}-application-log-group-encryption-key"
  usage_services              = []
  primary_region              = "eu-west-1"
  replicas_to_create          = ["eu-west-2"]
  additional_policy_documents = data.aws_iam_policy_document.application_log_group_kms_policy.json
  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]
  encryption_role_patterns = [
    "-api-task-role",
    "-admin-task-role",
    "-front-task-role",
    "-pdf-task-role",
    "-seeding-task-role",
    "execution-role-ecs-cluster",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    aws_iam_role.ip_blocker.arn
  ]
  decryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/operator",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "dynamodb_encryption_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Customer managed encryption key for DynamoDB"
  alias              = "opg-lpa-${local.account_name}-dynamodb-encryption-key"
  usage_services     = []
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_role_patterns = [
    "-api-task-role",
    "-admin-task-role",
    "-front-task-role",
    "-pdf-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}


module "elasticache_encryption_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Customer managed encryption key for ElastiCache at rest encryption"
  alias              = "opg-lpa-${local.account_name}-elasticache-encryption-key"
  usage_services     = ["elasticache.amazonaws.com"]
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "-front-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_role_patterns = [
    "-front-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "sns_encryption_key" {
  source      = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description = "Customer managed encryption key for SNS"
  alias       = "opg-lpa-${local.account_name}-sns-encryption-key"
  usage_services = [
    "sns.*.amazonaws.com",
    "cloudwatch.*.amazonaws.com",
    "cloudwatch.amazonaws.com",
    "events.*.amazonaws.com",
    "rds.*.amazonaws.com",
    "route53.amazonaws.com",
  ]
  primary_region = "eu-west-1"
  replicas_to_create = [
    "eu-west-2",
    "us-east-1",
  ]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/events.amazonaws.com/AWSServiceRoleForCloudWatchEvents",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/rds.amazonaws.com/AWSServiceRoleForRDS",
  ]
  decryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/events.amazonaws.com/AWSServiceRoleForCloudWatchEvents",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/aws-service-role/rds.amazonaws.com/AWSServiceRoleForRDS",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "pdf_sqs_encryption_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Customer managed encryption key for PDF SQS queue"
  alias              = "opg-lpa-${local.account_name}-pdf-sqs-encryption-key"
  usage_services     = ["sqs.amazonaws.com"]
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "-api-task-role",
    "-pdf-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_role_patterns = [
    "-api-task-role",
    "-pdf-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "pdf_cache_s3_encryption_key" {
  source             = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description        = "Customer managed encryption key for PDF cache S3 bucket"
  alias              = "opg-lpa-${local.account_name}-pdf-cache-s3-encryption-key"
  usage_services     = ["s3.amazonaws.com"]
  primary_region     = "eu-west-1"
  replicas_to_create = ["eu-west-2"]

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "-api-task-role",
    "-pdf-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_role_patterns = [
    "-api-task-role",
    "-pdf-task-role",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}

module "rds_log_group_encryption_key" {
  source                      = "git::https://github.com/ministryofjustice/opg-terraform-aws-kms-key.git?ref=v1.0.0"
  description                 = "Customer managed encryption key for RDS CloudWatch log groups"
  alias                       = "opg-lpa-${local.account_name}-rds-log-group-encryption-key"
  usage_services              = ["logs.amazonaws.com"]
  primary_region              = "eu-west-1"
  replicas_to_create          = ["eu-west-2"]
  additional_policy_documents = data.aws_iam_policy_document.rds_log_group_kms_policy.json

  administrator_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_roles = [
    "*",
  ]
  encryption_roles = [
    "*",
  ]
  grant_roles = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
  ]

  encryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/opg-lpa-ci-boundary",
  ]
  decryption_role_patterns = [
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/breakglass",
    "arn:aws:iam::${data.aws_caller_identity.current.account_id}:role/operator",
  ]
  caller_accounts = [
    data.aws_caller_identity.current.account_id,
  ]
}
