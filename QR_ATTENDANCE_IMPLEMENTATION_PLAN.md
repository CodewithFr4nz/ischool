# QR Attendance Implementation Plan

## Goal

Add QR attendance in two separate contexts:

1. **School gate arrival:** an authorized guard scans a learner’s QR credential and records the learner’s arrival at school.
2. **Class session attendance:** the assigned teacher scans the learner again for the current subject session.

The gate record and class record must remain separate. A learner’s gate arrival does not automatically mark them present in every class. Biometric attendance is a later source that can use the same attendance rules and audit trail after equipment and a separate privacy review are available.

## Current project foundation

The project already has a manual teacher attendance workflow. It supports scheduled sessions tied to a teacher, class, and subject; snapshots the class roster when a session is scheduled; records present/late/absent; and keeps an audit log for corrections. The `attendance` table has reserved `source_system` and `external_event_id` columns, which can identify future trusted attendance inputs.

Guardian contact support currently covers **phone numbers and SMS consent** through `learner_guardian_contacts` and `attendance_sms_notifications`. The SF1 importer stores a guardian name, relationship, and contact number, but it does not capture an email address. There is no gate-arrival flow or guard account in the main portal role allow-list today. The learner attendance page currently shows date-based attendance history, and the login guidance says parents use the learner account; there is no separate guardian account-to-learner relationship yet.

Relevant existing code includes:

- `database/migrate_teacher_attendance_workflow.sql` — classes, session rosters, attendance fields, guardian phone contacts, audit and SMS tables.
- `includes/teacher_attendance.php` and `includes/teacher_attendance_view.php` — current manual attendance, session management, and guardian SMS contact handling.
- `includes/sf1_import.php` and `includes/teacher_sf1_classes_view.php` — imported and editable SF1 learner/guardian details.
- `pages/learner/learner_attendance.php` and `includes/learner_report_data.php` — current learner attendance history.
- `dashboard.php`, `includes/app.php`, and the `users.role` schema — login, role checks, and dashboard routing that must be extended for a dedicated guard role.

## Research: how other attendance systems use QR codes

These examples show two patterns that matter for this project:

| System/reference | QR attendance pattern | What applies here |
|---|---|---|
| Trinidad and Tobago Ministry of Education’s student QR ID-card proposal | A learner carries an individual QR ID. Gate or transport staff scan it; attendance/access events can sync to a secure portal and make parents aware of arrivals. The document also connects ID cards to class attendance. | Closest match to the school-gate flow. It supports using one learner credential across gate and classroom workflows while recording different event types. The document is a proposal/workflow reference, not a benchmark of a deployed system. |
| Jibble QR kiosk | A person has an individual QR, shown in the app or downloaded as a PDF, and scans it at a shared camera kiosk. Removing the account disables the code. | Supports automatic issuance, printable cards, role-controlled access, and revocation when a learner leaves or a card is replaced. |
| Skoo school attendance | Its product page describes printed student QR IDs scanned with a phone, webcam, or USB scanner at the gate, with parent notifications and offline capture/sync. | Supports starting with a phone camera and leaving USB scanners as a faster optional gate device. Its offline and notification claims are vendor-reported; this plan does not depend on offline support in the first release. |
| Moodle Attendance / QR Code Check | Moodle’s attendance activity can show a QR containing a session URL/password for learner self-check-in. A separate Marketplace plugin describes short-lived rotating QR codes and session/time checks. | This is a different classroom pattern: learners scan a teacher-displayed session code. Our chosen flow has the teacher scan each learner’s ID, so a rotating teacher QR is not required for v1. Moodle’s short-lived sessions are useful later if the school chooses student self-check-in, but they do not replace the gate guard confirming the learner. |

Sources: [Trinidad and Tobago Ministry of Education QR student ID proposal](https://storage.moe.gov.tt/corporate/2022/09/Quick-Response-Identification-Cards-for-Students.pdf), [Jibble QR kiosk help](https://www.jibble.io/help/how-to-use-jibbles-qr-code-kiosk), [Skoo attendance product description](https://skoo.pk/attendance), [Moodle Attendance documentation](https://docs.moodle.org/38/en/mod/attendance/export), and [Moodle Marketplace QR Code Check](https://marketplace.moodle.com/plugins/4203).

## Optimization recommendation

**Use the approach already planned: a QR library packaged with this portal, with the portal issuing learner tokens and rendering cards locally. Do not call a public QR-generator website/API, and do not implement the QR encoding standard from scratch.** The library handles standards-compliant encoding; the portal retains control of credential issuance, validation, revocation, and access to learner information.

For a smooth workflow:

- During SF1 import, create the learner account and QR credential/hash in the existing database transaction. Then show a print action after commit; render the batch on that print view rather than making an external network request during import. The current SF1 parser reads up to 18 learner rows per workbook, so this initial card batch is bounded.
- Render simple SVG codes on demand and avoid saving hundreds of separate QR image files. The deployment container currently installs PHP 8.4 but not the GD image extension; choose an encoder/output format compatible with that runtime, or explicitly add GD if PNG is required. A locally rendered SVG avoids the GD dependency for QR output. Install the pinned Composer dependency in the deployment image build so requests never download libraries at runtime.
- Keep the QR payload short and opaque, use an indexed hash lookup on scan, and send only the decoded token to the server. Decode frames in the browser; never upload camera video or QR screenshots for server-side recognition.
- Throttle camera decoding instead of re-processing every frame at maximum speed. After one successful read, pause duplicate reads while the server validates and records it, then resume when the guard is ready for the next learner.
- Commit attendance first and queue guardian email separately. Email provider delay or failure must never make the scan appear frozen or roll back a valid arrival.
- Load today’s arrivals from the server in one indexed, paginated query. Enforce duplicate protection in the database so two fast scans cannot create two arrival records.
- Start online-only. Offline capture/sync is possible, as some school products advertise, but it needs device queues, trusted timestamps, duplicate resolution, and reconciliation rules; adding that before the core flow works would increase complexity and failure modes.

This keeps the actual scan request small: browser decode → one token lookup → one idempotent attendance write → queued notification. QR image generation is separate from scan-time processing, so the scan does not need to contact a QR generation service.

## Decisions to settle before implementation

1. **Use a dedicated guard role.** Provision guard accounts through a school head or administrator; do not offer this role on public signup. A guard should only scan, see the minimum result needed to confirm the learner, and review that guard’s recent scans.
2. **Keep guardian email in a guardian contact record.** Do not place it in the QR code, the learner’s login email, or a field that guards can edit. Add an authorized contact editor to the teacher/school learner record or guardian-contact workflow.
3. **Have the school system send the email.** The guardian’s Gmail is the recipient address. The message must come from a school-controlled, configured sender; the system should never attempt to send “from” the guardian’s Gmail.
4. **Separate arrival from class attendance.** Gate scans create a school-arrival event. Teacher scans create a record against the selected scheduled subject session.
5. **Use online server validation for the first release.** A scan should not be shown as successful until the server validates the credential and saves the event. Offline queuing can be assessed later.

## Recommended end-to-end flow

### A. Prepare learner credentials and guardian contact

1. An authorized teacher or school administrator reviews the learner’s roster entry and confirms the parent/guardian contact details supplied by the family.
2. They enter the guardian’s name, relationship, email, and whether that email should receive school-arrival notices. Keep this in a dedicated **Parent/guardian contacts** area associated with the learner record. The current SF1 import can continue to provide the existing contact number; it should not assume an email exists.
3. Send a one-time verification link or code to the entered email. Until verification, the record may be saved but no arrival email is sent. Provide a way for authorized staff to correct or deactivate an old address and record who changed it.
4. After the SF1 import succeeds, automatically issue a QR credential for every new learner account created by that import. The current importer skips LRNs that already have accounts, so add a separate authorized **Issue missing QR** action for existing learners who need a first card. Updating roster details later must not silently invalidate a learner’s card.
5. Show an import completion summary with a **Print QR cards** action for newly issued credentials. Keep raw QR tokens only in a short-lived, teacher-scoped server-side result bundle for printing; do not put them in URLs or logs, and clear them when printed or expired. Authorized staff can reissue a lost card later, which revokes the old credential before the replacement is printed.

The contact should be entered from information provided by the parent/guardian, not guessed from a student account and not typed by the guard at the gate. Teachers may enter it if the parent supplied it and the school authorizes that staff workflow. Where available, let the parent/guardian confirm the address directly.

### B. At the school gate

1. The guard signs into the restricted **Gate Check-in** dashboard on a phone or tablet and chooses **Scan learner QR**.
2. The browser camera reads the QR; the client submits only the opaque credential to the server over HTTPS.
3. The server checks that the credential exists, is active, belongs to an active learner in the guard’s school, and has not already recorded that learner’s arrival for the school day.
4. The screen shows a concise result: learner name, grade, section, arrival time, and a clear **Arrived** or **Already checked in** state. Gender is not needed for the normal check and should be omitted unless the school documents a specific operational need. Do not show the full SF1 record, LRN, address, birth date, or guardian email to the guard.
5. Save the arrival event and an audit record with server time, scanner account, credential, source, and result. A duplicate scan should return the existing arrival and must not create another event or send a second email.
6. If an active, verified guardian email has arrival notices enabled, queue one notification. Missing email, unverified email, or email service failure must not block the learner’s arrival from being recorded.

### C. In the classroom

1. The teacher opens the existing Attendance page and selects the scheduled subject, class, date, and session.
2. The teacher starts **QR scan** for that session. The server validates that the session belongs to the teacher, the scanned learner is on that session’s roster snapshot, and the session remains open.
3. Save one attendance row for the learner/session. Determine present/late from the server-recorded time and the existing session start and late threshold. Repeated scans show the already-recorded result instead of changing it.
4. Keep manual entry available for exceptions. Corrections must continue to require a reason and create an audit entry.

The first release should send the guardian email for **gate arrival only**. Repeated subject-by-subject emails could overwhelm families. Class scan email summaries can be considered later as a school-configurable digest after the gate flow works.

## Where the guardian Gmail belongs

Add it to a **Parent/guardian contacts** editor attached to the learner’s school record. A practical first location is alongside the existing guardian-contact management in Teacher Attendance, with a direct link from the SF1 learner record so staff can update it while reviewing the learner. It should not be part of the guard’s scan form, and it should not be encoded into a QR.

The current `learner_guardian_contacts` table is designed around a required phone number and SMS consent. To avoid breaking the SMS workflow, add a sibling email-contact table in the first migration (for example, `learner_guardian_email_contacts`) linked to the learner and optionally linked to an existing guardian contact. Include guardian name/relationship, protected email value, keyed lookup hash if needed, verification state/time, active state, notification preference, who created/updated it, and timestamps. If implementation review finds a safe way to make the existing contact model channel-neutral without disrupting SMS, that can replace the sibling table, but preserve existing contacts and notification history either way.

The public learner account is not a substitute for this contact record. In the current portal parents use the learner’s login; do not overwrite or repurpose the learner’s account email for the guardian.

## Data and service design

### QR credentials

- Add a `learner_qr_credentials` table linked to `users.id` for learners, with issue/optional expiry/revocation timestamps, issuer, credential status, and a hash of the secret token.
- Generate a long, unpredictable token using a cryptographically secure random source. The printed QR contains only that opaque token or identifier/secret pair; it contains no name, LRN, gender, grade, section, email, or database key.
- Store a one-way token hash where feasible. Do not log raw QR values, include them in URLs, or return more learner data than the guard screen needs.
- Support revocation and replacement. A copied QR is still a copied credential, so the scan result should be paired with the guard’s visual check and the school’s learner-ID policy.
- Separate **credential issuance** from **QR image generation**: the server creates and stores the credential hash; a maintained PHP QR library converts the newly issued opaque token into a printable SVG/PNG card locally. No QR website or external image service receives learner information. Do not hand-code the QR encoding algorithm or paste generated codes from public generator sites.
- The project currently has no Composer manifest, while its deployment container uses PHP 8.4. Add a pinned QR package through Composer, commit the lockfile, and install dependencies during the deployment image build—not on a learner import or scan request. Confirm the package works in both the local XAMPP PHP runtime and deployment. A QR library only renders/encodes the code; the phone scanner needs a separate QR decoder.
- Keep only the token hash in the database. Show/print the generated card immediately after import; for later printing, use an authorized reissue flow that revokes the old token and creates a new one, rather than trying to recover the old secret.

### Attendance records

- Add a `gate_attendance_events` (or equivalent) table for gate arrivals; retain `learner_user_id`, school/date in the app’s `Asia/Manila` attendance timezone, server scan time, scanner user, QR credential, event source, and any manual-exception reason. Enforce one successful arrival per learner per school day for the initial entry-only workflow.
- Reuse `teacher_attendance_sessions` and `attendance` for subject/class scans, adding QR source metadata only if the current generic source columns do not fully cover the needed audit detail. Enforce the existing unique learner/session behavior.
- Record corrections and exceptions in an auditable way. A manual gate exception should require a reason and be visibly labeled as manual, not disguised as a QR scan.
- Keep the data contract able to accept a future `biometric` source through the same server-side attendance service. The biometric device must not bypass roster validation, duplicate rules, audit logging, or notification rules.

### Guardian email delivery

- Add a durable email outbox/notification table with a unique key per gate event, guardian contact, and message template; record queued/sent/failed state, attempts, timestamps, and provider message ID.
- Enqueue the notification only after the gate event is committed. Deliver with a configured SMTP or email provider from a school-controlled address; keep credentials outside source code in environment/private configuration.
- Retry transient provider failures without creating duplicate messages. If a background worker or scheduled job is unavailable in the deployment, decide on a bounded dispatch mechanism before implementation; do not make camera requests wait on email delivery.
- Keep the message short: learner arrival at school and time, school identity, and a contact route for questions. Send only to that learner’s verified, active contact whose arrival notices are enabled under the school’s approved policy. Do not include the student’s full profile, LRN, gender, grade/section, or other children’s data.

## Dashboards and access

### Responsive UI requirements

Build these screens into the existing portal visual system and responsive dashboard shell. The teacher portal adapts attendance filters at 900px, stacks its workspace content by 720px, and switches to one-column filters at 430px. The learner dashboard already stacks at 760px and collapses its summary grid to one column at 380px. Reuse the relevant role-specific breakpoints and shared styles instead of creating a disconnected visual design.

**Desktop and wide tablet**

- Keep the existing teacher sidebar and page header. Place session/class controls and scan controls in the normal teacher workspace; show the camera panel beside a compact session roster/progress panel when the available width allows.
- Give the guard a focused Gate Check-in page with a large scan area, clear current status, and a recent-arrivals list. Keep scan controls visible without making the guard scroll through reports.
- Preserve existing table density on wide screens, with learner, class/subject, scan time, source, and status aligned in readable columns.

**Mobile and narrow tablet**

- At the portal’s current tablet/mobile breakpoints, collapse to one column: session selection, scanner, latest scan result, then roster/recent arrivals. The camera preview must fit the viewport without sideways scrolling.
- Use large touch targets (at least 44px high), full-width primary actions, readable status text, and explicit controls to start/stop the camera and continue to the next scan. A scan result should not be hidden beneath the camera preview.
- Replace wide attendance tables with stacked learner rows/cards or a contained scroll region; keep the learner name and present/late/duplicate state visible without horizontal page scrolling.
- Keep guardian contact forms in one column on phones and two columns only when the viewport supports them. Mask the email address in summary rows.
- Support portrait and landscape camera use, camera permission denial, low-light/scan failure, and a clear manual exception path. Stop the camera when the guard leaves the scanner view or switches away.
- Keep the learner/parent attendance view readable as separate **School arrival** and **Class attendance** sections, with date/time/status and subject details wrapped on small screens.

**Learner dashboard on mobile**

- Preserve the current learner greeting, navigation drawer, quick links, and compact summary-card grid. At the learner dashboard’s existing 760px breakpoint, keep summary cards in two columns; at 380px and below, stack them in one column.
- Add a compact **Today’s attendance** summary card to the learner home: show school arrival time/status and a concise count/status for today’s class sessions, with a clear link to the full Attendance page. Keep the existing overall attendance percentage as a separate summary so daily and historical figures are not confused.
- Do not put the full attendance table on the home screen. On the mobile Attendance page, show gate arrival and subject-session records as stacked rows/cards with date, time, subject (for class records), status, and source; keep filters simple and avoid horizontal page scrolling.
- Keep the dashboard readable for a parent using the learner account as well as the learner. Do not show guardian email or other learners’ records in the learner’s attendance summary.

**Shared layout and interaction rules**

- Reuse existing type, colors, button, card, and form styles from the current dashboard. Keep desktop and phone workflows visually consistent while simplifying the guard page for quick gate use.
- Use labels and icons in addition to color for success, duplicate, invalid, and offline/error states. Announce scan outcomes to assistive technology and maintain a visible keyboard/focus state for controls.
- Validate the layouts at phone widths around 360–430px, tablet widths around 720–900px, and desktop widths above 1024px. No primary action, scan result, or learner identity should be clipped or require sideways page scrolling.

### Guard dashboard

- Dedicated landing page with camera scanner, scan status, today’s successful arrivals, duplicate/already-recorded state, and a restricted manual exception flow.
- No roster-wide learner search, export, learner-record editing, guardian-email access, subject attendance editing, or SMS/email settings.
- Add a dedicated non-public `guard` role and account provisioning path. Update the authoritative role schema, login allow-list, role labels, route checks, and dashboard navigation together. Scope every lookup and event to the guard’s assigned school.

### Teacher dashboard

- Keep the current scheduled-session workflow and add camera scanning to the selected open session.
- Preserve roster snapshot membership, present/late logic, manual entry fallback, finalize/cutoff behavior, and correction audit trail.
- Add a visible source label (QR or manual) to records and show per-session scan progress.
- Add guardian email management in the authorized contact workflow; show masked address and verification/notification status, not the full address in broad roster views.

### Learner/parent view

- Extend the learner Attendance page to distinguish **School arrival** from **Class attendance** and show date/time, status, subject/class, and source where useful.
- Keep access constrained to the signed-in learner. Because the portal currently has parents use the learner account, independent guardian logins and multi-child linking remain a separate future feature.

## Security, privacy, and operational safeguards

- Treat attendance and roster data as protected education information. Agree the school purpose, lawful basis, notice wording, recipient rules, and retention period with the school’s privacy lead before rollout. The National Privacy Commission’s education-sector guidance emphasizes institutional accountability, transparency, legitimate purpose, and proportionality; the Data Privacy Act also requires those general principles. This plan is an engineering recommendation, not a legal determination.
- Use HTTPS in deployment. Browser camera access through `getUserMedia()` requires a secure context and user permission; on a phone, plain HTTP on a local network will not be sufficient.
- Validate every scan on the server. Enforce authentication, role/school scope, CSRF protection for state-changing requests, rate limits for invalid credentials, and safe error messages that do not reveal whether an arbitrary learner exists.
- Use server time as the authoritative scan time. Do not trust a timestamp submitted by the phone.
- Do not claim email delivery when only queued or accepted by the provider. Show delivery state to authorized staff and keep notification failures separate from attendance status.
- Define retention/deletion for QR credentials, raw scan events, email outbox records, and audit logs. Restrict exports and avoid logging token values or message content unnecessarily.
- Include a non-camera fallback: a guard can use an authorized staff-confirmed exception workflow if the camera, phone, or learner card fails. It must be rate-limited, require a reason, and be auditable.
- For first rollout, require connectivity and display a clear offline/error state. Do not mark an arrival successful locally and sync it silently later.

## Delivery phases

### Phase 0 — Confirm rules and deployment prerequisites

- Confirm which school account provisions guards and the school boundaries each guard can access.
- Confirm the school’s arrival-email purpose, acceptable notice/consent language, recipient selection rule, retention, and correction process with the school head/privacy lead.
- Confirm deployment uses HTTPS on guard devices and identify the available email provider and scheduled/background-job option.
- Decide whether gate arrival is once per learner per school day, how late arrival is defined, and who can make a manual correction.

### Phase 1 — Data foundation and contact maintenance

- Add an idempotent migration for the guard role, QR credentials, gate arrival events, guardian email contacts, and email outbox while preserving existing attendance/SMS records.
- Add protected guardian-email capture, verification, activation/deactivation, and audit trail to the authorized learner/contact workflow.
- Hook credential issuance into the successful SF1 import transaction for each new learner account created, and show a short-lived printable QR-card bundle after commit.
- Add an authorized “issue missing QR” action for existing learners currently skipped by duplicate-LRN import, plus reissue, revocation, and status display from the learner-record page.

### Phase 2 — Gate guard dashboard and arrival flow

- Add the restricted guard route and dashboard.
- Implement browser camera permission/QR scan, server validation, learner confirmation result, duplicate handling, manual exception, and arrival history.
- Implement the gate arrival unique rule and event audit.

### Phase 3 — Guardian arrival email

- Configure the school-controlled sender and secure provider credentials.
- Queue one idempotent message after a successful first arrival and process retries/status callbacks if available.
- Add a contact-ready indicator and email delivery status in authorized staff views.

### Phase 4 — Teacher subject QR scanning

- Add scan mode to the existing teacher session page.
- Validate the active session and snapshotted roster server-side; calculate present/late using existing thresholds; keep corrections audited.
- Show scan source and session progress. Keep manual entry available for exceptions.

### Phase 5 — Learner/parent visibility and controlled rollout

- Update the learner Attendance page to separate campus arrivals and class-session attendance.
- Pilot with one school, one gate device, and a small set of classes; review scan speed, duplicate handling, email delivery, lost-card process, and manual exceptions before expanding.
- Keep biometrics out of the first release. When equipment becomes available, do a separate assessment and connect it through the same attendance service/source and audit rules.

## First-release acceptance criteria

- A guard cannot sign up publicly or open teacher/admin functions; a school head/admin can provision and deactivate a guard account.
- A valid learner QR records one gate arrival for the school day and shows the correct name/grade/section and time; a duplicate scan returns “already checked in” and does not duplicate the arrival or email.
- A successful SF1 import issues a QR for each newly created learner and offers a protected print bundle; re-importing an already registered LRN does not silently replace an existing QR.
- An expired, revoked, malformed, or out-of-school QR is rejected without exposing learner details.
- An unverified/missing guardian email does not prevent the arrival record; a verified guardian with notices enabled under the school’s approved policy receives at most one school-sent arrival email for that arrival.
- A teacher scan is accepted only for a learner on the selected teacher-owned session roster, creates one class attendance record, and applies the configured present/late threshold based on server time.
- Manual corrections remain available with a reason and audit record; the learner view keeps school arrival and class attendance distinct.
- Existing manual attendance, SMS contacts, SMS delivery history, and legacy attendance records continue to work after migration.
- Guard, teacher, and learner attendance screens fit the existing desktop and mobile dashboard layouts, including narrow phone widths without clipped primary actions or horizontal page scrolling.
- The learner home dashboard shows a readable daily arrival/class summary in its existing mobile card grid, and the detailed attendance page separates gate arrivals from class sessions.

## Research sources

- [Republic Act No. 10173, Data Privacy Act of 2012 — Official Gazette](https://officialgazette.gov.ph/2012/08/15/republic-act-no-10173/) — transparency, legitimate purpose, and proportionality principles; security safeguards and data-subject rights.
- [Data Privacy Council Education Sector Advisory No. 2020-1 — National Privacy Commission](https://privacy.gov.ph/wp-content/uploads/2023/05/DP-Council-Education-Sector-Advisory-No.-2020-1.pdf) — education-sector accountability, education information, purpose, proportionality, and transparency considerations.
- [NPC PHE Bulletin No. 17 — National Privacy Commission](https://privacy.gov.ph/npc-phe-bulletin-no-17-update-on-the-data-privacy-best-practices-in-online-learning/) — student-data communications should reach the intended recipients directly and not be posted publicly.
- [Session Management Cheat Sheet — OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html) — client tokens should be unpredictable and meaningless, with sensitive meaning kept server-side; recommends strong random token generation.
- [MediaDevices.getUserMedia() — MDN](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia) — camera access requires a secure context and user permission.
- [Endroid QR Code — GitHub](https://github.com/endroid/qr-code) — example of a PHP QR encoder installed with Composer and able to write SVG/PNG output; select a version compatible with the project’s PHP runtimes.
- [Trinidad and Tobago Ministry of Education QR student ID proposal](https://storage.moe.gov.tt/corporate/2022/09/Quick-Response-Identification-Cards-for-Students.pdf) — QR ID use for gate/transport scanning, attendance, portal sync, and parent awareness.
- [Jibble QR kiosk help](https://www.jibble.io/help/how-to-use-jibbles-qr-code-kiosk) — individual printed/app QR codes scanned at a shared device, with account-linked access and revocation behavior.
- [Skoo school attendance](https://skoo.pk/attendance) — vendor-described school gate QR scanning across phone/webcam/USB devices, with parent notifications and offline sync.
- [Moodle Attendance documentation](https://docs.moodle.org/38/en/mod/attendance/export) and [QR Code Check plugin](https://marketplace.moodle.com/plugins/4203) — session QR attendance, including short-lived rotating codes in the plugin.
