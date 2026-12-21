resource "aws_appautoscaling_target" "ecs_service" {
  max_capacity       = var.ecs_task_autoscaling_maximum
  min_capacity       = var.ecs_task_autoscaling_minimum
  resource_id        = "service/${var.aws_ecs_cluster_name}/${var.aws_ecs_service_name}"
  role_arn           = var.ecs_autoscaling_service_role_arn
  scalable_dimension = "ecs:service:DesiredCount"
  service_namespace  = "ecs"
}

resource "aws_appautoscaling_policy" "cpu_track_metric" {
  name               = "${var.environment}-${var.aws_ecs_service_name}-cpu-target-tracking"
  policy_type        = "TargetTrackingScaling"
  resource_id        = aws_appautoscaling_target.ecs_service.resource_id
  scalable_dimension = aws_appautoscaling_target.ecs_service.scalable_dimension
  service_namespace  = aws_appautoscaling_target.ecs_service.service_namespace

  target_tracking_scaling_policy_configuration {
    target_value       = var.autoscaling_metric_track_cpu_target
    scale_in_cooldown  = var.cpu_track_metric_scale_in_cooldown
    scale_out_cooldown = var.cpu_track_metric_scale_out_cooldown

    predefined_metric_specification {
      predefined_metric_type = "ECSServiceAverageCPUUtilization"
    }
  }
}

resource "aws_appautoscaling_policy" "memory_track_metric" {
  name               = "${var.environment}-${var.aws_ecs_service_name}-memory-target-tracking"
  policy_type        = "TargetTrackingScaling"
  resource_id        = aws_appautoscaling_target.ecs_service.resource_id
  scalable_dimension = aws_appautoscaling_target.ecs_service.scalable_dimension
  service_namespace  = aws_appautoscaling_target.ecs_service.service_namespace

  target_tracking_scaling_policy_configuration {
    target_value       = var.autoscaling_metric_track_memory_target
    scale_in_cooldown  = var.memory_track_metric_scale_in_cooldown
    scale_out_cooldown = var.memory_track_metric_scale_out_cooldown

    predefined_metric_specification {
      predefined_metric_type = "ECSServiceAverageMemoryUtilization"
    }
  }
}

# created in opg-org-infra/services/make-a-lasting-power-of-attorney/pagerduty_extended_support.tf
data "aws_sns_topic" "extended_support" {
  name = "extended-support-sns-topic"
}

locals {
  extended_support_sns_topic_arn = var.extended_support_alerts_enabled ? data.aws_sns_topic.extended_support.arn : null
}


resource "aws_cloudwatch_metric_alarm" "max_scaling_reached" {
  alarm_name                = "${var.environment}-${var.aws_ecs_service_name}-max-scaling-reached"
  comparison_operator       = "GreaterThanOrEqualToThreshold"
  evaluation_periods        = "2"
  metric_name               = "RunningTaskCount"
  namespace                 = "ECS/ContainerInsights"
  period                    = "30"
  statistic                 = "Average"
  threshold                 = var.ecs_task_autoscaling_maximum
  alarm_description         = "This metric monitors ecs running task count for the ${var.environment} ${var.aws_ecs_service_name} service. Check ECS > ${var.environment}-online-lpa > ${var.aws_ecs_service_name} > Service auto scaling"
  insufficient_data_actions = []
  alarm_actions             = compact([var.cloudwatch_to_pagerduty_aws_sns_topic.arn, local.extended_support_sns_topic_arn])
  ok_actions                = compact([var.cloudwatch_to_pagerduty_aws_sns_topic.arn, local.extended_support_sns_topic_arn])
  tags                      = var.tags
  dimensions = {
    ServiceName = var.aws_ecs_service_name
    ClusterName = "${var.environment}-online-lpa"
  }
}
