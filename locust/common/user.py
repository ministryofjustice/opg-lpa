from common.helper import get_csrf_token
import hashlib
import re
import time
from faker import Faker
from bs4 import BeautifulSoup
from common import PASSWORD
from common.config import logger

fake = Faker(["en_GB"])


class User:
    def __init__(self, client, email_address):
        self.client = client
        self.account_details = {
            "title": fake.prefix(),
            "first_name": fake.first_name(),
            "last_name": fake.last_name(),
            "address1": fake.street_address().title(),
            "address2": fake.city(),
            "address3": fake.administrative_unit(),
            "postcode": fake.postcode(),
            "dob_day": fake.day_of_month(),
            "dob_month": fake.month(),
            "dob_year": fake.year(),
            "email": email_address,
        }

        logger.debug("Initialising user with details: %s", self.account_details)

    def login(self):
        token = get_csrf_token(self.client, "/login")
        if token is None:
            logger.info("No login form available (already logged in?), skipping login")
            return
        csrf_token_name, csrf_token = token
        data = {
            csrf_token_name: csrf_token,
            "email": self.account_details["email"],
            "password": PASSWORD,
        }
        response = self.client.post("/login", data=data, allow_redirects=False)

        if response.status_code == 302 and response.headers.get("Location") != "/login":
            logger.info(
                "%s %s %s logged in successfully using email address: %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )

    def create(self):
        csrf_token_name, csrf_token = get_csrf_token(self.client, "/signup")

        data = {
            csrf_token_name: csrf_token,
            "email": self.account_details["email"],
            "email_confirm": self.account_details["email"],
            "password": PASSWORD,
            "password_confirm": PASSWORD,
            "submit": "Create account",
            "skip_confirm_password": "0",
            "terms": "1",
        }

        response = self.client.post("/signup", data=data)

        if response.status_code == 200:
            logger.info(
                "%s %s %s managed to post to signup url using email address %s and received a 200, but that does not necessarily guarantee success",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )
        else:
            logger.info(
                "%s %s %s failed to post to /signup using email address %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )

    def activate(self, email_address_id):
        logger.debug("About to click signup for %s", email_address_id)
        activation_code = self.get_activation_code(email_address_id)
        response = self.client.get(f"/signup/confirm/{activation_code}")
        if response.status_code == 200:
            logger.info(
                "%s %s %s activation using email address %s returned a 200, but that does not necessarily guarantee success",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )
        else:
            logger.info(
                "%s %s %s failed to activate using email address %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )

    def update_profile(self):
        csrf_token_name, csrf_token = get_csrf_token(self.client, "/user/about-you/new")

        data = {
            csrf_token_name: csrf_token,
            "name-title": self.account_details["title"],
            "name-first": self.account_details["first_name"],
            "name-last": self.account_details["last_name"],
            "address-address1": self.account_details["address1"],
            "address-address2": self.account_details["address2"],
            "address-address3": self.account_details["address3"],
            "address-postcode": self.account_details["postcode"],
            "dob-date[day]": self.account_details["dob_day"],
            "dob-date[month]": self.account_details["dob_month"],
            "dob-date[year]": self.account_details["dob_year"],
            "save": "Save and continue",
        }

        response = self.client.post(
            "/user/about-you/new", data=data, allow_redirects=False
        )

        if response.status_code == 302 and str(response.headers["Location"]).endswith(
            "/user/dashboard"
        ):
            logger.debug(
                "%s %s %s completed about you successfully for account %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )
        else:
            logger.warning(
                "%s %s %s could not complete about you for account %s. Status code returned: %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
                response.status_code,
            )

    def return_first_lpa_id(self):
        response = self.client.get("/user/dashboard")

        soup = BeautifulSoup(response.text, "html.parser")
        card = soup.find("div", attrs={"data-refresh-id": True})
        if card:
            return card["data-refresh-id"]

    def get_all_lpa_ids(self, page=1):
        response = self.client.get(
            "/user/dashboard/page/" + str(page), name="/user/dashboard/page/[page]"
        )

        soup = BeautifulSoup(response.text, "html.parser")
        cards = soup.find_all("div", attrs={"data-refresh-id": True})
        lpa_ids = [card["data-refresh-id"] for card in cards]

        is_next_page = soup.find("a", {"class": "pager-next"})

        if is_next_page:
            page += 1
            lpa_ids.extend(self.get_all_lpa_ids(page))

        return lpa_ids

    def get_first_incomplete_lpa_id(self):
        response = self.client.get("/user/dashboard")

        soup = BeautifulSoup(response.text, "html.parser")
        status = soup.find("strong", attrs={"data-cy": "app-status-started"})
        lists = (
            status.find_parent("div", attrs={"data-cy": re.compile(r"^lpa-")})
            if status
            else None
        )
        if lists:
            return lists["data-cy"][4:]

    def view_dashboard(self):
        response = self.client.get("/user/dashboard")

        if response.status_code == 200:
            logger.debug(
                "%s %s %s viewed dashboard successfully for account %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
            )
        else:
            logger.warning(
                "%s %s %s could not view dashboard for account %s. Status code returned: %s",
                self.account_details["title"],
                self.account_details["first_name"],
                self.account_details["last_name"],
                self.account_details["email"],
                response.status_code,
            )

    def get_activation_code(self, identifier):
        sha1_obj = hashlib.sha1()
        sha1_obj.update(identifier.encode("utf-8"))
        activation_token = sha1_obj.hexdigest()
        return activation_token
