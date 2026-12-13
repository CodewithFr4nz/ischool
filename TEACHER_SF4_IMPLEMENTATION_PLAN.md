# SF4 Implementation Plan for iSchool

**Status:** School Head SF4 preparation page and schema migration are now implemented in code; the SQL migration has not been applied to the live database.
**Research checked:** November 16, 2026.
**Target:** Connect the teacher dashboard’s existing SF1 roster and monthly SF2 preparation workflow to a school-head-owned SF4 consolidation and review flow.

## 1. What SF4 is

School Form 4 is the **Monthly Learner’s Movement and Attendance Report**. It consolidates class-level enrollment, attendance, and learner movement into a school report. DepEd’s school-form definitions describe registered learners at month end, average daily attendance, attendance percentage, and monthly plus cumulative counts for learners who dropped out or transferred in/out. The standard form groups each class by grade, section, and adviser and disaggregates totals by male, female, and combined total. [DepEd Order No. 4, s. 2014](https://www.deped.gov.ph/wp-content/uploads/2014/01/DO_S2014_04.pdf)

The newer 2026 school-forms checking guidance continues to define SF4 as the monthly movement and attendance summary, with cumulative counts, and describes the School Head preparing/reviewing the SF4 from class advisers’ SF1/SF2 source records. That is a division-level memorandum, so it is useful confirmation of a current workflow but does not replace Southern Leyte’s own instructions. [DepEd Ozamiz City Division Memorandum No. 106, s. 2026](https://ozamiz.deped.gov.ph/wp-content/uploads/2026/02/DM-106-S.-2026.pdf)

### Important policy and template boundaries

- DepEd Order No. 006, s. 2025 limits teacher-accomplished forms/reports to the enumerated forms for teacher assignments. SF4 is not in its teacher form lists, while SF1 and SF2 are listed for applicable homeroom tasks. The product should not add a second, separate monthly SF4 reporting task to teachers. Teachers should maintain source roster/attendance information within existing workflows; the School Head or authorized school staff should consolidate and validate the school report. [DepEd Order No. 006, s. 2025 and Enclosures 1–3](https://www.deped.gov.ph/wp-content/uploads/DO_s2025_006.pdf)
- DepEd Order No. 58, s. 2017 explicitly assigns the SHS SF4-SHS to the School Head and describes it as a summary based on class advisers’ SF2-SHS. This is SHS-specific, so use it as supporting role guidance rather than assuming that every grade band has identical form instructions. [DepEd Order No. 58, s. 2017](https://www.deped.gov.ph/wp-content/uploads/2018/10/DO_s2017_058.pdf)
- DepEd’s 2021 pandemic adjustment changed SF4 to quarterly and replaced dropout fields with NLPA plus mortality fields for SY 2020–2021. Do not carry those temporary changes into the current product by default. Enable any changed field or schedule only after confirming the current national and Southern Leyte instructions. [DepEd Memorandum No. 014, s. 2021](https://www.deped.gov.ph/wp-content/uploads/2021/03/DM_s2021_014.pdf)
- The 2014 issuance gives a 10th-of-the-succeeding-month schedule. Local divisions may issue their own updated deadlines, form versions, and submission instructions. Before implementation is treated as production-ready, confirm the current SF4 template, fields, reporting schedule, and submission path with the Schools Division of Southern Leyte.
- An iSchool export must be labeled an **internal preparation/review copy** unless it is generated through the authorized current LIS workflow. The system must not claim that it is official, LIS-issued, DepEd-approved, or submitted to the SDO.

## 2. Existing iSchool pieces to reuse

- Teacher attendance already has an SF2 monthly preparation view, day-by-day school attendance, enrollment inputs, monthly calculations, print/CSV output, and audit records. Its migration is `database/migrate_teacher_sf2_monthly_attendance.sql`; the UI states that the output is an internal copy and directs teachers to complete the official SF2 through LIS.
- SF2 data is stored in `teacher_sf2_months`, `teacher_sf2_days`, `teacher_sf2_marks`, and `teacher_sf2_attendance_audit`. Marks are tied to a teacher-owned class and learner roster. The workflow tracks present, absent, tardy, and unrecorded entries.
- The SF1 roster flow stores classes, class membership, learners’ gender, and a per-teacher school profile. `users.school_id` exists but can be blank; current teacher classes belong to individual teacher accounts.
- The teacher dashboard currently has Attendance and SF9/SF10 under Reports. The School Head menu has no SF4 consolidation page.
- The current SF2 month record stores some enrollment values as **class totals only**, and the current roster/membership records are not a complete historical enrollment snapshot. The SF4 needs sex-disaggregated, month-end enrollment and accurate historical learner movement. These values cannot safely be reconstructed from today’s active roster alone.

## 3. Product approach

Add a teacher-facing **SF4 data readiness** panel inside Attendance, and add the actual **SF4 consolidation** workflow to the School Head dashboard. Teacher-facing readiness is informational: it shows whether the class’s approved SF1/SF2 source information is complete and flags corrections to make in the existing roster or attendance workflow. It should not ask the teacher to enter the same monthly totals again.

The School Head view will select school year and reporting month, aggregate the school’s classes, review all missing or inconsistent inputs, produce a print/download preparation copy, and record who reviewed/finalized the internal snapshot. Any locally required signatures and official LIS submission remain with the authorized process.

## 4. Data and permissions design

### School scope

1. Establish one canonical school identity using the six-digit DepEd School ID where available. Do not aggregate by similar school names.
2. Link teacher and School Head accounts to that same verified school identity. Accounts without a verified school assignment cannot enter a school-wide report.
3. Restrict teachers to their own class source data. Let the School Head (or an explicitly authorized school data role) view and consolidate only their school’s records. Subject coordinators and learners receive no SF4 access by default.

### Proposed records

- **Learner movement event ledger:** class, learner reference, event type (transferred in, transferred out, or dropped out, subject to current approved form), effective date, school year, source/destination school when applicable, evidence/reference status, recorder, verification state, and audit timestamps. Avoid free-text sensitive reasons unless the approved current form requires them. Movement events are recorded as part of the existing roster maintenance flow, not as a duplicate SF4 return.
- **Historical enrollment snapshot:** month-end learner membership and gender counts, derived from official/verified roster events and saved so later roster edits do not rewrite prior reports. Missing/unknown gender is a blocking reconciliation item, not guessed or silently included in M/F totals.
- **School SF4 report:** one record per canonical school, school year, and reporting month; status such as Draft, Needs reconciliation, Ready for review, Reviewed, and Locked snapshot; created/reviewed by and timestamp fields.
- **SF4 class rows:** an immutable or versioned snapshot of grade, section, adviser, month-end enrollment, attendance totals/rates, and movement counts by M/F/Total. Preserve the source record IDs or snapshot version so the School Head can trace each displayed total.
- **Audit log:** record movement edits, report regeneration, review, and reopening, including actor, timestamp, field/change, and reason. Do not send learner-level data to Gemini or another AI service for SF4 calculations.

The implementation should use a new additive migration after the existing teacher attendance, SF1 class, and SF2 monthly attendance migrations. It should not alter historical attendance rows or infer past transfers from an inactive roster flag.

## 5. Calculations and validation

Use the current approved SF4/LIS definitions once Southern Leyte confirms its form version. The standard 2014 data-field descriptions provide the initial calculation specification:

- **Month-end registered learners:** count of registered learners on the last reporting date, disaggregated by male/female/total. Use the dated enrollment snapshot, including verified transfers in and excluding learners who have already transferred out or left school by that cutoff.
- **Average daily attendance:** total daily attendance for the reporting month divided by the number of recorded school days, by sex and total. Source daily marks from SF2. Confirm with the current official SF2 instructions how tardy/late marks contribute to present attendance before coding the rule.
- **Attendance percentage:** average daily attendance divided by registered learners at month end, multiplied by 100, using the field definition in the current form. Never fabricate a rate when the denominator or calendar is missing; show “Needs data.” Flag a calculated value above 100% for School Head review instead of silently capping it.
- **Movement counts:** monthly and cumulative counts from the school-year start through the previous month, reporting month, and month end, by event category and M/F/Total. Prevent duplicate counting of an event; distinguish between within-school section changes and transfers to/from another school.
- **Totals:** recompute Total as Male + Female and compare it with the underlying roster/movement records. Do not use “unknown” gender as male or female; display it as an unresolved exception until corrected against the authoritative roster.
- **Reconciliation:** compare month-end enrollment and movement counts against dated SF1 roster snapshots and source SF2. Display mismatches, incomplete days, duplicate events, missing school-day calendar entries, and unverified transfer evidence before a report can be reviewed.

The 2014 order also contains some older formula wording and form details that may have been revised; therefore the above is a baseline, not permission to hardcode a possibly superseded layout. Validate formulas and field names against the current LIS template and Southern Leyte guidance first.

## 6. Proposed user flow

### Teacher dashboard

1. Teacher opens **Attendance → Monthly SF2** as today.
2. A compact status card says **“SF4 school report: source data check”**, shows the selected month, school-day completion, roster snapshot status, and missing movement/sex-data exceptions.
3. The card links directly to the source that needs correction (monthly SF2 or SF1 roster). It does not ask teachers to complete a duplicate SF4 form or sign a school-level summary.
4. When a school’s monthly source data is complete, the status becomes **Ready for School Head review**. The teacher sees that the school report is being consolidated, without learner names in the school-wide summary view.

### School Head dashboard

1. Add **SF4 Monthly Learner Movement & Attendance** under School Management/Reports.
2. School Head selects school year/month and sees a school-wide coverage summary, class rows, and an exception queue.
3. School Head reviews source references, resolves or returns data issues to the proper teacher/module, and regenerates the snapshot.
4. On review, lock a dated internal snapshot. Reopening requires a reason and creates an audit record.
5. Print/download only the reconciled summary, with school identity, reporting month/year, version/status, and a clear internal-copy disclaimer. If Southern Leyte requires a specific sheet layout, implement that layout only after obtaining the authorized template.

## 7. Implementation phases

### Phase 0 — Confirm the current Southern Leyte rules

- Obtain the current LIS SF4 output/template or written SDO/school-head instructions.
- Confirm the included movement categories, sex disaggregation, fields, current schedule, submission destination, signatories, and whether each school has separate ES/JHS/SHS formats.
- Confirm what school ID is authoritative and how teachers/school heads are linked to one school in iSchool.
- Record the approved source/version/date in the implementation notes. Treat the 2021 NLPA changes as historical unless explicitly reissued.

### Phase 1 — Prepare school-level data ownership

- Add/verify canonical school assignment for all relevant teacher and School Head accounts.
- Add auditable roster movement events and dated enrollment snapshots; ensure learner gender is validated.
- Keep the source update inside the existing roster workflow to avoid a new duplicate teacher report.

### Phase 2 — Build calculation and reconciliation layer

- Derive class-by-month attendance and learner movement from approved source records.
- Create a versioned SF4 snapshot service with missing-data and outlier checks.
- Validate output against representative official SF4/LIS records supplied by the school, including edge cases such as transfers mid-month, month-end enrollment, inactive roster learners, and missing gender.

### Phase 3 — Add the teacher readiness panel and School Head workflow

- Add the teacher status card under the existing Attendance/SF2 page.
- Add a role-protected School Head SF4 page with month selection, school-wide class aggregation, exceptions, review/reopen actions, and an audit trail.
- Reuse the dashboard shell/navigation and existing school identity settings. Keep the SF4 output separate from AI lesson-generation features.

### Phase 4 — Export, rollout, and operations

- Add print/PDF and spreadsheet export after the approved output format is confirmed.
- Label outputs “Internal preparation copy” unless an authorized LIS process directly generates them.
- Deploy the additive migration after SF1/SF2 prerequisites and verify school scoping, backup/restore, audit, and a sample school month before wider use.
- Document deployment migration order, report limitations, cutoff behavior, and the current Southern Leyte source/issuance.

## 8. Acceptance criteria

- A teacher can see SF4 data readiness from the existing attendance area and correct the existing source record without re-entering monthly SF4 totals.
- Only a School Head or explicitly authorized school data role can consolidate, review, lock, or reopen the school-wide SF4 report.
- A report cannot combine classes assigned to different school IDs or use unverified school identity.
- Every displayed count can be traced to dated enrollment, attendance, and movement source data; unresolved gaps remain visible.
- Month-end snapshots do not change when a roster is later edited; corrections produce a new audited version.
- M/F/Total calculations reconcile; duplicate movement events are prevented; learner identities are not printed in the aggregate SF4.
- No report is called official, LIS-generated, DepEd-approved, or submitted unless that status is actually provided by the authorized LIS workflow.
- The form layout, formulas, categories, and deadline match the current confirmed Southern Leyte instruction set before production release.

## 9. Research references

- [DepEd Order No. 4, s. 2014 — modified school forms; SF4 scope, fields, formulas, and baseline schedule](https://www.deped.gov.ph/wp-content/uploads/2014/01/DO_S2014_04.pdf)
- [DepEd Order No. 58, s. 2017 — School Form 4-SHS role and source workflow](https://www.deped.gov.ph/wp-content/uploads/2018/10/DO_s2017_058.pdf)
- [DepEd Order No. 006, s. 2025 — streamlining teacher-accomplished forms, Enclosures 1–3](https://www.deped.gov.ph/wp-content/uploads/DO_s2025_006.pdf)
- [DepEd Memorandum No. 014, s. 2021 — temporary school-form adjustments for SY 2020–2021](https://www.deped.gov.ph/wp-content/uploads/2021/03/DM_s2021_014.pdf)
- [DepEd Ozamiz City Division Memorandum No. 106, s. 2026 — current division-level school-form checking guidance and role examples](https://ozamiz.deped.gov.ph/wp-content/uploads/2026/02/DM-106-S.-2026.pdf)

## 10. Current implementation state

- Added **SF4 consolidation** to School Head navigation and dashboard quick actions.
- Added a School Head-only page that scopes teacher classes by the School Head account’s `school_id`, summarizes present/tardy daily marks from the internal SF2 ledger, and accepts verified sex-disaggregated enrollment and movement counts.
- Added validation that each movement end-of-month cumulative count equals the previous cumulative count plus the current month. Changes are audit-logged.
- The current first version stores School Head-entered monthly aggregate counts, not a learner-by-learner movement-event ledger or a historical SF1 enrollment snapshot. The School Head must verify these figures against current official records; future automation should wait until Southern Leyte confirms its exact source workflow.
- Attendance is recalculated from current SF2 records whenever the page loads; there is no month-end lock or frozen snapshot yet, so later SF2 edits can change a previously viewed month.
- Replaced the dense editable grid with a school-wide summary table. Each class row opens a four-step editor for enrollment, dropouts, transfers out, and transfers in; Male/Female inputs show live totals, and saving validates the completed steps together.
- Added print / Save PDF output with an internal-copy label; this is not an LIS submission or official DepEd form.
- Apply `database/migrate_school_head_sf4.sql` after the teacher attendance workflow, SF1 class, and SF2 monthly attendance migrations before using the page. No migration was run as part of this change.
- Southern Leyte’s current form layout, reporting schedule, local submission process, and formulas still need confirmation before treating the output as production-ready.
