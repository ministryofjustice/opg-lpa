import json
import os

from locust import HttpUser, between, task

from common.config import DISABLE_SSL_VERIFY, logger
from common.helper import get_csrf_token

USERS_FILE = os.getenv(
    "USERS_FILE",
    os.path.join(os.path.dirname(__file__), "..", "loadtest-data", "lay_users.json"),
)

# One account allows only one live session, so every simulated user needs its own account.
with open(USERS_FILE) as f:
    _users = iter(json.load(f))


class LayDashboardUser(HttpUser):
    """Logs in once as a seeded user with 51 LPAs, then repeatedly loads dashboard page 1."""

    wait_time = between(1, 5)

    def on_start(self):
        if DISABLE_SSL_VERIFY:
            self.client.verify = False

        creds = next(_users, None)
        if creds is None:
            raise RuntimeError(
                "More simulated users than seeded accounts - seed more users"
            )
        name, token = get_csrf_token(self.client, "/login")
        with self.client.post(
            "/login",
            data={name: token, "email": creds["email"], "password": creds["password"]},
            allow_redirects=False,
            catch_response=True,
        ) as r:
            if r.status_code != 302 or r.headers.get("Location") == "/login":
                r.failure(f"login failed for {creds['email']}: {r.status_code}")
                logger.error("login failed for %s", creds["email"])

    @task
    def dashboard(self):
        with self.client.get(
            "/user/dashboard", name="lay dashboard", catch_response=True
        ) as r:
            if r.status_code != 200:
                r.failure(f"status {r.status_code}")
            elif "pager-items" not in r.text:
                r.failure(
                    "no pagination rendered - user lacks >50 LPAs or was logged out"
                )
