# Login Page iSchool Workflow

## Purpose

Give people signing in a useful overview of how iSchool connects school setup, classroom preparation, lesson-plan review, teaching, learner records, and school oversight. The section sits below the existing login hero so it explains the product without interrupting sign-in.

## Visual direction

- Follow the Larpr references’ editorial scale, open spacing, crisp black typography, monochrome surfaces, restrained peach emphasis, and compact floating widgets.
- Keep DepEd and iSchool identity visible in the existing login hero and the supplied dashboard captures. Do not reuse Larpr logos, product wording, or artwork.
- Use real dashboard captures provided for Teacher, Learner Mobile, Subject Coordinator, School Head, and Gate Attendance views. Present them as static previews, not live accounts.
- Cover the names shown in the supplied screenshots in the public preview. The original dashboard layouts and functional areas remain visible.
- Reveal the workflow and dashboard cards as they enter view. Respect reduced-motion preferences, keep content readable without JavaScript, and hide the fixed teacher QR card after the hero so it does not obstruct the longer page.

## Main workflow

1. **Access and people** — The portal administrator provisions school-head access. The school head uses Staff Accounts to create teachers and subject coordinators, assigns coordinator learning areas, manages staff access, and provisions separate gate-guard accounts. Staff change their temporary password at first sign-in.
2. **Classes and roster** — Teachers use Class Roster and Subject Setup to create classes for a school year, import SF1 learner lists, maintain active records, and assign learning areas. From Student Accounts, teachers provide learner sign-in access using the LRN and initial password, then issue or replace the learner’s personal QR card when needed.
3. **Prepare learning** — Teachers generate lesson plans in five formats or keep editable templates as drafts. They set subject, grade, topic, competency, and session details; before submitting a completed plan they declare AI use and confirm authorship. They also create assessments and assignments, share lesson files, review learner submissions, return feedback, and post class announcements.
4. **Review and approval** — A completed plan enters the review queue for its learning area. The subject coordinator responsible for that area reviews the plan and AI-use declaration first, then approves it to the school head or returns it with a revision note. The teacher edits and resubmits returned plans through coordinator review. The school head makes the final approval or returns the plan. Final approval unlocks export and approved-plan tools.
5. **Teach and record** — Teachers mark lesson-plan topics as discussed; after approval, they can build a Table of Specifications from a plan. They enter term-based assessment scores in Class Record, analyze end-term results by item and competency, maintain academic grades separately, and prepare internal SF9/SF10 working copies. They finalize attendance for scheduled class sessions and can scan learner QR cards against the open session roster. Gate guards use the same learner QR card for school arrival and check-out, with manual entry available. School heads review topic coverage and consolidate monthly learner movement and attendance in SF4.
6. **Learner experience** — Learners use a mobile-first dashboard for their daily streak, subjects, classrooms, modules, assignments and projects, shared resources, assessment results, academic grades, attendance, reports, announcements, messages, and personal QR card.

## Supporting paths

- **Teacher’s Program:** teachers build a weekly subject load with timed teaching, advisory, preparation, and ancillary slots, then submit it for school-head approval or return with a review note.
- **Research and proposals:** teachers complete a research or project proposal and attach supporting files. The subject coordinator reviews first and can approve it for school-head review or return it with a note. The school head can endorse, return with a note, or decline it. Endorsed work can be tracked as in-progress and completed.
- **School communication:** school heads publish school-wide announcements for teachers and subject coordinators. Teachers publish class announcements for learners, and users can use dashboard messages.
- **Document submissions:** teachers send school-work documents to a subject coordinator or directly to the school head. The recipient reviews the submission and marks it reviewed.
- **School oversight:** school heads manage staff and gate-guard accounts; review lesson plans, proposals, and teacher programs; monitor teaching progress; consolidate SF4; and set budgets, allocations, and expenses.

These are related workflows. They do not form one strict sequence after learner sign-in.

## Page structure

1. Existing division identity, login form, and teacher QR attendance entry.
2. Editorial introduction plus a compact lesson-review route widget.
3. Six stages describing role ownership and the tasks that move between dashboards.
4. A visual approval panel showing teacher submission, first review by the subject coordinator, the school head’s final review, and the return-for-revision loop.
5. Dashboard capture gallery for teacher desktop, learner mobile, subject coordinator, school head, and gate attendance.
6. Separate cards for Teacher’s Program, research and proposals, communication, document submissions, and continuing school oversight.
7. Sign-in call to action followed by the existing footer links.

## Implementation notes

- Dashboard captures are static supplied screenshots. Keep them updated when the corresponding dashboards change; they are not live or user-specific data feeds.
- Use semantic headings and ordered lists so the stages and review route make sense to screen readers.
- The learner preview uses generic role text in place of the name in the supplied capture. Staff identity labels are similarly covered in the desktop previews.
- Keep desktop screenshots wide, render the learner dashboard as a phone screen, and collapse the gallery and workflow cards for narrow screens without horizontal scrolling.
