# Teacher Mobile QR Scanner Plan

## Goal

Let a teacher use a phone's rear camera to scan learner QR cards for a selected class session, while keeping the desktop Teacher Attendance page as the place to manage and review that session. Scans must save to the same subject session and attendance records already used by the teacher dashboard.

## Current foundation

- `includes/teacher_attendance_view.php` already embeds a teacher QR scanner in the Attendance page.
- `assets/js/qr-attendance.js` asks for an environment-facing camera when available. A laptop with only one built-in webcam cannot use software to point it outward. The browser camera API's `facingMode` selects a device direction when one is available ([MDN](https://developer.mozilla.org/en-US/docs/Web/API/MediaTrackConstraints/facingMode)).
- `api/qr/scan.php` already accepts a teacher session ID, checks session and roster eligibility, and saves a QR attendance row with the selected session's subject.
- `attendance` is the existing persistent record store. This feature should not create another attendance table or duplicate scanner API.
- The portal has tab-scoped sessions. New navigation must preserve the current `tab` parameter with `tab_url()`.

## Recommended approach

Build a dedicated, mobile-first **Teacher QR Scanner** page inside the existing teacher portal. It is a companion screen, not a second dashboard or a separate data system.

The teacher signs into the portal on the phone, selects an open session belonging to that teacher, and scans with the phone's rear camera. The scanner submits each credential to the existing QR attendance API. The desktop Attendance page reads those same saved rows and can show them after refresh. A later enhancement may add live updates without reloading the desktop page.

Camera access requires a secure browser context such as HTTPS (or localhost). For phone access, use the HTTPS site URL; plain HTTP on a LAN IP is not a supported camera origin in normal browser settings ([MDN `getUserMedia`](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia)).

## Teacher workflow

1. The teacher opens **Teacher QR Scanner** from the Attendance page or teacher dashboard on the phone.
2. The page lists only the teacher's sessions that are open for today. Each option clearly shows class, grade/section, subject, and session name/time.
3. The teacher chooses a session. If a valid `session_id` was passed from the Attendance page, preselect it, but still verify it on the server.
4. The teacher starts the camera. The page requests the rear-facing camera when available and displays a large preview, scan frame, status, and stop control.
5. After a valid scan, the camera pauses while a result modal shows the learner, grade/section, subject, session, attendance status, and recorded time. **Scan next learner** restarts the camera.
6. On the desktop Attendance page, the same session's attendance list and counts show the saved scan after refresh. Keep an explicit refresh action; decide whether automatic refresh is useful during implementation.

## Scope and requirements

### Scanner page

- Use the existing QR decoder, animated scan overlay, result modal, API endpoint, and duplicate response behavior wherever practical.
- Design for phone portrait widths around 360–430 px, with large touch targets, safe-area spacing, a readable camera preview, and no horizontal page scrolling.
- Show the selected session context persistently above the preview. Provide a clear session switcher and back link to Attendance.
- Show camera permission, insecure-origin, no-camera, and QR-read errors as actionable messages. Stop camera tracks when leaving the page, changing sessions, or opening the result modal.
- Preserve the current manual attendance and review workflows in the desktop Attendance page.

### Session and attendance rules

- A submitted session ID is a selector, never proof of authorization. The server must confirm that the signed-in teacher owns the session, the session is open and scheduled for today, and the learner is on its roster snapshot.
- A subject comes from the authorized session record, not a subject name supplied by the browser.
- Re-scanning a learner already recorded in that session must return the existing duplicate result and must not add another row.
- Continue using the existing `attendance` row, status calculation, and session uniqueness rule. Do not add a second attendance store or a new database migration for this feature.
- Respect the portal's tab-scoped login by generating internal links with `tab_url()`.

### Desktop Attendance connection

- Add a **Open phone scanner** action next to the current open session in `includes/teacher_attendance_view.php`.
- Keep class/session selection and attendance history on the desktop page; put the camera-first workflow on the companion page.
- Keep the desktop view as the source of truth. A scan from either device must use the same session and be visible in the same attendance list.
- V1 may show new phone scans after the teacher refreshes the desktop page. During implementation, assess a lightweight periodic refresh of the selected session; avoid forced full-page refreshes while a teacher is editing a form.

## Likely implementation files

- `pages/teacher/teacher_qr_scanner.php` — authenticated companion route using existing teacher portal routing.
- `dashboard.php` — register the route/tool and load authorized teacher session options.
- `includes/teacher_attendance.php` — reuse or add a helper for today's open sessions and selected-session details.
- `includes/teacher_attendance_view.php` — add the phone-scanner action and preserve selected session context.
- `assets/js/qr-attendance.js` — reuse the existing scan behavior; only add scanner-specific logic if the current data attributes are insufficient.
- `assets/css/teacher-qr-scanner.css` — phone-first layout while retaining the portal's existing visual system.
- `api/qr/scan.php` — reuse the current `mode=class` write path; modify only if an authorization gap is found.
- `.htaccess` — the existing teacher-page rewrite may already route this URL; confirm before adding a rewrite.

## Delivery steps

1. Verify the current teacher scan endpoint's ownership, open-session, roster, and duplicate checks.
2. Add the authenticated scanner route and today's open-session selector.
3. Add the Attendance-page entry point that carries the selected session and tab context.
4. Reuse the existing camera, decoder, animation, result modal, and attendance API; build the phone-first layout.
5. Ensure the desktop Attendance list can show the phone scan after refresh and retain the session's subject/status details.
6. Validate permissions, filtering, duplicate handling, access denial, and camera behavior on supported secure origins.

## Acceptance criteria

- On a phone using HTTPS, the teacher can log in, select their own open session, and start the rear camera.
- A learner on the session roster is recorded once, with the correct session, subject, status, and server-recorded time.
- A second scan of that learner for that session reports a duplicate and leaves the saved record unchanged.
- A learner outside the roster, a closed session, or another teacher's session is rejected server-side.
- The desktop Attendance page shows the same scan in that session after refresh; no parallel or transient attendance store is used.
- The scanner is readable and usable at narrow phone widths, and camera permissions/errors have clear recovery guidance.
- No attendance migration is needed for the companion scanner, and existing teacher/guard attendance records remain untouched.

## Out of scope for v1

- A native Android/iOS app or mandatory PWA installation.
- Replacing the teacher dashboard or adding a separate attendance database.
- Remote camera control from the laptop, peer-to-peer video, or Bluetooth pairing.
- Offline scan queues and later synchronization.
- A cross-device login bypass. The teacher must be authenticated on the phone; session ownership is checked on the server.
- Live updates of every field on the desktop page. Start with shared saved records and refresh; add narrow polling only if needed.
