resource "aws_cloudwatch_query_definition" "alarm_front_5xx_responses" {
  name            = "${var.environment_name}_alarms/front_5xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter @logStream like "front"
    | filter status >= 500 and status <= 599
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_admin_5xx_responses" {
  name            = "${var.environment_name}_alarms/admin_5xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter @logStream like "admin"
    | filter status >= 500 and status <= 599
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_5xx_responses" {
  name            = "${var.environment_name}_alarms/5xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter status >= 500 and status <= 599
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_front_4xx_responses" {
  name            = "${var.environment_name}_alarms/front_4xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter @logStream like "front"
    | filter status >= 400 and status <= 499
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_admin_4xx_responses" {
  name            = "${var.environment_name}_alarms/admin_4xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter @logStream like "admin"
    | filter status >= 400 and status <= 499
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_4xx_responses" {
  name            = "${var.environment_name}_alarms/4xx_responses"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, concat(request, request_uri), status, trace_id, concat(http_method, request_method), real_forwarded_for, @logStream
    | filter status >= 400 and status <= 499
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_pdf_logs" {
  name            = "${var.environment_name}_alarms/pdf_logs"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, msg, @message, trace_id
    | filter @logStream like "pdf"
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_account_lockouts" {
  name            = "${var.environment_name}_alarms/account_lockouts"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, msg, context.user_id, context.failed_attempts, trace_id
    | filter @logStream like "api"
    | filter context.event == "auth.account.locked"
    | limit 10000
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_health_check_service" {
  name            = "${var.environment_name}_alarms/alarm_health_check_service"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, service_name, msg, status, request_time, upstream_response_length
    | filter request_uri == "/health-check/service"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
}

resource "aws_cloudwatch_query_definition" "alarm_health_check_dependencies" {
  name            = "${var.environment_name}_alarms/alarm_health_check_dependencies"
  log_group_names = [aws_cloudwatch_log_group.application_logs.name]

  query_string = <<-EOF
    SOURCE "${aws_cloudwatch_log_group.application_logs.name}" START=-1h END=0s |
    fields @timestamp, service_name, msg, status, request_time, upstream_response_length
    | filter request_uri == "/health-check/dependencies"
    | filter http_user_agent like "Amazon-Route53-Health-Check-Service"
    | sort @timestamp desc
  EOF
}
