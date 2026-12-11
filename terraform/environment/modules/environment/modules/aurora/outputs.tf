output "master_username" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0].master_username : aws_rds_cluster.cluster[0].master_username
}

output "port" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0].port : aws_rds_cluster.cluster[0].port
}

output "endpoint" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0].endpoint : aws_rds_cluster.cluster[0].endpoint
}

output "reader_endpoint" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0].reader_endpoint : aws_rds_cluster.cluster[0].reader_endpoint
}

output "cluster" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0] : aws_rds_cluster.cluster[0]
}

output "database_name" {
  value = var.aurora_serverless ? aws_rds_cluster.cluster_serverless[0].database_name : aws_rds_cluster.cluster[0].database_name
}

output "cloudwatch_log_group_name" {
  value       = aws_cloudwatch_log_group.rds_instance_logs.name
  description = "Name of the CloudWatch log group for RDS instance logs (encrypted with RDS KMS key)"
}
