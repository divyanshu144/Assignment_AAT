@block @block_studyplan
Feature: A learner sees their study plans on the Dashboard
  In order to see how I am doing across my courses without opening each one
  As a learner
  I need a Dashboard block that lists my study plans

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
      | Course 2 | C2        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Alice     | Learner  | student1@example.com |
      | teacher1 | Tessa     | Tutor    | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student1 | C2     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name    | idnumber | completion |
      | page     | C1     | Notes 1 | page1    | 1          |
      | page     | C1     | Notes 2 | page2    | 1          |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |

  Scenario: A learner adds the block to the Dashboard and sees the courses with a Study Plan
    Given I log in as "student1"
    And I turn editing mode on
    When I add the "My Study Plan" block
    Then I should see "Course 1" in the "My Study Plan" "block"
    And I should see "Create my plan" in the "My Study Plan" "block"
    And I should not see "Course 2" in the "My Study Plan" "block"
    And "input[type='checkbox']" "css_element" should not exist in the "My Study Plan" "block"
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    And I set the following fields to these values:
      | I haven't booked my exam yet | 1 |
      | Hours per week               | 5 |
    And I press "Create my plan"
    And I am on the "My courses" page
    And I follow "Dashboard"
    Then I should see "0% of your study time done" in the "My Study Plan" "block"
    And I should see "On track" in the "My Study Plan" "block"
    And I should see "Next: Notes 1" in the "My Study Plan" "block"
    And I should not see "Create my plan" in the "My Study Plan" "block"

  Scenario: A tutor sees a class summary for each course they teach on the Dashboard
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I log in as "teacher1"
    And I turn editing mode on
    When I add the "My Study Plan" block
    Then I should see "Course 1" in the "Class Study Plans" "block"
    And I should see "1 of 1 learner has a plan" in the "Class Study Plans" "block"
    And I should see "1 is behind" in the "Class Study Plans" "block"
    And I should not see "Create my plan" in the "Class Study Plans" "block"
    When I click on "Course 1" "link" in the "Class Study Plans" "block"
    Then I should see "Alice Learner" in the "Alice Learner" "table_row"

  Scenario: The Dashboard shows progress and status once there is a plan
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I log in as "student1"
    And I turn editing mode on
    When I add the "My Study Plan" block
    Then I should see "Course 1" in the "My Study Plan" "block"
    And I should see "2 tasks behind" in the "My Study Plan" "block"
    And I should see "0% of your study time done" in the "My Study Plan" "block"
    And I should see "Next: Notes 1" in the "My Study Plan" "block"
    And I should not see "Create my plan" in the "My Study Plan" "block"
    When I click on "Course 1" "link" in the "My Study Plan" "block"
    Then I should see "Your study plan"

  Scenario: Someone who neither studies nor teaches a course with the block is told what it shows
    # The admin is not enrolled in any course (teacher1 now sees a class summary for Course 1).
    Given I log in as "admin"
    And I turn editing mode on
    When I add the "My Study Plan" block
    Then I should see "This shows your study plans for courses you're studying." in the "My Study Plan" "block"

  @javascript @accessibility
  Scenario: The Dashboard block meets accessibility standards with a course row
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I log in as "student1"
    And I turn editing mode on
    When I add the "Study Plan" block
    Then I should see "2 tasks behind" in the "My Study Plan" "block"
    And the page should meet accessibility standards
