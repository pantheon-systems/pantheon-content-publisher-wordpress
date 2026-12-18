Feature: Content Publisher

  Scenario: The settings page shows the collection setup screen
    Given I visit "/wp-admin/admin.php?page=pantheon-content-publisher"
    Then I should see "Get started with Content Publisher by connecting a collection"
    And I should see "Connect an existing collection"
    And I should see "Connect a new collection"

  Scenario: The status endpoint answers Content Publisher
    Given I visit "/api/pantheoncloud/status"
    Then the response should contain "smartComponents"
    And the response should contain "resolvePathConfigured"
