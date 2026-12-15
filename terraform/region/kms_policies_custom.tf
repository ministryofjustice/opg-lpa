
# additional custom policy document for application_log_group kms_key
data "aws_iam_policy_document" "application_log_group_kms_policy" {
  statement {
    sid    = "Allow CloudWatch access to application log encryption key"
    effect = "Allow"

    principals {
      type = "Service"
      identifiers = [
        "logs.${data.aws_region.current.region}.amazonaws.com",
        "logs.${data.aws_region.eu_west_2.region}.amazonaws.com"
      ]
    }

    actions = [
      "kms:Encrypt*",
      "kms:Decrypt*",
      "kms:ReEncrypt*",
      "kms:GenerateDataKey*",
      "kms:Describe*",
    ]
    resources = ["*"]

    condition {
      test     = "ArnLike"
      variable = "kms:EncryptionContext:aws:logs:arn"
      values = [
        "arn:aws:logs:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:log-group:*",
        "arn:aws:logs:${data.aws_region.eu_west_2.region}:${data.aws_caller_identity.current.account_id}:log-group:*",
      ]
    }
  }
}

# additional custom policy document for rds_log_group kms_key
data "aws_iam_policy_document" "rds_log_group_kms_policy" {
  statement {
    sid    = "Allow CloudWatch access to RDS log encryption key"
    effect = "Allow"

    principals {
      type = "Service"
      identifiers = [
        "logs.${data.aws_region.current.region}.amazonaws.com",
        "logs.${data.aws_region.eu_west_2.region}.amazonaws.com"
      ]
    }

    actions = [
      "kms:Encrypt*",
      "kms:Decrypt*",
      "kms:ReEncrypt*",
      "kms:GenerateDataKey*",
      "kms:Describe*",
    ]
    resources = ["*"]

    condition {
      test     = "ArnLike"
      variable = "kms:EncryptionContext:aws:logs:arn"
      values = [
        "arn:aws:logs:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:log-group:/aws/rds/*",
        "arn:aws:logs:${data.aws_region.eu_west_2.region}:${data.aws_caller_identity.current.account_id}:log-group:/aws/rds/*",
      ]
    }
  }
}
