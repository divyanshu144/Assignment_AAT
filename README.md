# Study Plan block (`block_studyplan`)

![CI](https://github.com/divyanshu144/Assignment_AAT/actions/workflows/ci.yml/badge.svg)

A Moodle block that gives every learner a personal, week-by-week study plan for a course.

## The problem

The ALFEE bookkeeping courses are long and self-paced, and they end in an exam. Introduction to Bookkeeping alone has about 70 activities across 13 chapters on one long page. An adult learner studying alone can't easily see what to do next, how much is left, or whether they'll be ready by their exam date. The site's existing "Study Planner" is a generic, undated PDF that isn't linked to the course content or the learner's exam.

## What it does

**The core: a plan and progress, for learners and tutors**

- The learner enters their exam date (or "I haven't booked my exam yet") and how many hours a week they can study.
- The block lays out the course's real activities, in course order, week by week from today, and tracks the learner against that plan: on track, behind or ahead.
- Ticking an item is Moodle's own manual completion, so nothing is duplicated and nothing gets out of step with the course page.
- Tutors say how long each activity takes, suggest hours per week, and see a class overview of who is behind or hasn't made a plan yet.

**Small extras, built on Moodle's own features**

- Print my plan.
- Catch-up help for learners who fall behind.
- A Dashboard view across courses.
- An opt-in weekly reminder.
- Tutors can message the learners who are behind and download the class overview.

**What a Moodle plugin is expected to support**

- Privacy API.
- Backup, copy and restore of study times.
- Course reset.
- Separate groups.
- Accessibility (WCAG 2.1 AA).
- Moodle 4.5 and later.

Written for the ALFEE courses, but it works on any course that uses activity completion.

## Screenshots

| The block on the course page | The learner's full plan |
|---|---|
| ![The My Study Plan block: a 71% progress ring, "10 tasks ahead, nice work", exam in 11 weeks, and the next activities to do](docs/screenshots/block.png) | ![The full plan page: On track, 4% complete, projected finish date, exam date, time left this week, and this week's activities with tick boxes and a Print my plan button](docs/screenshots/plan-page.jpg) |
| **Tutor: class overview** | **Tutor: study times** |
| ![Class overview table with each learner's plan, exam date, status, progress, last completed date, a message link, and a download option for CSV or Excel](docs/screenshots/class-overview.jpg) | ![Study times page: set minutes for every activity of one type, or per activity](docs/screenshots/study-times.jpg) |
| **Learner: Dashboard** | |
| ![The My Study Plan block on the learner's Dashboard: one row per course with status, percent complete and the next thing to do](docs/screenshots/dashboard.png) | |

## Install

Requires Moodle 4.5 or later. Developed and tested on Moodle 4.5 and 5.3.

1. Copy this folder to your Moodle site as `blocks/studyplan`. On Moodle 5.x the web root is `public/`, so the folder goes in `public/blocks/studyplan`.
2. Log in as an administrator and go to **Site administration → Notifications**, or run `php admin/cli/upgrade.php --non-interactive` from the Moodle folder.
3. Make sure **Enable completion tracking** is on for the course (**Course settings → Completion tracking**).

On a course it can be added once. Learners can also add it to their own Dashboard (see the learner guide below). To give every user the block on their Dashboard, an administrator can add it under **Site administration → Appearance → Default Dashboard page** and click **Reset Dashboard for all users**. The reset also removes any changes users have made to their own Dashboard.

## Tutor guide

You do not need any technical skills to set this up. Each step takes a minute or two.

### 1. Add the block

1. Open your course and turn **Edit mode** on.
2. Click **Add a block** and choose **Study Plan**.

Learners will now see the block, titled **My Study Plan**, on the course page. It sits in the right-hand block drawer, which Moodle closes by default for new users, so if you cannot see it, open the drawer with the button at the top right of the page. You see the same block titled **Class Study Plans**, with a short summary (for example "2 of 3 learners have a plan · 1 is behind", so you can see at a glance if someone has not started) and links to the class tools.

### 2. Suggest hours per week (optional)

1. In the block's menu, choose **Configure Class Study Plans block**.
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

Click **Class overview** in the block. For each learner you can see whether they have a plan, their exam date, their status ("On track", "2 tasks behind", "1 task ahead"), how much of their study time they have done (weighted by your study times, so it can differ from Moodle's own activity count), when they last finished something, and a **Message** link.

Use the buttons at the top to show **All**, **Behind** or **No plan yet**. Learners who are furthest behind are listed first. If your course uses separate groups, you only see learners in your own groups, and a group picker appears at the top of the page.

Nothing about a learner's plan can be changed from this page.

**On your Dashboard.** If you add the Study Plan block to your Dashboard (or your site shows it there), it is titled **Class Study Plans** and lists each course you teach that has the block, with how many of its learners have a plan and how many are behind. Courses with the most learners behind come first, and each course name opens its class overview.

**Download the class overview.** Under the table, pick a format (CSV, Excel and so on) and click **Download**. The file has the same learners as the table: it follows the button you have chosen (All, Behind or No plan yet) and your groups. The columns are learner, plan, exam date, status, progress and last completed.

### 6. Message learners who are behind

When someone is behind, a **Message learners who are behind** button appears on the class overview, with the number in brackets.

1. Click it. The next page lists who will get the message.
2. Write your message (up to 2000 characters) and click **Send message**.
3. You are taken back to the overview and told how many learners were messaged, and how many could not be (for example because they have blocked messages from you).

The message is sent as your own private message, not from the system, so a learner's reply comes straight to you in Moodle's messages. The list of recipients is worked out again when you click Send, so it is always up to date, and in a course with separate groups it only includes learners in your groups. If you cannot see the button, ask your Moodle administrator for permission to send messages. The button is also hidden when messaging is switched off for the whole site; if you open the message page directly, it says so.

### 7. Reusing a course

Teachers often reset or copy a course for each new class. Here is what happens to study plans:

- **Reset:** learners' study plans are cleared only when the reset deletes completion data or unenrols users. Moodle's reset page unenrols students by default, so an ordinary "new class" reset clears every plan, and that is intended: the old class's plans make no sense for new learners. A reset that only moves dates, or clears groups or roles, leaves plans alone. Your study times and the block's settings (such as suggested hours) are always kept.
- **Backup, copy and restore:** your study times and suggested hours travel with the course. Learners' plans never do, because they are personal. If you import activities into a course that already has the block, the imported activities bring their study times with them, and the study times already in that course are kept.

### 8. Change the wording

All the words learners see are stored in language strings. To change them without any code, go to **Site administration → Language → Language customisation**, choose the language, open the `block_studyplan` component, find the text and change it.

## Learner guide

1. On the course page, find **My Study Plan** and click **Create my plan**. The block is in the right-hand block drawer, which Moodle closes by default for new users: open it with the drawer button at the top right of the page.
2. Choose your exam date, or tick **I haven't booked my exam yet**, then say how many hours you can study each week and click **Create my plan**. You can change these at any time.
3. The block now shows a progress ring, whether you are on track, and **Up next**: your next three things to do. The ring shows how much of your study time is done, so a two-hour mock exam counts for more than a ten-minute link. That is why it can differ from the percentage Moodle shows on its course list, which counts activities. Tick an item when you finish it. The page tells you ("Marked Notes 1 as done.") and your course page shows it as done too.
4. Click **Open my full plan** to see every week. Earlier weeks fold away into a one-line summary (for example "2 of 2 done"), this week and the weeks ahead are open, and anything you have not finished from earlier weeks is listed again under **Catch up**.
5. If you fall behind, the block and your plan page show a short, encouraging line, for example "To catch up, re-plan from today, or study about 6h a week until your exam." (The hours part is left out if you have not booked an exam.) Click **Re-plan from today** to start a fresh plan from today. The same button is there if your exam date or hours change. Anything you have already done stays done.

If your tutor adds new activities after you made your plan, they appear under **New in this course since your plan was made** and join your plan the next time you re-plan.

### Print my plan

On your full plan page, click **Print my plan** to get a paper copy (or save it as a PDF from the print window). The printout shows your name, the course, your exam date, your hours per week and the date it was printed. Every week is opened out, earlier ones too, and finished items are marked "Done". The button needs JavaScript. Without it you can still print the page with your browser's usual Print command.

### Weekly reminder (optional)

The reminder is **off until you turn it on**. On your plan page, find **Weekly reminder**, tick **Send me a weekly reminder** and click **Save reminder**. Saving the reminder never changes your plan or your progress, because it is a separate switch from the plan settings. You can also tick it when you first create your plan.

- It arrives around 7am on Monday, in your own time zone, once a week.
- It lists anything you still need to catch up on first, then this week's items with their times, the time planned for the week, how you are doing and a link to your plan.
- You do not get one if your exam date has passed or there is nothing left in your plan.
- No reminder is sent for a course where the tutor has hidden the block, where the course itself has been hidden, or where your enrolment is not active.
- To stop it, untick the box and save, or turn it off in Moodle's notification preferences (**Preferences → Notifications**, "Weekly study reminder"), where you can also choose popup or email.

### Study plans on your Dashboard

You can add **Study Plan** to your Dashboard as well, unless your site already shows it there: open the Dashboard, turn **Edit mode** on, then click **Add a block** and choose **Study Plan**. It shows one line for each of your courses that uses the Study Plan: the course name (a link to your plan), how much you have done, whether you are on track, and your next item. Courses where you are behind come first, then the earliest exam date. For a course where you have not made a plan yet there is a **Create my plan** button. There are no tick boxes on the Dashboard; tick items in the course. If none of your courses use the Study Plan, the block says "This shows your study plans for courses you're studying."

Your tutor can see your exam date and whether you are on track, so they can offer help. The setup form says so.

## Privacy

What the block stores:

- **Your plan** (one per learner per course): exam date, hours per week, the start of your plan, and when it was created and changed.
- **Your plan's items**: which activity is scheduled in which week, and the minutes allowed for it.
- **Tutor study times** (one per activity): the minutes a tutor set, plus the tutor who set them and when.
- **Your reminder choice**: whether you asked for the weekly reminder (it is stored on your plan), and the time the last reminder was sent, so you never get two in one week.

Reminders and the messages tutors send to learners who are behind are ordinary Moodle messages, so they are kept, exported and deleted by Moodle's own messaging privacy, not by this block.

Progress is not stored. It is worked out each time from Moodle's normal completion records.

What tutors see: learners' exam date, status, percentage done, and the date they last completed something, only for courses where the tutor has permission to view the class overview (`block/studyplan:viewreports`) and, in separate-groups courses, only for their groups. Learners can only ever read and change their own plan.

The block implements Moodle's Privacy API: it declares all three tables (including the reminder choice and last-reminded time), exports a learner's plan data, deletes it for one user, for many users or for a whole course, and supports the user list for a course. Study times set by a tutor are exported for that tutor. If a tutor's account is deleted, the minutes are kept as course content without their name.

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
- The Grunt command runs on the host, with Node 22 (the version in Moodle's `.nvmrc`). If you change `amd/src/tick.js` or `amd/src/print.js`, it rebuilds `amd/build/`, and the rebuilt files must be committed.
- The Behat scenario that ticks an item is tagged `@javascript` and needs the Selenium container from moodle-docker.
- The Behat features create learners with plans through a small data generator (`tests/generator/`), for example `the following "block_studyplan > plans" exist:`. It can also give a plan a start date some weeks ago, so a learner can be behind without changing the clock.

## Code layout

Why it is built this way: see [docs/design.md](docs/design.md).

```
block_studyplan.php        the block (course page: learner or teacher view; Dashboard: list of courses)
plan.php                   learner's full plan, settings form, Re-plan, weekly reminder switch, Print
times.php                  tutor's study times (by type and by activity)
overview.php               tutor's class overview and download
message.php                tutor's message to learners who are behind
classes/local/planner.php  pure scheduling and tracking maths: no database, no globals
classes/local/             activity_source, plan_repository, times_repository, plan_service, summary, overview, dashboard, messenger, reminder
classes/task/              hourly scheduled task that sends the weekly reminders
classes/observer.php       course deleted, activity deleted and course reset
backup/moodle2/            backup, copy and restore of study times
classes/form/              settings_form, type_form, times_form
classes/output/            renderables and the renderer
classes/privacy/           Privacy API provider
templates/                 Mustache templates
amd/src/tick.js            tick box -> Moodle's own completion web service -> updates the page
amd/src/print.js           Print my plan button; opens every week while printing, however the learner prints
cli/create_demo_course.php demo course script
db/                        tables (install.xml), capabilities, message provider, scheduled task, events, upgrade steps
```

Permissions: `block/studyplan:plan` (students), `block/studyplan:managetimes` (editing teachers, managers), `block/studyplan:viewreports` (teachers, editing teachers, managers) and `block/studyplan:addinstance` (editing teachers, managers), and `block/studyplan:myaddinstance` (every signed-in user, so learners can add the block to their own Dashboard).

## Known limitations

- **Class size.** The class overview and the teacher's block each work out one summary per learner on every page view. Completion for the whole class is read in one query, but each learner still costs a few more (their plan and Moodle's own access checks). That is fine for ordinary class sizes. For very large courses, stored results would be better.
- **Hidden activities** are not listed on the study times page, so a tutor cannot set a time for an activity until it is visible. Hidden activities are also kept out of every learner's plan.
- **Locked activities.** Only activities the learner can currently open are included. Courses that unlock chapters in sequence will see activities join the plan (under "New in this course") once they unlock.
- **Study times and plans.** A tutor's change to study times updates a learner's progress straight away, but moves activities between weeks only when that learner re-plans.
- **Reminders and opt-in timing.** Reminders depend on Moodle's cron running (the task runs hourly, at five past). A learner who turns the reminder on part-way through a week gets that week's reminder within the hour, not the following Monday, because the Monday 7am time has already passed.
- **Automatic test runs.** The GitHub Actions workflow in `.github/workflows/ci.yml` only runs once the repository is pushed to GitHub, so the badge at the top shows nothing useful until then.
- **Dashboard.** It shows only courses that are visible to the learner, where they are enrolled with permission to have a plan (normally students) and the Study Plan block is shown (not hidden) on the course page. It is a summary with no tick boxes.
- **Demo script.** See the limits in the Demo course section above.
- **Moodle version.** Developed and tested on Moodle 4.5 and 5.3 (PHPUnit and Behat on both). On 4.5 the plugin folder is `blocks/studyplan`; on 5.x it is `public/blocks/studyplan`.

## Future improvements

1. **Study times on the course page:** show "about 45 min" next to each activity and fill the empty "Expected study time" labels from the tutor's times.
2. **Confidence ratings:** use ALFEE's confidence tracker to schedule extra revision time for chapters marked "Needs review" and suggest the walkthrough videos.
3. **Revision buffer:** reserve the last one or two weeks before the exam for practice assessments automatically.
4. **Smarter time estimates:** learn real durations from activity logs and SCORM session times, and suggest better defaults to tutors.
5. **Calendar export:** an iCal feed of the weekly plan.
6. **Tutor alerts:** an optional notification when a learner falls a set number of tasks behind (today the overview is something tutors check themselves, and tutors can message the learners who are behind).
7. **Sequentially locked courses:** include visible-but-locked activities in the plan, not just unlocked ones.
8. **Moodle mobile app** support.

## How this was built

I built this with an AI coding assistant (Claude Code), using a disciplined process:

- **Research first.** I explored ALFEE's live courses as a learner and wrote down the pain points before designing anything.
- **Spec, then plan, then small tasks.** A written design was agreed first. It was then split into small tasks, and each task was built and reviewed separately before the next one started.
- **Test-driven.** New logic came with tests: 249 PHPUnit tests and 37 Behat browser scenarios, including automated accessibility scans.
- **Checked on two Moodle versions.** Everything was tested on Moodle 4.5 and 5.3, and GitHub Actions runs the same checks on both.

I made the product decisions, reviewed the changes and tested them in the browser. The design decisions and trade-offs are summarised in [docs/design.md](docs/design.md).

## Licence

GNU GPL v3 or later, the same as Moodle. Copyright 2026 Divyanshu Charak.
