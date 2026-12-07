@SharedSpace
Feature: Shared Space

  @RequiresOneLogin
  Scenario: Professionals can create a shared space from user dashboard
    Given I visit "/login"
    And Ordnance Survey postcode lookup responses are stubbed out for good postcode B1 1TF
    When I click "onelogin-signin-button"
    And I continue through mock One Login
    And I say I make LPAs for "other people as part of my work"
    And I say "No"
    Then I am asked for my details
    When I click element marked "Search for UK postcode"
    And I type "B1 1TF" into "postcode-lookup" working around cypress bug
    And I see "postcode-lookup" prepopulated within timeout with "B1 1TF"
    And I click element marked "Find UK address"
    And I select option "THE OFFICE OF THE PUBLIC GUARDIAN, THE AXIS, 10 HOLLIDAY STREET, BIRMINGHAM" of "address-search-result"
    Then I see "address-postcode" prepopulated with "B1 1TF"
    When I enter my name and date of birth and save
    Then I am taken to "/user/dashboard?account=created"
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    And I see "Shared space" in the title
    When I click element marked "Create a shared space"
    Then I should be on "/shared-space/make"
    When I type "Example Organisation" into "space-name"
    When I click element marked "Save"
    Then I should be on "/shared-space/dashboard?created=success"
    And I see a success notification with content "‘Example Organisation’ has been created."
    When I click element marked "Shared space members"
    Then I should be on "/shared-space"
    And I see "Shared space members" in the title
    And element "table" contains "Brand New"

  @RequiresOneLogin
  Scenario: Lay users cannot create a shared space from user dashboard
    Given I visit "/login"
    And Ordnance Survey postcode lookup responses are stubbed out for good postcode B1 1TF
    When I click "onelogin-signin-button"
    And I continue through mock One Login
    And I say I make LPAs for "myself, family or friends"
    And I say "No"
    Then I am asked for my details
    When I click element marked "Search for UK postcode"
    And I type "B1 1TF" into "postcode-lookup" working around cypress bug
    And I see "postcode-lookup" prepopulated within timeout with "B1 1TF"
    And I click element marked "Find UK address"
    And I select option "THE OFFICE OF THE PUBLIC GUARDIAN, THE AXIS, 10 HOLLIDAY STREET, BIRMINGHAM" of "address-search-result"
    Then I see "address-postcode" prepopulated with "B1 1TF"
    When I enter my name and date of birth and save
    Then I am taken to "/user/dashboard?account=created"
    Then element "nav" does not contain "Shared space"

  Scenario: Can manage admin permissions of other members
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is an "admin"
    And I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    And "Member 1" permissions should be set to "admin"
    When I click element marked "Member 1"
    Then I should be on "/shared-space/members/"
    When I uncheck checkbox labelled "Make this member an admin"
    And I click element marked "Save"
    Then I should be on "/shared-space"
    And I see a success notification with content "Member 1 has been updated"
    And "Member 1" permissions should be set to "member"
    When I click link "Member 1"
    Then I should be on "/shared-space/members/"
    When I check checkbox labelled "Make this member an admin"
    And I click element marked "Save"
    Then I should be on "/shared-space"
    And "Member 1" permissions should be set to "admin"
    And I see a success notification with content "Member 1 has been updated"

  Scenario: Can invite a member to a shared space
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And I log in as the newly created fixture user
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Invite a member"
    Then I should be on "/shared-space/invite"
    When I type "John" into field labelled "First name"
    And I type "Smith" into field labelled "Last name"
    And I type "john.smith@example.com" into field labelled "Email"
    Then I submit the form
    Then I should be on "/shared-space"
    And I see a success notification with content "An invite has been sent to John Smith"

  @RequiresOneLogin
  Scenario: Can not invite a member to a shared space when already invited or already a member
    Given I create a new One Login user stored as "addedMember" with 1 LPA
    Given I create a new One Login user with 1 LPA that belongs to a shared space called "Example Organisation"
    And user "addedMember" is a member of the shared space
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Invite a member"
    Then I should be on "/shared-space/invite"
    When I type "Member" into field labelled "First name"
    And I type "One" into field labelled "Last name"
    And I type the email of the added member into field labelled "Email"
    Then I submit the form
    Then I should be on "/shared-space/invite"
    And I see "Email address belongs to an active member of this shared space -– enter a different email address" in the page text
    When I type "John" into field labelled "First name"
    And I type "Smith" into field labelled "Last name"
    And I type "john.smith@example.com" into field labelled "Email"
    Then I submit the form
    Then I should be on "/shared-space"
    And I see a success notification with content "An invite has been sent to John Smith"
    When I click element marked "Invite a member"
    Then I should be on "/shared-space/invite"
    When I type "John" into field labelled "First name"
    And I type "Smith" into field labelled "Last name"
    And I type "john.smith@example.com" into field labelled "Email"
    Then I submit the form
    Then I should be on "/shared-space/invite"
    And I see "Email address is for a pending member of this shared space – enter a different one or cancel the previous invite" in the page text

  Scenario: Can revoke a members invite
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And I log in as the newly created fixture user
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Invite a member"
    Then I should be on "/shared-space/invite"
    When I type "John" into field labelled "First name"
    And I type "Smith" into field labelled "Last name"
    And I type "john.smith@example.com" into field labelled "Email"
    Then I submit the form
    Then I should be on "/shared-space"
    And I see a success notification with content "An invite has been sent to John Smith"
    And I see "Pending" in the page text
    When I click element marked "Revoke invite"
    Then I should be on "/shared-space/revoke-invite/"
    And I see "Do you want to revoke this invite?" in the page text
    And I see "Revoking the invite sent to John Smith (john.smith@example.com)" in the page text
    When I click link "Back"
    Then I should be on "/shared-space"
    When I click element marked "Revoke invite"
    Then I should be on "/shared-space/revoke-invite/"
    When I click button "Yes, revoke invite"
    Then I should be on "/shared-space"
    And I see a success notification with content "John Smith’s invite has been revoked."
    And I do not see "john.smith@example.com" in the page text

  Scenario: Can resend a members invite
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And I have sent an expired invite to "expired@example.com"
    And I log in as the newly created fixture user
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    Then I should see an expired invite for "expired@example.com"
    And I see "Details of invited members with an expired status will automatically be removed after 30 days." in the page text
    When I click element marked "Resend invite"
    Then I should see a pending invite for "expired@example.com"
    And I see a success notification with content "The invite has been resent to John Smith."

  Scenario: Can search the shared space LPAs by reference and by donor name
    Given I create a new user with 7 LPAs that belongs to a shared space called "Example Organisation"
    When I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"

    When I search the dashboard for the first fixture LPA by its reference
    Then I see "Your search has found 1 results" in the page text
    And there is "one" "LPA" element on the page

    When I type "nancy" into "dashboard-search-box"
    And I click "dashboard-search-icon"
    Then I see "Your search has found 7 results" in the page text
    And there are "seven" "LPA" elements on the page

  Scenario: Can suspend a member from a shared space
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is an "admin"

    When I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Member 1"
    Then I should be on "/shared-space/members/"
    When I select radio labelled "Suspended - member cannot access this shared space"
    And I click element marked "Save"
    Then I should be on "/shared-space"
    And I see a success notification with content "Member 1 has been updated"
    And "Member 1" status should be "suspended"
    And I log out

    When I try to log in as the member added to the shared space
    Then I should be on "/shared-space/dashboard"
    And I see a notification with title "Access suspended"

    When I try to log in as "fixtureUser"
    Then I should be on "/shared-space/dashboard"
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Member 1"
    Then I should be on "/shared-space/members/"
    When I select radio labelled "Active - member can access this shared space"
    And I click element marked "Save"
    Then I should be on "/shared-space"
    And "Member 1" status should be "active"

  @RequiresOneLogin
  Scenario: Lay users can join a shared space
    Given I have been invited to a shared space called "Example Organisation" with 1 LPA
    When I log in through Onelogin as the newly created fixture user
    And I say I make LPAs for "myself, family or friends"
    And I create a new Make account
    Then I should be on "/user/dashboard"
    And I click element marked "Shared space"
    And I should be on "/shared-space/join"
    And I type "  Example Organisation  " into field labelled "Shared space name"
    And I type the access code into field labelled "Joining code"
    And I click element marked "Join shared space"
    And I should be on "/shared-space/dashboard"
    And I see a success notification with content "You’ve joined the shared space ‘Example Organisation’."
    And I see a success notification with content "view who else is a shared space member"
    And I click element marked "Shared space"
    And I cannot see any invites

  @RequiresOneLogin
  Scenario: Admin users joining a shared space are told they can invite members
    Given I have been invited as an admin to a shared space called "Example Organisation" with 1 LPA
    When I log in through Onelogin as the newly created fixture user
    And I say I make LPAs for "myself, family or friends"
    And I create a new Make account
    Then I should be on "/user/dashboard"
    And I click element marked "Shared space"
    And I should be on "/shared-space/join"
    And I type "Example Organisation" into field labelled "Shared space name"
    And I type the access code into field labelled "Joining code"
    And I click element marked "Join shared space"
    And I should be on "/shared-space/dashboard"
    And I see a success notification with content "You’ve joined the shared space ‘Example Organisation’."
    And I see a success notification with content "invite other users to become shared space members"

  @RequiresOneLogin
  Scenario: Cannot join a shared space when invite email does not match one login email
    Given I have been invited to a shared space called "Example Organisation" with 1 LPA
    When I log in through Onelogin as a random user
    And I say I make LPAs for "myself, family or friends"
    And I should be on "/existing-account"
    And I create a new Make account
    Then element "nav" does not contain "Shared space"

  Scenario: Can remove a member from a shared space
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is an "admin" with 1 LPA
    And I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"
    And there are "two" "LPA" elements on the page
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    When I click element marked "Member 1"
    Then I should be on "/shared-space/members/"
    When I click link "Remove member - find out more"
    Then I should be on page matching "/shared-space/members/.+/delete"
    And I see "Are you sure you want to remove Member 1?" in the page text
    Then I click button "Yes, remove"
    Then I should be on "/shared-space"
    And I see a success notification with content "Member 1 has been removed."
    And element "tr" does not contain "Member 1"
    When I click link "Shared LPAs"
    Then I should be on "/shared-space/dashboard"
    And there are "two" "LPA" elements on the page
    And I log out
    When I try to log in as the member added to the shared space
    Then I should be on "/login"
    Then I should not be logged in

  Scenario: Non-admin members cannot manage shared space
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is a "member"
    And I log in as the member added to the shared space
    Then I should be on "/shared-space/dashboard"
    When I click element marked "Shared space"
    Then I should be on "/shared-space"
    And I see "Shared space members" in the page text
    And I cannot see any links to manage members

  Scenario: A non-admin member can delete their account when the shared space has an admin
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is a "member"
    And I log in as the member added to the shared space
    Then I should be on "/shared-space/dashboard"
    When I click link "Your details"
    Then I should be on "/user/about-you"
    When I go to delete my account
    Then I should be on "/user/delete"
    When I confirm deleting my account
    Then I should be on "/deleted"

  Scenario: Deleting the last member of a shared space deletes the shared space
    Given I check whether One Login is enabled
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"
    When I click link "Your details"
    Then I should be on "/user/about-you"
    When I go to delete my account
    Then I should be on "/user/delete"
    And I am told what deleting my account as the last shared space member does
    When I confirm deleting my account
    Then I should be on "/deleted"

  @RequiresOneLogin
  Scenario: Deleting your account explains that the shared space keeps its LPAs
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is a "member"
    And I log in as the newly created fixture user
    When I click link "Your details"
    And I click link "Deleting your account - find out more"
    Then I should be on "/user/delete"
    And I see "The LPAs belong to the shared space Example Organisation and will still be available to its remaining members." in the page text
    When I click link "Return to your details"
    Then I should be on "/user/about-you"

  Scenario: Check signing dates link is only shown on shared space LPA cards that are not Started
    Given I create a new user with one LPA for each of the statuses "Started, Created, Waiting, Received, Checking, Processed" that belongs to a shared space called "Example Organisation"
    When I log in as the newly created fixture user
    Then I should be on "/shared-space/dashboard"
    And each LPA card shows the check signing dates link unless its status is Started

  Scenario: Updated by shows 'Removed member' when deleted account
    Given I create a new user with 1 LPA that belongs to a shared space called "Example Organisation"
    And the shared space has a member called "Member 1" who is a "admin"
    And I log in as the member added to the shared space
    When I edit the donor
    Then the LPA was saved by "Member 1"
    Then I should be on "/shared-space/dashboard"
    When I click link "Your details"
    Then I should be on "/user/about-you"
    When I go to delete my account
    Then I should be on "/user/delete"
    When I confirm deleting my account
    Then I should be on "/deleted"
    And I log in as the newly created fixture user
    Then the LPA was saved by "Removed member"
