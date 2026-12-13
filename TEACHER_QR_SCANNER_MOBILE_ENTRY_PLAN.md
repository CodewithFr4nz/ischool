# Teacher QR Scanner Mobile Entry Plan

## Goal

Let a teacher open the QR scanner directly on a phone or on `localhost` without being sent to the full desktop dashboard. Keep the existing teacher account, sign-in security, QR scanning API, and attendance records.

## Current cause

- The homepage sign-in handler in `pages/auth/login.php` sends successful sign-ins to `login_transition.php`.
- `pages/auth/login_transition.php` currently sends every teacher to `dashboard.php`.
- `pages/teacher/teacher_qr_scanner.php` currently delegates to `dashboard.php`, so it renders the full teacher dashboard shell around the scanner.

Both the post-login destination and the scanner page shell need to change. A separate set of teacher credentials or attendance records is not needed.

## Recommended solution

Create a **scanner-only sign-in flow and page shell** that uses the existing teacher authentication. The scanner becomes its own focused mobile page. The desktop dashboard remains the place to manage classes and review attendance.

### Entry and sign-in flow

1. A signed-out visitor opens `teacher_qr_scanner.php` directly, or chooses a **Teacher QR Scanner** link from the existing sign-in page.
2. The scanner route sends signed-out visitors to `login.php?flow=teacher-qr`, preserving the portal tab context and a valid session selector if one was supplied.
3. The existing login page recognizes only the fixed `teacher-qr` flow and shows a compact scanner-focused sign-in treatment. It uses the same email/password validation and account status checks as the regular login form.
4. The scanner flow accepts teacher accounts only. After successful teacher authentication, it redirects directly to `teacher_qr_scanner.php` instead of the general dashboard transition. Normal homepage sign-ins continue to use the current redirect behavior.
5. A teacher already signed in on that tab goes straight to the scanner. Other account roles receive a clear access message and do not see teacher session information.

Only a fixed, allowlisted flow value controls this redirect. Do not accept an arbitrary `next` URL. Preserve the existing tab-scoped session and CSRF handling.

### Scanner-only page

- Change `pages/teacher/teacher_qr_scanner.php` so it authenticates and authorizes the teacher, loads the teacher’s open sessions for today, and renders a focused scanner shell without including all of `dashboard.php`.
- Reuse the existing session helper, QR decoder, camera controls, result modal, and `teacher_attendance_scan.php` endpoint.
- Keep the session selector, class and subject context, camera preview, scan result, and a small **Open Attendance** link. Omit the general desktop dashboard sidebar and unrelated dashboard content from this route.
- Keep the QR Scanner link in the desktop teacher navigation and the selected-session action on the Attendance page.
- The phone page and desktop page continue to read and write the same attendance records. New scans will appear in the desktop Attendance page after it is refreshed.

## Security and data rules

- A login-flow query parameter selects presentation and post-login destination only; it does not authenticate anyone or grant access.
- The scanner route requires an active teacher account. A learner, guard, coordinator, or school-head account cannot use it to view or submit teacher attendance.
- The server verifies that a selected session belongs to the signed-in teacher, is open, and is for today. The existing QR API verifies learner roster membership and duplicate attendance.
- A session ID is only a selector. Never trust a session, subject, learner, status, or attendance time supplied by the browser.
- Keep using the existing `attendance` table and QR scan endpoint. No new database migration or duplicate attendance store is planned.
- iPhone camera access still requires HTTPS. `localhost` is a secure context when testing from the laptop itself; a phone opening the laptop’s LAN IP still needs an HTTPS origin for Safari camera access.

## Implementation files

- `pages/teacher/teacher_qr_scanner.php` — standalone authenticated scanner controller and mobile shell.
- `pages/auth/login.php` — scanner-flow presentation, teacher-only check, and direct post-login destination while preserving the default homepage flow.
- `includes/header.php` and `includes/footer.php` — shared site framing and scanner assets, if needed by the standalone page.
- `includes/teacher_attendance.php` — reuse the existing helper for today’s open sessions.
- `includes/teacher_qr_scanner_view.php` and `assets/css/teacher-qr-scanner.css` — retain and adapt the scanner interface for the standalone shell.
- `includes/teacher_attendance_view.php` and `includes/staff_dashboard_sidebar.php` — keep desktop entry links.
- `dashboard.php` — remove the scanner from dashboard rendering if the standalone controller no longer uses it.

## Delivery steps

1. Make the scanner route preserve its destination when it encounters a signed-out visitor.
2. Add the fixed `teacher-qr` sign-in mode to the existing login page, including a link into that mode and a teacher-role check.
3. Redirect successful scanner-mode teacher sign-ins directly to the scanner, preserving the tab and safe session selector; leave all normal sign-in destinations unchanged.
4. Convert the scanner route from a dashboard wrapper to a standalone teacher-only page shell.
5. Reuse the existing open-session data, camera implementation, scan modal, QR API, and attendance storage.
6. Keep desktop Attendance and sidebar links pointing to the same scanner route, and ensure the scanner has a link back to full Attendance.
7. Review signed-out, signed-in teacher, wrong-role, invalid-session, and HTTPS messaging flows before delivery.

## Acceptance criteria

- Opening the scanner while signed out shows the scanner-focused sign-in flow rather than the full dashboard.
- A successful teacher sign-in lands directly on the scanner page, with no desktop dashboard landing in between.
- Signing in from the normal homepage continues to land on the normal role dashboard.
- Non-teacher accounts cannot enter the scanner flow or learn which class sessions are open.
- The scanner-only page shows the teacher’s current open sessions, scans through the existing API, and records the selected subject and session.
- The desktop Attendance page shows the same saved scan after refresh; previous records remain intact.
- Camera guidance accurately distinguishes laptop `localhost` from phone access over LAN and HTTPS.

## Out of scope

- New teacher accounts, passwords, login tables, or a second attendance system.
- Replacing the desktop teacher dashboard or changing its normal login destination.
- A native application, camera streaming to the laptop, or automatic live refresh of the desktop Attendance page.
