# Teacher Research & Projects Renovation and Gemini Plan

**Prepared:** November 17, 2026  
**Status:** Implementation applied on November 17, 2026. See the implementation record at the end.

## 1. Scope and source-document instructions

The requested work is to renovate the teacher dashboard’s Research & Projects page, provide three proposal types, and use Gemini to help teachers draft proposals in those formats:

1. Basic Research Proposal
2. Action Research Proposal
3. Project Innovation Proposal

The two attached images supply the first two section lists. The attached Region VIII Regional Memorandum No. 761, s. 2026 supplies the Project Innovation Proposal template on PDF pages 3–5. Its first two pages also contain regional process instructions. Those instructions are source requirements, not separate user requests to automate official submission or approval.

The memorandum says to use the attached innovation template; it also names Anti-Plagiarism and Conflict-of-Interest declarations (Annexes B and C), requires routing through the designated Secretariat before the Innovation Review Committee, and says proposals must receive at least 75% and meet prescribed requirements to be endorsed for approval. The plan treats these as a configurable completeness/routing checklist for this regional innovation workflow. Gemini must not assign an official score, claim compliance or approval, or submit to an external office.

## 2. Current dashboard baseline

- The page is `pages/teacher/teacher_research_projects.php`, rendered through `includes/teacher_research_projects_view.php` inside the teacher dashboard shell.
- The current creation experience is a modal form with title, overview, problem, objectives, a research-type selector, one generic methods field, or a generic SIP/AIP project priority and work plan.
- Basic and action research share the same form and are represented as a category choice. The PDF’s Project Innovation form is not represented; the current generic school project form is not a substitute for it.
- Proposal records persist only a small set of generic fields in `teacher_research_proposals`. The existing export is an editable Word-compatible `.doc` review copy, not a faithful rendition of any of the three templates.
- There is already optional Gemini drafting for empty fields. `assets/js/teacher-research-projects.js` reads a key from browser `localStorage` and calls Google directly. The application also has server-side Gemini key lookup helpers in `includes/app.php`; the proposal feature should use a server endpoint and that protected configuration path instead of receiving the key in the browser.
- Existing proposal submission, school-head review, attachments, status history, and private file handling should remain connected to the renovated editor.

## 3. Template structure to preserve

### Basic Research Proposal

1. Introduction and Rationale
2. Literature Review
3. Research Questions
4. Scope and Limitation
5. Research Methodology
   - Sampling
   - Data Collection
   - Ethical Issues
   - Plan for Data Analysis
6. Timetable / Gantt Chart
7. Cost Estimates
8. Plans for Dissemination and Advocacy
9. References

### Action Research Proposal

1. Context and Rationale
2. Action Research Questions
3. Proposed Innovation, Intervention, and Strategy
4. Action Research Methods
   - Participants and/or other Sources of Data and Information
   - Data Gathering Methods
   - Data Analysis Plan
5. Action Research Work Plan and Timelines
6. Cost Estimates
7. Plans for Dissemination and Utilization
8. References

### Project Innovation Proposal (Region VIII template)

- **I. Proponent’s Profile:** name, office/school, office address, contact number, DepEd email; attach terms of reference when there are two or more proponents.
- **II. Executive Summary:** title and overview of the innovation, main objective, expected benefits, and implementation-plan summary.
- **III. Introduction:** context and rationale; objectives and alignment with DepEd priorities; indicative implementation dates; applicable Professional Standards/domain/strand/indicators; participants’ profile; and innovation overview covering features, difference or improvement over existing solutions, and expected stakeholder benefits.
- **IV. Implementation Plan:** separate Planning, Implementation, and Post-Implementation phases. The first two tables use target milestone, actions/activity, expected outputs, responsible persons, support needed from, and timeline; the post-implementation table omits timeline.
- **V. Fund Sources:** phase/milestone, resources needed, budget estimate, approvals needed, and source of fund.

The innovation proposal needs a sectioned form and structured table rows. It should not be forced into the current research “methodology” field.

## 4. Recommended UI and teacher workflow

### Workspace landing page

- Replace the modal-first start with three clear template cards: **Basic Research**, **Action Research**, and **Project Innovation**. Each card briefly describes its use and displays its section count.
- Keep a searchable/filterable proposal list with status, last-edited date, template type, and clear **Continue draft**, **Open**, and **Create** actions.
- Preserve existing draft/submitted/reviewed states, attachment handling, and school-head review queue.

### Guided editor

Use a full-page workspace or large responsive editor instead of a long modal. Show the template’s section outline and completion state on the left, the current section and prompts in the middle, and a live document preview on the right on wide screens. Collapse these into an accessible stepper and preview toggle on mobile.

1. **Choose template:** separate the three types from the start.
2. **Describe the idea:** collect a working title, verified context/evidence, objective, beneficiaries or participants, available dates/resources, and supplied references. Ask only the questions relevant to the selected template.
3. **Generate and preview:** send one saved brief to Gemini and generate all sections in the chosen official template. Open the complete preview before showing the section form. Mark missing evidence and facts for the teacher to supply.
4. **Edit sections:** open the section editor only when requested. Allow direct edits and individual Gemini revisions, then return to preview. Autosave the brief and generated content; a temporary save failure must keep the preview available with a visible retry action.
5. **Review and export:** show a completeness checklist, required attachments, and a paginated preview. Save as a draft, export the official-template-aligned review copy, or continue to the existing school review submission action.

Autosave drafts and show save status. Explain what proposal notes will be sent; **Generate proposal with Gemini** and **Revise with Gemini** are explicit send actions. Keep **Save draft** as a manual retry, and keep printing available from preview and editing.

## 5. Gemini integration and data handling

- Move calls behind an authenticated PHP endpoint, for example `api/teacher/research_proposal_draft.php`. Require an active teacher session, CSRF validation, allowed template/section identifiers, bounded request sizes, and rate limits. Keep the API key in server configuration/environment (`GEMINI_API_KEY` via the existing `app_gemini_api_key()` helper); never place it in JavaScript, HTML, or browser storage.
- Use the Gemini Interactions API and structured JSON output so returned values map to known section IDs and table rows instead of an unstructured essay. The official docs recommend Interactions API for new projects and document schema-constrained JSON output. Keep the model name configurable in server settings.
- Validate returned JSON server-side against the selected template schema before returning it to the editor. Handle empty/partial responses, timeouts, rate limits, API errors, and malformed output with recoverable teacher-facing messages. Keep `store: false` and avoid storing prompts/responses in application logs.
- Send the smallest useful context. Do not send student names, LRNs, individual scores, sensitive participant information, or unrelated account data. The teacher-facing notice should explain that the selected proposal details go to Google. A server-side key does not itself establish a data-retention policy; confirm the API service/billing configuration and tell teachers how Google handles prompts and responses.
- Prompt rules: use only facts the teacher supplied; never invent local data, research results, citations, dates, budget figures, participants, endorsements, or policy requirements. Return explicit `[teacher to add …]` placeholders and a missing-information list where needed. For a literature review, draft only from references or excerpts supplied by the teacher; never fabricate citations.
- Never have the model calculate or state an official innovation rating, anti-plagiarism result, conflict-of-interest declaration, ethics approval, or funding approval. Present those as human-completed fields/checklist items.

## 6. Proposal-writing product research and transferable patterns

- [Grantable’s proposal workflow](https://grantable.co/docs/user-journeys/writing-a-proposal) extracts requirements into a checklist, asks the writer to confirm an outline, drafts section by section from source material, then runs a compliance/quality/completeness review. Transfer: show missing inputs and an outline before drafting, and provide a final template completeness review.
- [Grantable’s AI writing guide](https://grantable.co/docs/ai-automation/ai-writing) keeps AI drafting, document review, and revision in the same workspace. Transfer: write into an editable proposal section and let teachers request focused revisions without copying content between chat and form.
- [Grantee’s proposal studio](https://grantee.app/) combines section drafting in an editable document, requirement checks, budget tables, version history, and formatted Word/PDF exports. Transfer: keep output structured and editable, validate budget totals in application code, preserve versions, and make export part of the same workflow.
- [PROPOSIA](https://proposia.ai/) demonstrates research-proposal generation using a prior research profile and a new call for proposals; its materials also surface checklists, budget tools, citation conversion, and timeline tools. Transfer: let teachers supply source materials and make checklists/timelines first-class supporting tools. Do not require external call uploads for the initial iSchool flow.

These sites are workflow references, not sources for DepEd proposal requirements or an instruction to reproduce their product designs.

## 7. Phased implementation plan

### Phase 0 — Confirm template and deployment details

- Treat the two screenshots and attached Memorandum 761, s. 2026 (especially template pages 3–5) as the versioned template baseline.
- Confirm which exact Basic and Action Research forms, current calls, mandatory attachments, and local reviewer steps apply at this school/SDO. Keep call-specific requirements configurable.
- Confirm where deployment secrets are configured, who manages the Gemini account, expected usage/budget limits, and the service’s data-retention settings. Check whether the existing protected-key helper is actively configured in deployment.

### Phase 1 — Proposal data and template model

- Add a backward-compatible migration for an explicit `basic_research`, `action_research`, and `project_innovation` type plus structured section content (JSON or normalized fields/tables). Preserve legacy `research`/`project` drafts and map them into an editable “legacy draft” until migrated.
- Extend snapshots/version history and validation to capture the selected template and its section content.
- Define required/optional fields and regional checklist items as versioned template configuration, not AI prompt-only logic.

### Phase 2 — Renovated editor and persistence

- Build the three-card launch and sectioned editor with responsive outline, completion states, autosave, preview, and existing attachment/review integration.
- Add server-side validation for required sections, table rows, budget values/totals, and selected template type.
- Provide editable exports that follow each template’s section order and tables. Label all exports as drafts for human review; include a version/date and applicable template revision.

### Phase 3 — Secure Gemini drafting

- Add the server-side Gemini endpoint and server-validated structured schemas for each template.
- Add brief-to-outline, full first draft, section drafting, and focused rewrite actions, all with non-fabrication rules and confirmation before replacing text.
- Add privacy notice, request limits, safe error handling, and model/API configuration. Keep AI optional; manual authoring remains available.

### Phase 4 — Review checklist and pilot

- Add a teacher-facing completeness check; for Project Innovation include the memorandum’s Annex B/C and correct routing reminders as configurable regional items.
- Keep any rating/endorsement step with the authorized human reviewer. Do not change school-head review into division/region approval.
- Pilot with one teacher each for basic research, action research, and innovation. Refine field labels and export formatting from actual review feedback before wider release.

## 8. Acceptance criteria

- A teacher can create and resume each of the three distinct proposal types; each saved draft and export preserves its own exact section structure and required tables.
- AI output maps to the selected template, is editable, and cannot silently overwrite non-empty teacher text.
- Missing evidence and references are flagged with placeholders rather than fabricated. The model never claims official scoring, ethical clearance, or approval.
- API credentials stay server-side; the endpoint checks teacher authorization, CSRF, type/schema, input limits, and request frequency.
- Existing attachments, draft status, school-head review, and proposal history continue to work.
- The editor and preview remain usable on mobile and keyboard/screen-reader accessible.

## 9. Research references

- Google AI for Developers, [Interactions API overview](https://ai.google.dev/gemini-api/docs/interactions-overview) and [Interactions API reference](https://ai.google.dev/api/interactions-api).
- Google AI for Developers, [Structured outputs](https://ai.google.dev/gemini-api/docs/structured-output), [API key guidance](https://ai.google.dev/gemini-api/docs/api-key), [safety and factuality guidance](https://ai.google.dev/gemini-api/docs/safety-guidance), and [data retention guidance](https://ai.google.dev/gemini-api/docs/zdr).
- Attached DepEd Region VIII Regional Memorandum No. 761, s. 2026, *Reiteration of the Innovation Management Guidelines and the Use of Innovation Proposal Template* (user-provided PDF; innovation template pages 3–5).

## 10. Applied implementation record

- Replaced the generic Research & Projects proposal form with separate guided Basic Research, Action Research, and Project Innovation editors. The editor follows the supplied section order, supports table rows, autosaves drafts, previews the proposal, and resumes existing drafts.
- Added a prompt-first creation flow: choose a template, enter a title and brief, generate all sections, review the preview, then open the section editor if needed. Briefs persist in template content. The Gemini endpoint supports full generation and individual revisions with structured JSON, `store: false`, teacher authorization, CSRF validation, request limits, and a server-managed key. Saving is attempted before and after generation; failures leave the brief and generated text available for retry.
- Fixed autosave/AI requests that used blocked private `/api/` URLs. Public routes are explicitly mapped in Apache and Caddy. Session errors return JSON. Added verified HTTPS-stream transport for local PHP installations without cURL. The default proposal model is `gemini-3.1-flash-lite`; `GEMINI_MODEL` still overrides it. Output schemas avoid excessive string-length constraints that Google rejected.
- Added template-aware school-head review and editable Word-compatible exports. Project Innovation details show Annex B/C and Secretariat routing reminders; the system leaves scoring and endorsement to human reviewers.
- Added a separate A4 browser print view for saved proposals, with a visible print action, grayscale section tables, repeating Region VIII header/footer for Project Innovation, and page numbering. Its Project Innovation body follows the uploaded PDF’s profile, summary, introduction, implementation phase, and fund source layout; internal review notes and submission reminders stay outside the printed proposal body.
- Added `database/migrate_teacher_research_template_ai.sql` and applied it to the local `ischool_portal` database. Existing proposal types were backfilled; the database now satisfies the new template schema gate. The configured Gemini key source is the protected website setting; its value was not displayed.
- Verified syntax, public endpoint JSON responses, and database save/rollback for all three templates. Browser checks with controlled API responses covered prompt → animated generation → complete preview → editing/autosave, AI errors, save failures/retry, and the print route. A live synthetic Basic Research request using HTTPS streams returned all nine sections. Teacher pilot feedback remains outstanding.
