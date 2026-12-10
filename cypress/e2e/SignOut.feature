@SignOut @RequiresOneLogin
Feature: SignOut

    I want to be able to sign out

    Background:
        Given I ignore application exceptions

    @focus
    Scenario: On sign out, user is signed out of One Login and redirected to the done page
        Given I sign up "SignupAndSignoutTestUser" test user
        When I log in as "SignupAndSignoutTestUser" test user
        Then I sign out and am signed out of One Login
        And I am taken to the post logout url
