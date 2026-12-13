# Teacher Lesson Planning and Offline Assessment Plan

Research date: November 21, 2026  
Status: Implementation and rollout reference. Research and initial gap analysis below describe the source before this implementation; database migrations and live browser behavior still require deployment verification.

## Implementation update — November 21, 2026

The requested first implementation is now in the working tree:

- Lesson planning now records the selected learner readiness groups, classroom environment, available technology, teacher teaching skills, and cultural/language context, and carries that context into generation, preview, and Word export. Lesson sessions distinguish formative checks, summative tests, and term examinations.
- Teachers can set class-specific topic and objective targets, log what they discussed, and see a coverage bar and remaining objectives on the dashboard. School heads can review coverage by teacher within their school. The measure is teacher-confirmed topic coverage, not learner mastery.
- After school-head approval, a teacher can save a generated PPTX to the lesson plan. Published assessments can be assigned to matching teacher classes and appear inside the learner’s existing Assignments & Projects list, alongside class assignments and projects. Learners can download the linked deck, answer questions, and save drafts locally. Local drafts sync to the account when connectivity returns; final submission still requires a connection.
- Teachers can review submitted answers and record scores and feedback to the existing Class Record. Multiple-choice and true/false-only assessments can be auto-scored.

Run `database/migrate_teacher_topic_progress.sql` and `database/migrate_learner_assessment_delivery.sql` after the SF1 roster, lesson workflow, assessment phase, passing-score, and manual assessment-builder migrations. The learner flow expects the assessment page and slide deck to be opened/downloaded while connected before working offline. It does not yet provide an offline app shell, matching-question delivery, immutable versioned releases, or a queued offline final submission. Matching questions are blocked from online assignment to avoid revealing stored answer pairs. Configure PHP upload limits to allow the 15 MB slide-deck maximum. These migrations have not been applied to a live database as part of this implementation.

Extend the existing lesson planner so teachers can adapt instruction to learners and classroom conditions, record which topics they actually taught, and distribute approved lesson presentations with assessments. Learners should be able to prepare materials on a phone while connected, study them offline, and retain assessment answers during an interruption. School heads should see coverage and instructional gaps for all teachers in their school.

## Current capabilities and gaps

| Requested feature | Current implementation | Planned work |
| --- | --- | --- |
| Select the readiness of learners | Already present: Mixed readiness, Needs additional support, On track, Ready for extension, aggregate counts, and recent evidence. | Make the control easier to find and support selecting one or several target groups for a topic. |
| Generate differentiated instruction | Existing prompt requests support, regular practice, extension, and formative regrouping. | Validate that generated output contains concrete, usable activities for each selected group. |
| Environment, technology, teaching skills, culture | No four dedicated inputs found. Generic low-resource and cultural instructions exist in the prompt. | Add separate inputs and carry them through generation, saving, editing, review, and export. |
| Formative and summative assessment | Both exist as assessment Phase options. Lesson sessions also offer formative lessons, summative tests, and term examinations. | Make purpose explicit and separate formative checks from summative tasks and grade inclusion. |
| Teacher topic progress | Home counts created lesson plans; no confirmed topic-coverage tracker found. | Add curriculum targets, delivery logs, coverage bars, and follow-up indicators. |
| School-head teacher progress | No school-wide teaching-coverage overview found. | Add a teacher/class/subject overview with school-scoped drill-down. |
| PowerPoint generation | Present for saved, nonblank lessons; generation itself is not approval-gated. Deck state is browser-local and PPTX downloads are generated locally. | Add versioned server storage and enforce approved source lessons when sharing with learners. |
| Attach a presentation to an assessment | Shared class documents can already include PPTX, but there is no assessment attachment relationship. | Reuse protected resource delivery and link specific presentation versions to assessment releases. |
| Student assessment answering | Learner assessment page shows recorded scores. Assignment/project submissions exist separately. | Build assessment releases, question answering, attempts, draft saving, submission, and teacher review. |
| Offline assessment drafts | Existing assignment draft saves require an online PHP request. The presentation worker does not cache a learner assessment experience. | Add prepared offline packages, local answer storage, and reliable draft synchronization. |

The existing readiness controls appear in [dashboard.php](C:/xampp/htdocs/ischool/dashboard.php:2749); differentiated prompting is in [ilaw-lesson-planner.js](C:/xampp/htdocs/ischool/assets/js/ilaw-lesson-planner.js:647). Assessment options are defined in [teacher_assessment_options.php](C:/xampp/htdocs/ischool/includes/teacher_assessment_options.php:22). These features should be extended rather than recreated.

## Research informing the design

**Use readiness for a particular competency.** The Education Endowment Foundation distinguishes current attainment from fixed ability and recommends flexible grouping informed by assessment. Its evidence for within-class grouping is limited, so grouping should remain adjustable and monitored. Use the existing labels “Needs support,” “On track,” and “Ready for extension” for the user's three target levels; a learner may need support in one topic and extension in another. [EEF research](https://educationendowmentfoundation.org.uk/education-evidence/teaching-learning-toolkit/within-class-attainment-grouping).

**Plan for different ways of learning and responding.** CAST's UDL guidance includes varying challenge and support, accessible materials, language considerations, and multiple methods of expression. This supports collecting classroom context and designing several routes toward the same learning objective. [CAST UDL Guidelines](https://udlguidelines.cast.org/).

**Give formative and summative work distinct purposes.** Formative assessment supplies feedback during learning; summative assessment evaluates learning against an intended standard after a unit or period. A short quiz can serve either purpose, so question format alone should not determine its classification. [Carnegie Mellon Eberly Center](https://www.cmu.edu/teaching/assessment/basics/formative-summative.html).

**Use current Philippine policy references.** DepEd lists DO 016, s. 2026 for lesson planning and DO 015, s. 2026 for classroom assessment. Its Learning Systems guide provides three-term Budgets of Work. The app already labels its default format ILAW under DO 16, s. 2026. Implementation must reconcile period and grading behavior with the applicable school-year and grade-level rules. The full order PDFs returned access errors during this review, so detailed grading formulas and policy clauses are not treated as verified here. Retrieve and validate those enclosures before changing grade calculations. [Lesson-planning order](https://www.deped.gov.ph/2026/06/04/june-4-2026-do-016-s-2026-guidelines-on-lesson-planning-and-learning-design/), [assessment order](https://www.deped.gov.ph/2026/06/04/june-4-2026-do-015-s-2026-revised-guidelines-on-classroom-assessment-grading-system-and-awards-and-recognition-for-the-k-to-12-basic-education-program/), [Learning Systems guide](https://sites.google.com/deped.gov.ph/lsguide/home).

**Prepare the offline experience while connected.** Service workers can cache resources for later offline use and require a secure context. IndexedDB supports structured local records and file data. Use those capabilities for the learner shell, downloaded content, and answer drafts. [Service Worker API](https://developer.mozilla.org/en-US/docs/Web/API/Service_Worker_API), [IndexedDB](https://developer.mozilla.org/en-US/docs/Web/API/IndexedDB_API).

**Provide a visible sync fallback.** Background Sync has limited browser availability; reconnect, app-resume, and manual synchronization must work independently of it. Browser storage can be evicted or cleared, so show saving failures and distinguish a device copy from an online copy. [Background Sync](https://developer.mozilla.org/en-US/docs/Web/API/Background_Synchronization_API), [storage persistence and eviction](https://developer.mozilla.org/en-US/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria).

The features below are proposed product decisions informed by these sources, rather than claims that any source prescribes this exact system.

## Lesson creation workflow

Use a guided sequence: lesson details → learner needs and classroom context → sessions and assessments → preview and edit → save and submit for existing review.

Retain Mixed readiness as the default. Add target-group checkboxes for support, on-track practice, and extension; selecting Mixed enables all three. Keep optional counts and recent evidence. Explain the choices using current understanding of the selected topic, without permanently labeling students. For lessons covering several competencies, permit a per-competency override instead of assuming the same readiness everywhere.

| New input | Control and example | Effect on the generated plan |
| --- | --- | --- |
| Learning environment | Textarea: “45 learners, small room, fixed desks, noisy surroundings, 45-minute session.” | Feasible grouping, movement, pacing, materials, and classroom management. |
| Available technology | Device/connectivity selections plus textarea: “One teacher laptop and projector; learners have shared phones; intermittent internet.” | Use available tools and provide a practical alternative when a proposed activity needs unavailable connectivity or equipment. |
| Teacher skills and preferred teaching approaches | Textarea with optional suggestions: “Confident with storytelling and demonstrations; learning how to manage group experiments.” | Give actionable teaching steps suited to the teacher's stated strengths, with support for unfamiliar approaches. |
| Cultural and language context | Textarea: “Use familiar local farming examples; explain difficult terms in Filipino and the local language.” | Relevant examples and respectful language based on supplied context. Avoid inventing community traits. |

Allow reusable defaults per class and teacher, with overrides for each lesson. Store a snapshot in the lesson so later profile changes do not rewrite an approved plan. Inputs may be blank; blank means unspecified. Use clear length limits and server validation, and ask for class-level context rather than personal learner details.

Each generated session should include a shared competency and objective, materials, time allocation, teaching steps, a worked example, likely misconceptions, selected differentiated activities, checks for understanding, and next steps. A focused support lesson can emphasize scaffolding while a mixed lesson includes all selected paths.

For example, a lesson on equivalent fractions can provide visual fraction strips and guided prompts for support, independent comparison tasks for on-track practice, and explanation or unfamiliar applications for extension. Each path should produce observable evidence against the common objective.

Add structured `formativeChecks[]` and optional `summativeAssessment` data. Formative checks belong at useful points in instruction. Summative tasks should appear when the teacher schedules them for the relevant unit or period; do not force a graded test into every session. Preserve readable legacy assessment text during migration.

Extend both JavaScript and PHP metadata handling. The current PHP whitelists would discard fields added only to the form. Include blank templates, blueprint autosave, generated-plan save, edit/restore, school-head preview, and Word export/import in the change. The existing JSON in `lesson_plans.ilaw_content` can hold optional context fields without four new scalar columns.

## Assessment purpose and delivery

Make **Assessment purpose: Formative / Summative** prominent. Keep Quiz/Examination or other formats separate. Preserve Practice, Pre-test, Post-test, and custom legacy options as activity/timing metadata until reviewed; never automatically treat every pre-test or post-test as summative.

Formative work should support feedback, misconceptions, and follow-up planning. Summative work should carry the appropriate reviewed scoring/rubric and grade component when applicable. Current source allows grade components for all phases and does not exclude formative assessments from the published scorebook query. Audit existing records and introduce explicit grade-inclusion rules without silently changing historical grades. [Current builder save path](C:/xampp/htdocs/ischool/dashboard.php:1439), [scorebook query](C:/xampp/htdocs/ischool/dashboard.php:2474).

Before offline support, add a complete online learner assessment flow:

1. Teacher chooses the assessment, approved lesson resources, classes, availability, deadline, and attempt policy.
2. Publishing creates an immutable release of the questions and resource versions for the selected classes.
3. Learner opens the release, reads instructions/resources, answers questions, and saves a draft.
4. Explicit final submission produces a server receipt and locks that attempt according to policy.
5. Objective items are graded on the server when supported; written responses and rubrics enter teacher review. Release feedback according to the assessment settings.

Start with the existing question formats, including multiple choice, true/false, matching, short answer, and essay. Unsupported interactive formats should be identified before publishing. Keep the existing assignment/project submission workflow compatible and separate unless a shared delivery layer is deliberately introduced.

Normalize matching questions before learner delivery. Their current choices contain complete prompt-and-match pairs, so removing only the answer-key field would still expose solutions. Publish independent prompt and option IDs, shuffle the options, and retain the correct correspondence on the server. Verify both online responses and offline packages contain no pairing map. [Current matching storage](C:/xampp/htdocs/ischool/includes/teacher_assessment_builder.php:66).

Published versions must retain stable item IDs and content. The current item-save operation deletes and reinserts question records, which is unsuitable for active or cached attempts. Editing a released assessment creates another version; existing attempts remain attached to their original version unless the teacher explicitly withdraws and reissues it. [Current item-save behavior](C:/xampp/htdocs/ischool/includes/teacher_assessment_builder.php:100).

## Teacher and school head progress

Track three separate facts: lesson preparation/approval, actual teaching coverage, and learning evidence. The main teacher progress bar should measure confirmed coverage of required topic objectives or subtopics.

For each class, subject, school year, and reporting period, the teacher confirms a curriculum map with stable topic/competency IDs, required coverage units, planned sessions, and target dates. Reuse existing curriculum identifiers where applicable. The currently seeded structured guide is Kindergarten-specific, so other grades need validated curriculum imports or clearly identified teacher-defined targets.

Store the calendar identifier, period kind, and period number explicitly. The repository supports three terms and four legacy quarters, and existing curriculum targets use `quarter_no`. Preserve those distinctions when importing or migrating records; quarter 1 must not silently become term 1. Require an explicit reviewed mapping when adapting an old pacing plan to a different calendar.

After a lesson, provide a short “Record discussion” action: class, lesson/session, date, actual duration, objectives/subtopics covered, reflection, and follow-up. Planned sessions and TOS “days taught” can prefill suggestions but require confirmation; existing TOS logic can derive those values from plans.

Calculate coverage as:

`confirmed completed required coverage units / total required coverage units × 100`

Count each unit once per class and period. Reteaching adds a session and reflection but does not double-count coverage. Log corrections and curriculum-map revisions; preserve historical denominators. An empty map displays “Set up topic targets,” rather than a misleading percentage.

Example teacher card, using illustrative data:

| Topic | Coverage | Next action |
| --- | --- | --- |
| Equivalent fractions | 3 of 5 objectives discussed — 60% | Discuss simplification and comparison. |
| Comparing fractions | 5 of 5 discussed — 100% | Follow-up needed: latest check shows difficulty with unlike denominators. |

Display actual/planned sessions, unfinished units due by the selected date, latest evidence, and last update. “Discussed” and “Needs follow-up” may coexist. Approval, PowerPoint creation, download counts, or time alone must not mark a topic taught.

Show assessment evidence alongside coverage, for example “62% correct; 24 of 30 learners represented; assessed Nov 18.” Reuse competency-linked item analysis where available. Include the question/learner denominator, assessment purpose, date, and missing responses. Missing evidence displays “No evidence yet”; it does not indicate zero understanding. A claim of mastery needs a teacher-approved criterion and sufficient evidence.

The school-head dashboard should list every assigned teacher in that school, with class/subject/period filters, completed/total coverage, gaps due, follow-up topics, and last update. Teachers with no configured targets or stale logs must remain visible. Drill down to topic records and evidence. A school total uses summed completed units divided by summed required units within the selected scope, with unconfigured classes reported separately.

Enforce school ownership server-side. Existing school-head lesson-list queries are not a safe school-filtering template. Missing school identity should show a setup state and deny aggregate access. Use one shared calculation helper for both dashboards so figures agree.

## Approved presentations and mobile learning materials

Add “Attach from approved lesson” to assessment creation. The picker shows eligible lesson titles, topics, approved revisions, available presentation versions, file sizes, and a learner preview.

The publishing service must verify the teacher's ownership/permission and the approved source revision. Teachers may continue drafting slides before approval, but student publication and assessment attachment require the approved source. Store the lesson ID, approved-content hash or revision, asset version, creator, checksum, MIME type, and publication status. Lesson approval does not automatically certify every later slide edit; require teacher review of the learner copy.

Create a dedicated learner export that excludes speaker notes containing teaching answers, answer keys, readiness notes, and other staff-only content. The current PPTX export includes speaker notes. Validate the downloadable PPTX as well as the visible preview. [Presentation export](C:/xampp/htdocs/ischool/assets/js/teacher-presentation.js:585).

Save both the PPTX and a browser-readable slide representation derived from the same sanitized deck. Use local images and accessible text for the mobile/offline viewer; a downloadable PDF can be an additional format. A downloaded PPTX may be opened in a compatible installed app, while the built-in viewer supplies the phone experience without requiring one.

Reuse the existing class-resource authorization and file-validation patterns. Extend a common resource service with lesson provenance and assessment links where practical. Store files outside public direct access. Use durable private storage for the hosted deployment: the repository's Vercel deployment notes state that local container files are not durable. [Existing resource authorization](C:/xampp/htdocs/ischool/includes/teacher_research_projects.php:899), [deployment storage notes](C:/xampp/htdocs/ischool/deploy/vercel/README.md:23).

Publishing a replacement should not silently replace resources in an active assessment. Withdrawal blocks new access and synchronization as appropriate; already downloaded files cannot be remotely recalled while a device is offline.

## Offline learner behavior

On mobile, show assessment cards with topic, purpose, due date, draft state, resource buttons, and “Save for offline.” Distinguish downloading a PPTX from preparing the entire assessment for offline use.

While online, the learner signs in and prepares the assessment package: authorized questions, instructions, linked resource versions, the viewer, required images, and application assets. Do not cache answer keys, model answers, grading logic, teacher notes, or general authenticated dashboard HTML. Display “Available offline” only after all required parts are stored and verified.

Use a static learner shell with versioned assets and account-scoped package data. Test at 320, 360, 390, and 430 CSS pixels, landscape, and larger text sizes. Keep question controls and save status readable with the keyboard open. W3C's reflow guidance supports a 320-CSS-pixel target for ordinary vertically scrolling content. [W3C reflow guidance](https://www.w3.org/WAI/WCAG22/Understanding/reflow.html).

Save changed answers continuously into IndexedDB while online and offline, with a brief debounce and immediate flush on question navigation. A record contains the account, release/attempt/version, question responses, local revision, last acknowledged server revision, and pending operations. Display success only after the storage transaction commits.

| Visible state | Meaning |
| --- | --- |
| Saving on this device | The latest edit has not yet been confirmed locally. |
| Saved on this device | A local copy exists; the latest version may not be on the server. |
| Waiting to sync | Locally saved changes remain queued. |
| Saved online | The server acknowledged this revision. |
| Sign in to sync / Resolve draft conflict | The local copy is preserved, but synchronization needs attention. |
| Submitted | The server accepted final submission and returned a receipt. |

On reconnect, app resume, or “Sync now,” send queued drafts with a unique operation ID and expected server revision. Retry interrupted requests safely; duplicate operations return the previous result. A timeout after server commit must not create another submission. Treat connectivity indicators as hints and use actual request results to determine synchronization success.

For conflicting edits from another device, preserve both versions and offer a comparison/recovery choice. Do not silently overwrite based on an untrusted device timestamp. Session expiry requires fresh authentication and CSRF credentials before synchronization. Revoked enrollment, a closed release, or a version mismatch returns a clear state while preserving recoverable local work.

Recommended first-release rule: offline work remains a draft. After reconnecting and synchronizing, the learner explicitly submits online. Reconnection alone never finalizes answers. Deadlines are validated by the server; teachers can handle late or interrupted work through an explicit reopening/late-acceptance policy. Local timestamps do not prove an answer was completed before a deadline. Timed or supervised assessments need separate rules before they can be offered offline.

Offer offline storage on a trusted device. Scope data by account, prevent account switching from exposing another learner's packages, and clear that account's offline data on explicit sign-out. Warn about unsynced work before intentional removal; session expiry itself must preserve drafts for reauthentication. Handle denied storage, quota exhaustion, private browsing, and browser-data deletion honestly. Request persistent storage where supported and show package sizes and removal controls.

The current presentation service worker is registered at root scope. Extend one coordinated root worker while preserving its presentation-job handling, or deliberately migrate to nonoverlapping scopes. Do not register a competing root worker. Cache only approved learner routes/assets. Both XAMPP and hosted routing must serve the worker and offline shell correctly.

Serve the phone deployment through HTTPS. `localhost` is a development exception; an ordinary HTTP LAN address used by a phone is not that exception. Initial login and downloading new materials require connectivity. Already prepared materials and locally stored answers support subsequent offline use.

## Data and integration plan

These are proposed logical records; final table names should follow the repository's conventions.

| Record | Required responsibility |
| --- | --- |
| Lesson context metadata | Schema version, selected readiness groups, four context inputs, per-competency overrides, reusable-profile snapshot. |
| Class curriculum map and coverage units | School/class/subject/year, calendar ID, period kind and number, stable targets, required units, schedule, map version. |
| Lesson deliveries and covered units | Actual session/date/duration, source lesson version, class, confirmed units, reflection, follow-up, correction history. |
| Lesson resource versions and assessment resource links | Approved source provenance, sanitized PPTX and viewer assets, checksums, storage references, release linkage. |
| Assessment versions and release classes | Frozen questions, separate server-only answer keys/rubrics, purpose, class audience, dates, offline policy. |
| Learner attempts and response revisions | Learner/release/version, draft status, answers, server revision, explicit submission receipt, grading/review state. |
| Sync operation receipts | Unique account/attempt/operation IDs, payload identity, acknowledged revision, retry result. |

Keep referential and uniqueness constraints for attempt numbering, release versions, and duplicate sync operations. Keep review keys and learner-deliverable data separate. Recheck teacher, school, class enrollment, ownership, and release state on every read and write endpoint.

Primary extension points:

- [Lesson metadata validation](C:/xampp/htdocs/ischool/includes/ilaw_lesson_plans.php:183), [draft endpoint](C:/xampp/htdocs/ischool/api/teacher/teacher_ilaw_draft.php:75), [Word export/import](C:/xampp/htdocs/ischool/assets/js/ilaw-word-document.js:87).
- [Teacher home](C:/xampp/htdocs/ischool/dashboard.php:2600), [school-head home](C:/xampp/htdocs/ischool/includes/school_head_workspace.php:69), [curriculum target schema](C:/xampp/htdocs/ischool/database/migrate_matatag_kinder_curriculum.sql:78), [item analysis](C:/xampp/htdocs/ischool/includes/teacher_tos_item_analysis.php:147).
- [Assessment builder view](C:/xampp/htdocs/ischool/includes/teacher_assessment_builder_view.php:96), [approved lesson lookup](C:/xampp/htdocs/ischool/includes/teacher_approved_lesson_tools.php:75), [learner assessment results](C:/xampp/htdocs/ischool/pages/learner/learner_assessment_results.php:11).
- [Presentation worker registration](C:/xampp/htdocs/ischool/assets/js/teacher-presentation.js:84), [existing worker](C:/xampp/htdocs/ischool/teacher-presentation-worker.js:1), [Apache routes](C:/xampp/htdocs/ischool/.htaccess:1), and corresponding hosted routes in [Caddy configuration](C:/xampp/htdocs/ischool/deploy/vercel/Caddyfile:1).

Add dedicated services and endpoints rather than expanding the already large dashboard controller for every operation. Public route mappings need explicit updates where new API files would otherwise be routed as pages.

## Implementation sequence

| Phase | Deliverable | Completion condition |
| --- | --- | --- |
| 1 — Confirm foundations | Verify installed schemas, current school/year/period rules, class ownership, supported question formats, and deployment storage/HTTPS. Define shared lesson/release version contracts. | Existing data is inventoried; migration and compatibility decisions are recorded. |
| 2 — Improve lesson planning | Expose readiness targets, add four context inputs, structured formative/summative output, validation, persistence, preview, review, and exports. | Context and differentiated tasks survive a complete create/edit/reload/export cycle. |
| 3 — Add teaching progress | Curriculum maps, actual delivery logs, teacher bars, school-head overview, and links to existing assessment evidence. | Both dashboards show the same verified coverage and identify missing topics. |
| 4 — Publish resources and deliver assessments | Durable sanitized decks, approved-source attachment picker, immutable releases, learner mobile answering, online drafts, final submission and teacher review. Resolve formative grade inclusion. | One approved lesson can supply an attached deck and an assessment completed by an authorized learner. |
| 5 — Add offline drafts | Cached learner shell/packages, IndexedDB autosave, draft sync, conflict recovery, worker coexistence, and offline material viewing. | Prepared assessments remain usable after network loss and reload; reconnection preserves and syncs answers. |
| 6 — Pilot and release | Android/iPhone testing, school-scoping checks, migration rehearsal, monitoring, and teacher feedback. | Acceptance scenarios below pass with recoverable rollout and no loss of existing records. |

Progress reporting and the resource/assessment work can proceed in parallel after shared identity/version contracts are settled. Offline work depends on stable online release and attempt APIs.

Use additive migrations and feature flags. Default missing new context to unspecified, preserve old plans and assessment phases, and keep published historical grades unchanged until reviewed. Retain old online flows during rollout. Pilot with one class and two learner devices, then expand. Monitor local-save failures, sync errors/conflicts, unauthorized access attempts, and stale teaching logs without collecting answer text in diagnostic logs.

## Acceptance scenarios

1. A teacher selects support only or mixed readiness and supplies all four contexts; generated steps visibly use those inputs and retain the shared competency. Save, edit, draft recovery, review, and export preserve them.
2. An older saved plan and imported document still load with safe defaults. Missing context is never fabricated. Legacy quarter targets and current term TOS retain their original period meaning and do not merge automatically.
3. Formative checks and summative tasks are clearly identified; formative evidence does not inadvertently change official grade totals. Existing graded history is preserved for review.
4. Creating or approving a plan leaves teaching coverage unchanged. Teaching three of five required units shows 60%; reteaching does not increase the numerator. The same lesson taught in another class requires another delivery log.
5. A fully discussed topic can still show a learning gap. No evidence and no curriculum setup display meaningful empty states. School-head totals match teacher records and exclude other schools.
6. The attachment picker accepts an approved source revision and rejects an unapproved or unauthorized source. Learner downloads contain no teacher keys, hidden notes, or readiness information. Matching-question payloads contain independent prompts/options with no answer-pair correspondence.
7. A learner sees the published assessment and slides at phone sizes, downloads the PPTX, prepares the package online, then reopens its viewer and questions in airplane mode.
8. Answers survive a network interruption, page reload, and normal browser restart on supported storage. Local-save failure never displays success.
9. Reconnection syncs drafts without final submission. Repeating requests after a timeout creates no duplicate answers, attempts, final submissions, or scores.
10. Expired sessions, two-device edits, changed releases, closed deadlines, and revoked enrollment preserve recoverable work and produce explicit resolution states.
11. Account switching/sign-out cannot expose another learner's offline content. Offline storage limits and missing packages are clearly reported.
12. Real Android Chrome and iPhone Safari tests pass with Background Sync unavailable, keyboard open, large text, and 320–430 CSS-pixel layouts. Existing presentation generation still works after the worker update.

Completion means a teacher can plan for the class, record topic coverage, share approved materials with an assessment, and review a learner's submission after that learner has continued working through an internet interruption. The school head can inspect the same coverage and follow-up evidence for every teacher in the school.
