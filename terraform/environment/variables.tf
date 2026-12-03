# variables for terraform.tfvars.json
variable "pagerduty_token" {
  type        = string
  description = "The Pagerduty API token"
}

variable "default_role" {
  default     = "opg-lpa-ci-boundary"
  type        = string
  description = "The default role to use to create resources"
}

variable "environments" {
  type = map(
    object({
      dr_enabled                             = bool
      performance_platform_enabled           = bool
      pagerduty_service_name                 = string
      account_id                             = string
      account_name                           = string
      is_production                          = string
      sirius_api_gateway_endpoint            = string
      sirius_api_gateway_arn                 = string
      sirius_api_healthcheck_arn             = string
      telemetry_requests_sampled_fraction    = string
      auth_token_ttl_secs                    = number
      log_retention_in_days                  = number
      account_name_short                     = string
      associate_alb_with_waf_web_acl_enabled = bool
      public_access_enabled                  = bool
      proxy_jwks                             = bool
      enable_read_only_endpoint              = bool
      cloudwatch_alarms = object({
        http_5xx_alarms_enabled                      = bool
        ecs_resource_alarms_enabled                  = bool
        front_4xx_anomaly_alarms_enabled             = bool
        front_ddos_alarms_enabled                    = bool
        admin_ddos_alarms_enabled                    = bool
        auth_sign_in_success_alarms_enabled          = bool
        auth_sign_in_failed_alarms_enabled           = bool
        auth_account_locked_alarms_enabled           = bool
        auth_sign_in_account_locked_alarms_enabled   = bool
        auth_sign_in_inactive_account_alarms_enabled = bool
        pagerduty_healthcheck_alarms_enabled         = bool
        rds_throughput_anomaly_alarms_enabled        = bool
        extended_support_alerts_enabled              = bool
        uptime_notification_alerts_enabled           = bool
      })
      cognito = object({
        admin_cognito_auth_enabled                        = bool
        admin_cognito_user_pool_name                      = string
        admin_cognito_user_pool_domain_name               = string
        admin_cognito_client_supported_identity_providers = list(string)
        front_cognito_auth_enabled                        = bool
      })
      onelogin_client_id         = string
      onelogin_discovery_url     = string
      onelogin_redirect_base_url = string
      session_cookie_name        = string
      feature_flags = object({
        onelogin_use_mock        = bool
        shared_spaces_enabled    = bool
        cypress_fixtures_enabled = bool
        password_signin_enabled  = bool
      })
      database = object({
        cluster_identifier                    = string
        aurora_cross_region_backup_enabled    = bool
        cross_account_backup_enabled          = bool
        aurora_restore_testing_enabled        = bool
        enable_backup_vault_lock              = bool
        daily_backup_deletion                 = number
        daily_backup_cold_storage             = number
        monthly_backup_deletion               = number
        monthly_backup_cold_storage           = number
        aurora_instance_count                 = number
        aurora_serverless                     = bool
        deletion_protection                   = bool
        psql_engine_version                   = string
        psql_parameter_group_family           = string
        rds_instance_type                     = string
        skip_final_snapshot                   = bool
        database_insights_mode                = string
        monitoring_interval                   = number
        monitoring_role_arn                   = string
        performance_insights_enabled          = bool
        performance_insights_retention_period = number
      })
      regions = map(
        object({
          region     = string
          enabled    = bool
          is_primary = string
      }))
      autoscaling = object({
        front = object({
          minimum = number
          maximum = number
        })
        api = object({
          minimum = number
          maximum = number
        })
        pdf = object({
          minimum = number
          maximum = number
        })
        admin = object({
          minimum = number
          maximum = number
        })
      })
    })
  )
  description = "A map of the account configuration"
}

# run-time variables
variable "container_version" {
  type        = string
  default     = "latest"
  description = "The version of the container to deploy to ECS"
}

output "container_version" {
  value = var.container_version
}
