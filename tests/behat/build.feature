@format @format_skilltree @javascript
Feature: Building a skill map in the Skill tree course format
  In order to turn an existing course into a skill tree without mistakes
  As a teacher
  I need proposals, a guided way to link skills and hints about problems

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Hannah    | Becker   | teacher1@example.com |
      | student1 | Oliver    | Bennett  | student1@example.com |
    And the following "courses" exist:
      | fullname    | shortname | format    | numsections | enablecompletion | initsections |
      | Biology A&B | BIO       | skilltree | 4           | 1                | 1            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO    | editingteacher |
      | student1 | BIO    | student        |
    And the following "activities" exist:
      | activity | name           | course | section | completion |
      | page     | Cells guide    | BIO    | 1       | 1          |
      | page     | Enzymes guide  | BIO    | 2       | 1          |
      | assign   | Enzymes report | BIO    | 2       | 1          |
      | page     | Genetics guide | BIO    | 3       | 1          |

  @accessibility
  Scenario: A teacher lets the course build its own map
    Given I am on the "BIO" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And I should see "Turn this course into a skill tree"
    And I should see "No activities yet: Section 4."
    When I click on "Build it for me" "button"
    And I click on "Lock each skill until the one before is mastered" "radio" in the "Auto-Build" "dialogue"
    And I click on "Propose a map" "button" in the "Auto-Build" "dialogue"
    Then I should see "Proposed map with 3 skills."
    And "[data-region='st-start']" "css_element" should not be visible
    And I click on "Save map" "button"
    And I should see "Skill map saved."
    And I am on the "BIO" "Course" page logged in as "student1"
    And I should see "Requires Section 1" in the "[data-region='st-map']" "css_element"
    And the "[data-region='skilltree']" "css_element" should meet accessibility standards

  Scenario: A teacher links skills one after the other and takes a step back
    Given I am on the "BIO" "Course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "Link skills" "button" in the ".st-tools" "css_element"
    Then I should see "Link skills: select the skill that comes first."
    And I click on "Section 1" "button" in the "[data-region='st-map']" "css_element"
    And I should see "Now select the skill that comes after Section 1."
    And I click on "Section 2" "button" in the "[data-region='st-map']" "css_element"
    And I click on "Section 3" "button" in the "[data-region='st-map']" "css_element"
    And "[data-region='st-edge-labels'] .st-edge-label" "css_element" should exist
    And I click on "Undo" "button"
    And I click on "Undo" "button"
    And "[data-region='st-edge-labels'] .st-edge-label" "css_element" should not exist

  Scenario: A teacher makes a side-quest and lets learners test out
    Given I am on the "BIO" "Course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "Section 3" "button" in the "[data-region='st-map']" "css_element"
    And the field with xpath "//input[@data-field='name']" matches value "Section 3"
    And I set the field with xpath "//input[@data-field='sidequest']" to "1"
    And I click on "Done" "button" in the "[data-region='st-inspector']" "css_element"
    And I click on "Section 2" "button" in the "[data-region='st-map']" "css_element"
    And I set the field with xpath "//input[@data-field='testout']" to "1"
    And I set the field with xpath "//select[@data-field='testoutcmid']" to "Enzymes report"
    And I set the field with xpath "//input[@data-field='testoutmin']" to "80"
    And I click on "Done" "button" in the "[data-region='st-inspector']" "css_element"
    And I click on "Save map" "button"
    Then I should see "Skill map saved."
    And I am on the "BIO" "Course" page logged in as "student1"
    And I should see "Side-quests: 0/1"
    And I click on "Section 2" "button" in the "[data-region='st-map']" "css_element"
    And I should see "Reach 80% in Enzymes report to master this skill right away." in the "[data-region='st-drawer']" "css_element"

  Scenario: A teacher adds a skill from the map
    Given I am on the "BIO" "Course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "Add skill" "button"
    And I set the field "Name of the new skill" to "Ecology & climate"
    And I click on "Add skill" "button" in the "Add skill" "dialogue"
    Then I should see "Ecology & climate" in the "[data-region='st-map']" "css_element"

  @accessibility
  Scenario Outline: The look of the map stays accessible
    Given I am on the "BIO" "Course" page logged in as "teacher1"
    And I navigate to "Settings" in current page administration
    And I expand all fieldsets
    When I set the field "Map look" to "<look>"
    And I press "Save and display"
    And I am on the "BIO" "Course" page logged in as "student1"
    Then "<class>" "css_element" should exist
    And the "[data-region='skilltree']" "css_element" should meet accessibility standards

    Examples:
      | look      | class                  |
      | Cards     | .st-skin-academic      |
      | Metro     | .st-skin-metro         |
      | Night sky | .st-skin-constellation |
