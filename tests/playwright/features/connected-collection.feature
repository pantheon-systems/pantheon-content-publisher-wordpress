@connected
Feature: Connected collection

  Background:
    Given a collection is connected

  Scenario: The preview redirect is never cached
    Given a document is published on the site
    When a visitor opens the same preview link twice
    Then each visit gets its own signed preview URL

  Scenario: Disconnecting the collection brings back the setup screen
    Given I visit "/wp-admin/admin.php?page=pantheon-content-publisher"
    When I press "Disconnect collection"
    And I fill in "confirm-disconnect" with "DISCONNECT"
    And I confirm with the "Disconnect" button
    Then I should see "Get started with Content Publisher by connecting a collection"
