# TOS After Generation: Research and Implementation Plan

**Prepared:** December 2, 2026  
**Scope:** Teacher Table of Specifications (TOS), generated test items, learner delivery, and exports

## Recommendation

Keep the TOS as the teacher's assessment blueprint. It should help the teacher check that a test reflects the competencies taught, time spent on them, planned cognitive levels, and intended item counts. The TOS itself is not a learner handout.

After the teacher reviews the generated items, offer three separate teacher actions:

1. **Export question paper** — Word or printable PDF containing directions, questions, and choices, with no suggested answers or answer key.
2. **Export answer key** — a separate teacher-only Word/PDF file containing the answers and any scoring notes.
3. **Prepare learner assignment** — an optional online-delivery flow with class, due date, and a final review/publish step. Keep the teacher in the TOS workflow; do not send them to the general Activities landing page.

Exporting should not publish or send anything to learners. Online delivery should require the teacher to review the generated content and explicitly confirm publishing.

**Implementation status:** the TOS page now offers the three materials paths in a focused dialog. Word-compatible `.doc` downloads and print/Save-as-PDF views are separate for the blueprint, learner paper, and teacher key. The online option opens the assessment composer with the selected TOS and its question drafts in context; publishing requires a class selection.

## What current guidance says

DepEd Order No. 015, s. 2026 is the current classroom-assessment order for public schools implementing the revised curriculum beginning SY 2026–2027. It repeals DO No. 8, s. 2015. The order says a Term Examination's item count is guided by the teacher's TOS, and its Summative Tests should align with intended competencies, be developmentally appropriate, and remain manageable for the allotted time. It caps each Summative Test at no more than half the Term Examination's item count. The order's Term Examination table gives 40 items for Key Stage 2, 50 for Key Stage 3, and 60 for Key Stage 4; Kindergarten has no Term Examination, and Grades 1–3 use minimal, teacher-determined items only when appropriate. These are Term Examination provisions, so the application should not apply them blindly to every quiz or practice test. [DepEd Order No. 015, s. 2026](https://www.deped.gov.ph/2026/06/04/june-4-2026-do-015-s-2026-revised-guidelines-on-classroom-assessment-grading-system-and-awards-and-recognition-for-the-k-to-12-basic-education-program/) · [Order text and Table 4](https://depedtagbilaran.org/wp-content/uploads/2026/06/DM-NO.-416-s.-2026-REVISED-GUIDELINES-ON-CLASSROOM-ASSESSMENT-GRADING-SYSTEM-AND-AWARDS-AND-RECOGNITION-FOR-THE-K-TO-12-BASIC-EDUCATION-PROGRAM.pdf)

DepEd's PPST resource package describes the TOS as a reference for constructing a test that matches the covered competencies, and connects a well-aligned test to later item analysis. That resource includes older policy references, so it is useful for the instructional purpose of a TOS but should not override the 2026 order for current item-count rules. [PPST Resource Package, Module 11](https://tec.deped.gov.ph/wp-content/uploads/2020/09/PPST.RP_Module-11.pdf#page=23) · [PPST Resource Package, Module 10](https://tec.deped.gov.ph/wp-content/uploads/2020/09/PPST.RP_Module-10.pdf#page=30)

## What the application already supports

- The TOS builder saves the blueprint and generated questions/answers as a teacher draft.
- The separate assessment builder can link a saved TOS and copy its draft questions and suggested answers into teacher-only answer-key fields.
- The assessment builder supports selecting classes, reviewing questions, saving a draft, and explicitly publishing.
- The assessment print view already separates the learner copy from the answer-key view, and offers Print / Save as PDF. The answer-key view is teacher-authenticated.
- TOS item analysis can map test items to competencies and record learner results, but the current analysis flow asks the teacher to enter correct/incorrect results manually.
- The assessment builder currently notes that online delivery requires a class roster, an approved lesson plan, and a saved slide deck. That prerequisite should be confirmed with the school before wiring TOS delivery directly to it.

The TOS page now offers a question-paper and answer-key Word-compatible export. The generated-item editing controls are in the right column, below the TOS preview, so teachers can review the blueprint and then edit its questions in the same visual flow. The learner export does not read or render the saved answer field. The teacher key is a separate authenticated route.

## Proposed teacher workflow

### 1. Build the blueprint

Select approved plans from one learning area and grade, choose the term, set the competencies and days taught, and review the cognitive-level distribution and item totals. Make the assessment purpose explicit: **Practice / unit quiz**, **Summative Test**, or **Term Examination**.

For Term Examination, suggest the current key-stage item count from DO 015. For Summative Tests, show the half-of-Term-Examination maximum. For practice and other assessments, keep totals teacher-controlled and show a short note that the policy count recommendation is for Term Examinations. Do not hard-code a 40-item default as the universal answer.

### 2. Generate, review, and save items

Generate questions and suggested answers from the selected competencies, but label them as drafts. Keep the editable question and answer fields below the TOS preview. Make teacher review explicit: check accuracy, age appropriateness, coverage, item difficulty, wording, accommodations, and consistency between each question and the blueprint. Saving/autosaving a TOS preserves the teacher's draft; it does not make the test final or share it.

### 3. Give teachers distinct export actions

Add a **Prepare materials** action on the TOS page with clear options:

| Output | Included | Excluded |
|---|---|---|
| TOS blueprint | School/test details, covered competencies, days, item distribution, totals | Suggested answers |
| Learner question paper | Directions, question text, choices, name/date fields, points if desired | Suggested answers, answer key, teacher-only notes |
| Teacher answer key | Question numbers, suggested answers, scoring notes/rubrics | Learner-response controls |

Offer Word export for editing and print/PDF for direct printing. Keep the answer-key action separate and visibly marked **Teacher copy**. Never include answer fields in learner-facing files or learner screens.

### 4. Optional online delivery

For teachers who want learners to take the assessment in the portal, provide **Prepare learner assignment** from the TOS page. Open a focused dialog or embedded step that keeps the selected TOS, title, term, and draft questions in context; let the teacher choose a class and due date; show a learner-view preview; and require a final explicit **Publish to learners** action. Saving as a draft or exporting a Word file must never publish automatically.

The existing assessment builder is the best foundation because it already links a TOS, copies its question drafts, assigns classes, and distinguishes draft from published status. The integration should open that builder with the TOS preselected or embed the minimum required delivery choices in the TOS flow. It should not return teachers to the broad Activities page without preserving the TOS context.

### 5. Use results to improve teaching and items

After an assessment is administered, the TOS and responses can support item analysis and competency-level review. The PPST resource package describes item analysis as examining responses to assess item quality and identify areas needing improvement. A later improvement can pass published-assessment responses into the existing TOS item-analysis workflow automatically, reducing manual score entry and connecting the blueprint to follow-up instruction.

## Phased implementation

### Phase A — TOS-page review and export (implemented)

- Keep generated questions and answers below the TOS preview (implemented in this change).
- **Download TOS**, **Question paper**, and **Answer key** actions are grouped in the Prepare materials dialog.
- Word-compatible `.doc` output and print/PDF views use explicit blueprint, learner, and teacher modes.
- Export remains independent from publishing.

### Phase B — Optional learner delivery (baseline implemented)

- The targeted composer opens with the saved TOS selected, its approved lesson plan selected, and draft questions plus suggested answers copied into teacher-only fields.
- The teacher reviews the learner preview and must choose at least one class before publishing from this TOS flow.
- Existing online-delivery prerequisites still apply: roster migration, school-head-approved lesson, saved slide deck, and no matching question type. Confirm whether the slide-deck prerequisite is genuinely needed for assessments that do not use lesson slides.
- Adding an explicit assessment purpose/type to the TOS and prefilling it is still a follow-up task.

### Phase C — Results and item analysis

- Connect submitted learner responses to the saved TOS and question-to-competency mapping.
- Show item-level and competency-level results after the assessment closes.
- Use results to identify questions to revise and competencies needing reteaching; do not treat the TOS or one test as a complete measure of learner achievement.

## Acceptance criteria

- [x] Generated questions and answers appear in the right column below the TOS preview and remain editable/autosaved.
- [x] The learner paper renderer never reads or prints suggested answers or answer keys.
- [x] The answer key is a separate teacher-authenticated output.
- [x] TOS export, learner-paper export, and answer-key export are separate actions with clear labels.
- [x] Export actions do not publish an assessment or send learner notifications.
- [x] Online delivery preserves the selected TOS and items, previews the learner view, and requires a class plus explicit publication.
- [ ] Add assessment purpose/type and policy-aware item-count guidance in the TOS builder.
- [ ] Connect online assessment responses to TOS item analysis.
- Term Examination and Summative Test item-count guidance follows DO 015, s. 2026; other assessment purposes remain configurable.

## Sources

- [DepEd Order No. 015, s. 2026 — official DepEd issuance page](https://www.deped.gov.ph/2026/06/04/june-4-2026-do-015-s-2026-revised-guidelines-on-classroom-assessment-grading-system-and-awards-and-recognition-for-the-k-to-12-basic-education-program/)
- [Full order text, including Term Examination and Summative Test provisions](https://depedtagbilaran.org/wp-content/uploads/2026/06/DM-NO.-416-s.-2026-REVISED-GUIDELINES-ON-CLASSROOM-ASSESSMENT-GRADING-SYSTEM-AND-AWARDS-AND-RECOGNITION-FOR-THE-K-TO-12-BASIC-EDUCATION-PROGRAM.pdf)
- [DepEd Teacher Education Council PPST Resource Package, Module 11](https://tec.deped.gov.ph/wp-content/uploads/2020/09/PPST.RP_Module-11.pdf#page=23)
- [DepEd Teacher Education Council PPST Resource Package, Module 10](https://tec.deped.gov.ph/wp-content/uploads/2020/09/PPST.RP_Module-10.pdf#page=30)

