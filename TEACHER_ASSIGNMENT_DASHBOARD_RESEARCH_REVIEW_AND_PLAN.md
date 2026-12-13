# Teacher-to-Learner Assignments and Projects

## Research and iSchool dashboard plan

**Reviewed:** November 17, 2026  
**Scope:** Teacher-created assignments and projects delivered to enrolled learners, including publication, due dates, submissions, review, feedback, and progress visibility.

## Summary

iSchool already has a working teacher-to-learner assignment and project workflow. A teacher can save and publish work to their own classes; eligible learners see it on the learner Assignments & Projects page, submit a response, and receive a grade or revision feedback. The current code also retains submission versions and supports private file uploads.

The first discoverability and review improvements are now implemented: learner notifications and due-work filters, a clearer teacher submission overview, and a publish summary. The next product work should add teacher-provided resources and rubrics, then consider project milestones and an explicit optional path from a task grade to the Class Record.

At the time of the local review, the database had no saved classroom tasks, so there was no real task content to inspect in the learner cards. The workflow had previously been exercised end to end for both Assignment and Project with the database changes rolled back afterward; that check covered draft, publish, learner submission, return with feedback, resubmission, and grading.

### Implementation status — November 17, 2026

The Phase 1 discoverability and review updates are now implemented in code: learner status filters and counts, persistent in-app alerts for published and returned work, an assignments alert count in the learner header, per-class teacher review counts, and a publish confirmation that summarizes the audience and task rules. The notification table is included in the main classroom tasks migration and has also been applied locally through database/migrate_teacher_task_notifications.sql. PHP syntax lint passed for the edited task, header, and learner-page files. Due-date reminders and browser-level visual review remain future work.

## Online research

### Quipper

Quipper's Philippine LMS describes a teacher portal that manages classes, sends assignments and timed exams, generates reports, monitors progress, and gives essay feedback. Its learner experience includes assignment notifications, submitted work and scores, and teacher feedback. Quipper's terms also describe the connection between Q-Link, where teachers create assignments and see performance, and Q-Learn, where learners receive assignments, work through a to-do list, and message teachers. This suggests a connected lifecycle: **target a class → publish work → surface it in the learner's to-do area → track completion → return results and feedback**. [Quipper Philippines LMS](https://ph.quipper.com/learning-management-system) · [Quipper Philippines Terms](https://ph.quipper.com/terms-and-conditions)

### EduQuest

This review used EduQuest Inc.'s Philippine product pages (`eduquestph.com` and its `teach.eduquestph.com` Studio site). The public material emphasizes course organization into sections and subsections, mixed content and exercises, scheduled release dates, student enrollment, and progress analytics. It is a useful reference for **structured work and release scheduling**. The public pages do not document a full assignment-submission-and-review flow in enough detail to claim that it works like Quipper's Q-Link/Q-Learn workflow. Other unrelated education products also use the EduQuest name, so findings here apply specifically to EduQuest Inc.'s Philippine offering. [EduQuest Inc. LMS overview](https://eduquestph.com/) · [EduQuest Studio course organization and scheduled publishing](https://teach.eduquestph.com/)

### DepEd dashboard reference

DepEd's LMS guidance describes teacher dashboards that monitor assignment submissions and grade summaries, and learner dashboards that show grades and submitted assignments. This supports keeping both the teacher's review view and the learner's own task/status view connected. [DepEd Order No. 012, s. 2020 — Suggested Learning Platforms](https://www.deped.gov.ph/wp-content/uploads/2020/06/DO_s2020_012-1.pdf)

## iSchool dashboard review

### What is already connected

| Workflow step | Current iSchool behavior | Code location |
|---|---|---|
| Teacher access | Teacher dashboard has a distinct **Assignments & Projects** tool, separate from school-level Research & Projects proposals. | `dashboard.php`; `includes/teacher_classroom_tasks_view.php` |
| Create and target | Teacher can choose Assignment or Project, enter title, subject and directions, select one or more of their own classes, set response type, opening/due dates, points, late work, and resubmission rules. Work starts as a draft. | `includes/teacher_classroom_tasks_view.php`; `includes/teacher_classroom_tasks.php` |
| Publish | Teacher publishes a saved draft. Server checks that the task belongs to the teacher and is assigned to at least one of their classes. | `includes/teacher_classroom_tasks.php` |
| Learner delivery | Published tasks become visible to active learners enrolled in a selected class after the opening date. Learners have a dedicated Assignments & Projects page linked from the learner dashboard navigation and quick links. | `includes/teacher_classroom_tasks.php`; `pages/learner/learner_assignments.php`; `includes/learner_sidebar.php`; `includes/learner_quick_links.php` |
| Submit and revise | Learner can save a draft and submit permitted text, web link, or file responses. The task policy controls late work and resubmission; versions are retained. | `pages/learner/learner_assignments.php`; `includes/teacher_classroom_tasks.php` |
| Teacher review | Teacher can see the class roster's per-learner status, open submitted text/links/files, grade, leave feedback, or return work with feedback. | `includes/teacher_classroom_tasks_view.php`; `includes/teacher_classroom_tasks.php` |
| Learner results | Learner sees current status, due date, submitted work, teacher feedback, and score where provided. Closed tasks remain readable as history. | `pages/learner/learner_assignments.php` |

The task tables are defined by `database/migrate_teacher_classroom_tasks.sql`. The local schema was previously confirmed ready. The local roster check found four teacher classes and five linked active learners; the task table was empty at the last check. That means the system is connected in code and the workflow has been functionally exercised, but there is not yet saved classroom work to demonstrate in the current local dashboard.

### Current limits and gaps

1. **No learner notification flow is visible in the task feature.** Learners have to open the assignments page to discover new work or changes. Quipper explicitly describes assignment notifications.
2. **Learner work is one long list.** Cards show status and due date, but there are no visible tabs or filters for To do, Due soon, Overdue, Submitted, Returned, and Graded, and there are no task counters at the top.
3. **Teacher overview can be more actionable.** The task list shows total learners and submissions, then the review view shows individual statuses. It would be faster to see pending, not submitted, late, returned, and graded totals per class without opening each task.
4. **Teachers cannot attach reference materials to the task.** The submission workflow supports learner uploads, while task directions themselves are text. A reference link or teacher attachment would make project instructions more complete.
5. **A Project is currently an Assignment with a different type label.** The core lifecycle works, but there are no milestones, checkpoints, team submissions, or project-specific progress states.
6. **Scores do not sync to Class Record automatically.** The teacher UI says this explicitly. Any integration should be a deliberate teacher action so scores do not silently enter the wrong grading component or get duplicated.
7. **Publishing is immediate after a manual click.** The optional opening date delays learner visibility, but there is no scheduled publish action or preview/confirmation summary showing exactly which classes and learners will receive the task.

## Recommended implementation plan

### Phase 1 — Make the current workflow easy to launch and discover

- Run a small teacher/learner pilot using one assignment and one project in an existing class; confirm the published task appears for only enrolled learners and that the teacher sees the resulting submissions.
- Add learner summary counts and filters: **To do**, **Due soon**, **Overdue**, **Submitted**, **Returned**, and **Graded**. Keep the existing task cards and response flow.
- Add an in-app learner alert when a task is published or returned, with a direct link to the task. Add due-date reminders only after deciding the school's preferred reminder timing and channels.
- Add teacher overview counts for **Not submitted**, **Submitted**, **Returned**, and **Graded**, with a class filter. Keep detailed feedback and grading on the existing review view.
- Add a publish confirmation that names the selected classes, learner count, opening time, due date, response type, and late/resubmission settings.

### Phase 2 — Improve assignment quality and teacher review

- Support teacher reference links and private resource attachments with the same server-side access checks used for learner submission files.
- Add a compact teacher queue for work awaiting review and a learner receipt showing the submitted timestamp and version.
- Add a simple rubric option for projects and open-ended assignments; retain a total score and written feedback for tasks without a rubric.
- Keep the learner's earlier submission versions accessible to the teacher during review.

### Phase 3 — Make projects support longer work

- Add optional milestones/checkpoints with their own instructions and due dates while preserving a single parent project on the learner dashboard.
- Start with individual projects. Add group submissions only after choosing how group membership, shared files, individual scoring, and transfers between classes should work.
- Add reusable task/project templates once teachers have a stable creation flow.

### Phase 4 — Add controlled gradebook and reporting integration

- Let a teacher explicitly send a graded task score to a selected Class Record term/component. Show the linked task and prevent duplicate score entries.
- Add class completion and score summaries, with export only if teachers need it for an existing school process.
- Review task retention, file deletion, and access policies with the school before wider release.

## Acceptance criteria for the next release

- Learners can identify new, due-soon, overdue, returned, and graded tasks from the learner dashboard without opening each task individually.
- Publishing or returning work creates an in-app alert for only the affected active learners.
- Teachers can see per-class not-submitted and awaiting-review counts and navigate directly to the relevant learner work.
- The publish confirmation accurately reflects the targeted classes, timing, and submission rules.
- A task grade enters Class Record only after an explicit teacher selection and cannot be duplicated accidentally.
- Existing ownership, active-class membership, private file access, CSRF protection, and response validation remain in place.

## Suggested order

Phase 1 is now implemented in code. Next, add teacher resources and rubrics, then build project milestones and scorebook integration after the simple task lifecycle is in use and the school confirms the grading rules. Add due-date reminders after deciding the school's preferred timing and delivery channel.
