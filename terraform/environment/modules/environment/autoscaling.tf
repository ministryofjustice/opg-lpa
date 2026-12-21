module "front_ecs_autoscaling" {
  source                                = "./modules/ecs_autoscaling"
  environment                           = var.environment_name
  aws_ecs_cluster_name                  = aws_ecs_cluster.online-lpa.name
  aws_ecs_service_name                  = aws_ecs_service.front.name
  ecs_autoscaling_service_role_arn      = data.aws_iam_role.ecs_autoscaling_service_role.arn
  ecs_task_autoscaling_minimum          = var.environment.autoscaling.front.minimum
  ecs_task_autoscaling_maximum          = var.environment.autoscaling.front.maximum
  extended_support_alerts_enabled       = var.environment.cloudwatch_alarms.extended_support_alerts_enabled
  cloudwatch_to_pagerduty_aws_sns_topic = aws_sns_topic.cloudwatch_to_pagerduty
  tags                                  = local.front_component_tag
}

module "api_ecs_autoscaling" {
  source                                = "./modules/ecs_autoscaling"
  environment                           = var.environment_name
  aws_ecs_cluster_name                  = aws_ecs_cluster.online-lpa.name
  aws_ecs_service_name                  = aws_ecs_service.api.name
  ecs_autoscaling_service_role_arn      = data.aws_iam_role.ecs_autoscaling_service_role.arn
  ecs_task_autoscaling_minimum          = var.environment.autoscaling.api.minimum
  ecs_task_autoscaling_maximum          = var.environment.autoscaling.api.maximum
  extended_support_alerts_enabled       = var.environment.cloudwatch_alarms.extended_support_alerts_enabled
  cloudwatch_to_pagerduty_aws_sns_topic = aws_sns_topic.cloudwatch_to_pagerduty
  tags                                  = local.api_component_tag
}

module "pdf_ecs_autoscaling" {
  source                                = "./modules/ecs_autoscaling"
  environment                           = var.environment_name
  aws_ecs_cluster_name                  = aws_ecs_cluster.online-lpa.name
  aws_ecs_service_name                  = aws_ecs_service.pdf.name
  ecs_autoscaling_service_role_arn      = data.aws_iam_role.ecs_autoscaling_service_role.arn
  ecs_task_autoscaling_minimum          = var.environment.autoscaling.pdf.minimum
  ecs_task_autoscaling_maximum          = var.environment.autoscaling.pdf.maximum
  extended_support_alerts_enabled       = var.environment.cloudwatch_alarms.extended_support_alerts_enabled
  cloudwatch_to_pagerduty_aws_sns_topic = aws_sns_topic.cloudwatch_to_pagerduty
  tags                                  = local.pdf_component_tag
}

module "admin_ecs_autoscaling" {
  source                                = "./modules/ecs_autoscaling"
  environment                           = var.environment_name
  aws_ecs_cluster_name                  = aws_ecs_cluster.online-lpa.name
  aws_ecs_service_name                  = aws_ecs_service.admin.name
  ecs_autoscaling_service_role_arn      = data.aws_iam_role.ecs_autoscaling_service_role.arn
  ecs_task_autoscaling_minimum          = 1
  ecs_task_autoscaling_maximum          = 2
  extended_support_alerts_enabled       = var.environment.cloudwatch_alarms.extended_support_alerts_enabled
  cloudwatch_to_pagerduty_aws_sns_topic = aws_sns_topic.cloudwatch_to_pagerduty
  tags                                  = local.admin_component_tag
}
