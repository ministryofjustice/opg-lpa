@Guidance @PartOfStitchedRun
Feature: Guidance

  I want to be able to read guidance about how to use the tool

  # as we can't zoom the browser from JavaScript, instead make the browser
  # viewport really narrow to force elements to overflow
  @focus
  Scenario: In a narrow viewport, email text should not overflow the footer (LPAL-255)
    Given I log in as appropriate test user
    # ** CUT Above Here ** This comment line needed for stitching feature files. Please do not remove
    # save button should be missing initially
    When I visit "/home"
    And I click "guidance"
    And I can find "help-footer-contacts"
    Then the page matches the "guidance" baseline image
    # following a link from the bottom of a long topic shows the next topic from its heading (LPAL-2663)
    When I click "signing-the-lpa-nav-link"
    And I click "if-you-find-a-mistake-link"
    Then the "if-you-find-a-mistake" topic heading is in view in the popup
    And I am using a viewport which is 400 pixels wide
    When I visit "/home"
    And I click "guidance"
    Then the text in "help-footer-contacts" does not overflow
