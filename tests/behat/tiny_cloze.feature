@qtype @qtype_majpscript @editor @editor_tiny @tiny_cloze @javascript
Feature: Author Cloze subquestions containing JP Script placeholders
  In order to author generated numerical questions
  As a teacher
  I need the Cloze dialogue to preserve placeholders in answers and tolerances

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher  | Test      | Teacher  | teacher@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "user preferences" exist:
      | user    | preference | value |
      | teacher | htmleditor | tiny  |
    And I am on the "Course 1" "core_question > course question bank" page logged in as teacher
    And I press "Create a new question ..."
    And I set the field "Multianswer JP Script" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"

  Scenario Outline: Insert and reopen a numerical subquestion with placeholders
    When I click on "Cloze question editor" "button"
    And I set the field "NUMERICAL" to "1"
    And I click on "Select question type" "button"
    And I set the field with xpath "//input[contains(@class, 'tiny_cloze_answer')]" to "<answer>"
    And I set the field with xpath "//input[contains(@class, 'tiny_cloze_tolerance')]" to "<tolerance>"
    And I set the field with xpath "//input[contains(@class, 'tiny_cloze_feedback')]" to "Expected <answer>"
    And I click on "Insert question" "button"
    And I select the "span" element in position "0" of the "Question text" TinyMCE editor
    And I click on "Cloze question editor" "button"
    Then the field with xpath "//input[contains(@class, 'tiny_cloze_answer')]" matches value "<answer>"
    And the field with xpath "//input[contains(@class, 'tiny_cloze_tolerance')]" matches value "<tolerance>"
    And the field with xpath "//input[contains(@class, 'tiny_cloze_feedback')]" matches value "Expected <answer>"

    Examples:
      | answer              | tolerance           |
      | [result]            | [tolerance_1]       |
      | [param.m]           | [param.tolerance]   |
      | [param.results.0.m] | [param.errors.0]    |

  Scenario: Keep rejecting malformed placeholders and invalid numeric tolerances
    When I click on "Cloze question editor" "button"
    And I set the field "NUMERICAL" to "1"
    And I click on "Select question type" "button"
    And I set the field with xpath "//input[contains(@class, 'tiny_cloze_answer')]" to "[result"
    And I click on "Insert question" "button"
    Then I should see "Value must be numeric."
    When I set the field with xpath "//input[contains(@class, 'tiny_cloze_answer')]" to "[result]"
    And I set the field with xpath "//input[contains(@class, 'tiny_cloze_tolerance')]" to "invalid"
    And I click on "Insert question" "button"
    Then I should see "Value must be numeric."
    When I set the field with xpath "//input[contains(@class, 'tiny_cloze_tolerance')]" to "0.01"
    And I click on "Insert question" "button"
    And I select the "span" element in position "0" of the "Question text" TinyMCE editor
    And I click on "Cloze question editor" "button"
    Then the field with xpath "//input[contains(@class, 'tiny_cloze_answer')]" matches value "[result]"
    And the field with xpath "//input[contains(@class, 'tiny_cloze_tolerance')]" matches value "0.01"
