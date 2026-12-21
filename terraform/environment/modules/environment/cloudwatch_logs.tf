resource "aws_cloudwatch_log_group" "application_logs" {
  name              = "${var.environment_name}_application_logs"
  retention_in_days = var.environment.log_retention_in_days
  kms_key_id        = data.aws_kms_alias.application_log_group_encryption_alias.target_key_arn

  tags = merge(
    local.shared_component_tag,
    {
      "Name" = "${var.environment_name}_application_logs"
    },
  )
}

resource "aws_cloudwatch_query_definition" "error_insight_query" {
  name            = "${var.environment_name}/error insight query"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
  fields @timestamp, service_name, level, msg, trace_id, http_method
    |filter level in ['ERROR', 'CRITICAL']
    |filter ispresent (trace_id)
    |stats count() as error_count,
      latest (msg) as latest_error_message,
      latest(trace_id) as last_trace_id,
      latest(@timestamp) as last_error_time
      by service_name, error_code, http_method
    |sort error_count desc
    |limit 10000
  EOF
}
resource "aws_cloudwatch_query_definition" "all_error_logs_query" {
  name            = "${var.environment_name}/all error logs query"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
  fields @timestamp, service_name, level, msg, trace_id, extra.logged_in_user_id, http_method
    |filter level in ['ERROR', 'CRITICAL']
    |limit 10000
  EOF
}
resource "aws_cloudwatch_log_metric_filter" "application_5xx_errors" {
  name           = "${var.environment_name}-5xx-errors"
  pattern        = "{ $.status = 5* }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-5xx-errors"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "application_40x_errors" {
  name           = "${var.environment_name}-40x-auth-errors"
  pattern        = "{ ( $.status = 401 ) || ( $.status = 403 ) }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-40x-errors"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_query_definition" "migrations" {
  name            = "${var.environment_name}/migrations"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
  fields @timestamp, @message
  | filter @logStream like "migrations"
  |limit 10000
  EOF
}

resource "aws_cloudwatch_log_metric_filter" "auth_sign_in_success" {
  name           = "${var.environment_name}-auth-sign-in-success"
  pattern        = "{ $.context.event = \"auth.sign_in.success\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-sign-in-success"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "auth_sign_in_failed" {
  name           = "${var.environment_name}-auth-sign-in-failed"
  pattern        = "{ $.context.event = \"auth.sign_in.failed\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-sign-in-failed"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "auth_account_locked" {
  name           = "${var.environment_name}-auth-account-locked"
  pattern        = "{ $.context.event = \"auth.account.locked\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-account-locked"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "auth_sign_in_account_locked" {
  name           = "${var.environment_name}-auth-sign-in-account-locked"
  pattern        = "{ $.context.event = \"auth.sign_in.account_locked\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-sign-in-account-locked"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "auth_sign_in_user_not_found" {
  name           = "${var.environment_name}-auth-sign-in-user-not-found"
  pattern        = "{ $.context.event = \"auth.sign_in.user_not_found\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-sign-in-user-not-found"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "auth_sign_in_inactive_account" {
  name           = "${var.environment_name}-auth-sign-in-inactive-account"
  pattern        = "{ $.context.event = \"auth.sign_in.inactive_account\" }"
  log_group_name = aws_cloudwatch_log_group.application_logs.name

  metric_transformation {
    name          = "${var.environment_name}-auth-sign-in-inactive-account"
    namespace     = "Make/Monitoring"
    value         = "1"
    default_value = "0"
  }
}
