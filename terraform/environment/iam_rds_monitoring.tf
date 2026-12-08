resource "aws_iam_role" "rds_monitoring" {
  name                 = lower("rds-pmonitoring-${local.environment_name}")
  assume_role_policy   = data.aws_iam_policy_document.rds_monitoring.json
  permissions_boundary = data.aws_iam_policy.default_boundary.arn
}

data "aws_iam_policy_document" "rds_monitoring" {
  statement {
    sid     = "AllowRDSServiceAssumeRole"
    actions = ["sts:AssumeRole"]
    effect  = "Allow"

    principals {
      type        = "Service"
      identifiers = ["rds.amazonaws.com"]
    }
  }
}

resource "aws_iam_role_policy" "rds_monitoring_permissions" {
  name   = lower("rds-pmonitoring-${local.environment_name}")
  policy = data.aws_iam_policy_document.rds_monitoring_permissions.json
  role   = aws_iam_role.rds_monitoring.id
}

data "aws_iam_policy_document" "rds_monitoring_permissions" {
  statement {
    sid       = "EnableCreationAndManagementOfRDSCloudwatchLogGroups" #pragma: allowlist secret
    effect    = "Allow"
    resources = ["arn:aws:logs:*:*:log-group:RDS*"]
    actions = [
      "logs:CreateLogGroup",
      "logs:PutRetentionPolicy"
    ]
  }
  statement {
    sid       = "EnableCreationAndManagementOfRDSCloudwatchLogStreams" #pragma: allowlist secret
    effect    = "Allow"
    resources = ["arn:aws:logs:*:*:log-group:RDS*:log-stream:*"]
    actions = [
      "logs:CreateLogStream",
      "logs:PutLogEvents",
      "logs:DescribeLogStreams",
      "logs:GetLogEvents"
    ]
  }
}
