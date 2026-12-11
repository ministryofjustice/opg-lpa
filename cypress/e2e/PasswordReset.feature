@PasswordReset @SignupIncluded
Feature: PasswordReset

    I want the reset password page to check my new password, and to explain a link that no longer works

  @RequiresOneLogin
  Scenario: The reset password screen enforces the password rules
    Given I visit "/forgot-password/reset/aaaaaaaaaaaaaaaaaaaa"
    Then I see "Enter a new password for your existing Make a lasting power of attorney account" in the title
    And I see "12 characters" in the page text

    When I click "reset-my-password"
    Then I see "There is a problem" in the page text
    And I see "Enter your password" in the page text
    And I see "Error" in the title

    When I type "Sh0rtPass" into "password"
    And I type "Sh0rtPass" into "password_confirm"
    And I click "reset-my-password"
    Then I see "Your password must be at least twelve characters long" in the page text

    When I type "passwordwithnodigits" into "password"
    And I type "passwordwithnodigits" into "password_confirm"
    And I click "reset-my-password"
    Then I see "Your password must include at least one digit (0-9)" in the page text
    And I see "Your password must include at least one capital letter (A-Z)" in the page text

    When I type "ValidPassword123" into "password"
    And I type "DifferentPassword123" into "password_confirm"
    And I click "reset-my-password"
    Then I see "Enter matching passwords" in the page text

  Scenario: A reset link that is no longer valid tells the user how to get a new one
    Given I visit "/forgot-password/reset/aaaaaaaaaaaaaaaaaaaa"
    When I type "ValidPassword123" into "password"
    And I type "ValidPassword123" into "password_confirm"
    And I click "reset-my-password"
    Then I see "That password link does not work" in the title
    And I see "already used this link" in the page text

    # Outside onboarding, getting a new link starts with signing in again
    When I visit link containing "Get a new link"
    Then I am taken to "/home"

  Scenario: A reset link mangled by an email client still explains itself (LPAL-2289)
    Given I visit "/forgot-password/reset/aaaaaaaaaaaaaaaaaaaa."
    Then I see "That password link does not work" in the title
    And I see "changed the link" in the page text

    # Outside onboarding, getting a new link starts with signing in again
    When I visit link containing "Get a new link"
    Then I am taken to "/home"

    When I visit "/forgot-password/reset/"
    Then I see "That password link does not work" in the title
    And I see "changed the link" in the page text

  Scenario: The reset screen lets me reveal my password instead of confirming it (LPAL-2289)
    Given I visit "/forgot-password/reset/aaaaaaaaaaaaaaaaaaaa"
    Then I can find "password_confirm" and it is visible

    When I type "ValidPassword123" into "password"
    And I reveal the password I have typed
    Then the password I typed is shown as plain text
    And I am not asked to confirm the password

    When I click "reset-my-password"
    Then I see "That password link does not work" in the title
