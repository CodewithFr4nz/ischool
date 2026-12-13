# Deppy mascot AI source bundle

This bundle contains the mascot interface, browser logic, Gemini API endpoint, mascot artwork, app integration points, and the app-wide dependencies required by the endpoint.

## Included source files

- `Dashboards/_mascot.php` — renders the mascot panel and its FAQ, tour, and Ask Deppy tabs.
- `Dashboards/mascot.js` and `Dashboards/mascot.css` — browser behavior and styles.
- `Dashboards/api/mascot_ai.php` — signed-in API endpoint and Gemini request logic.
- `includes/header.php` — loads Deppy in the Learner, Teacher, School Head, and Subject Coordinator dashboard shells.
- `includes/app.php` and `includes/functions.php` — the existing iSchool database, session, role, and CSRF helpers used by the endpoint.
- `docs/mascot-ai-setup.md` — project setup notes.
- `assets/images/depedmascot*.png` — mascot artwork states.

## Requirements and configuration

The endpoint uses the iSchool sign-in session, CSRF token, and active account role. It requires PHP cURL and HTTPS access to Google's Gemini API. The static FAQs work without an API key.

The Gemini API key is read server-side and is never returned to the browser. A `GEMINI_API_KEY` PHP/Apache environment variable takes precedence over a website-saved key in the protected `private` folder; `private/config.php` is the final fallback. This source bundle does not contain an API key. Ask Deppy falls back across the documented free-tier Gemini Flash text models; see `docs/mascot-ai-setup.md` for setup and model details.

Ask Deppy sends the current question and up to five recent messages to Google. The app does not save the chat transcript. Users are told not to include learner names, LRNs, scores, passwords, or other private information.

## Integration

The active app hook is in `includes/header.php`; the FAQ entries are organized by the signed-in role in `Dashboards/mascot.js`. Role guidance in the API follows the current workflows documented in `SYSTEM_WORKFLOW_MANUAL_QA.md`. Configure the server-side key before expecting AI replies; FAQs and the dashboard tour remain available without it.
