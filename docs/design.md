# Design notes

A one-page summary of how the Study Plan block works and why it is built this way. For setup and use, see the [README](../README.md).

## The problem it solves

ALFEE's bookkeeping courses are one long course page each (about 70 activities across 13 chapters), ending in a timed AAT exam. The only planning help is a generic, undated PDF planner. Learners can't easily see what to do next, whether they are on track for their exam date, or how much is left. Tutors can't easily see who is falling behind.

## Key decisions

| Decision | Why |
|---|---|
| **One block plugin** (not a local plugin plus a block) | One thing to install and remove. A second plugin would double the boilerplate for no gain at this size. |
| **"Done" means Moodle activity completion** | There is only one record of what is finished. The plan's tick boxes call Moodle's own web service (`core_completion_update_activity_completion_status_manually`), so the course page, the progress bar and the plan always agree, and Moodle checks the permissions. |
| **A saved plan to track against** | The plan made at setup is stored, so the block can say "3 tasks behind" or "2 ahead". If the plan were recalculated on every view, it could never say that. "Re-plan from today" starts again whenever the learner wants. |
| **Works with no tutor setup** | Every activity type has a sensible default study time (for example, a quiz with a time limit uses that limit). Tutors can override any time, or a whole activity type at once, from one page. |
| **Plain, encouraging wording, all in language strings** | Admins can reword anything from Site administration → Language customisation without a developer. |
| **Plugin pages use Moodle's course layout** | The plan, study times and overview pages sit inside the course, with Moodle's own course navigation, so they feel like part of the course. |

## How a plan is built

1. Take the activities the learner can open that have completion tracking and a study time above zero, in course page order, leaving out any already completed.
2. Weeks run Monday to Sunday. Each week holds the learner's hours per week (the first week is prorated to the days left).
3. Fill the weeks in order. An activity goes into the current week if it fits, or if the week is still empty (so one very long activity gets a week of its own). Otherwise it moves to the next week.
4. Save the plan and one row per activity with its week.

Each time the page is viewed, progress is worked out from live completion data. The percentage is weighted by study time (minutes done out of minutes in the plan), not by number of activities, so a two-hour mock exam counts for more than a ten-minute link. It can therefore differ from Moodle's own course progress, which counts activities; the wording says "of your study time done" to make that clear. **Behind** means unfinished activities from past weeks. **Ahead** means finished activities from future weeks. The projected finish date uses the same filling rule from today, and is compared with the exam date to say how many hours a week would get the learner there.

## Code structure

```
planner            pure scheduling and tracking maths: no database, no globals (easy to unit test)
activity_source    reads the course: which activities count, and their study times
plan_repository    reads and writes plans and plan items
times_repository   reads and writes tutors' study times
plan_service       joins these together: create, re-plan, and work out a summary
summary            one value object with everything a page needs to show
output/            renderables + Mustache templates (block, plan page, times page, overview)
amd/src/tick.js    tick box → Moodle's completion web service → refreshes the page in place
```

Data flows one way: **course and database → service → summary → renderable → template**. There are no interfaces, factories or custom frameworks. Each class has one job, and the maths can be tested without Moodle.

**Three tables:** `block_studyplan_plan` (one per learner per course), `block_studyplan_item` (one per planned activity) and `block_studyplan_times` (tutors' overrides).

## What a Moodle plugin is expected to handle

- **Security:** `require_login`, capability checks on every page, `sesskey` on every change. A learner's plan is always read and written for the signed-in user, never for a user ID taken from the request.
- **Privacy API:** export and delete for all three tables.
- **Backup, copy and restore** of tutors' study times. **Course reset** clears plans when it removes completion data or learners.
- **Separate groups:** tutors only see learners in their own groups.
- **Accessibility (WCAG 2.1 AA):** real labelled checkboxes, status in text and not colour alone, and changes announced to screen readers.

## Trade-offs

- **Speed for large classes.** The overview works out each learner's progress on every view. That is fine for ordinary class sizes. A very large course would need stored results.
- **Study time changes** update progress straight away, but move activities between weeks only when the learner re-plans. This keeps the learner's plan from shifting under them.
- **Locked activities** join the plan only once the learner can open them.
- **If it had to be smaller:** the weekly reminder, messaging learners who are behind, and the Dashboard view are extras on top of the core (the plan, tracking, study times and class overview). They would be the first things to cut.

## Testing

PHPUnit (249 tests) covers the planner maths, repositories, services, privacy, backup and restore, and the web service. Behat (37 browser scenarios) covers the learner and tutor flows, including ticking an activity and an automated accessibility scan. GitHub Actions runs both on Moodle 4.5 and 5.3, along with Moodle's code style, PHPDoc, Mustache and JavaScript checks.
