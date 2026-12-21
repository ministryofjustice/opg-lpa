import urllib.request
import boto3
import json
import os


class ECSMonitor:
    aws_account_id = ""
    aws_ecs_client = ""
    aws_ecs_cluster = ""
    aws_logs_client = ""
    aws_region = ""
    aws_private_subnets = []
    db_client_security_group = ""
    security_group = ""
    environment = ""
    task_definition = ""
    task = ""
    nextForwardToken = ""
    logStreamName = ""
    taskName = ""
    vpc_id = ""

    def __init__(self, config_file, nameOfTask):
        self.taskName = nameOfTask
        self.read_parameters_from_file(config_file)

        self.aws_ecs_client = boto3.client("ecs", region_name=self.aws_region)
        self.aws_logs_client = boto3.client("logs", region_name=self.aws_region)

        self.get_task_definition()

    def read_parameters_from_file(self, config_file):
        with open(config_file) as json_file:
            parameters = json.load(json_file)
            self.aws_account_id = parameters["account_id"]
            self.aws_ecs_cluster = parameters["cluster_name"]
            self.environment = parameters["environment"]
            self.aws_private_subnets = parameters["app_subnet_ids"]
            self.db_client_security_group = parameters["db_client_security_group_id"]
            self.security_group = parameters[f"{self.taskName}_security_group_id"]
            self.aws_region = parameters["region"]
            self.vpc_id = parameters["vpc_id"]

    def get_task_definition(self):
        # get the latest task definition
        # returns task defintion arn
        self.task_definition = self.aws_ecs_client.list_task_definitions(
            familyPrefix=f"{self.environment}-{self.taskName}",
            status="ACTIVE",
            sort="DESC",
            maxResults=1,
        )["taskDefinitionArns"][0]
        print(self.task_definition)

    def run_task(self):
        # run a task in ecs with a network configuration
        # sets a task arn for the task started
        print(f"starting {self.taskName} task...")
        running_tasks = self.aws_ecs_client.run_task(
            cluster=self.aws_ecs_cluster,
            taskDefinition=self.task_definition,
            count=1,
            launchType="FARGATE",
            networkConfiguration={
                "awsvpcConfiguration": {
                    "subnets": self.aws_private_subnets,
                    "securityGroups": [
                        self.db_client_security_group,
                        self.security_group,
                    ],
                    "assignPublicIp": "DISABLED",
                }
            },
        )
        self.task = running_tasks["tasks"][0]["taskArn"]
        print(self.task)

    def check_task_status(self):
        # returns the status of the task
        return self._get_task()["lastStatus"]

    def get_task_exit_code(self):
        # returns the exit code of the task
        containers = self._get_task()["containers"]

        try:
            exit_code = containers[0]["exitCode"]
        except:
            print("unable to get container exit code")
            exit_code = 0

        return exit_code

    def _get_task(self):
        # returns the status of the task
        return self.aws_ecs_client.describe_tasks(
            cluster=self.aws_ecs_cluster,
            tasks=[
                self.task,
            ],
        )["tasks"][0]

    def wait_for_task_to_start(self):
        # wait for the task to start
        print(f"waiting for {self.taskName} task to start...")
        waiter = self.aws_ecs_client.get_waiter("tasks_running")
        waiter.wait(
            cluster=self.aws_ecs_cluster,
            tasks=[
                self.task,
            ],
            WaiterConfig={"Delay": 10, "MaxAttempts": 100},
        )

    def get_logs(self):
        # retrieve logstreeam for the task started
        # formats and prints simple log output
        log_events = self.aws_logs_client.get_log_events(
            logGroupName=f"{self.environment}_application_logs",
            logStreamName=self.logStreamName,
            nextToken=self.nextForwardToken,
            startFromHead=False,
        )
        for event in log_events["events"]:
            print(f"timestamp: {event['timestamp']}: message: {event['message']}")
        self.nextForwardToken = log_events["nextForwardToken"]

    def print_task_logs(self):
        # lifecycle for getting log streams
        # get logs while task is running
        # after task finishes, print remaining logs
        task_split = self.task.rsplit("/", 1)[-1]
        self.logStreamName = (
            f"{self.environment}.{self.taskName}.online-lpa/app/{task_split}"
        )

        print(f"Streaming logs for logstream: {self.logStreamName}")

        self.nextForwardToken = "f/0"

        while self.check_task_status() == "RUNNING":
            self.get_logs()

        self.get_logs()
        print("task stopped running")
