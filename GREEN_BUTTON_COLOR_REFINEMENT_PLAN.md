# Action Button Color Refinement Plan

## Purpose

Replace the previous green action fills with a consistent blue action color while keeping primary actions clear and readable.

## Implementation status

The shared `#559CFC` action palette and button style updates have been applied. Visual review in the browser remains the final follow-up.

## Scope

- Apply the shared blue palette to the filled green primary, approval, export, and profile-photo action buttons identified in the audit.
- Keep existing blue navigation actions, navy controls, and red destructive actions unchanged.
- Keep green status badges, success messages, progress indicators, icons, and decorative accents unchanged. They communicate state rather than an action.
- Audit inline styles and JavaScript-created controls in addition to the CSS selectors already found.

## Initial style hotspots

- `assets/css/teacher-dashboard.css` defines teacher green tokens twice. The later theme block changes the primary green from `#1f6b45` to the brighter `#078446`, with hover changing to `#056b39`.
- The shared teacher `.button-primary` uses that token, so the green treatment appears across teacher dashboard actions, including the subject setup create button.
- The gradebook form has its own hardcoded `#078446` and `#056b39` button colors, which should be brought under the same token.
- `assets/css/lesson-plan-workflow.css` uses hardcoded `#087b49` for workflow primary actions.
- `assets/css/ilaw-planner.css` uses `#087b49` for the Word export action.
- `assets/css/style.css` contains a separate forest-green primary button (`#234f43`) and a pale green approval action. Confirm whether those views are in the same application scope during the audit.
- Public and authentication pages already use navy primary buttons; keep those intentional brand variants unchanged.

## Proposed visual direction

- Use `#559CFC` as the shared primary action fill, with `#6AA8FC` on hover and `#4388ED` while pressed.
- Use dark navy text `#0D2047` and a restrained matching shadow. It provides at least 4.5:1 contrast against the default, hover, and pressed fills.
- Use neutral gray for disabled actions, preserve existing blue keyboard focus rings, and keep destructive actions red.
- Apply the palette consistently to default, hover, pressed, disabled, and loading states.

## Implementation sequence

1. Complete the source audit across CSS, templates, and JavaScript, and list every green-filled button by page and action.
2. Check whether legacy or standalone views using `assets/css/style.css` are active; include active views and document any inactive view as an exception.
3. Consolidate action colors into shared blue action tokens.
4. Replace hardcoded green button fills and hover colors in gradebook, subject setup, approval, profile photo, workflow, and planner export controls with the shared tokens.
5. Review icon, border, shadow, disabled, focus, loading, and active states so each button remains legible and consistent.
6. Compare the affected pages at desktop and mobile widths, including normal, hover, disabled, and keyboard-focus states.

## Acceptance criteria

- Formerly green primary actions use the shared `#559CFC` palette across the included application views.
- Green hardcoded action fills have been removed from the audited views, except for green status and decorative indicators.
- Dark navy button text remains readable with at least 4.5:1 contrast against each action fill state.
- Hover, pressed, disabled, loading, and keyboard-focus states remain distinct and accessible.
- Blue, navy, and red buttons keep their existing meaning and appearance.
- Green status and success indicators remain unchanged.
- Button labels, destinations, handlers, and form behavior do not change.
