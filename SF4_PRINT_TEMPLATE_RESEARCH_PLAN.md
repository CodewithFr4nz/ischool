# SF4 Print Template Research and Plan

**Reviewed:** November 16, 2026  
**Scope:** Research the current School Form 4 (SF4) printable format and plan how to apply it to the School Head dashboard. This document does not change the dashboard.

## Finding

“S4” in this project refers to **SF4 — Monthly Learner’s Movement and Attendance**. The School Head dashboard already has an SF4 consolidation page and a **Print / Save PDF** action. Its current print is an iSchool summary, not a confirmed current LIS/DepEd template.

I did not find a current, publicly downloadable blank SF4 template that can be verified as the correct version for this school and reporting year. DepEd Order No. 4, s. 2014 says forms SF1–SF6 are available through LIS and described downloadable Excel files as an interim arrangement until LIS/HRIS were operational. The LIS support page currently says official school forms are available to schools exclusively through LIS. A 2026 division checking memo also identifies LIS-generated SF4 forms for checking. These sources support using an authorized LIS-generated sample as the template of record; the division memo is local guidance and does not establish Southern Leyte’s exact process.

Older public examples are useful for understanding the form’s history, but not as the approved current print template. The DepEd-hosted 2014 order describes the standard SF4; an SDO-hosted blank PDF shows the familiar school identity fields, class rows, M/F/Total columns, movement categories, and School Head sign-off. A 2021 form example includes temporary pandemic-era fields and should not be copied unless current guidance explicitly requires them. Public searching did not locate a newer Southern Leyte-specific template or instruction; a copy may still be available through LIS or the local SDO.

## Sources

- [DepEd Order No. 4, s. 2014](https://www.deped.gov.ph/wp-content/uploads/2014/01/DO_S2014_04.pdf) — establishes SF4’s name and the original field/form context; its Excel-template note is explicitly interim.
- [DepEd Order No. 58, s. 2017](https://www.deped.gov.ph/wp-content/uploads/2018/10/DO_s2017_058.pdf) — adds SHS forms and SF4-SHS role context.
- [LIS Support page](https://support.lis.deped.gov.ph/support/) — current warning that official school forms are exclusively available to schools through LIS; consult an authorized school account or Division Planning Officer.
- [DepEd Ozamiz City Division Memorandum No. 106, s. 2026](https://ozamiz.deped.gov.ph/wp-content/uploads/2026/02/DM-106-S.-2026.pdf) — division-level example stating that LIS-generated SF4 forms are included in school-form checking. Confirm the corresponding current Southern Leyte process locally.
- [Public SDO-hosted blank SF4 PDF](https://catanduanes.deped.gov.ph/files/SF4-Monthly-Learner-s-Movement-and-Attendance.pdf) — historical layout reference only, not confirmed current for this school.
- [DepEd Memorandum No. 014, s. 2021](https://www.deped.gov.ph/wp-content/uploads/2021/03/DM_s2021_014.pdf) — temporary 2020–2021 school-form changes; do not use as the current template by default.

## What the dashboard prints today

Relevant files are [includes/school_head_sf4_view.php](includes/school_head_sf4_view.php), [includes/school_head_sf4.php](includes/school_head_sf4.php), and [assets/css/school-head-sf4.css](assets/css/school-head-sf4.css).

- The page calls `window.print()` and currently sets print paper to A3 landscape.
- The summary table shows class/section/adviser, registered learners, average daily attendance and attendance percentage, and monthly plus cumulative counts for dropped out, transferred out, and transferred in.
- The current screen does not reproduce the full historical form grid or grade-level/school subtotal rows, and it does not provide a School Head signature block.
- The screen identifies the report as an internal preparation copy, but print CSS hides that notice. The print output therefore needs a visible internal-copy label until and unless the authorized LIS workflow generates the official form.
- Attendance is recalculated from current iSchool SF2 preparation data, and the movement counts are entered as class-level aggregates. The page does not yet freeze a month-end snapshot. These limits must be reconciled against an authorized sample before the printout is treated as complete.

## Plan before applying a template

1. **Obtain the authoritative sample.** Ask the School Head or school LIS/EBEIS administrator to download a blank or anonymized current SF4 from the authorized LIS account for the relevant school year and level. Do not request or handle their LIS password. If the correct form is not available there, request the current blank form and written print/submission instructions from the Schools Division of Southern Leyte Planning Officer.
2. **Confirm the applicable variant and rules.** Record whether the school needs ES/JHS SF4, SF4-SHS, or both; the current reporting cadence; movement categories; formulas; school identity fields; roll-up rows; signature blocks; required paper orientation/size; and submission destination. Preserve the source title, version/date, and approving office in this plan.
3. **Compare fields to iSchool data.** Build a field-by-field map from the authorized form to School ID/name, school year/month, grade/section/adviser, SF2 attendance, enrollment, and each movement count. Mark every unavailable or manually verified field. Confirm treatment of tardy marks, sex totals, empty values, totals, and incomplete data with the local instructions instead of guessing.
4. **Set the print boundary.** Decide whether the dashboard should create a clearly labeled internal preparation copy matching the authorized layout or only provide a reconciliation summary alongside a link/instruction to generate the official report in LIS. Do not label an iSchool-generated document official, LIS-generated, DepEd-approved, or submitted. Keep the internal-copy notice on printed/PDF output.
5. **Implement only after the source is confirmed.** Add a dedicated print view or print-only layout to the School Head SF4 page; preserve the interactive dashboard for editing. Include the required headings, school identity, report month/year, row groupings, totals, sign-off area if required, and page headers/footers. Choose paper size and scaling from the authorized sample and a readable print preview.
6. **Review the concrete output with the school.** Compare a sample PDF/print preview against the provided LIS form, including a full school, multiple pages, incomplete rows, and no-class data. Resolve any layout or calculation mismatch before enabling it for normal use. Keep any remaining gap visible in the dashboard and deployment notes.

## Implementation gate

Do not apply a purported official template based only on the public 2014 or pandemic-era examples. The next required input is a current blank/anonymized LIS-generated SF4 or written current Southern Leyte instructions. Once that source is available, the field map and print layout can be finalized before code changes begin.
