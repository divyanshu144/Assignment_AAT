# Study Plan block (`block_studyplan`)

![CI](https://github.com/divyanshu144/moodle-block_studyplan/actions/workflows/ci.yml/badge.svg)

A Moodle block that gives every learner a personal, week-by-week study plan for a course.

The learner enters their exam date (or "I haven't booked my exam yet") and how many hours a week they can study. The block then lays out the real activities in the course, in course order, week by week from today, and tracks the learner against that plan: on track, behind or ahead. Ticking an item is Moodle's own manual completion, so nothing is duplicated and nothing gets out of step with the course page. Tutors get a page to say how long each activity takes, a suggested number of hours per week, and a class overview showing who is behind or has not made a plan.

Written for the ALFEE bookkeeping courses (long, self-paced courses that end in an exam), but it works on any course that uses activity completion.

## Screenshots

| The block on the course page | The learner's full plan |
|---|---|
| ![The My Study Plan block: a 71% progress ring, "10 tasks ahead, nice work", exam in 11 weeks, and the next activities to do](docs/screenshots/block.png) | ![The full plan page: On track, 4% complete, projected finish date, exam date, time left this week, and this week's activities with tick boxes](docs/screenshots/plan-page.jpg) |
| **Tutor: class overview** | **Tutor: study times** |
| ![Class overview table with each learner's plan, exam date, status, progress, last completed date and a message link](docs/screenshots/class-overview.png) | ![Study times page: set minutes for every activity of one type, or per activity](docs/screenshots/study-times.jpg) |

## Install

Requires Moodle 4.5 or later. Developed and tested on Moodle 4.5 and 5.3.

1. Copy this folder to your Moodle site as `blocks/studyplan`. On Moodle 5.x the web root is `public/`, so the folder goes in `public/blocks/studyplan`.
2. Log in as an administrator and go to **Site administration → Notifications**, or run `php admin/cli/upgrade.php --non-interactive` from the Moodle folder.
3. Make sure **Enable completion tracking** is on for the course (**Course settings → Completion tracking**).

The block can only be added to course pages, and only once per course.

## Tutor guide

You do not need any technical skills to set this up. Each step takes a minute or two.

### 1. Add the block

1. Open your course and turn **Edit mode** on.
2. Click **Add a block** and choose **My Study Plan**.

Learners will now see the block on the course page. It sits in the right-hand block drawer, which Moodle closes by default for new users, so if you cannot see it, open the drawer with the button at the top right of the page. You will see a short summary (how many learners have a plan and how many are behind) and links to the class tools.

### 2. Suggest hours per week (optional)

1. In the block's menu, choose **Configure My Study Plan block**.
2. Type a number in **Suggested hours per week** (1 to 40, half hours are fine, for example `6.5`) and save.

This is only the starting number in the learner's setup form. They can change it, and it does not change plans learners have already made.

### 3. Set study times

1. In the block, click **Set study times**.
2. **Set by type** (top of the page): pick an activity type, for example "Page (14)", type the minutes and click **Apply to all**. This replaces any times already set for that type, and the page tells you so before you click.
3. **Set by activity** (below): every activity is listed under its section, with the default time shown in its label and faintly in the box.
   - Leave a box **blank** to use the default.
   - Type **0** to leave that activity out of learners' plans (handy for optional extras).
   - Click **Save changes**.

Changed times update learners' progress percentage straight away, and an activity set to 0 drops out of their plans at once. The week-by-week schedule itself only changes when a learner re-plans.

Default times, if you set nothing: SCORM package 45 minutes, quiz 20 (or the quiz's own time limit, if it has one), file 30, page 20, book 20, link 10, assignment 60, lesson 30, H5P 30, anything else 15. Labels are never included.

### 4. Make sure the right activities appear

Only activities with **completion tracking** switched on appear in a plan, and activities hidden from a learner stay out of that learner's plan. To include something like course notes (a page or a file), open its settings and under **Activity completion** choose **Students must manually mark the activity as done**. Learners then get a tick box for it.

Activities that complete automatically (for example a quiz marked "pass to complete") are listed too. They show "Completes automatically" instead of a tick box.

### 5. Check on the class

Click **Class overview** in the block. For each learner you can see whether they have a plan, their exam date, their status ("On track", "2 tasks behind", "1 task ahead"), how much they have done, when they last finished something, and a **Message** link.

Use the buttons at the top to show **All**, **Behind** or **No plan yet**. Learners who are furthest behind are listed first. If your course uses separate groups, you only see learners in your own groups, and a group picker appears at the top of the page.

The page is read-only: nothing is changed from here.

**Reusing a course:** when you reset a course, learners' study plans are cleared if the reset deletes completion data or unenrols users (the usual start-a-new-class reset); your study times are kept, and a reset that only moves dates leaves plans as they are.

### 6. Change the wording

All the words learners see are stored in language strings. To change them without any code, go to **Site administration → Language → Language customisation**, choose the language, open the `block_studyplan` component, find the text and change it.

## Learner guide

1. On the course page, find **My Study Plan** and click **Create my plan**. The block is in the right-hand block drawer, which Moodle closes by default for new users: open it with the drawer button at the top right of the page.
2. Choose your exam date, or tick **I haven't booked my exam yet**, then say how many hours you can study each week and click **Create my plan**. You can change these at any time.
3. The block now shows a progress ring, whether you are on track, and **Up next**: your next three things to do. Tick an item when you finish it. The page tells you ("Marked Notes 1 as done.") and your course page shows it as done too.
4. Click **Open my full plan** to see every week. Earlier weeks fold away into a one-line summary (for example "2 of 2 done"), this week and the weeks ahead are open, and anything you have not finished from earlier weeks is listed again under **Catch up**.
5. If you fall behind, or your exam date or hours change, click **Re-plan from today**. Anything you have already done stays done.

If your tutor adds new activities after you made your plan, they appear under **New in this course since your plan was made** and join your plan the next time you re-plan.

Your tutor can see your exam date and whether you are on track, so they can offer help. The setup form says so.

## Privacy

What the block stores:

- **Your plan** (one per learner per course): exam date, hours per week, the start of your plan, and when it was created and changed.
- **Your plan's items**: which activity is scheduled in which week, and the minutes allowed for it.
- **Tutor study times** (one per activity): the minutes a tutor set, plus the tutor who set them and when.

Progress is not stored. It is worked out each time from Moodle's normal completion records.

What tutors see: learners' exam date, status, percentage done, and the date they last completed something, only for courses where the tutor has permission to view the class overview (`block/studyplan:viewreports`) and, in separate-groups courses, only for their groups. Learners can only ever read and change their own plan.

The block implements Moodle's Privacy API: it declares all three tables, exports a learner's plan data, deletes it for one user, for many users or for a whole course, and supports the user list for a course. Study times set by a tutor are exported for that tutor. If a tutor's account is deleted, the minutes are kept as course content without their name.

## Demo course

To try the block quickly there is a command-line script that builds a demo course shaped like the live ITBK course, with two demo learners and a demo tutor:

```
php blocks/studyplan/cli/create_demo_course.php --password='choose-a-demo-password'
```

On Moodle 5.x use `php public/blocks/studyplan/cli/create_demo_course.php ...`. Run it from the Moodle folder. Options: `--shortname=` (default `ITBKDEMO`) and `--help`. It creates the accounts `learner1`, `learner2` (students) and `tutor1` (teacher), enrols them, turns on completion tracking and adds the block.

Limits to know about:

- The password is given on the command line, so it can show in your shell history and in the process list. Use a throwaway password that you do not use anywhere else.
- Running the script again repairs missing users, enrolments and the block. It cannot repair a run that was interrupted halfway through creating activities. If that happens, delete the course and run the script again.

## Running the tests

Development uses [moodle-docker](https://github.com/moodlehq/moodle-docker). These commands run from the Moodle folder (use `MDC` as shorthand for running a command in the web server container).

| What | Command |
|---|---|
| PHPUnit | `vendor/bin/phpunit --testsuite block_studyplan_testsuite` |
| Coding style (PHP) | `.devtools/vendor/bin/phpcs --standard=moodle public/blocks/studyplan` |
| Fix coding style | `.devtools/vendor/bin/phpcbf --standard=moodle public/blocks/studyplan` |
| JavaScript and CSS | `npx grunt amd eslint stylelint --root=public/blocks/studyplan` |
| Behat set-up (once) | `php public/admin/tool/behat/cli/init.php` |
| Behat | `vendor/bin/behat --config /var/www/behatdata/behatrun/behat/behat.yml --tags=@block_studyplan` |

Notes:

- PHPUnit, phpcs and Behat run inside the web server container (`moodle-docker-compose exec webserver ...`). The PHPUnit tests need `php public/admin/tool/phpunit/cli/init.php` once, and again after each version bump.
- phpcs is installed outside Moodle's own composer file, in `.devtools`. Moodle's coding standard is `moodle` (from `moodlehq/moodle-cs`).
- The Grunt command runs on the host, with Node 22 (the version in Moodle's `.nvmrc`). If you change `amd/src/tick.js`, it rebuilds `amd/build/`, and the rebuilt files must be committed.
- The Behat scenario that ticks an item is tagged `@javascript` and needs the Selenium container from moodle-docker.
- The Behat features create learners with plans through a small data generator (`tests/generator/`), for example `the following "block_studyplan > plans" exist:`. It can also give a plan a start date some weeks ago, so a learner can be behind without changing the clock.

## Code layout

```
block_studyplan.php        the block (course page only, one per course; learner view or teacher view)
plan.php                   learner's full plan, settings form, Re-plan
times.php                  tutor's study times (by type and by activity)
overview.php               tutor's class overview
classes/local/planner.php  pure scheduling and tracking maths: no database, no globals
classes/local/             activity_source, plan_repository, times_repository, plan_service, summary, overview
classes/form/              settings_form, type_form, times_form
classes/output/            renderables and the renderer
classes/privacy/           Privacy API provider
templates/                 Mustache templates
amd/src/tick.js            tick box -> Moodle's own completion web service -> updates the page
cli/create_demo_course.php demo course script
db/                        tables (install.xml) and capabilities (access.php)
```

Permissions: `block/studyplan:plan` (students), `block/studyplan:managetimes` (editing teachers, managers), `block/studyplan:viewreports` (teachers, editing teachers, managers) and `block/studyplan:addinstance` (editing teachers, managers).

## Known limitations

- **Class size.** The class overview and the teacher's block each work out one summary per learner on every page view. Completion for the whole class is read in one query, but each learner still costs a few more (their plan and Moodle's own access checks). That is fine for ordinary class sizes. For very large courses, stored results would be better.
- **Hidden activities** are not listed on the study times page, so a tutor cannot set a time for an activity until it is visible. Hidden activities are also kept out of every learner's plan.
- **Locked activities.** Only activities the learner can currently open are included. Courses that unlock chapters in sequence will see activities join the plan (under "New in this course") once they unlock.
- **Study times and plans.** A tutor's change to study times updates a learner's progress straight away, but moves activities between weeks only when that learner re-plans.
- **Demo script.** See the limits in the Demo course section above.
- **Moodle version.** Developed and tested on Moodle 4.5 and 5.3 (PHPUnit and Behat on both). On 4.5 the plugin folder is `blocks/studyplan`; on 5.x it is `public/blocks/studyplan`.

## Future improvements

1. **Study times on the course page:** show "about 45 min" next to each activity and fill the empty "Expected study time" labels from the tutor's times.
2. **Confidence ratings:** use ALFEE's confidence tracker to schedule extra revision time for chapters marked "Needs review" and suggest the walkthrough videos.
3. **Revision buffer:** reserve the last one or two weeks before the exam for practice assessments automatically.
4. **Smarter time estimates:** learn real durations from activity logs and SCORM session times, and suggest better defaults to tutors.
5. **Reminders:** an optional weekly "your week ahead" message and a calendar (iCal) export.
6. **Tutor alerts:** an optional notification when a learner falls a set number of tasks behind (today the overview is something tutors check themselves).
7. **Sequentially locked courses:** include visible-but-locked activities in the plan, not just unlocked ones.
8. **Dashboard summary** across all of a learner's courses.
9. **Moodle mobile app** support.
10. **Continuous integration:** GitHub Actions with `moodle-plugin-ci` across Moodle 4.5 to 5.3.

## Licence

GNU GPL v3 or later, the same as Moodle. Copyright 2026 Divyanshu Charak.
