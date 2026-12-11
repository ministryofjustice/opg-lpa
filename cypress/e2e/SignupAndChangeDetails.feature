@SignupAndChangeDetails @SignupIncluded
Feature: SignupAndChangeDetails

    I want to be able to sign up and then change my details

    Background:
        Given I ignore application exceptions

    Scenario: Sign up through One Login with an automatically generated test email
        Given I sign up "SignupAndChangeDetailsUser" test user

    Scenario: About Me Details have a wrong postcode in address + long names, followed by DOB in future
        Given I log in as "SignupAndChangeDetailsUser" test user
        When I visit link containing "Your details"
        Then I see "Make a lasting power of attorney" in the page text
        And I see "Your details" in the title
        When I force fill out
          | name-first | qo06zCs3DEtroWJF8U7eqo7LWeO47Cc5NVbCLPOfL7TROMO5S7JCCZkNulCD7tpVi0x9kB |
          | name-last  | qo06zCs3DEtroWJF8U7eqo7LWeO47Cc5NVbCLPOfL7TROMO5S7JCCZkNulCD7tpVi0x9kB |
          | dob-date-day | 1 |
          | dob-date-year | 1982 |
          | address-address1| 12 Highway Close |
          | address-postcode| wrongpostcode |
        And I click "save"
        Then I see "There is a problem" in the page text
        And I see "Error" in the title
        And I force fill out
          | name-title| Mr |
          | name-first| Chris |
          | name-last| Smith |
          | dob-date-day| 1 |
          | dob-date-month| 1 |
          | dob-date-year| 5500 |
          | address-address1| 12 Highway Close |
          | address-postcode| PL45 9JA |
        And I click "save"
        Then I see "There is a problem" in the page text
        And I see "Error" in the title

    Scenario: Enter valid "About You" details
        Given I log in as "SignupAndChangeDetailsUser" test user
        When I visit link containing "Your details"
        Then I see "Your details" in the title
        And I force fill out
          | name-title| Mr |
          | name-first| Hammer |
          | name-last| Vortigax |
          | dob-date-day| 1 |
          | dob-date-month| 12 |
          | dob-date-year| 1978 |
          | address-address1| 12 PARANOIA CLOSE |
          | address-postcode| PC45 9JA |
        And I click "save"
        And If I am on dashboard I click to create lpa
        Then I am taken to the lpa type page
        And I see "What type of LPA do you want to make?" in the page text

    Scenario: Cancel button is present on "your details" once the user has saved their details (LPAL-210)
        Given I log in as "SignupAndChangeDetailsUser" test user

        When I visit link containing "Your details"
        Then I see "Your details" in the page text
        And I see "Cancel" in the page text

        When I visit link containing "Cancel"
        And If I am on dashboard I click to create lpa
        Then I am taken to the lpa type page
