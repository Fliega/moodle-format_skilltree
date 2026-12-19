@format @format_skilltree @core_reportbuilder
Feature: Skill progress custom report source
  In order to analyse mastery across courses
  As a manager
  I need a custom report source with the skill progress of every learner

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Oliver    | Bennett  | student1@example.com |
      | student2 | Lena      | Hoffmann | student2@example.com |
    And the following "courses" exist:
      | fullname                         | shortname | format    | numsections | enablecompletion |
      | Introduction to Computer Science | CS101     | skilltree | 2           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | CS101  | student |
      | student2 | CS101  | student |
    And the following "activities" exist:
      | activity | name              | course | section | completion |
      | page     | While loops guide | CS101  | 1       | 1          |
      | page     | Loop logic summary | CS101  | 2       | 1          |
    And I run all adhoc tasks
    And the following "core_reportbuilder > Reports" exist:
      | name           | source                                                 | default |
      | Skill progress | format_skilltree\reportbuilder\datasource\skill_progress | 1       |

  @javascript
  Scenario: The default report lists the skill progress of every learner
    When I am on the "Skill progress" "reportbuilder > View" page logged in as "admin"
    Then I should see "Core" in the "Oliver Bennett" "table_row"
    And I should see "Available" in the "Oliver Bennett" "table_row"
    And I should see "Available" in the "Lena Hoffmann" "table_row"
    And I should see "Skill 1" in the "reportbuilder-table" "table"
    And I should see "Skill 2" in the "reportbuilder-table" "table"
    And I should see "Introduction to Computer Science" in the "reportbuilder-table" "table"

  @javascript @accessibility
  Scenario: A manager filters the report by state
    Given I am on the "Skill progress" "reportbuilder > View" page logged in as "admin"
    When I click on "Filters" "button"
    And I set the following fields in the "State" "core_reportbuilder > Filter" to these values:
      | State operator | Is equal to |
      | State value    | Locked      |
    And I click on "Apply" "button" in the "[data-region='report-filters']" "css_element"
    Then I should see "Nothing to display"
    And the page should meet accessibility standards
