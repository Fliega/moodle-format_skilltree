@format @format_skilltree @javascript
Feature: Learner progress overview in the Skill tree course format
  In order to help learners who are stuck
  As a teacher
  I need to see where every learner is on the skill map

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Hannah    | Becker   | teacher1@example.com |
      | student1 | Oliver    | Bennett  | student1@example.com |
      | student2 | Lena      | Hoffmann | student2@example.com |
    And the following "courses" exist:
      | fullname                         | shortname | format    | numsections | enablecompletion |
      | Introduction to Computer Science | CS101     | skilltree | 2           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CS101  | editingteacher |
      | student1 | CS101  | student        |
      | student2 | CS101  | student        |
    And the following "activities" exist:
      | activity | name               | course | section | completion |
      | page     | While loops guide  | CS101  | 1       | 1          |
      | page     | Loop logic summary | CS101  | 2       | 1          |

  Scenario: A teacher filters the learners by status
    Given I am on the "CS101" "Course" page logged in as "teacher1"
    When I click on "Learner progress" "link" in the "[data-region='skilltree']" "css_element"
    Then I should see "Progress per skill"
    And I should see "Skill 1" in the "[data-region='st-skillrow']" "css_element"
    And I should see "Oliver Bennett" in the "[data-region='st-learners']" "css_element"
    And I should see "Lena Hoffmann" in the "[data-region='st-learners']" "css_element"
    And I should see "Not started" in the "[data-region='st-learners']" "css_element"
    When I click on "Completed" "link" in the ".st-filters" "css_element"
    Then I should see "No learners match this filter."

  Scenario: A learner cannot open the overview
    Given I am on the "CS101" "Course" page logged in as "student1"
    Then I should not see "Learner progress"
