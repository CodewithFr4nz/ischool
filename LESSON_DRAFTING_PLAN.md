# Lesson planning without a model account

## What teachers encounter today

In the open localhost teacher dashboard, **Create a lesson plan** opened a blueprint with a populated ecosystem competency, class readiness, session objectives and reference inputs. Above it, the provider selector showed “No connected models.” A teacher can start a blank template, but that leaves the work of composing the sessions to them.

In the [COMPASS workspace](https://compass-alpha-gold.vercel.app/#/dash), the new-project flow asks for research type, topic, proponents and school, participants, then title and theme. The topic step offers searchable subject groups and a custom topic. The dashboard describes a draft that the author reviews and completes with actual facts. This inspection covered the wizard through topic selection. The interface does not establish which technology produces the finished text.

## First release

1. **Use the existing blueprint.** Keep subject, grade, format, competency, session objectives, duration, available materials and class readiness. Make **Create editable draft** the primary action. Place a searchable lesson library beside the competency input and allow a teacher-entered topic. Keep blank templates available. Opening the planner or building a guided draft must work with zero provider keys and zero AI service requests.
2. **Start with a small reviewed library.** Pilot one learning area and grade with the subject coordinator. Each entry needs a competency or teacher-entered target, a measurable objective, activity steps, feasible materials, a check for understanding, support and extension options, source and revision. Have teachers try each entry before marking it reviewed. Use the Kindergarten catalog in `includes/curriculum.php` where applicable. For uncovered grades or custom topics, ask the teacher for the activity and evidence of learning, then assemble those answers. Never invent a curriculum code or present a generic activity as reviewed.
3. **Build sessions from those choices.** For the ecosystem example on screen, a teacher could choose an objective of explaining two relationships in a local food web. For a 40-minute class with paper and board, offer a 5-minute picture prompt, 10-minute demonstration, 15-minute paired food-web drawing and 10-minute individual explanation. Assess whether the learner names a relationship and explains its effect. For a second session, let the teacher choose a different objective or extend the first. Leave actual learner results and post-lesson reflection for the teacher.
4. **Connect to the real save path.** In `assets/js/ilaw-lesson-planner.js`, branch at `generatePlan`, before provider readiness, prompt assembly and `iSchoolAI.generateJson`. Create the same session data consumed by the preview, validation and `saveGeneratedPlan`. Use the five section definitions in `includes/ilaw_lesson_plans.php`. Keep teacher-authored inputs and edits when rebuilding a section. Record the drafting method and library revision in validated plan metadata. Keep the teacher’s AI-use declaration separate because they may have used another tool themselves. Update provider prompts and file-sharing notices to match the selected action.
5. **Deliver through the existing workflow.** Reopen the saved plan, edit, submit to the coordinator, return for revision, approve as school head and export using existing permissions. Pilot the guided path in Preview with a separate test database. This project has shared Production and Preview database settings. Use synthetic records for review. Roll out once the coordinator approves the sample content and the teacher can complete the workflow without a key.

## Other affected features

| Feature and code to inspect | Proposed path without a model |
|---|---|
| Research and school documents — `assets/js/teacher-research-projects.js`, the teacher research and school document views, and `api/teacher/teacher_research_proposal_ai.php` | Reuse the section editor. Offer project type, topic, participants, question, intervention, evidence and timeline. Assemble a proposal from those answers. For completed work, require actual findings and teacher-supplied references. Start here after the lesson pilot. |
| Teaching presentations — `assets/js/teacher-presentation.js` and `approved-lesson-tools.js` | Map an approved session into slides for objective, worked example, activity and learning check. Reuse the deck editor and export. Prompt for missing examples. |
| Tables of Specifications and questions — `assets/js/term-tos-builder.js` and `approved-lesson-tools.js` | Calculate allocations from teaching time and item totals. Select reviewed questions by competency, difficulty and type. Show the teacher any shortfall and allow manual items. Require reviewed answer keys. |
| Ask Deppy — `Dashboards/api/mascot_ai.php` | Offer searchable role-specific instructions and links for common portal tasks. Treat open-ended chat as a separate optional feature and clearly indicate when no guide matches. |
| AI configuration — `api/teacher/teacher_ai.php`, `includes/teacher_ai.php`, teacher and school-head settings | The shared service already supports Gemini, OpenAI and Claude, with a site Gemini fallback. Keep configuration behind an explicit optional AI action. Check the research-specific and mascot endpoints separately because they call Google directly. |

## Acceptance criteria

- With provider keys absent, the AI endpoint unavailable and no model catalog loaded, a teacher can create, edit, save and reopen a guided plan. The browser makes no AI request during those actions.
- Verify one reviewed topic, one custom topic, a multi-session class and a limited-materials class. A coordinator checks objective, activity and assessment alignment and confirms the timings fit.
- Exercise ILAW, DLP, DLL, MATATAG exemplar and semi-detailed formats. Older AI plans and blank drafts still open, retain teacher edits and follow the existing approval and export rules.
- Check a returned plan, draft Word export and final approved export. Verify reference files and class readiness stay within iSchool during guided drafting.
- In the pilot, record time to first usable draft, sections teachers rewrite and topics with no library coverage. Use these findings to choose the next content pack.
