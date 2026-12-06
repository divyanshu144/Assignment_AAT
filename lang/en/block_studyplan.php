<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Strings for the Study Plan block.
 *
 * @package    block_studyplan
 * @copyright  2026 Divyanshu Charak
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitytype'] = 'Activity type';
$string['allcomplete'] = 'You have completed every activity in your plan.';
$string['applytoall'] = 'Apply to all';
$string['applytoallwarning'] = 'This replaces any study times already set for activities of this type.';
$string['autocomplete_hint'] = 'Completes automatically';
$string['blockfinish'] = 'At this pace you\'ll finish around {$a}';
$string['blockinvite'] = 'Know exactly what to study each week until your exam.';
$string['blocktitle'] = 'My Study Plan';
$string['blocktitle_tutor'] = 'Class Study Plans';
$string['catchup'] = 'Catch up';
$string['catchup_hours'] = 'To catch up, re-plan from today, or study about {$a} a week until your exam.';
$string['catchup_replan'] = 'To catch up, re-plan from today.';
$string['classoverview'] = 'Class overview';
$string['createplan'] = 'Create my plan';
$string['dashboard_next'] = 'Next: {$a}';
$string['dashboard_none'] = 'This shows your study plans for courses you\'re studying.';
$string['dashboard_teaching'] = 'Courses you teach';
$string['done'] = 'Done';
$string['downloadoverview'] = 'Download the class overview as';
$string['duration_h'] = '{$a}h';
$string['duration_hm'] = '{$a->hours}h {$a->minutes}m';
$string['duration_m'] = '{$a}m';
$string['examdate'] = 'Exam date';
$string['examnotbooked'] = 'Not booked';
$string['examon'] = 'Your exam is on {$a}';
$string['exampassed'] = 'Your exam date has passed.';
$string['examweeks'] = 'Exam in {$a} weeks';
$string['examweeks_one'] = 'Exam in 1 week';
$string['examweeks_this'] = 'Exam this week';
$string['hoursperweek'] = 'Hours per week';
$string['invalidexamdate'] = 'Choose an exam date after today.';
$string['invalidhours'] = 'Enter a number of hours from 1 to 40, in steps of half an hour (for example 5 or 6.5).';
$string['invalidminutes'] = 'Enter a whole number of minutes from 0 to {$a}, or leave it blank to use the default.';
$string['invalidsuggestedhours'] = 'Enter a number of hours from 1 to 40, in steps of half an hour, or leave this blank.';
$string['invalidtype'] = 'Choose an activity type from the list.';
$string['invalidtypeminutes'] = 'Enter a whole number of minutes from 0 to {$a}.';
$string['markasdone'] = 'Mark {$a} as done';
$string['messagebehind'] = 'Message learners who are behind ({$a})';
$string['messagenobody'] = 'Nobody is behind on their plan at the moment, so there is nobody to message.';
$string['messagenotsent'] = '{$a} learners could not be messaged. They may not be able to receive messages from you.';
$string['messagenotsent_one'] = '1 learner could not be messaged. They may not be able to receive messages from you.';
$string['messagepagetitle'] = 'Message learners who are behind';
$string['messageprovider:weeklyreminder'] = 'Weekly study reminder';
$string['messagerecipients'] = 'This message will be sent to {$a} learners.';
$string['messagerecipients_one'] = 'This message will be sent to 1 learner.';
$string['messagerequired'] = 'Write a message to send.';
$string['messagesent'] = 'Message sent to {$a} learners.';
$string['messagesent_one'] = 'Message sent to 1 learner.';
$string['messagetext'] = 'Your message';
$string['messagetoolong'] = 'Keep the message to {$a} characters or fewer.';
$string['messagingoff'] = 'Messaging is turned off on this site, so learners cannot be messaged from here.';
$string['newincourse'] = 'New in this course since your plan was made';
$string['noactivities'] = 'There is nothing to plan yet. Your plan will include activities that have completion tracking turned on.';
$string['noexambooked'] = 'I haven\'t booked my exam yet';
$string['noplanyet'] = 'You do not have a study plan yet. Tell us when your exam is and how much time you have each week, and we will plan every week for you.';
$string['notenrolledlearner'] = 'Study plans are for learners enrolled in this course.';
$string['nothingtoplan'] = 'There is nothing to plan yet.';
$string['notrackableactivities'] = 'None of the activities in this course has completion tracking turned on yet, so there is nothing to set times for.';
$string['openplan'] = 'Open my full plan';
$string['overdue'] = 'Overdue';
$string['overview_caption'] = 'Study plan progress for each learner';
$string['overview_col_lastcompleted'] = 'Last completed';
$string['overview_col_learner'] = 'Learner';
$string['overview_col_message'] = 'Message';
$string['overview_col_plan'] = 'Plan';
$string['overview_col_progress'] = 'Progress';
$string['overview_col_status'] = 'Status';
$string['overview_empty'] = 'No learners match this view.';
$string['overview_filter_all'] = 'All';
$string['overview_filter_behind'] = 'Behind';
$string['overview_filter_noplan'] = 'No plan yet';
$string['overview_filters'] = 'Show learners';
$string['overview_message'] = 'Message';
$string['overview_nocompleted'] = 'No activity completed yet';
$string['overview_nostatus'] = 'No status until a plan is made';
$string['overview_percent'] = '{$a}%';
$string['peractivityheading'] = 'Set by activity';
$string['peractivityhelp'] = 'Leave a box blank to use the default time shown in it. Enter 0 to leave an activity out of learners\' plans, for example an optional extra.';
$string['percentcomplete'] = '{$a}% of your study time done';
$string['planheading'] = 'Your study plan';
$string['planrebuilt'] = 'Your plan has been rebuilt from today.';
$string['pluginname'] = 'Study Plan';
$string['printedon'] = 'Printed on {$a}';
$string['printplan'] = 'Print my plan';
$string['privacy:metadata:block_studyplan_item'] = 'The activities scheduled in a learner\'s study plan.';
$string['privacy:metadata:block_studyplan_item:cmid'] = 'The activity that was scheduled.';
$string['privacy:metadata:block_studyplan_item:minutes'] = 'The estimated study minutes for the activity.';
$string['privacy:metadata:block_studyplan_item:planid'] = 'The study plan the activity belongs to.';
$string['privacy:metadata:block_studyplan_item:week'] = 'The week of the plan the activity was scheduled in.';
$string['privacy:metadata:block_studyplan_plan'] = 'A learner\'s personal study plan for a course.';
$string['privacy:metadata:block_studyplan_plan:courseid'] = 'The course the study plan is for.';
$string['privacy:metadata:block_studyplan_plan:examdate'] = 'The exam date the learner entered.';
$string['privacy:metadata:block_studyplan_plan:lastreminded'] = 'The time the last weekly reminder was sent to the learner.';
$string['privacy:metadata:block_studyplan_plan:minutesperweek'] = 'The study time per week the learner chose, in minutes.';
$string['privacy:metadata:block_studyplan_plan:remindweekly'] = 'Whether the learner asked for a weekly study reminder.';
$string['privacy:metadata:block_studyplan_plan:startdate'] = 'The start of week 1 of the study plan.';
$string['privacy:metadata:block_studyplan_plan:timecreated'] = 'The time the study plan was created.';
$string['privacy:metadata:block_studyplan_plan:timemodified'] = 'The time the study plan was last changed.';
$string['privacy:metadata:block_studyplan_plan:userid'] = 'The learner the study plan belongs to.';
$string['privacy:metadata:block_studyplan_times'] = 'The study times that tutors set for activities in a course.';
$string['privacy:metadata:block_studyplan_times:cmid'] = 'The activity the study time was set for.';
$string['privacy:metadata:block_studyplan_times:courseid'] = 'The course the activity is in.';
$string['privacy:metadata:block_studyplan_times:minutes'] = 'The study minutes the tutor set for the activity.';
$string['privacy:metadata:block_studyplan_times:timemodified'] = 'The time the study time was last set.';
$string['privacy:metadata:block_studyplan_times:usermodified'] = 'The tutor who last set the study time.';
$string['privacy:studytimes'] = 'Study times you set';
$string['privacy:unknownactivity'] = 'Activity {$a}';
$string['readiness_none'] = 'At {$a->hours} a week you\'ll finish around {$a->finish}.';
$string['readiness_oncourse'] = 'You\'re on course to finish by {$a->finish}, {$a->weeks} weeks before your exam.';
$string['readiness_oncourse_one'] = 'You\'re on course to finish by {$a->finish}, a week before your exam.';
$string['readiness_oncourse_same'] = 'You\'re on course to finish by {$a->finish}, in the week of your exam.';
$string['readiness_passed'] = 'Your exam date has passed. Update it below to get a fresh plan.';
$string['readiness_short'] = 'At {$a->hours} a week you\'d finish after your exam. About {$a->required} a week would get you there.';
$string['reminder_catchup'] = 'To catch up';
$string['reminder_footer'] = 'You asked for this reminder. You can turn it off on your plan page, or in your notification preferences.';
$string['reminder_nothingthisweek'] = 'Nothing is left to do this week.';
$string['reminder_planned'] = 'Planned this week: {$a}';
$string['reminderchoice'] = 'Send me a weekly reminder';
$string['reminderheading'] = 'Weekly reminder';
$string['reminderhelp'] = 'Early on Monday morning we\'ll send you a message with what to study that week. You can turn it off here at any time.';
$string['reminderitem'] = '{$a->name} ({$a->time})';
$string['remindersave'] = 'Save reminder';
$string['remindersaved'] = 'Your weekly reminder setting has been saved.';
$string['remindersubject'] = 'Your study week ahead: {$a}';
$string['replan'] = 'Re-plan from today';
$string['saveplan'] = 'Save and re-plan from today';
$string['sendmessage'] = 'Send message';
$string['settimes'] = 'Set study times';
$string['settingsheading'] = 'Your plan settings';
$string['settingshelp'] = 'You can change these at any time.';
$string['settypeheading'] = 'Set by type';
$string['status_ahead'] = '{$a->count} tasks ahead, nice work';
$string['status_ahead_one'] = '1 task ahead, nice work';
$string['status_behind'] = '{$a->count} tasks behind ({$a->time})';
$string['status_behind_one'] = '1 task behind ({$a->time})';
$string['status_complete'] = 'All done. Brilliant work!';
$string['status_noplan'] = 'No plan yet';
$string['status_ontrack'] = 'On track';
$string['studyplan:addinstance'] = 'Add a new Study Plan block';
$string['studyplan:managetimes'] = 'Manage study times for activities';
$string['studyplan:myaddinstance'] = 'Add a Study Plan block to the Dashboard';
$string['studyplan:plan'] = 'Have and see a personal study plan';
$string['studyplan:viewreports'] = 'View the class study plan overview';
$string['suggestedhours'] = 'Suggested hours per week';
$string['suggestedhours_help'] = 'Optional. When learners first make their plan, the hours per week box starts with this number, from 1 to 40 (half hours are fine). It does not change plans learners have already made.';
$string['taskweeklyreminders'] = 'Send weekly study reminders';
$string['teacher_behind'] = '{$a} are behind';
$string['teacher_behind_one'] = '1 is behind';
$string['teacher_nolearners'] = 'No learners yet';
$string['teacher_plansof'] = '{$a->plans} of {$a->learners} learners have a plan';
$string['teacher_plansof_one'] = '{$a->plans} of 1 learner has a plan';
$string['thisweek'] = 'This week';
$string['thisweekload'] = 'About {$a} still to do this week';
$string['tickdone'] = 'Marked {$a} as done.';
$string['tickdone_left'] = 'Marked {$a->name} as done. {$a->left} tasks left.';
$string['tickdone_left_none'] = 'Marked {$a->name} as done. No tasks left.';
$string['tickdone_left_one'] = 'Marked {$a->name} as done. 1 task left.';
$string['tickfailed'] = 'That didn\'t save. Please try again.';
$string['tickundone'] = 'Marked {$a} as not done.';
$string['tickundone_left'] = 'Marked {$a->name} as not done. {$a->left} tasks left.';
$string['tickundone_left_none'] = 'Marked {$a->name} as not done. No tasks left.';
$string['tickundone_left_one'] = 'Marked {$a->name} as not done. 1 task left.';
$string['timesinfo'] = 'Only activities with completion tracking appear in learners\' plans. To include something like course notes, turn on \'Students must manually mark the activity as done\' in its settings.';
$string['timeslabel'] = '{$a->name} ({$a->type}, default {$a->minutes} min)';
$string['timespagetitle'] = 'Study times';
$string['timesreplannote'] = 'Changed times update learners\' progress straight away, and an activity set to 0 drops out of their plans. The week-by-week schedule only changes when a learner re-plans.';
$string['timessaved'] = 'Study times saved.';
$string['transparency'] = 'Your tutor can see your exam date and whether you\'re on track, so they can offer help.';
$string['tutor_status_ahead'] = '{$a->count} tasks ahead';
$string['tutor_status_ahead_one'] = '1 task ahead';
$string['tutor_status_complete'] = 'All done';
$string['typeapplied'] = 'Set {$a->minutes} minutes for {$a->count} activities.';
$string['typeapplied_one'] = 'Set {$a->minutes} minutes for 1 activity.';
$string['typeminutes'] = 'Minutes for each activity';
$string['typeoption'] = '{$a->type} ({$a->count})';
$string['upnext'] = 'Up next';
$string['weekdone'] = '{$a->done} of {$a->total} done';
$string['weekn'] = 'Week {$a}';
$string['weekplanned'] = '{$a} planned';
$string['weekrange'] = '{$a->start} to {$a->end}';
$string['weeksheading'] = 'Week by week';
