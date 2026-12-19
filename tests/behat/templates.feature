@format @format_skilltree
Feature: Skill map template library
  In order to build new courses on maps that already work
  As a teacher
  I need to save, share, apply and import skill map templates

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Clara     | Hoffmann | teacher1@example.com |
      | teacher2 | Thomas    | Brennan  | teacher2@example.com |
    And the following "courses" exist:
      | fullname                     | shortname | format    | numsections |
      | Introduction to Data Science | DS101     | skilltree | 3           |
      | Grundlagen der Statistik     | STAT1     | skilltree | 1           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | DS101  | editingteacher |
      | teacher1 | STAT1  | editingteacher |
      | teacher2 | STAT1  | teacher        |

  Scenario: A teacher saves a map as a template and applies it to another course
    Given I am on the "DS101" "format_skilltree > Templates" page logged in as "teacher1"
    And I should see "No templates yet."
    When I set the field "Template name" to "Data science foundations"
    And I set the field "Description (optional)" to "Python, pandas and a capstone project."
    And I press "Save template"
    Then I should see "Template saved."
    And I should see "Data science foundations" in the ".st-library-grid" "css_element"
    And I should see "3 skills, 2 links" in the ".st-library-grid" "css_element"
    And I am on the "STAT1" "format_skilltree > Templates" page
    When I click on "Apply template" "link" in the ".st-library-grid" "css_element"
    Then I should see "Apply the template \"Data science foundations\" to this course?"
    And I press "Apply template"
    And I should see "Template applied: 3 skills placed on the map."

  Scenario: A non-editing teacher cannot see the template library
    Given I am on the "STAT1" "Course" page logged in as "teacher2"
    Then I should not see "Skill map templates"

  Scenario: Only the author or a manager can delete a template
    Given I am on the "DS101" "format_skilltree > Templates" page logged in as "teacher1"
    And I set the field "Template name" to "Data science foundations"
    And I press "Save template"
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher2 | DS101  | editingteacher |
    When I am on the "DS101" "format_skilltree > Templates" page logged in as "teacher2"
    Then I should see "Data science foundations" in the ".st-library-grid" "css_element"
    And "Delete" "link" should not exist in the ".st-library-grid" "css_element"
    When I am on the "DS101" "format_skilltree > Templates" page logged in as "teacher1"
    And I click on "Delete" "link" in the ".st-library-grid" "css_element"
    And I press "Delete"
    Then I should see "Template \"Data science foundations\" deleted."
    And I should see "No templates yet."

  @javascript @_file_upload @accessibility
  Scenario: A teacher imports a template file from another site
    Given I am on the "STAT1" "format_skilltree > Templates" page logged in as "teacher1"
    When I click on "Import a template file" "text"
    And I upload "course/format/skilltree/tests/fixtures/academic_writing.json" file to "Template file" filemanager
    And I press "Import template"
    Then I should see "Template \"Academic writing pathway\" imported."
    And I should see "4 skills, 4 links" in the ".st-library-grid" "css_element"
    And "Export" "link" should exist in the ".st-library-grid" "css_element"
    And the page should meet accessibility standards
