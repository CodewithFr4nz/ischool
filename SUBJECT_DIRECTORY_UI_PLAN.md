# Teacher Subject Directory UI Plan

## Goal

Replace the teacher's long, flat Subject setup list with a directory organized around the teacher's created classes and sections. For example, a teacher with three sections and ten subjects per section should see three clear section directories, then the ten subjects inside the selected directory.

**Scope assumption:** This plan is for the teacher's Subject setup page (`teacher_subjects.php`), not the public-facing portal homepage.

## Current state and why it gets hard to use

- Subject setup currently shows one **Add a subject** form followed by one flat list of every subject.
- Each row shows grade/section tags and assessment-type tags, with an inline edit form. Adding a subject asks for one section; adding more sections later requires editing the subject and using a multi-select control.
- The underlying subject is already shared per teacher: `teacher_subjects` has a unique teacher/name pair. Section membership is stored separately in `teacher_subject_sections`.
- `teacher_subject_sections` stores grade and section text, but not a class ID or school year. Two classes named Grade 3 / Section A in different school years therefore cannot be distinguished by that mapping.
- The system already has `teacher_classes` as the created class/section records, and `teacher_class_subjects` as an exact class-to-subject link used by attendance. This is a good basis for directories, but other pages also read the older grade/section mapping and need a compatibility plan.

## Proposed navigation and layout

### Directory landing page

Make **Subjects** open a directory index instead of the full subject list.

```text
Subjects                                              [+ New class]
[School year: 2026–2027 ▼] [Search sections or subjects...]

Grade 3
┌ Section A ───────────────────┐  ┌ Section B ───────────────────┐
│ 10 subjects · 28 learners    │  │ 10 subjects · 26 learners    │
│ Math · English · Science ... │  │ Math · English · Science ... │
│ Open section →               │  │ Open section →               │
└──────────────────────────────┘  └──────────────────────────────┘

Grade 4
┌ Section A ───────────────────┐
│ 10 subjects · 30 learners    │
│ Math · English · Science ... │
│ Open section →               │
└──────────────────────────────┘
```

- Build the directory from the teacher's existing classes. Creating a class in **Import SF1 roster** should make its directory appear automatically; do not create a second, unrelated class record just for Subject setup.
- Group cards by school year, then grade. Show section name, subject count, active learner count, and a short preview of subject names. Use `+7 more` style text rather than putting all ten subjects on the card.
- Provide a school-year selector, search across section and subject names, and a useful empty state with a link to create a class or import a roster.
- Keep classes with no subjects visible so the teacher can find and fill them. Put classes with no school year under a clearly labeled **School year not set** group until the teacher assigns a year.

### Section directory

Clicking a section card opens a focused view with breadcrumbs, such as **Subjects / 2026–2027 / Grade 3 / Section A**.

- Show the section name, grade, school year, learner count, subject count, and a search field limited to this section.
- Show each assigned subject once as a card or compact row. Include subject name, description, assessment-type count, and the main action to open/manage it.
- Put **Add existing subject** and **Create new subject** at the top. Allow several existing subjects to be selected and added in one action.
- If the same learning area is used in other sections, **Add existing subject** links that same subject into this section. It should not create a duplicate subject record.
- Provide **Remove from this section** as an unlink action. Keep a separate, deliberate delete action for deleting a subject itself, and retain the current protection when saved records or class links depend on it.
- A subject detail panel can contain description, assessment types, assigned sections, and shortcuts into Class Record and assessment tools. Do not put every edit form on the directory landing page.

## Data and compatibility plan

Use a stable class record as the directory identity:

- Directory = one teacher-owned `teacher_classes.id` (class/section plus school year).
- Subject = one teacher-owned `teacher_subjects.id`, reusable in multiple directories.
- Assignment = the exact class/subject relationship in `teacher_class_subjects`.

This reuses the class/subject table already used by Attendance and distinguishes two same-named sections across different school years. It also fits the desired behavior: one subject can appear in multiple section directories without being duplicated.

Before switching existing data, handle the legacy `teacher_subject_sections` assignments carefully:

1. For each legacy subject-to-grade/section assignment, find matching class records owned by that teacher.
2. If there is exactly one matching class, it can be linked automatically.
3. If several school years match, do not silently link every year. Show the teacher a one-time review list to choose the correct class or classes.
4. Keep the legacy mapping readable during rollout. Update learner Subjects, scorebook, assessment filters, and other readers to prefer exact class links, with a temporary legacy fallback where needed.
5. Remove or stop writing the legacy mapping only after those pages read the class-specific assignment correctly and migrated records have been checked.

The relationship table is part of the attendance workflow schema, so the directory must check that schema is installed and show a clear setup message if it is not.

## Implementation phases

### Phase 1: Confirm behavior and design

- Confirm the directory is teacher-owned and a class created from SF1 becomes the directory.
- Confirm whether a subject may be assigned to several sections. This plan assumes yes and preserves one canonical subject per teacher.
- Finalize section cards, search, school-year filtering, and the section detail layout before changing data writes.

### Phase 2: Class-specific assignment support

- Add the safe legacy-assignment review/backfill described above.
- Make adding/removing a subject from a directory write `teacher_class_subjects` using the selected class ID.
- Ensure classes created through Attendance either inherit the correct school year or remain clearly marked **School year not set** until completed.

### Phase 3: Build the directory UI

- Replace the flat default Subject setup view with the school-year and section directory index.
- Add the section detail view and its subject cards.
- Add existing/create subject flows, bulk assignment, remove-from-section, subject search, and empty states.
- Keep an **All subjects** view for teachers who want a complete inventory or have legacy subjects not yet assigned to a class.

### Phase 4: Connect and review related pages

- Update subject setup, learner Subjects, Attendance, Class Record, assessment selection, and score-type section filters to use the exact class relationship consistently.
- Keep the existing subject names, descriptions, scores, assessments, attendance history, and learner memberships intact.
- Verify that a subject linked to one section does not appear in another section or learner account unless it is assigned there.

## Acceptance criteria

- With three classes/sections and ten subjects assigned to each, the landing page shows three section directories with ten subjects each, rather than one mixed list of thirty placements.
- Opening a section shows only the subjects assigned to that class and school year.
- Assigning one existing subject to a second section reuses the subject; it does not create a duplicate subject name or duplicate score types.
- Two same-named sections in different school years appear as distinct directories and can have different subject assignments.
- Search finds both a section and a subject, and school-year filtering keeps results within the selected year.
- Empty sections, sections with many subjects, and classes awaiting a school-year assignment have clear states and actions.
- Existing saved records and learner subject visibility remain available after rollout.

## Suggested manual review after implementation

Use test data for three sections with ten subjects each. Add one shared subject to two sections, one section-specific subject, and one class with no subjects. Include the same grade/section name in two school years. Then check the directory counts, subject reuse, filtering, learner Subjects list, attendance class linking, scorebook, and assessment type options. Confirm that removing a subject from one directory does not delete its saved records or remove it from the other section.
