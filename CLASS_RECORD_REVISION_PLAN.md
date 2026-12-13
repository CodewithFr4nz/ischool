# Class Record Revision Plan

**Purpose:** Make Class Record the teacher's workspace for entering and reviewing learner assessment results, with subject and assessment setup handled in Classroom Tools.

## DepEd research basis

As of November 2026, DepEd Order No. 015, s. 2026 is the current national policy for classroom assessment and grading, implemented beginning SY 2026–2027. It replaces DO 8, s. 2015 and introduces phased grading changes. Use the [official DepEd issuance page](https://www.deped.gov.ph/2026/06/04/june-4-2026-do-015-s-2026-revised-guidelines-on-classroom-assessment-grading-system-and-awards-and-recognition-for-the-k-to-12-basic-education-program/) and the [order text hosted by DepEd Tagbilaran](https://depedtagbilaran.org/wp-content/uploads/2026/06/DM-NO.-416-s.-2026-REVISED-GUIDELINES-ON-CLASSROOM-ASSESSMENT-GRADING-SYSTEM-AND-AWARDS-AND-RECOGNITION-FOR-THE-K-TO-12-BASIC-EDUCATION-PROGRAM.pdf) as the policy references.

Key requirements that affect the page:

- Formative evidence supports feedback and teaching decisions, but is excluded from grade computation. Summative Written/Oral Works (WW), Product/Performance Tasks (PT), and Examinations (EX) must be systematically recorded. EX includes Summative Tests and, where applicable, a Term Examination.
- Grades 4–10 use subject-specific component weights. For example, English, Filipino, Math, Science, AP and GMRC/VE use WW 20%, PT 50%, EX 30%; EPP/TLE and MAPEH use 20%, 60%, 20%. SHS has separate rules, so weights must be selected by grade, learning area, curriculum and school year.
- For numeric grading, raw results are normalized as Percentage Score = Raw Score / Highest Possible Score × 100. Component scores are weighted and summed into the Initial Grade. The applicable transition rules then determine the Term Grade.
- SY 2026–2027 uses an adjusted transmutation table for KS2–KS4 and for Grades 2–3 that still use numerical grading. Beginning SY 2027–2028, KS2–KS4 move to zero-based grading. KS1 moves progressively to descriptive reporting: Kindergarten–Grade 1 in 2026–2027, Kindergarten–Grade 2 in 2027–2028, then Kindergarten–Grade 3 in 2028–2029.
- Assessment counts are guidance, not rigid limits. For Grades 4–12 the order recommends roughly 3–5 WWs, 2–3 PTs, and 2 Summative Tests plus a Term Examination per learning area per term. Grades 1–3 use teacher-determined quantities and developmentally appropriate, limited formal examinations.

DepEd's [Electronic Class Record manual for Grades 7–10](https://www.deped.gov.ph/wp-content/uploads/2018/08/The-Electronic-Class-Record-User-Manual-for-Grades-7-10.pdf) is an older implementation reference: it organizes learners by class and subject, records raw scores against each activity's highest possible score, then calculates component totals and grades. Use it for the familiar scorebook structure only; the 2026 order controls current policy.

## Current implementation

- Removed the **Create a subject activity** form from the class record view. The page no longer offers this setup workflow.
- Kept the learner score matrix and the single-learner quick-entry form for recording a result.
- Updated the empty state to direct teachers to create or publish an assessment in Classroom Tools and link it to the learning area.
- Class Record already reads Classroom Tools assessment records and writes marks to the same `assessment_scores` records used by those assessments. The assessment must match the selected subject, class/grade and term/school year.
- The Assessment Builder can optionally link an assessment to a saved TOS. That link is on the assessment; a saved TOS alone does not appear as a score column. TOS item-analysis responses use a separate storage path and are not currently imported into the Class Record matrix.
- Implemented the teacher handoff: a saved TOS has a prominent **Create assessment from this TOS** action; saved assessments show their linked TOS and link into Class Record; Class Record score columns link back to the TOS. Draft assessments are kept out of the score grid until published.
- Existing stored activities and scores have not been deleted. The server action remains available to preserve existing workflows/data until assessment setup is consolidated.

## Proposed page structure

1. **Context bar:** class, learning area, school year and term selectors, with a clear assessment-link status.
2. **Scorebook grid as the main workspace:** one learner per row; assessment columns grouped under WW, PT and EX; pinned learner names; horizontally scrollable assessment columns; sticky group headings and summary columns.
3. **Assessment details in each column:** title, type, date, highest possible score, linked TOS/source and edit/status affordance. Keep creation and publishing in TOS & Assessments; provide a direct link there when no assessment is linked.
4. **Fast score entry:** support keyboard-friendly cell editing and paste/fill across learners, with explicit Save and visible saved/unsaved state. Keep one-learner quick entry as a secondary option.
5. **Progress and totals:** show raw component totals, percentage scores, weighted scores, Initial Grade and applicable Term Grade for numeric-grade levels. Show the calculation path and policy profile so totals can be checked.
6. **Descriptive reporting for KS1:** provide progress descriptors, evidence notes and narrative feedback instead of numeric grade calculations when the school's year/grade transition calls for descriptive grading.
7. **Review and output:** add missing-score and invalid-score indicators, a print/export view, and an audit trail of score changes.

## Delivery phases

### Phase 1 — Complete the score-first layout

- Keep activity setup out of Class Record and make the score matrix the dominant content.
- Keep the TOS & Assessments handoff in the empty state and provide it in the page header when useful. The teacher should be able to start from a saved TOS, create an assessment linked to it, then return to Class Record to enter scores.
- Make class/subject/year/term context visible while scrolling and clarify the difference between a blank score and a score of zero.

### Phase 2 — Reliable assessment score entry

- Group columns by WW, PT and EX, and show the assessment title and highest possible score in the column header.
- Support single-cell editing, keyboard navigation and paste of rectangular score ranges; validate values against each assessment's highest possible score.
- Save in batches, preserve partial work clearly, and report row-level save errors without losing other entered scores.
- Keep linked Classroom Tools assessments and existing scorebook records distinguishable, while presenting both in one roster grid where appropriate.
- Preserve the TOS-to-assessment relationship on each assessment and display it as traceable metadata in Class Record. Do not duplicate the TOS as a second assessment or score source.

### Phase 3 — Policy-aware calculations

- Replace implicit/default-only weights with versioned grading profiles selected by school year, grade/key stage, learning area and curriculum track.
- Calculate component raw totals, PS, WS, IG and TG using the exact profile for the applicable school year; implement the 2026–2027 adjusted transmutation and later zero-based rules as separate policy versions.
- Treat STs and TE as the configured internal parts of EX; do not assume every grade or subject uses the same split.
- Exclude formative-only records from grade calculations, while allowing them in a separate progress/evidence view.
- Implement KS1 descriptive evidence/reporting for the relevant transition years rather than forcing numeric scores into the current matrix model.

### Phase 4 — Teacher review and reporting

- Add missing-score, out-of-range, unlinked-assessment and calculation warnings.
- Provide printable/exportable class records with roster, assessment scores, component summaries and policy/version details.
- Log who changed a score and when, and preserve existing records during migration.

## Acceptance criteria

- A teacher can record and save scores for a whole class without creating an activity on the Class Record page.
- A teacher can trace a result through the saved TOS (when linked), the Classroom Tools assessment, and the learner score stored for that assessment; a TOS without an assessment is not presented as a score column.
- Each score is visibly associated with its learner, assessment, component, term and highest possible score.
- Blank, zero and exempt/not-assessed values remain distinct.
- Numeric grades can be traced from raw scores through PS, weighted components and the applicable term-grade rule.
- Formative records do not affect computed grades; KS1 descriptive reporting is supported for the applicable transition year.
- Subject-specific assessment counts remain flexible, and the system does not force a fixed number of assessments.
- The interface remains usable on a typical laptop and on narrower screens, with horizontal scrolling confined to the score grid.

## Important implementation note

The current schema and matrix are centered on numeric results. KS1 descriptive reporting may need additional fields for evidence, descriptors and narrative feedback. Confirm the school's adopted policy and curriculum track before applying numeric grade formulas to SHS or transition grades. Keep existing scores intact while the new calculations and reports are introduced.
