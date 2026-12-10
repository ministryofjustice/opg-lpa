@OneLoginPasswordReset @RequiresOneLogin
Feature: OneLoginPasswordReset

  Linking an account to GOV.UK One Login clears its password, but the account is still
  findable by its old email address. Before LPAL-2427 the reset-password journey issued
  it a reset link anyway, and completing the reset restored password sign-in alongside One
  Login — silently undoing the link.

  These scenarios rely on reset tokens being sha1(email) outside production, which is how the
  suite follows an emailed link without reading email: visiting the address the link would
  have used tells us whether a token was issued at all.

  Scenario: An account linked to One Login is refused a password reset link
    Given I visit "/home"
    And I sign in through mock One Login to keep my existing Make account
    And I choose to reset my Make account password
    When I ask for a password reset link for the "already linked" account
    Then I see "We've emailed a link" in the page text

    When I use the password reset link for the "already linked" account
    And I choose a new password
    Then I see "That password link does not work" in the title

  Scenario: An account created through One Login is refused, found by its One Login email
    Given I visit "/home"
    And I sign in through mock One Login to keep my existing Make account
    And I choose to reset my Make account password
    When I ask for a password reset link for the "created through One Login" account
    Then I see "We've emailed a link" in the page text

    When I use the password reset link for the "created through One Login" account
    And I choose a new password
    Then I see "That password link does not work" in the title
