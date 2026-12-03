# common
data "aws_secretsmanager_secret" "opg_lpa_common_account_cleanup_notification_recipients" {
  name = "${var.account_name}/opg_lpa_common_account_cleanup_notification_recipients"
}

# api secrets
data "aws_secretsmanager_secret" "opg_lpa_front_csrf_salt" {
  name = "${var.account_name}/opg_lpa_front_csrf_salt"
}

data "aws_secretsmanager_secret" "opg_lpa_api_notify_api_key" {
  name = "${var.account_name}/opg_lpa_api_notify_api_key"
}

data "aws_secretsmanager_secret" "opg_lpa_api_auth_log_salt" {
  name = "${var.account_name}/opg_lpa_api_auth_log_salt"
}

# admin secrets
data "aws_secretsmanager_secret" "opg_lpa_admin_service_secret" {
  name = "${var.account_name}/opg_lpa_admin_service_secret"
}

# front secrets
data "aws_secretsmanager_secret" "opg_lpa_front_gov_pay_key" {
  name = "${var.account_name}/opg_lpa_front_gov_pay_key"
}

data "aws_secretsmanager_secret" "opg_lpa_front_os_places_hub_license_key" {
  name = "${var.account_name}/opg_lpa_front_os_places_hub_license_key"
}

# pdf secrets
data "aws_secretsmanager_secret" "opg_lpa_pdf_owner_password" {
  name = "${var.account_name}/opg_lpa_pdf_owner_password"
}

# database secrets
data "aws_secretsmanager_secret" "api_rds_username" {
  name = "${var.account_name}/api_rds_username"
}

data "aws_secretsmanager_secret" "api_rds_password" {
  name = "${var.account_name}/api_rds_password"
}

data "aws_secretsmanager_secret_version" "api_rds_username" {
  secret_id = data.aws_secretsmanager_secret.api_rds_username.id
}

data "aws_secretsmanager_secret_version" "api_rds_password" {
  secret_id = data.aws_secretsmanager_secret.api_rds_password.id
}

#performance_platform secrets
data "aws_secretsmanager_secret" "performance_platform_db_username" {
  name = "${var.account_name}/performance_platform_db_username"
}

data "aws_secretsmanager_secret" "performance_platform_db_password" {
  name = "${var.account_name}/performance_platform_db_password"
}

resource "aws_secretsmanager_secret" "api_rds_credentials" {
  name                    = "${var.environment_name}/api_rds_credentials"
  recovery_window_in_days = 0
  kms_key_id              = data.aws_kms_alias.multi_region_secrets_encryption_alias.target_key_id
}

resource "aws_secretsmanager_secret_version" "api_rds_credentials" {
  secret_id = aws_secretsmanager_secret.api_rds_credentials.id
  secret_string = jsonencode({
    username            = data.aws_secretsmanager_secret_version.api_rds_username.secret_string,
    password            = data.aws_secretsmanager_secret_version.api_rds_password.secret_string,
    engine              = "postgres",
    host                = module.api_aurora[0].endpoint,
    port                = "5432",
    dbClusterIdentifier = "api2-${var.environment_name}"
  })
}

# elasticache auth token secret
data "aws_secretsmanager_secret" "elasticache_auth_token" {
  name = "${var.account_name}/elasticache_auth_token"
}

data "aws_secretsmanager_secret" "mock_onelogin_client_id" {
  name = "${var.account_name}/mock-onelogin-client-id"
}

data "aws_secretsmanager_secret" "onelogin_private_key" {
  name = "${var.account_name}/onelogin-private-key"
}

data "aws_secretsmanager_secret" "onelogin_signing_keys" {
  name = "${var.account_name}/onelogin-signing-keys"
}

data "aws_secretsmanager_secret" "onelogin_signing_keys" {
  name = "${var.account_name}/onelogin-signing-keys"
}
