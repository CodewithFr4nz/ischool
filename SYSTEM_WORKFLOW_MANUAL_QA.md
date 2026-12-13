# iSchool System Workflow and Manual QA Walkthrough

This guide follows the workflows implemented in the current PHP application. Use test accounts and fictional learner data. It is organized so one test can be followed from school-head staff account creation through teacher work, review, and the learner's view.

## Workflow at a glance

```mermaid
flowchart TD
    H[School head account] -->|Creates staff account| T[Active teacher]
    H -->|Creates staff account and assigns subjects| C[Active subject coordinator]
    T --> R[Set up class, roster, and subjects]
    R --> L[Create and save lesson plan]
    L -->|Submit with AI-use declaration| Q[Coordinator review queue]
    Q -->|Return with note| V[Teacher revises and resubmits]
    V --> Q
    Q -->|Approve| F[School-head final review]
    F -->|Return with note| V
    F -->|Approve| A[Finally approved lesson plan]
    A --> X[Teacher can export and use approved-plan tools]
    R --> D[Publish assessment, record grades and attendance]
    D --> U[Learner signs in and views own records]
    T -->|Separate workflow| P[Submit Teacher's Program]
    P -->|Approve or return| H
```

## What the code currently does

- The portal administrator provisions school-head accounts. School heads create active teacher and subject-coordinator accounts from **Staff accounts**; new staff receive a temporary password that must be changed at first sign-in. The public staff signup and staff approval queue are unavailable. Learner accounts are created by teachers from a class roster, not through signup.
- Lesson-plan review has five states: `draft` → `coordinator_review` → `school_head_review` → `approved`. Either reviewer can return a plan to `teacher_revision`; the teacher edits and resubmits it to coordinator review. The teacher must declare AI use and confirm the authorship statement when submitting, including when no AI was used.
- School heads assign coordinator subjects from **Staff accounts**. Multiple coordinators may share a subject. Subject Coordinators see lesson plans for their assigned subjects at their school, and the review action checks that assignment again.
- Finally approved plans unlock print/Word export in the teacher's lesson-plan view and are used by approved-plan tools such as the TOS builder. Editing is locked while a plan is under review or approved.
- A teacher's **Teacher's Program** is a separate school-head review flow; it does not go through the subject coordinator.
- Learner pages are for viewing records. Learners use an LRN and password supplied by the teacher. They can view subjects, assessment results, attendance, academic grades, and teacher announcements.

## Before testing

1. Open the local XAMPP site and make sure the local `ischool_portal` database is the one you intend to use.
2. Sign in with an existing school-head account, or create a dedicated test one. Keep separate browser profiles or sign out between roles so each step is tested as the right user.
3. Confirm the database has the migrations needed for the paths you plan to exercise. The lesson approval path needs `migrate_ilaw_lesson_plans.sql` followed by `migrate_lesson_plan_approval_workflow.sql`. Class roster and attendance depend on `migrate_teacher_attendance_workflow.sql` and then `migrate_teacher_sf1_classes.sql`. Teacher announcements need `migrate_teacher_announcements.sql`. Term-based Class Record needs the scorebook, score-quarter, and class-record migrations in the order described in `README.md`. Pages show a migration notice when their feature schema is missing.
4. Use a unique test email for each staff account and a fictional learner with a unique 12-digit LRN. Keep a note of the test learner's login details for the final learner pass.

## End-to-end walkthrough

### 1. Create staff accounts

1. Sign in as the school head and open **Staff accounts**.
2. Create a teacher account with a unique test email and note its generated temporary password.
3. Create a subject-coordinator account with another unique email, assigning at least one school subject.
   - **Expected:** Both accounts appear in the school staff list as active. Each temporary password is shown once and must be changed at first sign-in.
4. Sign in with each new staff account and change its temporary password.
   - **Expected:** The teacher and coordinator can access their role dashboards after completing the password change.

### 2. Set up the teacher's class and learner

1. Sign in as the teacher. Open **Import SF1 roster** and set up a class with a grade, section, and school year. Import a test SF1 workbook or add one fictional learner to that class.
   - **Expected:** The learner is created as an active learner account and linked to the teacher's class. Existing LRNs should not create duplicate learners. The teacher's roster should show the learner.
2. Open **Subject setup**. Add a subject and assign it to the test grade/section.
   - **Expected:** The subject appears in the teacher's list and in the matching learner's Subjects page after the learner signs in.
3. Open **Attendance** and link that subject to the class created from the roster. The attendance page also supports creating a class and linking a subject there.
   - **Expected:** The class appears for the selected subject, and its active roster is available when you schedule an attendance session.
4. Try the teacher's **Teacher's Program** page if you want to test the separate workload path. Save the school-year schedule, submit it, then review it as the school head under **Teacher program review**.
   - **Expected:** The submitted program appears in the school-head queue. The school head can approve it or return it; a return requires a note. This decision does not change lesson-plan status.

### 3. Test lesson-plan review and return loops

1. As the teacher, open **Lesson plans** and create a complete plan. Save it, then submit it for review. Complete the AI-use declaration and authorship confirmation.
   - **Expected:** The saved plan is listed as waiting for a subject coordinator. The edit control is unavailable while it is in review.
2. Sign in as the subject coordinator and open the review queue. Open the test plan and check its subject, grade, topic, sessions, and AI-use declaration.
3. First choose **Return for revision**, entering a clear test note.
   - **Expected:** The plan leaves the queue and the teacher sees it as returned for revision, with the note in review history/status details.
4. Sign back in as the teacher, edit the plan to address the note, save, and submit again.
   - **Expected:** The plan returns to the coordinator queue. Resubmission starts the review chain again.
5. As the coordinator, approve the resubmitted plan for the school head.
   - **Expected:** The plan leaves the coordinator queue and appears under the school head's **Lesson plan approvals** queue.
6. As the school head, open the plan. Test **Return for revision** once, using a note, then verify the teacher can revise and resubmit it through coordinator review again. After that, resubmit and approve it as the school head.
   - **Expected:** A returned plan goes back to the teacher; a final approval marks it finally approved. The review history should identify the reviewer decisions and notes.
7. As the teacher, reopen the finally approved plan. Try the print/Word export and the TOS builder.
   - **Expected:** Print/final export is available after final approval, and the approved plan is selectable by the approved-plan TOS workflow. The plan remains locked for editing.

### 4. Record classroom work and check the learner view

1. As the teacher, create an assessment in **TOS & Assessments** or the assessment builder. Save it as a draft first, then publish it when ready. Use a test question and a valid total score.
   - **Expected:** Draft assessments stay unpublished; published assessments are available for recording results. Review generated prompts and the TOS before using them.
2. Record a score for the test learner using the linked assessment or **Class Record**. Also enter a sample academic grade if you want to test the separate grades page.
   - **Expected:** The saved score is within the assessment's total points and is associated with the selected learner. It should appear in the teacher's class record and learner assessment results. Academic grades should appear in the learner's Academic grades page.
3. Open **Attendance**. Create a session for the test class and subject. Record Present or Late for the learner. To test finalization, use a cutoff time that has passed, review the roster, and confirm finalization.
   - **Expected:** The session uses a roster snapshot. Before cutoff, absent/finalize actions are blocked. At or after cutoff, finalization marks any unrecorded roster entries Absent and closes the session. The learner's attendance page should show the saved result.
4. As the teacher, publish a class announcement for the test class. Sign in as the learner and open **Announcements**.
   - **Expected:** The active learner in that class receives the announcement; opening it marks it read.
5. Sign in as the test learner with the LRN and supplied password. Check **Subjects**, **Assessment results**, **Attendance**, **Academic grades**, and **Announcements**.
   - **Expected:** Only that learner's own records appear. Learner pages do not provide actions to change teacher-recorded grades, scores, or attendance.

## Other role paths to sample

- **School head:** Test staff account creation and management, lesson-plan final review, Teacher's Program review, school-wide staff announcements, and budget pages separately. Budget setup/allocations/expenses are not part of the academic approval chain.
- **Teacher:** Also sample lesson tools, Class Record component weights and scores, learner records/reports, and staff messages if those are in scope. A score entered in Class Record and an assessment result can be different record paths; verify the correct learner page for the data entered.
- **Subject coordinator:** Check dashboard queue, approve and return actions, and review history. Current code does not filter plans by assigned subject.
- **Learner:** Check that a teacher announcement is class-scoped and that scores/grades/attendance reflect the test learner's account, not another learner's data.

## Record each issue while testing

For each unexpected result, note: role and test account, page/URL, steps immediately before it, expected result, actual result, exact error text, and whether reloading or signing out/in changes it. Take a screenshot when the UI state matters. Do not use real learner records for these checks.
