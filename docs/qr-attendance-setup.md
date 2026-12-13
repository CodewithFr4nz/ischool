# QR attendance setup

QR attendance adds school gate check-in, teacher class-session check-in, learner attendance summaries, printed learner QR cards, and optional guardian arrival emails.

## 1. Apply the database migrations

Back up the database first, then apply these files to the same MySQL/MariaDB database used by the portal, in this order:

1. `database/migrate_teacher_attendance_workflow.sql`
2. `database/migrate_teacher_sf1_classes.sql`
3. `database/migrate_qr_attendance.sql`
4. `database/migrate_qr_learner_wallet.sql`
5. `database/migrate_gate_attendance_visits.sql`

The QR migration adds the `gate_guard` account role and attendance/contact/outbox tables. The learner-wallet migration adds encrypted storage for the active QR token so a learner can view and print it after signing in. The visit migration adds check-out fields and an open-visit uniqueness rule. Existing rows remain in place: older arrival records are labeled as legacy with an unknown departure, and a same-day arrival is kept open so guards can resolve it. Teacher and gate attendance foreign keys prevent deleting a learner account from deleting their attendance history. The QR migration backfills learner school IDs from active imported class rosters where possible.

## 2. Configure protected email settings

The protected `pii_key` is required to show QR cards in the learner dashboard and to encrypt guardian contact data. Guardian addresses are entered by a teacher for a learner on that teacher’s active class roster. Arrival notices remain off until the guardian confirms the verification link. The parent’s Gmail is the recipient; notices come from the school’s verified sender address. A guardian address is not added to the QR code or shown on the guard dashboard.

The existing `private/config.php` returns the portal’s configuration array. Add a `qr_attendance` entry to it (merge this with the existing database settings):

```php
'qr_attendance' => [
    'base_url' => 'https://portal.example.edu',
    'email_api_key' => 'YOUR_RESEND_API_KEY',
    'from_email' => 'attendance@example.edu',
    'from_name' => 'School Attendance',
],
```

This local XAMPP setup has a generated key in `private/qr_attendance_pii_key.php`. Keep that file backed up and use the same key on every app/worker host that shares this database. The file is excluded from source control and the private directory is blocked from web requests. For another installation, generate a 32-byte key with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` and provide it as `qr_attendance.pii_key` or `ISCHOOL_QR_PII_KEY`. Do not create a different key after QR tokens or guardian contacts have been encrypted. The `base_url` must be the public HTTPS portal address so guardians can open verification links. Resend must be configured with a verified sender domain. The other settings can be supplied with `ISCHOOL_APP_BASE_URL`, `ISCHOOL_EMAIL_API_KEY`, `ISCHOOL_EMAIL_FROM`, and optionally `ISCHOOL_EMAIL_FROM_NAME`; environment values take precedence.

Changing the PII key makes existing encrypted learner QR tokens, guardian addresses, and queued email payloads unreadable. Keep a protected backup of it and do not rotate it without a data migration plan.

## 3. Enable email delivery

The portal queues guardian verification and arrival messages in the database. Schedule the CLI worker to run every minute; it sends a small batch, retries temporary provider/network errors, and keeps a delivery status for each message.

For XAMPP, create a Windows Task Scheduler task that runs every minute:

- Program: `C:\xampp\php\php.exe`
- Arguments: `C:\xampp\htdocs\ischool\deploy\qr_attendance_email_worker.php 20`
- Start in: `C:\xampp\htdocs\ischool`

The worker requires PHP CLI, cURL, OpenSSL, and the portal database connection. It refuses web requests and will report a setup error if the sender or API key is missing. If guardian notices are not needed yet, skip this step; gate and class attendance still work.

## 4. Create school gate accounts

Sign in as a school head, set the school ID and school name on the account, then open **School Management → Gate guard accounts**. Create one account per authorized guard and provide the initial password directly. Gate guards are not allowed to sign up publicly. They can only check in learners whose active QR credential belongs to their school, review that school’s recent arrivals, and record a reasoned manual exception when a card is unavailable.

## 5. Issue learner cards from SF1

Set the teacher’s school profile and import the SF1 class roster. Each newly created active learner receives a random opaque QR credential. After import, print the temporary card batch from the confirmation panel. Existing learners with no active credential receive one during the next import of that roster. A teacher can also issue or reissue one card from **Student accounts**; reissuing immediately revokes the previous card. Print bundles expire after 30 minutes.

Learners can view and print their own active QR card from their dashboard. Credentials issued before the learner-wallet migration remain valid, but their original token cannot be recovered from its hash; a teacher must reissue those cards once. Reissuing invalidates the previous printed card.

The QR contains a random credential, not the learner’s LRN or SF1 details. The database stores its SHA-256 hash and an encrypted copy for the learner’s private dashboard display. The gate scan returns only the learner name, gender, grade, and section needed to verify the person at the gate.

## 6. Record attendance

- **School gate:** the guard signs in on a phone/tablet, opens `guard_dashboard.php`, starts the camera, and scans the printed learner card. Duplicate scans on the same school day are acknowledged without creating another gate arrival.
- **Class session:** the assigned teacher opens today’s attendance session and scans learner cards from the QR mode. The attendance record is scoped to the session roster and uses the session’s late threshold. Manual attendance remains available.
- **Guardian email:** from teacher attendance, open a learner’s guardian contact form, enter the adult’s name, relationship, email, and consent. The adult confirms the emailed link before arrival notifications are sent.
- **Learner mobile view:** the learner dashboard shows today’s school-arrival and class-session summary; the attendance page gives the separate gate and class-session history.

Camera access requires HTTPS in production (or `localhost` during local development). On mobile, allow camera access and use the rear-facing camera. The scanner decodes frames in the browser and submits only the opaque credential to the portal; it does not upload camera images.

## 7. Build the local QR assets

The browser scanner and card generator use pinned local libraries, so runtime QR generation/scanning does not call a third-party QR website. If the vendor bundles need regeneration after a dependency update, run `npm install` and then `npm run build:qr` from the project root.

This first release records QR attendance only. Biometric equipment integration is not included.
