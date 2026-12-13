# Teacher Partial Features Completion Plan

**Status:** Implementation in place; SF2 migration applied to the local `ischool_portal` database on 2026-11-16. Other deployments still need the migration.  
**Scope:** Complete the teacher-facing areas previously identified as partial: assessments, SF2 attendance reporting, Class Record, SF9/SF10 working copies, research and school project proposals, and authored school documents.

## Compliance and product boundary

DepEd's LIS support page says official school forms are available through LIS and warns that unauthorized electronic school forms may be invalid. iSchool must therefore label its SF2/SF9/SF10 views as internal preparation copies, not official records, and must direct teachers to validate and finalize the official record in LIS. Use the current form/data definitions as guidance; do not represent a locally generated export as LIS-issued or DepEd-approved.

Current official guidance and source notes:

- DepEd LIS Support Page: school-form downloads and notice on official forms — <https://support.lis.deped.gov.ph/support/index.html>
- DepEd DO 14, s. 2021 enclosure: SF2 daily attendance and monthly attendance calculations — <https://www.deped.gov.ph/wp-content/uploads/2021/03/DM_s2021_014.pdf>
- DepEd E-Class Record Templates and DO 8, s. 2015 computation note — <https://www.deped.gov.ph/alternative-learning-system/resources/downloads/e-class-record-templates/>
- DepEd DO 20, s. 2026: modified ECR and SF10 for Strengthened SHS pilot implementers — <https://www.deped.gov.ph/2026/03/13/march-13-2026-dm-020-s-2026-modified-electronic-class-record-and-school-form-10-for-strengthened-senior-high-school-pilot-implementers-in-school-year-2025-2026/>

Templates and grading rules differ by grade band, curriculum, and current school year. Each output must identify the school year and grade band and must expose missing source data instead of fabricating it.

## Workstreams

1. **Assessment authoring and delivery**
   - Make formative, summative, pre-test, and post-test intents explicit and configurable.
   - Support reviewed AI drafts, answer keys/rubrics, printable teacher/learner copies, and clear draft/published states.
   - Keep score recording auditable; do not imply automatic learner submissions or grading unless a complete learner response workflow exists.

2. **Monthly attendance and SF2 preparation**
   - Add a learner-by-school-day attendance record suited to monthly homeroom/advisory reporting; subject-session attendance remains a separate workflow.
   - Capture the enrollment and learner-movement inputs needed for a monthly report, compute monthly totals from recorded school days, and show gaps explicitly.
   - Provide print/CSV preparation output with an internal-copy disclaimer and LIS handoff.

3. **Class Record**
   - Improve term-grade completeness, component weighting, and validation using the appropriate grade-level rules already represented in the app.
   - Provide reproducible print and CSV outputs with school-year, class, subject, and period context.
   - Do not reproduce or label a locally authored workbook as the official DepEd ECR.

4. **SF9 and SF10 preparation copies**
   - Consolidate available saved grades, attendance, class/learner identity, and school-year data into print-ready internal copies.
   - Add a source-data completeness checklist; never calculate from missing records or imply the portal copy is an official LIS form.
   - Keep SF10 historical records limited to verified history in iSchool and make missing prior-school/transfer data visible.

5. **Research and school project proposals**
   - Retain separate research and SIP/AIP project structures and the current school review lifecycle.
   - Add optional AI drafting of selected fields using teacher-supplied context, with human review and a clear AI-draft label.
   - Add editable/downloadable proposal packages and attachment checklists; leave official SDO/Region submission to the applicable call and channel.

6. **Other teaching and school documents**
   - Extend the existing upload/share library with an authoring workspace for common school/teaching documents.
   - Make templates, audience/access, editable content, Word/print output, and library save/share actions explicit.
   - Keep generated drafts distinct from approved policy or official forms.

7. **Deployment readiness**
   - Document all required database migrations and make unavailable workflows show an actionable setup state.
   - Check API-key and external-service prerequisites for AI features in their UI.

## Current implementation status

| Area | iSchool capability now present or added | Remaining boundary / deployment work |
|---|---|---|
| Lesson plans and slide decks | Existing lesson generator includes class-readiness context; saved presentation storyboards persist in the browser and can be exported as PowerPoint. | Teachers still review AI output and confirm curriculum fit before use. |
| Formative and summative tests | Builder offers Formative and Summative phases alongside practice and pre/post tests. Saved assessments have learner-copy and teacher answer-key print views. | No learner response/submission portal or automatic grading workflow is claimed. Apply the assessment-phase and teacher assessment-options migrations where missing. |
| Table of Specifications and item analysis | Existing TOS builder, assessment linkage, and test-item analysis are available in the teacher tools. | Continue checking source data and interpretation before changing instruction. |
| SF2 attendance | Added a monthly school-day ledger, learner mark audit trail, enrollment inputs, provisional monthly summaries, CSV export, and print/PDF view. | Apply `migrate_teacher_attendance_workflow.sql`, `migrate_teacher_sf1_classes.sql`, then `migrate_teacher_sf2_monthly_attendance.sql`. Verify the school's roster and calendar; finish official reporting in LIS. |
| Class Record | Existing term scorebook, component weighting profiles, class score entry, CSV, and print; now identified as an internal teacher scorebook. | It is not represented as the official DepEd E-Class Record. Verify the applicable ECR template and grading rules for each curriculum and year. |
| SF9 / SF10 | Existing print-ready internal working copies display available grades, learner identity fields, and saved attendance context, with missing data and LIS handoff called out. | No automatic conversion from component scores, complete historical transfer record, or official LIS output. Verify source records and use current LIS forms. |
| Research / school project proposals | Existing review lifecycle plus optional Gemini drafting and an editable Word-compatible review copy. | Teacher supplies evidence, checks citations and content, and follows the current SDO/Region submission call. |
| Other school documents | Added editable AI-assisted drafting, RTF download, print, and private document-library save. | Drafts are not approved policy or official forms. Review before sharing. |

### Deployment checklist for the new pieces

1. Apply the existing assessment phase migration and teacher assessment-options migration if they have not been applied.
2. Apply the attendance workflow migration and SF1 class-roster migration before `migrate_teacher_sf2_monthly_attendance.sql`.
3. Confirm Gemini access in the teacher's browser before using AI drafting. The key remains in browser storage; prompts should contain only appropriate, non-sensitive details.
4. Do not label SF2, SF9, SF10, or the class scorebook as official or LIS-submitted. Teachers must verify and finalize official forms in LIS.

## Completion standard

A workstream is complete when its teacher flow can create/edit/save the intended artifact, export or print it where appropriate, identify missing inputs and review requirements, preserve access control, and clearly distinguish internal drafts from official or approved records. Database migrations and external configuration are listed for deployment. No AI-generated educational, assessment, or proposal content is treated as authoritative without teacher review.
