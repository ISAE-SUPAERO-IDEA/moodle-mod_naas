@mod @mod_naas
Feature: NaaS plugin administration settings
  As an administrator
  I need to configure the Nugget plugin from site administration

  Scenario: Admin can open NaaS activity module settings
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Nugget" in site administration
    Then I should see "About the Nugget plugin"
    And I should see "Connection"
    And I should see "NaaS API URL"
    And I should see "API username"
    And I should see "API password"
    And I should see "Institute ID"
    And I should see "Privacy"
    And I should see "Send learner email to NaaS"
    And I should see "Send learner name to NaaS"
    And I should see "Learner experience"
    And I should see "Catalogue"
    And I should see "Commercial use"
    And I should see "Restricted / unrestricted use"
    And I should see "Appearance"
    And I should see "Advanced"
    And "Test connection" "button" should exist

  @javascript
  Scenario: Test connection succeeds with the settings of the page
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Nugget" in site administration
    And I click on "Test connection" "button"
    Then I should see "Connected to NaaS." in the "#connection-result" "css_element"

  @javascript
  Scenario: Test connection uses the password typed on the page before it is saved
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Nugget" in site administration
    And I click on "[data-passwordunmask='edit']" "css_element" in the "#admin-naas_password" "css_element"
    And I set the field "API password" to "behat-wrong-password"
    And I click on "Test connection" "button"
    Then I should see "The credentials are incorrect." in the "#connection-result" "css_element"

  @javascript
  Scenario: Links of the help texts open in a new tab
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Nugget" in site administration
    Then "a[href='https://www.naas-edu.eu/'][target='_blank'][rel='noopener noreferrer']" "css_element" should exist
    And "a[href^='mailto:'][target]" "css_element" should not exist in the "#adminsettings" "css_element"
