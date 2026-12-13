# Learner Dashboard Subject Icons: Research and Plan

## Goal

When a teacher adds a subject and assigns it to a learner’s class, show the subject on the learner dashboard with a recognizable icon and color selected from the subject name. Keep a generic learning icon for names that do not match a known subject category.

## Current behavior

- The learner dashboard loads the learner’s subjects through `learner_subjects_for()` in `includes/learner_subjects_data.php`.
- A subject appears for a learner when it is assigned to the learner’s active class enrollment. The query supports the newer exact class-to-subject links and the older grade/section assignment records.
- The teacher’s class-directory flow creates the subject record and links it to the selected class in `teacher_subject_directory_create()` in `includes/teacher_subject_directory.php`.
- The mobile home card in `dashboard.php` iterates over the first five returned subjects. Each tile selects its icon category by checking for a few English substrings in the subject name.
- Mathematics, Science, Social Studies, and MAPEH have distinct inline SVG drawings on that home card. English and any other unmatched subject currently use the generic open-book SVG. The tile gets a matching category class, but only Mathematics and Science have special colors; the other categories share the default blue color.
- The **View All** link opens the full subject list, which displays all linked subjects. That page has a broader category map and additional icons for Filipino, TLE, and Values, so it is currently more complete than the home card.
- Icons are selected at render time; the application does not save or upload a separate image for every subject. Renaming a subject can therefore change the inferred category on the next page load.

## Answer to the current question

Yes, a teacher-added subject can appear on the learner’s dashboard automatically when it is assigned to that learner’s class. The home card currently shows at most five subjects, however, and its icon matching is incomplete. Mathematics and Science get distinctive icons like the ones in the screenshot; several other recognized subjects and custom subjects fall back to a book icon. If the subject is outside the first five results, it appears on **View All** instead.

## Research findings and design direction

The dashboard and full subject list duplicate category matching and icon markup. Their category rules already differ: the full list recognizes eight subject groups, while the home card recognizes only a subset. This duplication is why adding a category to one view does not automatically update the other.

Use one shared, deterministic subject icon registry for the learner home card, desktop dashboard subject list, and full subject list. Keep the SVGs inline and locally defined so icons load quickly, work offline, and use the portal’s existing color palette. The subject name remains the source of the inferred category; no icon image generation or per-subject database record is needed.

Recommended categories and visual concepts:

| Category | Example names and aliases | Icon direction |
| --- | --- | --- |
| Mathematics | Mathematics, Math, Algebra, Geometry, Statistics | Calculator or mathematical symbols |
| English | English, Reading, Communication | Open book or letter marks |
| Filipino | Filipino, Tagalog, MTB-MLE | Speech or language marks |
| Science | Science, Biology, Chemistry, Physics, Astronomy | Flask |
| Social Studies | Araling Panlipunan, AP, Social Studies, History, Geography, Economics, Civics | Globe |
| MAPEH | MAPEH, Music, Arts, Physical Education, Health | Music note or art palette |
| TLE / ICT | TLE, Technology, Livelihood, Home Economics, ICT, Computer | Wrench or tools |
| Values / ESP | Values Education, ESP | Heart |
| Other | Any unrecognized subject name | Generic open book |

Treat aliases as whole words or phrases after normalization, with deliberate precedence for overlapping names. This avoids accidental matches such as `art` inside another word or `ESP` inside an unrelated subject. Keep the fallback icon and color useful for newly created custom subjects.

## Implementation plan

### Phase 1: Centralize categorization and icon definitions

- Add a small learner-subject icon helper/registry that normalizes names, maps recognized aliases to a stable category key, and returns the static SVG for that category.
- Move the more complete category list from `pages/learner/learner_subjects.php` into this shared source and extend it with any missing common aliases.
- Keep SVG markup authored in code and escape all subject-provided text separately. Do not build SVG markup from user-entered names.

### Phase 2: Use the shared registry in all learner subject views

- Replace the inline substring branching on the mobile home card in `dashboard.php` with the shared category key and icon.
- Give the desktop dashboard subject cards the same category key and icon while preserving their larger card layout.
- Update `pages/learner/learner_subjects.php` to use the same helper rather than keeping its own category and SVG arrays.
- Add corresponding category classes/data attributes to the home and course-list icon elements so both layouts can share semantic color treatment.

### Phase 3: Clarify the five-item home limit

- Keep the compact home card limit at five subjects so it remains scannable on phones.
- When more than five subjects are linked, show a small `+N more` tile or count beside **View All**, linking to the full subject list. This makes the cap visible instead of making a newly assigned subject appear to be missing.
- Preserve all subjects in the full list and do not change teacher-to-class assignment behavior.

### Phase 4: Review aliases and responsive presentation

- Review standard Southern Leyte subject names, abbreviations, and custom names against the category aliases above.
- Confirm unmatched names always receive the generic icon and that unusual punctuation or casing does not break matching.
- Keep icons decorative (`aria-hidden="true"`); retain the subject name as visible text and the accessible label.
- Check tile wrapping, contrast, and spacing at narrow phone widths, desktop widths, and with long subject names.

## Data and migration impact

No database migration is required for automatic name-based icon selection. The icon category is derived from the subject name in application code. Teacher class assignment remains the source of learner visibility. A subject that is not assigned to an active learner class should not appear on that learner’s dashboard.

If teachers later need to distinguish custom subjects that share the same name pattern, a separate, optional category override could be added to teacher subject setup. That would require a schema migration and should be considered only after name-based matching and the fallback are reviewed with real subject names.

## Acceptance criteria

- A subject created by a teacher and assigned to the learner’s class appears automatically on the dashboard after the learner page reloads.
- Recognized categories use the same icon and palette on the mobile home card, desktop dashboard subject cards, and full subject list.
- Filipino, TLE/ICT, and Values/ESP receive category icons instead of falling through to the generic book icon.
- Custom or unmatched subject names safely receive the generic learning icon.
- A learner with more than five subjects can see that more exist and can open the full subject list.
- Unassigned subjects remain hidden from learners who are not in the assigned class.
- No subject name is used as executable markup, and no external icon service or image download is needed.

## Source files researched

- `dashboard.php` — learner home subject query use, mobile home tiles, and desktop subject cards.
- `includes/learner_subjects_data.php` — class enrollment and subject assignment query used to determine learner visibility.
- `includes/teacher_subject_directory.php` — teacher-created subject records and exact class links.
- `pages/learner/learner_subjects.php` — fuller existing category aliases and icon SVG definitions.
- `assets/css/learner-home-mobile.css` — mobile subject-tile layout and category colors.
- `assets/css/learner-dashboard.css` — learner course-list icon styles.
