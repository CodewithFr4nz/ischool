# Teacher Subject Setup Page: UI Renovation Plan

## Purpose

Make the selected class page in Teacher Dashboard Subject Setup easier to scan and use. The page should clearly identify the class, give the teacher one primary way to create a subject, make existing subjects easy to find, and keep class-specific actions visually distinct.

This plan covers the page design and presentation. The dashboard shell, navigation, subject data model, and existing form behavior are outside its scope.

## Current direction

- Keep the class breadcrumb and class identity header.
- Keep one prominent **Create a new subject** form for the selected class.
- Omit the **Add existing subjects** panel from this page, following the user's direction.
- Keep section search and the assigned subject cards below the form.
- Preserve existing create, search, subject-menu, class-record, assessment, and remove-from-section behavior.

## Design goals

1. Make the selected class and school year obvious at a glance.
2. Give the create form a narrow left column and keep the subject directory visible in a larger right column.
3. Make search a clear, single-row tool on desktop and an orderly stacked control on small screens.
4. Present assigned subjects as distinct, readable cards in a compact four-column grid on wide screens, with fewer columns as the screen narrows.
5. Use consistent spacing, typography, color, focus states, and empty-state treatment across the page.

## Proposed page structure

### 1. Breadcrumb and class header

- Place a compact breadcrumb at the top of the content card: Subjects, school year, and class name.
- Pair the class title with a simple learning-area icon.
- Show the school year, learner count, and subject count as secondary metadata.
- Keep **All sections** as a visible, compact navigation action aligned with the header.
- Allow the title and metadata to wrap cleanly on narrow screens.

### 2. Create subject form

- Make this the only setup card above the subject list.
- Use a clear heading and short description, then labeled subject-name and optional-description fields.
- Keep the green create button prominent and full-width within the form.
- Keep the create form in a compact left column on wide screens so fields remain easy to scan. Stack it above the subject directory on narrower screens.
- Keep the assessment-type helper text below the button in a quieter style.
- Preserve field values and validation feedback after a rejected submission.

### 3. Search

- Place the search row at the top of the subject directory in the right column, above the assigned subjects.
- Keep the search label, input, and submit button on one aligned row on desktop.
- Let the input take the available width while keeping the button a stable size.
- On mobile, put the label above the input and keep the button beside or immediately below the input, depending on available width.
- Show **Clear** only when a query is active.

### 4. Assigned subjects

- Place the subject directory in the right column and show four subject cards per row on wide screens.
- Use consistent card widths, spacing, and alignment; reduce the column count on medium and small screens.
- Each card should show the subject name first, followed by its description state, assessment-type count and chips, and a clearly placed menu.
- Keep **Remove from this section** visually secondary to the subject's primary management actions.
- Preserve the distinction between removing a subject from this class and deleting the subject itself.
- Avoid excessive empty space inside short cards while keeping card heights aligned within each row.

### 5. Empty and search states

- For a class with no subjects, show one calm, centered empty state with an illustration, a short heading, and a direct sentence explaining that a subject can be created above.
- For a search with no matches, use a smaller empty state with a suggestion to change or clear the query.
- Keep empty-state illustrations decorative and hidden from assistive technology when the adjacent text already explains the state.

## Visual system

- **Surface:** white content card on the existing pale dashboard background.
- **Primary text:** deep navy for headings and subject names.
- **Secondary text:** muted blue-gray for counts, descriptions, and helper copy.
- **Actions:** blue for navigation/search; green for creating a subject; muted red only for removal.
- **Corners:** use a consistent medium radius for fields and buttons, with a slightly larger radius for panels and cards.
- **Typography:** use the dashboard's existing Manrope heading and DM Sans body font system. Keep labels and helper text large enough to remain legible at normal zoom.
- **Icons:** use simple line icons at consistent sizes; do not let icons replace visible labels.
- **Focus:** provide a visible keyboard focus ring on links, buttons, menus, and form controls.
- **Motion:** keep hover movement subtle and avoid motion that is required to understand an action.

## Responsive behavior

- **Wide screens:** place the narrower create form on the left and a four-column subject directory on the right.
- **Medium screens:** stack the create form above the directory and reduce the subject grid to three or two columns.
- **Small screens:** keep the create form first, then the search and one-column subject list; make each section full-width and prevent labels, buttons, or menus from clipping.
- Ensure long class names, subject names, descriptions, and assessment labels wrap or truncate with a clear way to access the full text.

## Implementation sequence

1. Confirm the page states to cover: empty class, class with subjects, active search, no search results, validation error, and narrow viewport.
2. Refine the selected-class markup into clear header, create-form, search, subject-list, and empty-state sections while preserving form names, IDs, hidden fields, and handlers.
3. Scope visual styles to the selected-class directory so the class-list and all-subject views retain their own layouts.
4. Add responsive rules for the header, create form, search row, subject grid, and menus.
5. Review keyboard focus, label associations, contrast, text wrapping, and the distinction between remove and delete actions.
6. Compare the rendered page at desktop and mobile widths against the acceptance criteria below and adjust spacing or wrapping issues.

## Acceptance criteria

- The class name, school year, learner count, and subject count are readable without opening another panel.
- The page has one clear create-subject form and no empty Add existing subjects panel.
- The create form is a narrower left column on wide screens and stacks above the directory on smaller screens.
- The subject directory occupies the right column on wide screens and displays four cards per row.
- The search input and button align as a single desktop row and do not overlap or wrap unexpectedly.
- Assigned subject cards remain readable at desktop, tablet, and mobile widths.
- Empty classes and unmatched searches have distinct, useful messages.
- Existing create, search, menu, class-record, assessment, remove, and delete safeguards continue to work.
- All interactive elements are usable by keyboard and have visible focus styles.

## Out of scope

- Changing the class/subject relationship or migrating subject data.
- Changing assessment types, scorebook logic, or learner access rules.
- Adding a new assignment flow for existing subjects to this selected-class page.
- Redesigning the global teacher dashboard header, sidebar, or other dashboard pages.
