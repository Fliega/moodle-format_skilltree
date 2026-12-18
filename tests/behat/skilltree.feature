@format @format_skilltree @javascript
Feature: Skill map in the Skill tree course format
  In order to follow a course as a map of skills
  As a student and as a teacher
  I need to explore the skill map, switch to the list and arrange the map

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Hannah    | Becker   | teacher1@example.com |
      | student1 | Oliver    | Bennett  | student1@example.com |
    And the following "courses" exist:
      | fullname                               | shortname | format    | numsections | enablecompletion |
      | Introduction to Computer Science       | CS101     | skilltree | 3           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CS101  | editingteacher |
      | student1 | CS101  | student        |
    And the following "activities" exist:
      | activity | name               | course | section | completion |
      | page     | While loops guide  | CS101  | 1       | 1          |
      | page     | Loop logic summary | CS101  | 2       | 1          |

  Scenario: A student opens a skill and switches to the structured list
    Given I am on the "CS101" "Course" page logged in as "student1"
    Then I should see "Skill map"
    And I should see "Overall mastery:"
    When I click on "Skill 1" "button" in the "[data-region='st-map']" "css_element"
    Then "[data-region='st-drawer']" "css_element" should be visible
    And I should see "While loops guide" in the "[data-region='st-drawer']" "css_element"
    And I should see "Start" in the "[data-region='st-drawer']" "css_element"
    When I click on "Structured list" "button"
    Then "[data-region='st-list']" "css_element" should be visible
    And "[data-region='st-map']" "css_element" should not be visible
    And I should see "Loop logic summary" in the "[data-region='st-list']" "css_element"
    When I reload the page
    Then "[data-region='st-list']" "css_element" should be visible

  Scenario: A teacher sets XP and a prerequisite, and the student sees the lock
    Given I am on the "CS101" "Course" page logged in as "teacher1"
    And I turn editing mode on
    Then I should see "Skill map editor"
    When I click on "Skill 2" "button" in the "[data-region='st-map']" "css_element"
    Then "[data-region='st-inspector']" "css_element" should be visible
    And I set the field with xpath "//input[@data-field='xp']" to "30"
    And I set the field with xpath "//select[@data-region='st-add-from']" to "Skill 1"
    And I click on "Add prerequisite" "button" in the "[data-region='st-inspector']" "css_element"
    And I should see "Skill 1" in the "[data-region='st-links-in']" "css_element"
    And I click on "Save map" "button"
    And I should see "Skill map saved."
    When I reload the page
    Then I should see "+30 XP" in the "[data-region='st-map']" "css_element"
    And I log out
    And I am on the "CS101" "Course" page logged in as "student1"
    Then I should see "Requires Skill 1" in the "[data-region='st-map']" "css_element"
