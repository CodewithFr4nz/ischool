# Teacher-to-Learner Assignments and Projects: Implementation Plan

## Goal

Let a teacher create, publish, and review classroom assignments and projects, and let enrolled learners see the work, submit it, and receive feedback from their learner dashboard. The workflow should feel familiar to users of learning platforms such as Quipper while using iSchool's existing classes, roster, dashboard, and school identity.

## Current iSchool baseline

- The teacher's **Research & Projects** feature is for research and SIP/AIP-linked school proposals that go to the School Head for review. It is not a way to assign student projects.
- Lesson plans can include an assignment or follow-up text, but that text is not a tracked task: it has no class assignment, learner submission, status, or grading workflow.
- Teachers can create/publish assessments and record learner scores. The learner dashboard currently exposes recorded results, rather than an online assignment submission workflow.
- Class targeting can build on `teacher_classes` and active `teacher_class_learners` memberships. New pages should follow the existing dashboard route and sidebar patterns.

## Reference workflow

Quipper's public product descriptions show a teacher-to-class workflow: teachers manage classes, send assignments or exams, and monitor completion/performance; learners see and complete assigned work. Its current product page also describes due dates, reports, quiz auto-checking, and rubric-based essay grading. These are workflow references, not a requirement to copy Quipper's interface or features exactly.

## Recommended learner experience

Add **Assignments & Projects** to the learner dashboard. Show work in clear groups: **Due soon**, **Overdue**, **Submitted**, and **Returned / graded**. Each item shows the title, class/subject, due date, work type, and current status. A learner can open its details, read directions and attached resources, save a draft, submit text, a link, or an allowed file, and see teacher feedback. Resubmission follows the teacher's stated policy.

## Recommended teacher experience

Add **Assignments & Projects** to the teacher dashboard, separate from the school proposal feature. Teachers can create a draft, preview it as a learner, and publish to one or more of their active classes. The task workspace lists class, due date, publication status, and counts for not started, submitted, late, and returned. Opening a class shows each learner's submission status and supports viewing/downloading work, grading, rubric scoring where enabled, written feedback, and return for revision.

### Task setup fields

- Type: assignment or project (a regular task with the same tracking workflow).
- Title, directions, subject, optional linked lesson plan, and optional resource attachments.
- One or more classes from the teacher's own active class roster.
- Optional open date and due date/time, with the school's configured timezone.
- Individual or group mode. Start with individual submissions; add group mode after the individual workflow is stable.
- Submission options: text, link, file, or allowed combination. Define limits for file type and size.
- Optional points and rubric. Support draft, scheduled/published, closed, and archived states.
- Late-submission and resubmission rules, made visible to learners before they begin.

## Delivery phases

### Phase 0 — Product and policy decisions

Confirm supported file types and size limits, retention/deletion expectations, timezone, grading scale, whether tasks contribute to Class Record/Scorebook, and which staff roles may view learner submissions. Keep classroom projects distinct from school-level research/project proposals.

### Phase 1 — Assignment MVP

1. Add an additive database migration for task records, task-to-class targeting, learner submissions, and submission version/history metadata.
2. Add teacher create/edit/draft/publish/list pages and an assignment overview per class.
3. Add learner list/detail pages and text/link/file submission with saved status and timestamps.
4. Add authorization checks: teachers can manage only their own tasks and classes; learners can access only tasks assigned to their active class membership and only their own submissions.
5. Add server-side validation, CSRF protection, private file storage and authorized download handlers. Do not expose upload paths as public URLs.

### Phase 2 — Review and feedback

1. Add teacher submission queue with filters for status and late work.
2. Add points, rubric criteria/scores, written feedback, and return-for-revision status.
3. Show returned status and feedback in the learner dashboard; retain prior submission versions.
4. Add class-level progress counts and basic export/print summary for teacher use.

### Phase 3 — Project support

1. Add project milestones/checkpoints with separate due dates and submissions.
2. Add teacher-created groups only after individual assignment flows are working; define how group membership and shared submissions are represented.
3. Add optional project rubric templates and milestone progress view.

### Phase 4 — Integration and enhancements

1. Integrate a graded task with Class Record only through an explicit teacher action and selected grade component/activity. Prevent duplicate score entry and show the source task.
2. Consider reusable templates, reminders, richer progress reports, and online quiz attempts. Reuse the existing assessment builder where practical; keep objective auto-scoring and open-ended task grading distinct.
3. Consider offline/low-bandwidth resilience, such as preserving drafts locally and clear retry feedback for uploads.

## Initial data model proposal

Use a separate classroom-task domain rather than overloading `assessments` or teacher proposal tables:

- `teacher_tasks`: owner, task type, title/directions, subject or lesson-plan link, status, publish/open/due dates, submission options, late/resubmission policy, points, and timestamps.
- `teacher_task_classes`: task-to-class links, validated against the teacher's own `teacher_classes`.
- `teacher_task_submissions`: task, learner, status, submitted text/link, first/last submission timestamps, and current version reference. Enforce one current submission per learner/task for individual tasks.
- `teacher_task_submission_versions`: immutable submission versions and timestamps, so resubmission does not erase earlier work.
- `teacher_task_files`: private file metadata and storage key; actual files stored outside the public web root.
- `teacher_task_feedback` and rubric tables: grader, points, comments, returned/graded timestamps, rubric criteria, and awarded criterion scores.
- Phase 3 only: `teacher_task_groups`, group membership, and task milestones/checkpoints.

Use foreign keys and indexes for task owner/status/due date, class/task, and learner/task/status lookups. Confirm the real teacher/school ownership columns and deployment database version before finalizing SQL. The migration should be additive, idempotent where possible, and include a documented rollback/backup procedure. Do not apply a migration until the schema has been reviewed against the live database.

## Privacy, access, and safety requirements

- Treat learner submissions, educational records, grades, and feedback as sensitive. Apply least-privilege authorization on every read, write, and download request; do not rely on hidden UI controls.
- Keep uploads private, validate their content/type and size on the server, randomize stored names, and serve them only through an authorized handler.
- Collect only task information needed for instruction and assessment. Do not place learner names, grades, or submission content in public URLs or AI prompts by default.
- If AI assistance is later added for feedback or rubric drafting, make it teacher-reviewed, disclose what is sent, minimize or remove learner identifiers, and do not automatically finalize grades.
- Review implementation against the Data Privacy Act and current DepEd/NPC privacy guidance with the school's data protection lead before production use.

## Acceptance criteria

1. A teacher can save a draft and publish an assignment/project only to classes they own.
2. Only active enrolled learners in targeted classes can see the task; unrelated learners and teachers cannot read its details or files.
3. A learner can submit the allowed response types; status and timestamps remain after refresh and a permitted resubmission preserves prior versions.
4. A teacher can see class submission states, review work, provide feedback/grades, and return work; the learner sees the returned feedback.
5. Due dates, late status, and resubmission rules are consistent between teacher and learner views, including timezone handling.
6. Task grades enter the Class Record only through an explicit integration flow, with no silent or duplicate score records.
7. Private upload access, cross-school/class isolation, CSRF, server validation, and deletion/retention behavior are reviewed before release.

## Suggested build order

Start with individual assignments, text/link submissions, due dates, and status tracking. Add secure file uploads and teacher feedback next. Treat classroom projects as the same core task type at first; add milestones and group work only after the base workflow is adopted. This gets a useful teacher-to-student loop shipped without mixing it with school-level proposal review or rebuilding the assessment system.

## Research references

- [Quipper for Teachers](https://www.quipper.com/id/school/teachers/) — teacher tools for managing learning materials, assignments, classes, and learner progress.
- [Quipper for Students](https://www.quipper.com/id/school/students/) — learner experience for accessing and completing teacher-assigned work.
- [Quipper Philippines LMS](https://ph.quipper.com/learning-management-system) — class management, assignment/exam delivery, due dates, reporting, and grading features described by Quipper.
- [National Privacy Commission: Data Privacy Act of 2012](https://privacy.gov.ph/Data-Privacy-Act/) — legal privacy framework, including education information and general data privacy principles.
- [DepEd: Data Privacy Notice](https://www.deped.gov.ph/about-deped/data-privacy-notice/) — DepEd statement on protecting confidentiality and privacy of collected information.
- [DepEd Order No. 003, s. 2026: Foundational Guidelines on AI in Basic Education](https://www.deped.gov.ph/wp-content/uploads/DO_s2026_003r.pdf) — relevant if future assignment feedback or task creation uses AI; verify the current order and local implementation guidance before building that phase.
