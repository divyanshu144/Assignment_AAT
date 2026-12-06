@block @block_studyplan
Feature: A tutor sets study times and sees how the class is doing
  In order to give learners realistic plans and spot who needs help
  As a tutor
  I need to set study times and see each learner's progress

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tessa     | Tutor    | teacher1@example.com |
      | student1 | Alice     | Learner  | student1@example.com |
      | student2 | Ben       | Learner  | student2@example.com |
      | student3 | Cara      | Learner  | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name    | idnumber | completion |
      | page     | C1     | Notes 1 | page1    | 1          |
      | page     | C1     | Notes 2 | page2    | 1          |
      | page     | C1     | Notes 3 | page3    | 1          |
      | url      | C1     | Link 1  | url1     | 1          |

  Scenario: A tutor adds the block and sees the class tools
    Given I am on the "Course 1" course page logged in as teacher1
    And I turn editing mode on
    When I add the "My Study Plan" block
    Then I should see "Class overview" in the "Class Study Plans" "block"
    And I should see "Set study times" in the "Class Study Plans" "block"
    And I should see "0 of 3 learners have a plan" in the "Class Study Plans" "block"

  Scenario: A tutor sets every page to 25 minutes with Apply to all
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Set study times" "link" in the "Class Study Plans" "block"
    Then the page title should contain "Study times: Course 1"
    And I should see "Course 1" in the "h1" "css_element"
    And I should see "Study times" in the "h2" "css_element"
    And I should see "This replaces any study times already set for activities of this type."
    And the "placeholder" attribute of "Notes 1 (Page, default 20 min)" "field" should contain "20"
    When I set the following fields to these values:
      | Activity type            | Page (3) |
      | Minutes for each activity | 25       |
    And I press "Apply to all"
    Then I should see "Set 25 minutes for 3 activities."
    And the field "Notes 1 (Page, default 20 min)" matches value "25"
    And the field "Notes 2 (Page, default 20 min)" matches value "25"
    And the field "Notes 3 (Page, default 20 min)" matches value "25"
    And the field "Link 1 (URL, default 10 min)" matches value ""

  Scenario: A tutor sets one activity, clears another and leaves a third out
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And I am on the "Course 1" course page logged in as teacher1
    And I click on "Set study times" "link" in the "Class Study Plans" "block"
    And I set the following fields to these values:
      | Activity type            | Page (3) |
      | Minutes for each activity | 25       |
    And I press "Apply to all"
    When I set the following fields to these values:
      | Notes 1 (Page, default 20 min) | 40 |
      | Notes 2 (Page, default 20 min) |    |
      | Notes 3 (Page, default 20 min) | 0  |
      | Link 1 (URL, default 10 min)   | 5  |
    And I press "Save changes"
    Then I should see "Study times saved."
    And the field "Notes 1 (Page, default 20 min)" matches value "40"
    And the field "Notes 2 (Page, default 20 min)" matches value ""
    And the field "Notes 3 (Page, default 20 min)" matches value "0"
    And the field "Link 1 (URL, default 10 min)" matches value "5"

  Scenario: A tutor cannot save a study time that is not a whole number of minutes
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And I am on the "Course 1" course page logged in as teacher1
    And I click on "Set study times" "link" in the "Class Study Plans" "block"
    When I set the field "Notes 1 (Page, default 20 min)" to "abc"
    And I press "Save changes"
    Then I should see "Enter a whole number of minutes from 0 to"
    And I should not see "Study times saved."

  Scenario: A tutor filters the class overview to learners with no plan
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours |
      | C1     | student1 | 5     |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    Then the page title should contain "Class overview: Course 1"
    And I should see "Course 1" in the "h1" "css_element"
    And I should see "Class overview" in the "h2" "css_element"
    And I should see "Yes" in the "Alice Learner" "table_row"
    And I should see "On track" in the "Alice Learner" "table_row"
    And I should see "No plan yet" in the "Ben Learner" "table_row"
    When I follow "No plan yet"
    Then I should see "Ben Learner"
    And I should see "Cara Learner"
    And I should not see "Alice Learner"

  Scenario: A tutor sees a learner who is behind in the overview
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
      | C1     | student2 | 5     | 2        |
    And I am on the "Course 1" course page logged in as teacher1
    Then I should see "2 of 3 learners have a plan" in the "Class Study Plans" "block"
    And I should see "1 is behind" in the "Class Study Plans" "block"
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    And I follow "Behind"
    Then I should see "Ben Learner"
    And I should see "behind" in the "Ben Learner" "table_row"
    And I should not see "Alice Learner"

  Scenario: A tutor can download the class overview
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    Then I should see "Download the class overview as"
    And "Download the class overview as" "select" should exist
    And "Download" "button" should exist
    When I follow "No plan yet"
    Then I should see "Download the class overview as"

  Scenario: A tutor messages the learners who are behind
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
      | C1     | student2 | 5     | 2        |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    And I follow "Message learners who are behind (1)"
    Then I should see "Message learners who are behind" in the "h2" "css_element"
    And I should see "This message will be sent to 1 learner."
    And I should see "Ben Learner" in the "#fitem_id_recipients" "css_element"
    And I should not see "Alice Learner"
    When I press "Send message"
    Then I should see "Write a message to send."
    When I set the field "Your message" to "Please try to catch up on the notes this week."
    And I press "Send message"
    Then I should see "Message sent to 1 learner."
    And I should see "Class overview" in the "h2" "css_element"

  Scenario: A tutor is not offered a message when nobody is behind
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    Then I should see "Alice Learner"
    And I should not see "Message learners who are behind"

  Scenario: A tutor cannot send a message when messaging is turned off
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student2 | 5     | 2        |
    And I am on the "Course 1" course page logged in as teacher1
    And I click on "Class overview" "link" in the "Class Study Plans" "block"
    And I follow "Message learners who are behind (1)"
    And the following config values are set as admin:
      | messaging | 0 |
    When I set the field "Your message" to "Please try to catch up."
    And I press "Send message"
    Then I should see "Messaging is turned off on this site"
    And I should not see "Message sent to"
    And "Send message" "button" should not exist

  @javascript
  Scenario: Resetting a course with completion data deleted clears study plans but keeps study times
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    # Moodle's course reset needs a graded activity to work on; it is not in the plan (no completion).
    And the following "activity" exists:
      | activity | assign           |
      | course   | C1               |
      | name     | Reset assignment |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
    And I am on the "Course 1" course page logged in as teacher1
    And I click on "Set study times" "link" in the "Class Study Plans" "block"
    And I set the field "Notes 1 (Page, default 20 min)" to "33"
    And I press "Save changes"
    When I am on the "Course 1" "reset" page
    And I expand all fieldsets
    And I set the field "Completion data" to "1"
    And I set the field "Unenrol users" to ""
    And I click on "Reset course" "button"
    And I click on "Reset course" "button" in the "Reset course?" "dialogue"
    And I click on "Continue" "button"
    And I log out
    And I am on the "Course 1" course page logged in as student1
    Then I should see "Know exactly what to study each week until your exam." in the "My Study Plan" "block"
    And I should not see "On track" in the "My Study Plan" "block"
    When I log out
    And I am on the "Course 1" course page logged in as teacher1
    And I click on "Set study times" "link" in the "Class Study Plans" "block"
    Then the field "Notes 1 (Page, default 20 min)" matches value "33"

  @javascript
  Scenario: Resetting only dates and notes keeps study plans
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
    # Moodle's course reset needs a graded activity to work on; it is not in the plan (no completion).
    And the following "activity" exists:
      | activity | assign           |
      | course   | C1               |
      | name     | Reset assignment |
    And I am on the "Course 1" "reset" page logged in as teacher1
    And I expand all fieldsets
    And I set the field "Unenrol users" to ""
    And I click on "Reset course" "button"
    And I click on "Reset course" "button" in the "Reset course?" "dialogue"
    And I click on "Continue" "button"
    When I log out
    And I am on the "Course 1" course page logged in as student1
    Then I should see "On track" in the "My Study Plan" "block"

  @javascript @accessibility
  Scenario: The course page block meets accessibility standards for a tutor
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 2        |
    When I am on the "Course 1" course page logged in as teacher1
    Then I should see "1 is behind" in the "Class Study Plans" "block"
    And the page should meet accessibility standards

  @javascript @accessibility
  Scenario: The study times page meets accessibility standards
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Set study times" "link" in the "Class Study Plans" "block"
    Then I should see "Study times" in the "h2" "css_element"
    And the page should meet accessibility standards

  @javascript @accessibility
  Scenario: The class overview and message pages meet accessibility standards
    Given the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | studyplan | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_studyplan > plans" exist:
      | course | user     | hours | weeksago |
      | C1     | student1 | 5     | 0        |
      | C1     | student2 | 5     | 2        |
    And I am on the "Course 1" course page logged in as teacher1
    When I click on "Class overview" "link" in the "Class Study Plans" "block"
    Then I should see "Message learners who are behind (1)"
    And I should see "Ben Learner" in the "Ben Learner" "table_row"
    And the page should meet accessibility standards
    When I follow "Message learners who are behind (1)"
    Then I should see "This message will be sent to 1 learner."
    And the page should meet accessibility standards
