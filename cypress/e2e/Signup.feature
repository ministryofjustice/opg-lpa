@Signup
Feature: Signup

    I want to be able to create a Make account through GOV.UK One Login

    # Ensure that this file contains no scenarios which generate fixtures
    # (typically marked with @CleanupFixtures)

    # NB these tests are order-sensitive, as some rely on the signup state
    # being established before they run
    Background:
        Given I ignore application exceptions

    Scenario: Sign up through One Login with an automatically generated test email
        Given I sign up standard test user
        When I log in as standard test user
        And If I am on dashboard I click to create lpa
        Then I am taken to the lpa type page
