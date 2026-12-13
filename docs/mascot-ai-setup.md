# Deppy help and setup

Deppy is available in the Learner, Teacher, School Head, and Subject Coordinator dashboard shells. Its searchable FAQs are tailored to the current role and app workflows. The dashboard tour is also role-specific. FAQs and the tour work without AI configuration.

## Configure Gemini

1. Create an API key in [Google AI Studio](https://aistudio.google.com/app/apikey), using a project with Gemini API access.
2. Configure the key server-side in either of these locations:
   - Environment variable `GEMINI_API_KEY` for Apache/PHP.
   - `private/config.php` as `'gemini_api_key' => 'YOUR_KEY_HERE',` inside the returned config array. If you are creating this file from `private/config.example.php`, keep your database settings and add the key there.
3. Environment configuration takes precedence over a website-saved key, which takes precedence over `private/config.php`. Restart Apache after changing an environment variable, then reload the dashboard.
4. Keep the key out of source control and browser storage. `/private/` is blocked from direct web access; the endpoint reads the key on the server and never returns it to the browser. Any existing website-saved key is stored in `private/gemini_api_key.php`; remove that file on the server if you need to delete the website-saved key.

If no key is available, Ask Deppy explains that AI is unavailable while the FAQs and dashboard tour remain available.

The endpoint tries these text Flash models, which currently list free-tier access, in order: `gemini-3.8-flash`, `gemini-3.7-flash`, `gemini-3.6-flash`, `gemini-3.5-flash-lite`, `gemini-3.1-flash-lite`, and `gemini-3-flash-preview`. It moves to another model when a model is unavailable or rate-limited. This allowlist does not control the Google project's billing tier: use a Free Tier project if you want free-tier billing, and check the project's quota and billing settings. Google controls project eligibility and rate limits; access and model availability can change. Check Google's [model list](https://ai.google.dev/gemini-api/docs/models) and [pricing page](https://ai.google.dev/gemini-api/docs/pricing) before updating the allowlist. The app limits Ask Deppy to 15 requests per signed-in account per day.

## Data sent to Gemini

The user's current question and up to five recent chat messages are sent to Google over HTTPS when they use Ask Deppy. The app keeps chat history in browser memory and does not save the question text in its database. Google states that free-tier content may be used to improve its products; do not include learner names, LRNs, grades, scores, attendance details, passwords, or other private information.

Deppy cannot read app records or live queue contents. It provides navigation and workflow guidance from a role-specific system prompt and the FAQs; it cannot change records or make official policy, grading, account, or personnel decisions. Unclear policy or workflow questions should go to the Teacher or School Head.

## FAQ content

Role-specific FAQs in `Dashboards/mascot.js` reflect the pages and workflows in the application:

- Learners can view their subjects, assessment results, attendance, academic grades, reports, announcements, and messages.
- Teachers can manage class rosters and subjects, submit lesson plans for coordinator and school-head review, use TOS and assessments, record class scores and attendance, submit a Teacher's Program, and prepare SF9/SF10 working copies.
- School Heads can approve staff accounts, give final lesson-plan decisions, review Teacher's Programs, manage staff accounts and announcements, and use the school budget pages.
- Subject Coordinators can review lesson plans and see review history. The current coordinator queue is not filtered by subject assignment; the FAQ calls this out so reviewers check each plan's subject and grade.

The detailed workflow reference is `SYSTEM_WORKFLOW_MANUAL_QA.md`.
