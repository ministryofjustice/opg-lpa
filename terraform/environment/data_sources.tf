data "aws_caller_identity" "current" {}

data "aws_iam_policy" "default_boundary" {
  name = "opg-lpa-non-ci-boundary"
}

data "aws_iam_role" "rds_enhanced_monitoring" {
  name = "rds-enhanced-monitoring"
}
