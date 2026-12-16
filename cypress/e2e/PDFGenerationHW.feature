Feature: PDF Generation for Health and Welfare LPA

    I want to generate a PDF for a Health and Welfare LPA

    Background:
        Given I ignore application exceptions

    @focus @CleanupUserFixtures
    Scenario: Generate PDF
        Given I create a new user with a completed HW LPA
        When I log in as the newly created fixture user
        And I visit the completed fixture LPA page
        Then I can get pdf from link containing "Download your print-ready LPA form"

    @focus @CleanupUserFixtures
    Scenario: Deeplinks work
        Given I create a new user with a completed HW LPA
        And I visit the view-docs page of the completed fixture LPA without being logged in
        When I visit the login page
        And I log in as the newly created fixture user on the current page
        Then I should be on the view-docs page of the completed fixture LPA
