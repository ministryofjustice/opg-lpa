variable "default_role" {
  description = "default aws IAM role to use. defaults to the CI Role"
  default     = "opg-lpa-ci-boundary"
  type        = string
}

variable "pagerduty_token" {
  description = "The API token of the PagerDuty service"
  type        = string
  sensitive   = true
}

# variables for terraform.tfvars.json
variable "accounts" {
  description = "the account map loaded from tfvars.json"
  type = map(
    object({
      account_id         = string
      account_name_short = string
      is_production      = string
      retention_in_days  = number
      dr_enabled         = bool
      always_on_aurora   = bool
      cloudwatch_alarms = object({
        extended_support_alerts_enabled = bool
      })
      data_lpa_api_account_id = string
      dns_firewall = object({
        enabled         = bool
        domains_allowed = list(string)
        domains_blocked = list(string)
      })
      old_network_vpc_endpoints_enabled = bool
      firewalled_vpc_cidr_ranges = object({
        eu_west_1 = string
        eu_west_2 = string
      })
      network_firewall = object({
        enabled                  = bool
        allowed_domains          = list(string)
        allowed_prefixed_domains = list(string)
        shared_firewall_configuration = object({
          enabled      = bool
          account_id   = string
          account_name = string
        })
      })
      web_application_firewall = object({
        amazon_managed_ip_reputation_list_rule_enabled = bool
        waf_ip_blocking_enabled                        = bool
        rate_limit_by_ip_enabled                       = bool
        rate_limit_by_ip_rate                          = string
      })

      regions = map(
        object({
          region                         = string
          is_primary                     = string
          elasticache_node_type          = optional(string)
          codecatalyst_endpoints_enabled = bool
      }))
    })
  )
}
