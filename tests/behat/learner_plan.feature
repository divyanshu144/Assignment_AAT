@block @block_studyplan
Feature: A learner makes a study plan and works through it
  In order to know what to study each week
  As a learner
  I need a plan built from my course activities that I can tick off

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Alice     | Learner  | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | name    | idnumber | completion |
      | page     | C1     | Notes 1 | page1    | 1          |
      | page     | C1     | Notes 2 | page2    | 1          |
      | page     | C1     | Notes 3 | page3    | 1          |
      | page     | C1     | Notes 4 | page4    | 1          |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |

  Scenario: A learner creates a plan and sees what is up next
    Given I am on the "Course 1" course page logged in as student1
    Then I should see "Know exactly what to study each week until your exam." in the "My Study Plan" "block"
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    Then I should see "Your plan settings" in the "h2" "css_element"
    When I set the following fields to these values:
      | I haven't booked my exam yet | 1 |
      | Hours per week               | 5 |
    And I press "Create my plan"
    Then I should see "Your study plan"
    And I should see "Week by week"
    And the page title should contain "My Study Plan: Course 1"
    And I should see "Course 1" in the "h1" "css_element"
    When I am on "Course 1" course homepage
    Then I should see "On track" in the "My Study Plan" "block"
    And I should see "Up next" in the "My Study Plan" "block"
    And "Mark Notes 1 as done" "checkbox" should exist in the "My Study Plan" "block"
    And "Mark Notes 2 as done" "checkbox" should exist in the "My Study Plan" "block"
    And "Mark Notes 3 as done" "checkbox" should exist in the "My Study Plan" "block"
    And "Mark Notes 4 as done" "checkbox" should not exist in the "My Study Plan" "block"

  Scenario: A learner creates a plan with an exam date
    Given I am on the "Course 1" course page logged in as student1
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    And I set the following fields to these values:
      | examdate[day]   | 15              |
      | examdate[month] | June            |
      | examdate[year]  | ##next year##%Y## |
      | Hours per week  | 6.5             |
    And I press "Create my plan"
    Then I should see "Your exam is on"
    When I am on "Course 1" course homepage
    Then I should see "Exam in" in the "My Study Plan" "block"

  Scenario: A learner needs a valid exam date and weekly hours
    Given I am on the "Course 1" course page logged in as student1
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    And I set the following fields to these values:
      | I haven't booked my exam yet | 1  |
      | Hours per week               | 99 |
    And I press "Create my plan"
    Then I should see "Enter a number of hours from 1 to 40"
    And I should not see "Your study plan"

  @javascript
  Scenario: A learner ticks an item in the block and Moodle records it as done
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    And I am on the "Course 1" course page logged in as student1
    And I should see "0%" in the "[data-region='studyplan-percent']" "css_element"
    When I click on "Mark Notes 1 as done" "checkbox" in the "My Study Plan" "block"
    Then I should see "Marked Notes 1 as done. 3 tasks left." in the "[data-region='studyplan-live']" "css_element"
    And the field "Mark Notes 1 as done" matches value "1"
    And I should see "25%" in the "[data-region='studyplan-percent']" "css_element"
    When I am on "Course 1" course homepage
    Then the manual completion button of "Notes 1" is displayed as "Done"

  Scenario: A learner re-plans from today and stays on the plan page
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    And I am on the "Course 1" course page logged in as student1
    When I click on "Open my full plan" "link" in the "My Study Plan" "block"
    And I press "Re-plan from today"
    Then I should see "Your plan has been rebuilt from today."
    And I should see "Week by week"
    And I should see "Notes 1"

  @javascript
  Scenario: Ticking an item updates the status in place and can be undone
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I am on the "Course 1" course page logged in as student1
    And I should see "4 tasks behind" in the "[data-region='studyplan-status']" "css_element"
    When I click on "Mark Notes 1 as done" "checkbox" in the "My Study Plan" "block"
    Then I should see "3 tasks behind" in the "[data-region='studyplan-status']" "css_element"
    And I should see "Marked Notes 1 as done. 3 tasks left." in the "[data-region='studyplan-live']" "css_element"
    When I click on "Mark Notes 1 as done" "checkbox" in the "My Study Plan" "block"
    Then I should see "4 tasks behind" in the "[data-region='studyplan-status']" "css_element"
    And I should see "Marked Notes 1 as not done. 4 tasks left." in the "[data-region='studyplan-live']" "css_element"

  @javascript
  Scenario: Ticking an item on the plan page updates the week line without reloading
    # 10 hours a week, so all four 20-minute pages fit in week one even when the test runs on a Sunday.
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 10    |
    And I am on the "Course 1" course page logged in as student1
    And I click on "Open my full plan" "link" in the "My Study Plan" "block"
    And I should see "0 of 4 done" in the "[data-region='studyplan-weekprogress']" "css_element"
    And I should see "About 1h 20m still to do this week" in the "[data-region='studyplan-thisweek']" "css_element"
    And I should see "At 10h a week you'll finish around" in the "[data-region='studyplan-readiness']" "css_element"
    When I click on "Mark Notes 1 as done" "checkbox"
    Then I should see "1 of 4 done" in the "[data-region='studyplan-weekprogress']" "css_element"
    And I should see "About 1h still to do this week" in the "[data-region='studyplan-thisweek']" "css_element"
    And I should see "At 10h a week you'll finish around" in the "[data-region='studyplan-readiness']" "css_element"
    When I click on "Mark Notes 2 as done" "checkbox"
    And I click on "Mark Notes 3 as done" "checkbox"
    And I click on "Mark Notes 4 as done" "checkbox"
    Then I should see "4 of 4 done" in the "[data-region='studyplan-weekprogress']" "css_element"
    And "[data-region='studyplan-thisweek']" "css_element" should not be visible
    And "[data-region='studyplan-readiness']" "css_element" should not be visible
    When I click on "Mark Notes 4 as done" "checkbox"
    Then I should see "3 of 4 done" in the "[data-region='studyplan-weekprogress']" "css_element"
    And I should see "About 20m still to do this week" in the "[data-region='studyplan-thisweek']" "css_element"
    And I should see "At 10h a week you'll finish around" in the "[data-region='studyplan-readiness']" "css_element"

  Scenario: A learner who is behind sees catch-up help and re-plans from the block
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    When I am on the "Course 1" course page logged in as student1
    Then I should see "4 tasks behind" in the "My Study Plan" "block"
    And I should see "To catch up, re-plan from today." in the "My Study Plan" "block"
    When I click on "Re-plan from today" "button" in the "My Study Plan" "block"
    Then I should see "Your plan has been rebuilt from today."
    When I am on "Course 1" course homepage
    Then I should see "On track" in the "My Study Plan" "block"
    And I should not see "To catch up" in the "My Study Plan" "block"

  Scenario: A learner who is behind can re-plan from the plan page and the catch-up line goes
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I am on the "Course 1" course page logged in as student1
    When I click on "Open my full plan" "link" in the "My Study Plan" "block"
    Then I should see "To catch up, re-plan from today."
    When I press "Re-plan from today"
    Then I should see "On track"
    And I should not see "To catch up"

  Scenario: A learner who is on track sees no catch-up help
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    When I am on the "Course 1" course page logged in as student1
    Then I should see "On track" in the "My Study Plan" "block"
    And I should not see "To catch up" in the "My Study Plan" "block"

  @javascript
  Scenario: The catch-up help goes away in place once the learner has caught up
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I am on the "Course 1" course page logged in as student1
    And "Re-plan from today" "button" should be visible
    And I click on "Open my full plan" "link" in the "My Study Plan" "block"
    And I should see "To catch up, re-plan from today." in the "[data-region='studyplan-catchuptext']" "css_element"
    When I click on "Mark Notes 1 as done" "checkbox"
    And I click on "Mark Notes 2 as done" "checkbox"
    And I click on "Mark Notes 3 as done" "checkbox"
    Then I should see "1 task behind" in the "[data-region='studyplan-status']" "css_element"
    And I should see "To catch up, re-plan from today." in the "[data-region='studyplan-catchuptext']" "css_element"
    When I click on "Mark Notes 4 as done" "checkbox"
    Then I should see "All done" in the "[data-region='studyplan-status']" "css_element"
    And "[data-region='studyplan-catchup']" "css_element" should not be visible
    When I click on "Mark Notes 4 as done" "checkbox"
    Then I should see "To catch up, re-plan from today." in the "[data-region='studyplan-catchuptext']" "css_element"

  Scenario: A learner with a plan can print it, and sees no print button before making one
    Given I am on the "Course 1" course page logged in as student1
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    Then I should not see "Print my plan"
    When I set the following fields to these values:
      | I haven't booked my exam yet | 1 |
      | Hours per week               | 5 |
    And I press "Create my plan"
    Then "Print my plan" "button" should exist
    And I should see "Not booked"
    And I should see "Printed on"

  @javascript
  Scenario: The print button appears once the page's script has loaded
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    When I am on the "Course 1" course page logged in as student1
    And I click on "Open my full plan" "link" in the "My Study Plan" "block"
    Then "Print my plan" "button" should be visible
    And I should not see "Printed on"

  Scenario: A learner turns the weekly reminder on and off without re-planning
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I am on the "Course 1" course page logged in as student1
    When I click on "Open my full plan" "link" in the "My Study Plan" "block"
    Then I should see "Weekly reminder" in the "h2#studyplan-reminder-heading" "css_element"
    And the field "Send me a weekly reminder" matches value "0"
    When I set the field "Send me a weekly reminder" to "1"
    And I press "Save reminder"
    Then I should see "Your weekly reminder setting has been saved."
    And the field "Send me a weekly reminder" matches value "1"
    And I should see "4 tasks behind" in the "[data-region='studyplan-status']" "css_element"
    And I should not see "Your plan has been rebuilt from today."
    When I set the field "Send me a weekly reminder" to "0"
    And I press "Save reminder"
    Then the field "Send me a weekly reminder" matches value "0"
    And I should see "4 tasks behind" in the "[data-region='studyplan-status']" "css_element"

  Scenario: A learner can ask for the weekly reminder when making their plan
    Given I am on the "Course 1" course page logged in as student1
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    And I set the following fields to these values:
      | I haven't booked my exam yet | 1 |
      | Hours per week               | 5 |
      | Send me a weekly reminder    | 1 |
    And I press "Create my plan"
    Then the field "Send me a weekly reminder" matches value "1"

  @javascript @accessibility
  Scenario: The course page block and the plan setup form meet accessibility standards for a learner with no plan
    Given I am on the "Course 1" course page logged in as student1
    Then I should see "Know exactly what to study each week until your exam." in the "My Study Plan" "block"
    And the page should meet accessibility standards
    When I click on "Create my plan" "link" in the "My Study Plan" "block"
    Then I should see "Your plan settings" in the "h2" "css_element"
    And the page should meet accessibility standards

  @javascript @accessibility
  Scenario: The course page block and the plan page meet accessibility standards for a learner with a plan
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    And I am on the "Course 1" course page logged in as student1
    Then I should see "On track" in the "My Study Plan" "block"
    And the page should meet accessibility standards
    When I click on "Open my full plan" "link" in the "My Study Plan" "block"
    Then I should see "Week by week"
    And "Print my plan" "button" should be visible
    And I should see "Weekly reminder" in the "h2#studyplan-reminder-heading" "css_element"
    And the page should meet accessibility standards

  @javascript @accessibility
  Scenario: The course page block and the plan page meet accessibility standards for a learner who is behind
    Given the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    And I am on the "Course 1" course page logged in as student1
    Then I should see "To catch up, re-plan from today." in the "My Study Plan" "block"
    And "Re-plan from today" "button" should be visible
    And the page should meet accessibility standards
    When I click on "Open my full plan" "link" in the "My Study Plan" "block"
    Then I should see "To catch up, re-plan from today."
    And "Re-plan from today" "button" should be visible
    And the page should meet accessibility standards
