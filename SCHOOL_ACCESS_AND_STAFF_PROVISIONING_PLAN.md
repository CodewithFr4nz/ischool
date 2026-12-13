# School Access and Staff Provisioning Integration Plan

## Goal

Remove public staff signup and make the school head the entry point for teacher and subject-coordinator accounts at their school. The school head must choose the specific subject for each coordinator and decide how many coordinators the school needs for each subject; the system must not impose a one-coordinator-per-subject limit. Keep the public homepage informational, with sign-in as its only account action. Learner accounts continue to come from teacher SF1 imports, and school-head accounts continue to be provisioned by the portal administrator.

## What the current system does

- The public homepage links to `signup.php` from the hero, teacher/coordinator/school-head cards, feature section, and closing call to action. The guest header and footer also offer account creation. The login page has a second signup link.
- `pages/auth/signup.php` redirects to the common sign-in page; it no longer creates teacher or subject-coordinator requests. Learner and school-head public signup are unavailable.
- `pages/auth/login.php` is the common sign-in entry point for learner LRNs, staff email addresses, and the portal-admin username. Legacy pending staff records cannot sign in.
- The portal administrator creates active school-head accounts in `pages/admin/admin_dashboard.php` and chooses their district and public school. School-head, teacher, and coordinator records store `school_id` and `school_name` in `users`.
- The school-head dashboard creates and manages school-scoped teacher and subject-coordinator accounts, and can create school-scoped gate-guard accounts. It has no staff signup approval queue.
- Legacy pending staff records are left untouched when the approval queue is removed. They are not activated or deleted automatically and require separate handling if they must be retained.
- District is present in the static school directory and is used when selecting a school. It is not a `users` column. The account and school-head authorization boundary in the current app is the exact `school_id`; district is directory metadata, not a multi-school access boundary.
- `subject_coordinator_subjects` stores school-scoped subject assignments created through Staff accounts. There is no public signup or school-head approval action for staff accounts.
- The school-head Staff accounts list and account actions are scoped to the signed-in head’s exact School ID. Gate guard management is scoped separately to the same School ID.

## Proposed access flow

1. A visitor can read the public homepage and choose **Sign in**. Role-specific login destinations may remain available for student, teacher QR, subject coordinator, and school-head sign-in.
2. The school head signs in to the account that the portal administrator assigned to a specific School ID.
3. In the school-head dashboard, the head creates a teacher or subject-coordinator account. The new account inherits the head’s `school_id` and `school_name`; the form must not let the head select another school or district.
4. When creating a subject coordinator, the school head selects the specific subject area or areas for that person. Multiple coordinators may be assigned to the same subject; the school head decides the staffing count for the school. A coordinator may cover multiple subjects. Save each assignment to `subject_coordinator_subjects`, with the school ID and `assigned_by` set to the school-head user ID.
5. Generate a random temporary password, show it to the school head once after creation, and have the head share it directly with the staff member. Store only its hash. Require a password change at first sign-in; add a `must_change_password` field and first-login password-change step because the current `users` schema does not track this requirement.
6. Teachers continue creating learner accounts through the existing SF1 import. The school head’s separate gate-guard account workflow remains available.

## Integration work

### 1. Remove public signup entry points

- Update `pages/public/index.php`: replace every guest signup/create-account destination with the common sign-in route. Keep the informational homepage and portal descriptions.
- Update `includes/header.php` and `includes/footer.php`: remove the guest **Get started** and **Create account** actions; keep **Sign in**.
- Update `pages/auth/login.php`: remove the **Create an account** switch and explain that staff accounts are issued by their school head. Keep learner LRN, staff email, admin, and role-specific sign-in behavior.
- Retire `pages/auth/signup.php` as a public form. Keep the `.htaccess` route as a compatibility endpoint that redirects old bookmarks and old signup links to `login.php` with a short notice. It must not process POSTed account creation after cutover.
- Remove the signup-only school-picker script include once no page uses it. Search for any other references to `signup.php` before release.

### 2. Add school-head staff account management

- Add a **Staff accounts** or **Manage staff** creation form to the school-head dashboard. Support the teacher and subject-coordinator roles, full name, email, gender if still required by the profile, and coordinator subject assignment.
- Add a school-head-only POST action in `dashboard.php`, available only on the staff-management page. Validate the role against an allowlist, validate all fields server-side, check email uniqueness, hash credentials, and derive school fields from the authenticated school-head record.
- Maintain an authoritative catalog of the subjects offered at each school. For a coordinator, require the school head to choose at least one subject from that catalog. Show current assignments and allow multiple coordinators to be assigned to the same subject; do not reject an assignment because another coordinator already covers it. The current schema has teacher-specific subject names but no clear shared subject catalog; add this catalog as part of the rollout rather than allowing inconsistent free-text labels. The school head decides the number of coordinators needed for each subject.
- Persist the user and related rows in a transaction. For teachers, also upsert `teacher_school_profiles` when that optional table exists, matching the current signup behavior. For coordinators, write subject assignments and the assigning school-head ID.
- Extend `subject_coordinator_subjects` to include `school_id` and backfill it from each assigned coordinator’s `users.school_id`. Add a non-unique index on `(school_id, subject_name)` for scoped lookup; do not add a uniqueness constraint on subject name. Validate that the selected coordinator belongs to the same school on every write. The existing primary key can continue to prevent duplicate assignment of the same subject to the same coordinator while allowing other coordinators to share it.
- Set newly provisioned staff active only after the school head submits the account. Generate a random temporary password and show it once in the creation confirmation for the head to share directly; enforce a first-login password change. If that requires the `users` migration, login transition, and account-settings updates, include them in this same rollout.
- Show the head a list of staff at their school with role, status, coordinator subjects, and actions to suspend/reactivate or reset credentials. For each subject, show all assigned coordinators or that it is unassigned. If suspending a coordinator removes the last assignment from a subject, show that consequence and let the school head decide whether to reassign it as part of the change; do not enforce a minimum or maximum count in code. Do not allow school heads to create school-head accounts, learners, or staff attached to another school.
- Do not expose a staff approval queue. Leave any old pending signup records unchanged; do not activate or delete them automatically.

### 3. Enforce school isolation in staff management

- Scope all school-head staff lists and account actions to `users.school_id =` the signed-in school head’s School ID, in both the page query and the mutation query.
- Restrict school-head staff tools to teachers, subject coordinators, and gate guards at that school. Portal-admin workflows remain the only place for managing school-head accounts.
- Apply the same ownership rule to subject assignment edits, status changes, and password resets. Ignore or reject client-supplied school IDs and verify each target row by role and school in SQL.
- Review other school-head data queries touched by the new page and ensure the signed-in head cannot view or mutate records for a different School ID.

### 4. Data and rollout preparation

- Before deployment, inventory pending teacher/coordinator signups, active staff with missing School IDs, duplicate staff emails, and school-head accounts without a valid directory School ID.
- Confirm the `subject_coordinator_subjects` table exists in deployed databases. If it is missing, apply the existing schema/migration before enabling coordinator creation.
- Backfill `school_id` on existing coordinator assignments from the coordinator user row. Seed the school-subject catalog from the subjects offered at each school and reconcile it with existing teacher subject names. Preserve multiple coordinators assigned to the same subject. The current app binds a school-head account to one School ID and derives its district from the directory; if the intended policy is for a single head to manage coordinator assignments across every school in a district, define that district-level authorization model before implementation.
- Do not auto-activate or delete old pending signup records during rollout. Handle any records that must be retained separately from the new account-creation workflow. Keep active accounts and their passwords intact.
- Ensure each new staff account inherits the school head’s exact School ID. Derive district labels from the school directory when needed for display; do not use district text alone for authorization.
- Roll out in this order: school-isolation fix, coordinator assignment support, school-head staff creation, credential handoff/first-login flow, then public signup removal. This avoids a period where there is no supported staff onboarding path.

## Main files and data structures

| Area | Current integration point |
|---|---|
| Public homepage | `pages/public/index.php` |
| Guest header/footer actions | `includes/header.php`, `includes/footer.php` |
| Login and signup handlers | `pages/auth/login.php`, `pages/auth/signup.php`, `.htaccess` |
| School-head dashboard routing and POST actions | `dashboard.php` |
| School-head navigation/workspace | `includes/staff_dashboard_sidebar.php`, `includes/school_head_workspace.php` |
| Staff listing and password reset | `includes/school_head_password_reset_view.php` |
| Admin school-head provisioning | `pages/admin/admin_dashboard.php` |
| School and district directory | `database/southern_leyte_public_schools.json` |
| User roles and school-scoped subject assignments | `database/ischool_portal.sql`, `subject_coordinator_subjects`, a new migration |
| Optional teacher school profile | `teacher_school_profiles` (when installed) |

## Acceptance criteria

- No public homepage, guest header/footer, login page, or legacy route can create a teacher or coordinator account.
- A guest can still reach sign-in from the homepage, and existing role-specific sign-in links continue working.
- A school head can create a teacher or coordinator only for the exact school assigned to that head.
- The school head chooses the specific subject area(s) while creating a coordinator account and can assign multiple coordinators to the same subject.
- The school-head view shows all current assignments and any unassigned subjects. The school head decides how many coordinators each subject needs; no one-per-subject uniqueness rule or hard-coded coordinator count is enforced.
- Temporary credentials are changed at first sign-in and are not displayed again after creation.
- School heads can only list, reset, assign subjects to, suspend, or reactivate staff attached to their own School ID.
- New teacher and coordinator accounts are created by the school head from Staff accounts; public signup and staff approvals are unavailable. Existing pending legacy records are left unchanged unless separately handled.
- District remains available as school-directory context, while School ID remains the authorization key for school data.
