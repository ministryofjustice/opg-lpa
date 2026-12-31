environments = {
  default = {
    dr_enabled                             = false
    performance_platform_enabled           = true
    always_on                              = false
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Non-Production"
    account_id                             = "050256574573"
    account_name                           = "development"
    is_production                          = "false"
    sirius_api_gateway_endpoint            = "https://integration.dev.lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:288342028542:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:288342028542:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "1.0"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 7
    account_name_short                     = "dev"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = false
    proxy_jwks                             = true
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = false
      ecs_resource_alarms_enabled                  = false
      front_4xx_anomaly_alarms_enabled             = false
      front_ddos_alarms_enabled                    = false
      admin_ddos_alarms_enabled                    = false
      auth_sign_in_success_alarms_enabled          = false
      auth_sign_in_failed_alarms_enabled           = false
      auth_account_locked_alarms_enabled           = false
      auth_sign_in_account_locked_alarms_enabled   = false
      auth_sign_in_inactive_account_alarms_enabled = false
      pagerduty_healthcheck_alarms_enabled         = false
      rds_throughput_anomaly_alarms_enabled        = false
      extended_support_alerts_enabled              = false
      uptime_notification_alerts_enabled           = false
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-non-production-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_non_production_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "COGNITO"
      ]
      front_cognito_auth_enabled = false
    }
    onelogin_client_id         = "theClientId"
    onelogin_discovery_url     = "https://oidc.integration.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = null
    session_cookie_name        = "lpa3"
    feature_flags = {
      onelogin_use_mock        = true
      shared_spaces_enabled    = true
      cypress_fixtures_enabled = true
      password_signin_enabled  = true
    }
    database = {
      cluster_identifier                    = "api2"
      aurora_cross_region_backup_enabled    = false
      cross_account_backup_enabled          = false
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 1
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 0
      monthly_backup_cold_storage           = 0
      aurora_enabled                        = true
      aurora_instance_count                 = 1
      aurora_serverless                     = true
      deletion_protection                   = false
      psql_engine_version                   = "15"
      psql_parameter_group_family           = "postgres15"
      rds_instance_type                     = "db.t3.small"
      skip_final_snapshot                   = true
      database_insights_mode                = "standard"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 7

    }
    autoscaling = {
      front = {
        minimum = 1
        maximum = 5
      }
      api = {
        minimum = 1
        maximum = 5
      }
      pdf = {
        minimum = 1
        maximum = 5
      }
      admin = {
        minimum = 1
        maximum = 5
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
  demo = {
    dr_enabled                             = false
    performance_platform_enabled           = true
    always_on                              = false
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Non-Production"
    account_id                             = "050256574573"
    account_name                           = "development"
    is_production                          = "false"
    sirius_api_gateway_endpoint            = "https://demo.dev.lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:288342028542:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:288342028542:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "1.0"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 7
    account_name_short                     = "dev"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = false
    proxy_jwks                             = false
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = false
      ecs_resource_alarms_enabled                  = true
      front_4xx_anomaly_alarms_enabled             = true
      front_ddos_alarms_enabled                    = true
      admin_ddos_alarms_enabled                    = true
      auth_sign_in_success_alarms_enabled          = true
      auth_sign_in_failed_alarms_enabled           = true
      auth_account_locked_alarms_enabled           = true
      auth_sign_in_account_locked_alarms_enabled   = true
      auth_sign_in_inactive_account_alarms_enabled = true
      pagerduty_healthcheck_alarms_enabled         = true
      rds_throughput_anomaly_alarms_enabled        = false
      extended_support_alerts_enabled              = false
      uptime_notification_alerts_enabled           = false
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-non-production-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_non_production_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "COGNITO"
      ]
      front_cognito_auth_enabled = false
    }
    onelogin_client_id         = "14MNCO6niDuXKsvEzAAZlwShFnA"
    onelogin_discovery_url     = "https://oidc.integration.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = null
    session_cookie_name        = "lpa3"
    feature_flags = {
      onelogin_use_mock        = true
      shared_spaces_enabled    = true
      cypress_fixtures_enabled = true
      password_signin_enabled  = true
    }
    database = {
      cluster_identifier                    = "api2"
      aurora_cross_region_backup_enabled    = false
      cross_account_backup_enabled          = false
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 1
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 0
      monthly_backup_cold_storage           = 0
      aurora_enabled                        = true
      aurora_instance_count                 = 1
      aurora_serverless                     = true
      deletion_protection                   = false
      psql_engine_version                   = "14"
      psql_parameter_group_family           = "postgres14"
      rds_instance_type                     = "db.t3.small"
      skip_final_snapshot                   = true
      database_insights_mode                = "standard"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 7

    }
    autoscaling = {
      front = {
        minimum = 1
        maximum = 5
      }
      api = {
        minimum = 1
        maximum = 5
      }
      pdf = {
        minimum = 1
        maximum = 5
      }
      admin = {
        minimum = 1
        maximum = 5
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
  test = {
    dr_enabled                             = false
    performance_platform_enabled           = true
    always_on                              = false
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Non-Production"
    account_id                             = "050256574573"
    account_name                           = "development"
    is_production                          = "false"
    sirius_api_gateway_endpoint            = "https://demo.dev.lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:288342028542:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:288342028542:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "1.0"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 7
    account_name_short                     = "dev"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = false
    proxy_jwks                             = false
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = false
      ecs_resource_alarms_enabled                  = true
      front_4xx_anomaly_alarms_enabled             = true
      front_ddos_alarms_enabled                    = true
      admin_ddos_alarms_enabled                    = true
      auth_sign_in_success_alarms_enabled          = true
      auth_sign_in_failed_alarms_enabled           = true
      auth_account_locked_alarms_enabled           = true
      auth_sign_in_account_locked_alarms_enabled   = true
      auth_sign_in_inactive_account_alarms_enabled = true
      pagerduty_healthcheck_alarms_enabled         = false
      rds_throughput_anomaly_alarms_enabled        = false
      extended_support_alerts_enabled              = false
      uptime_notification_alerts_enabled           = false
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-non-production-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_non_production_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "COGNITO"
      ]
      front_cognito_auth_enabled = false
    }
    onelogin_client_id         = "14MNCO6niDuXKsvEzAAZlwShFnA"
    onelogin_discovery_url     = "https://oidc.integration.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = null
    session_cookie_name        = "lpa3"
    feature_flags = {
      onelogin_use_mock        = true
      shared_spaces_enabled    = false
      cypress_fixtures_enabled = true
      password_signin_enabled  = true
    }
    database = {
      cluster_identifier                    = "api2"
      aurora_cross_region_backup_enabled    = false
      cross_account_backup_enabled          = false
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 1
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 0
      monthly_backup_cold_storage           = 0
      aurora_enabled                        = true
      aurora_instance_count                 = 1
      aurora_serverless                     = true
      deletion_protection                   = false
      psql_engine_version                   = "15"
      psql_parameter_group_family           = "postgres15"
      rds_instance_type                     = "db.t3.small"
      skip_final_snapshot                   = true
      database_insights_mode                = "advanced"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 465

    }
    autoscaling = {
      front = {
        minimum = 1
        maximum = 5
      }
      api = {
        minimum = 1
        maximum = 5
      }
      pdf = {
        minimum = 1
        maximum = 5
      }
      admin = {
        minimum = 1
        maximum = 5
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
  ur = {
    dr_enabled                             = false
    performance_platform_enabled           = true
    always_on                              = false
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Non-Production"
    account_id                             = "050256574573"
    account_name                           = "development"
    is_production                          = "false"
    sirius_api_gateway_endpoint            = "https://demo.dev.lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:288342028542:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:288342028542:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "1.0"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 7
    account_name_short                     = "dev"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = false
    proxy_jwks                             = false
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = false
      ecs_resource_alarms_enabled                  = true
      front_4xx_anomaly_alarms_enabled             = true
      front_ddos_alarms_enabled                    = true
      admin_ddos_alarms_enabled                    = true
      auth_sign_in_success_alarms_enabled          = true
      auth_sign_in_failed_alarms_enabled           = true
      auth_account_locked_alarms_enabled           = true
      auth_sign_in_account_locked_alarms_enabled   = true
      auth_sign_in_inactive_account_alarms_enabled = true
      pagerduty_healthcheck_alarms_enabled         = false
      rds_throughput_anomaly_alarms_enabled        = false
      extended_support_alerts_enabled              = false
      uptime_notification_alerts_enabled           = false
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-non-production-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_non_production_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "COGNITO"
      ]
      front_cognito_auth_enabled = true
    }
    onelogin_client_id         = "theClientId"
    onelogin_discovery_url     = "https://oidc.integration.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = null
    session_cookie_name        = "lpa3"
    feature_flags = {
      onelogin_use_mock        = true
      shared_spaces_enabled    = true
      cypress_fixtures_enabled = true
      password_signin_enabled  = true
    }
    database = {
      cluster_identifier                    = "api2"
      aurora_cross_region_backup_enabled    = false
      cross_account_backup_enabled          = false
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 1
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 0
      monthly_backup_cold_storage           = 0
      aurora_enabled                        = true
      aurora_instance_count                 = 1
      aurora_serverless                     = true
      deletion_protection                   = false
      psql_engine_version                   = "15"
      psql_parameter_group_family           = "postgres15"
      rds_instance_type                     = "db.t3.small"
      skip_final_snapshot                   = true
      database_insights_mode                = "standard"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 7

    }
    autoscaling = {
      front = {
        minimum = 1
        maximum = 5
      }
      api = {
        minimum = 1
        maximum = 5
      }
      pdf = {
        minimum = 1
        maximum = 5
      }
      admin = {
        minimum = 1
        maximum = 5
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
  preproduction = {
    dr_enabled                             = false
    performance_platform_enabled           = false
    always_on                              = false
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Non-Production"
    account_id                             = "987830934591"
    account_name                           = "preproduction"
    is_production                          = "false"
    sirius_api_gateway_endpoint            = "https://integration.dev.lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:288342028542:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:288342028542:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "1.0"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 7
    account_name_short                     = "pre"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = false
    proxy_jwks                             = true
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = false
      ecs_resource_alarms_enabled                  = true
      front_4xx_anomaly_alarms_enabled             = true
      front_ddos_alarms_enabled                    = true
      admin_ddos_alarms_enabled                    = true
      auth_sign_in_success_alarms_enabled          = true
      auth_sign_in_failed_alarms_enabled           = true
      auth_account_locked_alarms_enabled           = true
      auth_sign_in_account_locked_alarms_enabled   = true
      auth_sign_in_inactive_account_alarms_enabled = true
      pagerduty_healthcheck_alarms_enabled         = true
      rds_throughput_anomaly_alarms_enabled        = false
      extended_support_alerts_enabled              = false
      uptime_notification_alerts_enabled           = false
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-non-production-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_non_production_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "COGNITO"
      ]
      front_cognito_auth_enabled = false
    }
    onelogin_client_id         = "gHhI4j4dSVVh4joNPMvLrhf_ZLQ"
    onelogin_discovery_url     = "https://oidc.integration.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = null
    session_cookie_name        = "lpa3"
    feature_flags = {
      onelogin_use_mock        = false
      shared_spaces_enabled    = true
      cypress_fixtures_enabled = true
      password_signin_enabled  = true
    }
    database = {
      cluster_identifier                    = "api2-20260414"
      aurora_cross_region_backup_enabled    = true
      cross_account_backup_enabled          = true
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 2
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 0
      monthly_backup_cold_storage           = 0
      aurora_enabled                        = true
      aurora_instance_count                 = 3
      aurora_serverless                     = true
      deletion_protection                   = false
      psql_engine_version                   = "15"
      psql_parameter_group_family           = "postgres15"
      rds_instance_type                     = "db.m5.large"
      skip_final_snapshot                   = true
      database_insights_mode                = "advanced"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 465

    }
    autoscaling = {
      front = {
        minimum = 1
        maximum = 5
      }
      api = {
        minimum = 1
        maximum = 5
      }
      pdf = {
        minimum = 1
        maximum = 5
      }
      admin = {
        minimum = 1
        maximum = 5
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
  production = {
    dr_enabled                             = false
    performance_platform_enabled           = false
    always_on                              = false
    account_id                             = "980242665824"
    account_name                           = "production"
    pagerduty_service_name                 = "Make a Lasting Power of Attorney Production"
    is_production                          = "true"
    sirius_api_gateway_endpoint            = "https://lpa.api.opg.service.justice.gov.uk/v1/"
    sirius_api_gateway_arn                 = "arn:aws:execute-api:eu-west-1:649098267436:*/*/POST/lpa-online-tool/*"
    sirius_api_healthcheck_arn             = "arn:aws:execute-api:eu-west-1:649098267436:*/*/GET/healthcheck"
    telemetry_requests_sampled_fraction    = "0.05"
    auth_token_ttl_secs                    = 4500
    log_retention_in_days                  = 120
    account_name_short                     = "prod"
    associate_alb_with_waf_web_acl_enabled = true
    public_access_enabled                  = true
    proxy_jwks                             = false
    enable_read_only_endpoint              = false
    cloudwatch_alarms = {
      http_5xx_alarms_enabled                      = true
      ecs_resource_alarms_enabled                  = true
      front_4xx_anomaly_alarms_enabled             = true
      front_ddos_alarms_enabled                    = true
      admin_ddos_alarms_enabled                    = true
      auth_sign_in_success_alarms_enabled          = true
      auth_sign_in_failed_alarms_enabled           = true
      auth_account_locked_alarms_enabled           = true
      auth_sign_in_account_locked_alarms_enabled   = true
      auth_sign_in_inactive_account_alarms_enabled = true
      pagerduty_healthcheck_alarms_enabled         = true
      rds_throughput_anomaly_alarms_enabled        = true
      extended_support_alerts_enabled              = true
      uptime_notification_alerts_enabled           = true
    }
    cognito = {
      admin_cognito_auth_enabled          = true
      admin_cognito_user_pool_name        = "make-a-lasting-power-of-attorney-admin"
      admin_cognito_user_pool_domain_name = "make_a_lasting_power_of_attorney_admin_domain"
      admin_cognito_client_supported_identity_providers = [
        "EntraID"
      ]
      front_cognito_auth_enabled = false
    }
    onelogin_client_id         = "eOdiLYgDEhC7nccrVaObaQ4AgEE"
    onelogin_discovery_url     = "https://oidc.account.gov.uk/.well-known/openid-configuration"
    onelogin_redirect_base_url = "https://www.lastingpowerofattorney.service.gov.uk"
    session_cookie_name        = "lpa"
    feature_flags = {
      onelogin_use_mock        = false
      shared_spaces_enabled    = true
      cypress_fixtures_enabled = false
      password_signin_enabled  = false
    }
    database = {
      cluster_identifier                    = "api2-20260415"
      aurora_cross_region_backup_enabled    = true
      cross_account_backup_enabled          = true
      aurora_restore_testing_enabled        = false
      enable_backup_vault_lock              = false
      daily_backup_deletion                 = 30
      daily_backup_cold_storage             = 0
      monthly_backup_deletion               = 395
      monthly_backup_cold_storage           = 30
      aurora_enabled                        = true
      aurora_instance_count                 = 3
      aurora_serverless                     = true
      deletion_protection                   = true
      psql_engine_version                   = "15"
      psql_parameter_group_family           = "postgres15"
      rds_instance_type                     = "db.m5.large"
      skip_final_snapshot                   = false
      database_insights_mode                = "advanced"
      monitoring_interval                   = 30
      performance_insights_enabled          = true
      performance_insights_retention_period = 465

    }
    autoscaling = {
      front = {
        minimum = 3
        maximum = 20
      }
      api = {
        minimum = 3
        maximum = 20
      }
      pdf = {
        minimum = 2
        maximum = 20
      }
      admin = {
        minimum = 1
        maximum = 2
      }
    }
    regions = {
      eu-west-1 = {
        region     = "eu-west-1"
        enabled    = true
        is_primary = true
      }
      eu-west-2 = {
        region     = "eu-west-2"
        enabled    = false
        is_primary = false
      }
    }
  }
}
