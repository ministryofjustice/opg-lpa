module "eu-west-1" {
  source            = "./modules/environment"
  environment       = local.environment
  account_name      = local.account_name
  environment_name  = local.environment_name
  region_name       = "eu-west-1"
  container_version = var.container_version
  admin_cognito = {
    id                          = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.id
    user_pool_id                = local.admin_cognito_user_pool_id
    user_pool_domain_name       = local.admin_cognito_user_pool_domain_name
    user_pool_client_secret     = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.client_secret
    user_pool_id_token_validity = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.id_token_validity
  }
  front_cognito = {
    enabled                     = local.environment.cognito.front_cognito_auth_enabled && local.environment_name == "ur" ? true : false
    id                          = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].id : ""
    user_pool_id                = local.front_cognito_user_pool_id
    user_pool_domain_name       = local.front_cognito_user_pool_domain_name
    user_pool_client_secret     = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].client_secret : ""
    user_pool_id_token_validity = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].id_token_validity : ""
  }
  ecs_execution_role = aws_iam_role.execution_role
  ecs_iam_task_roles = {
    api               = aws_iam_role.api_task_role
    front             = aws_iam_role.front_task_role
    admin             = aws_iam_role.admin_task_role
    pdf               = aws_iam_role.pdf_task_role
    seeding           = aws_iam_role.seeding_task_role
    mock_onelogin     = aws_iam_role.mock_onelogin
    cloudwatch_events = aws_iam_role.cloudwatch_events_ecs_role
  }
  rds_proxy_iam_role      = aws_iam_role.rds_proxy
  rds_monitoring_role_arn = data.aws_iam_role.rds_enhanced_monitoring.arn
  tags                    = local.default_tags
  providers = {
    aws            = aws.eu_west_1
    aws.management = aws.management
  }
}

module "eu-west-2" {
  count             = local.environment.regions["eu-west-2"].enabled ? 1 : 0
  source            = "./modules/environment"
  environment       = local.environment
  account_name      = local.account_name
  environment_name  = local.environment_name
  region_name       = "eu-west-2"
  container_version = var.container_version
  admin_cognito = {
    id                          = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.id
    user_pool_id                = local.admin_cognito_user_pool_id
    user_pool_domain_name       = local.admin_cognito_user_pool_domain_name
    user_pool_client_secret     = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.client_secret
    user_pool_id_token_validity = aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_admin.id_token_validity
  }
  front_cognito = {
    enabled                     = local.environment.cognito.front_cognito_auth_enabled && local.environment_name == "ur" ? true : false
    id                          = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].id : ""
    user_pool_id                = local.front_cognito_user_pool_id
    user_pool_domain_name       = local.front_cognito_user_pool_domain_name
    user_pool_client_secret     = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].client_secret : ""
    user_pool_id_token_validity = local.environment.cognito.front_cognito_auth_enabled ? aws_cognito_user_pool_client.make_a_lasting_power_of_attorney_front[0].id_token_validity : ""
  }
  ecs_execution_role = aws_iam_role.execution_role
  ecs_iam_task_roles = {
    api               = aws_iam_role.api_task_role
    front             = aws_iam_role.front_task_role
    admin             = aws_iam_role.admin_task_role
    pdf               = aws_iam_role.pdf_task_role
    seeding           = aws_iam_role.seeding_task_role
    mock_onelogin     = aws_iam_role.mock_onelogin
    cloudwatch_events = aws_iam_role.cloudwatch_events_ecs_role
  }
  rds_proxy_iam_role      = aws_iam_role.rds_proxy
  rds_monitoring_role_arn = data.aws_iam_role.rds_enhanced_monitoring.arn
  tags                    = local.default_tags
  providers = {
    aws            = aws.eu_west_2
    aws.management = aws.management
  }
}

module "environment_dns" {
  source = "./modules/dns"
  providers = {
    aws            = aws
    aws.eu_west_2  = aws.eu_west_2
    aws.us_east_1  = aws.us_east_1
    aws.management = aws.management
  }
  account_name                       = local.account_name
  environment_name                   = local.environment_name
  front_dns_name                     = !local.dr_enabled ? module.eu-west-1.front_load_balancer_dns_name : module.eu-west-2[0].front_load_balancer_dns_name
  front_zone_id                      = !local.dr_enabled ? module.eu-west-1.front_load_balancer_zone_id : module.eu-west-2[0].front_load_balancer_zone_id
  admin_dns_name                     = !local.dr_enabled ? module.eu-west-1.admin_load_balancer_dns_name : module.eu-west-2[0].admin_load_balancer_dns_name
  admin_zone_id                      = !local.dr_enabled ? module.eu-west-1.admin_load_balancer_zone_id : module.eu-west-2[0].admin_load_balancer_zone_id
  pagerduty_service_name             = local.environment.pagerduty_service_name
  pagerduty_integration_enabled      = local.environment.cloudwatch_alarms.pagerduty_healthcheck_alarms_enabled
  extended_support_alerts_enabled    = local.environment.cloudwatch_alarms.extended_support_alerts_enabled
  uptime_notification_alerts_enabled = local.environment.cloudwatch_alarms.uptime_notification_alerts_enabled
}

module "cross_region_backup" {
  count  = local.environment.database.aurora_cross_region_backup_enabled ? 1 : 0
  source = "./modules/rds_cross_region_backup"
  providers = {
    aws             = aws
    aws.replica     = aws.replica
    aws.backup      = aws.backup
    aws.destination = aws.destination
  }

  source_cluster_arn                   = module.eu-west-1.aws_aurora_cluster_arn
  account_id                           = local.environment.account_id
  environment_name                     = local.environment_name
  destination_region_name              = "eu-west-2"
  key_alias                            = "mrk_db_snapshot_key-${local.account_name}"
  account_name                         = local.account_name
  aurora_restore_testing_enabled       = local.environment.database.aurora_restore_testing_enabled
  cross_account_backup_enabled         = local.environment.database.cross_account_backup_enabled
  daily_backup_deletion                = local.environment.database.daily_backup_deletion
  daily_backup_cold_storage            = local.environment.database.daily_backup_cold_storage
  monthly_backup_deletion              = local.environment.database.monthly_backup_deletion
  monthly_backup_cold_storage          = local.environment.database.monthly_backup_cold_storage
  enable_backup_vault_lock             = local.environment.database.enable_backup_vault_lock
  backup_vault_lock_min_retention_days = local.environment.database.daily_backup_deletion
  backup_vault_lock_max_retention_days = local.environment.database.monthly_backup_deletion
}
output "admin_domain" {
  value = module.environment_dns.admin_domain
}

output "front_domain" {
  value = module.environment_dns.front_domain
}

output "front_fqdn" {
  value = module.environment_dns.front_fqdn
}

output "admin_fqdn" {
  value = module.environment_dns.admin_fqdn
}

output "front_sg_id" {
  value = !local.dr_enabled ? module.eu-west-1.front_load_balancer_sg_id : module.eu-west-2[0].front_load_balancer_sg_id
}

output "admin_sg_id" {
  value = !local.dr_enabled ? module.eu-west-1.admin_load_balancer_sg_id : module.eu-west-2[0].admin_load_balancer_sg_id
}

output "mock_onelogin_url" {
  value = !local.dr_enabled ? module.eu-west-1.mock_onelogin_url : module.eu-west-2[0].mock_onelogin_url
}
