# Teacher SF1 Roster UI Renovation Plan

## Goal

Make the teacher's SF1 roster screen feel like one clear workspace: the selected class and its learners stay in focus, while uploading an SF1 register is available when needed without taking up space at the bottom of the page.

**Scope:** The teacher dashboard page reached from **CLASSROOM TOOLS**. This plan covers the class roster, SF1 upload entry point, and their relationship to the separate Student accounts page. It does not call for a database or import-rule change.

## What makes the current screen feel crowded

- The page heading currently combines **Saved drafts**, **View students**, and **New class**.
- The selected-class area adds **Add learner**, **Import from Excel**, **Class details**, **Export SF1**, **Print SF1**, and **Delete class** as visible buttons.
- The complete **Import an SF1 school register** panel is rendered below the roster, so the main task and an occasional task compete for attention.
- Saved drafts are exposed in more than one place: as a roster dialog and as a list in the upload panel.
- The roster table itself is useful and focused, but the controls above it make it hard to see what action should come first.

The preview step is already a modal. The upload step can open as a modal and continue to the existing preview flow after the workbook is submitted.

**Preserve the imported-learner preview table as it is.** The preview table and its current review/edit flow are already correct and must not be removed, replaced, or redesigned as part of this renovation. Changes are limited to the roster page and the upload entry point.

## Proposed page structure

Rename the page heading to **Class roster** and identify the document type in its subtitle: “Manage your class list for School Form 1 (SF1), SF2, the Class Record, SF9, and SF10.”

```text
Class roster                                           [Import SF1] [Add learner]
Manage your class list for School Form 1 and related records.

[School year / Grade / Section selector]  [+ New class]  [More actions ▾]

Grade 8 · Sampaguita                         32 learners
School year 2026–2027 · 18 male · 14 female

Learners                                             [Search name or LRN]
┌─────┬─────────────────────┬────────────┬───────┬────────────┐
│ #   │ Learner name        │ LRN        │ Sex   │ Birth date │
└─────┴─────────────────────┴────────────┴───────┴────────────┘
Privacy note
```

### Actions and hierarchy

- **Import SF1** is the primary action. It opens the SF1 upload dialog for the selected class.
- **Add learner** is the secondary action and opens the existing add-learner dialog.
- Keep the class selector visible. Put **New class** beside it as a quiet action; make it the main action in the no-class empty state.
- Move **Class details**, **Export SF1**, **Print SF1**, and **Delete class** into one clearly labeled **More actions** menu. Keep Delete visually separated and styled as destructive within that menu.
- Show **Saved drafts** once, inside the import dialog as a compact “Continue saved draft (n)” link or button that opens the existing saved-drafts dialog. Remove the duplicate saved-draft list from the upload surface.
- Rename **View students** to **Student accounts** and treat it as a secondary navigation link. The roster is the learner list for the selected class; Student accounts is the wider list of active learner accounts and their editable SF1 profiles.

## SF1 import dialog

Open a native modal dialog from **Import SF1**. It should contain the current workbook upload form and preserve its existing server-side behavior.

- Title: **Import SF1 school register**. Show the selected class name and school year so teachers know where the roster will go.
- Keep the `.xlsx` drop zone, browse control, selected filename, and concise instructions that the importer uses the School Form 1 worksheet and learner rows 10–27.
- Keep grade and section fields only where the current flow needs them for an import without a selected class. For an existing selected class, show the destination class as read-only context instead of presenting duplicate editable class details.
- Collapse the long list of imported fields behind a short **What will be imported?** disclosure. Keep the data-privacy reminder concise and visible before review/save.
- Primary button: **Review learner list**. Secondary button: **Cancel**. Submitting continues to the existing full-screen preview modal, where teachers review and correct imported learner details before saving.
- Keep the existing imported-learner preview table unchanged, including its columns, learner rows, editing controls, pagination, and review/save behavior. Do not substitute the roster table for it or remove this preview step.
- Keep validation/recovery messages in the import flow and retain the selected class context. Do not silently import directly from the upload dialog.
- Opening and closing the dialog should preserve the page scroll position and return keyboard focus to **Import SF1**. Escape closes the dialog; all fields remain labeled and keyboard accessible.

## Roster refinements

- Put the selected class name, grade, section, and school year together in a compact class summary. Keep total learners prominent and make the male/female counts secondary.
- Add a lightweight **Search name or LRN** field above the table. Search should filter only the selected class roster and have a clear empty result state; it should not change which class is selected.
- Keep the existing core columns: row number, learner name, LRN, sex, and birth date. Preserve horizontal scrolling on small screens rather than hiding important learner identifiers.
- Keep the privacy note immediately below the roster.
- Empty states should explain the next useful action. With no class, offer **Create class** and **Import SF1**. With an empty selected class, offer **Import SF1** and **Add learner**.

## Visual direction

- Use one page title, one class summary, and one roster surface. Remove the second full-size import panel from the page body.
- Follow the teacher portal's existing navy and blue palette, typography, button sizing, border, and shadow tokens. Reserve the strongest color for **Import SF1** and use quiet styles for utility actions.
- Align controls to a consistent grid, use whitespace to distinguish the class selector from roster actions, and keep helper text short.
- On mobile, stack the title, class selector, and primary actions; make the import and add-learner actions easy to tap; keep the table horizontally scrollable; make the dialog fit the viewport with its own scroll area.

## Implementation sequence

1. **Simplify the roster view:** Rename the heading, reorganize class selection and actions, introduce the More actions group, clarify Student accounts, and add the compact class summary.
2. **Move upload into a dialog:** Reuse the existing upload form in a native dialog launched by **Import SF1**. Remove its inline bottom-panel rendering while preserving the same route, POST action, class ID, CSRF field, draft recovery, and preview transition. Leave the existing learner preview table and its review/edit interface unchanged.
3. **Consolidate saved drafts:** Keep one entry point and the existing draft resume/delete behavior. Remove duplicate presentation of the same drafts.
4. **Polish the roster controls:** Add class-scoped search, clear empty states, and responsive spacing/table/dialog behavior.
5. **Review the end-to-end interaction:** Check no-class, empty-class, populated-class, saved-draft, upload-error, preview, and mobile states. Confirm that the preview and final save flow behave as they do now.

## Likely files involved

- `includes/teacher_sf1_classes_view.php` — roster heading, class summary, action hierarchy, and dialog launchers.
- `dashboard.php` — current inline importer rendering and upload/preview flow integration.
- `assets/css/teacher-sf1-classes.css` — page layout, action menu, import dialog, and responsive rules.
- `assets/js/teacher-sf1-classes.js` — import-dialog open/close/focus behavior, action menu, and class-scoped search.
- `includes/teacher_sf1_preview_form.php` — preserve the existing review-and-correct stage.
- `includes/teacher_students_view.php` — align the separate page label/link with **Student accounts** if needed.

## Acceptance criteria

- The default class roster view no longer has a large import form below the learner list.
- **Import SF1** opens a modal, accepts the existing workbook format, and continues into the existing review modal.
- The existing imported-learner preview table remains present and unchanged after upload; its columns, editing, pagination, and save flow are preserved.
- The page presents no more than two always-visible roster actions: **Import SF1** and **Add learner**; class creation and utility actions are easy to find but visually secondary.
- Class, grade, section, school year, and learner count are easy to identify before taking an action.
- Saved drafts have one clear entry point, and resuming or deleting a draft still works.
- Student accounts is clearly distinct from the currently selected class roster.
- The screen works at desktop and mobile widths, and the dialog supports keyboard focus, Escape close, and readable validation messages.
- Import behavior, learner data, roster membership, and privacy handling remain intact.
