# Announcements Consolidation and School Identity Plan

## Goals

- Bring the teacher Class updates workflow into the existing Announcements page.
- Show the signed-in staff member’s School ID and school name on every staff dashboard page reached through the sidebar or navbar.
- Preserve existing announcement delivery, read tracking, and saved class updates.

## Proposed Announcements experience

Use `staff_announcements.php` as the shared teacher announcements page, with two views:

1. **School updates** shows announcements sent by the school head, with the existing inbox and read state.
2. **Class updates** contains the current teacher class announcement composer and sent history from `teacher_announcements.php`.

Teachers can switch between the views using page tabs. The navbar **Announcements** link opens School updates; **Class updates** opens the same page with the Class updates view selected. Messages and account settings remain separate destinations. Coordinators see School updates only. School heads keep their announcement publishing workflow in the school head dashboard. Learner announcement reading stays on `learner_announcements.php`.

Keep `teacher_announcements.php` as a compatibility route that redirects to the combined page’s Class updates view, so existing bookmarks and older links continue to work. Reuse the current announcement tables and helper functions; do not merge the two announcement data types in SQL.

## School identity on every staff dashboard page

Render the identity in the shared dashboard header so it appears on each sidebar and navbar destination without adding separate markup to every page. Show the complete value, for example **303461 Hingatungan Elementary School**. At narrow widths, place it in a dedicated row below the navbar so neither the School ID nor school name is truncated or hidden.

Use `users.school_id` and `users.school_name` as the shared identity source for teachers, subject coordinators, and school heads. For teachers, retain `teacher_school_profiles` as a fallback for legacy records and optional district/division details. The current header identity is only populated on `dashboard.php` and only for teachers, so move identity resolution into a shared include used by the dashboard header.

Before rollout, review active staff records for missing school identity. Backfill teacher records from `teacher_school_profiles` where possible. Keep the existing account settings form as the correction path for staff records that still lack a School ID or school name.

## Implementation phases

1. Add a shared school identity resolver and display component; connect it to the common staff dashboard header.
2. Refactor the teacher Announcements page into School updates and Class updates views, reusing the current class announcement composer/history and school update inbox.
3. Point the two navbar shortcuts to the appropriate view on the combined page; retain the legacy Class updates URL as a redirect.
4. Audit every teacher, coordinator, and school-head sidebar/navbar destination to confirm it uses the shared header and displays the same complete identity.
5. Check responsive behavior and role access, then verify that publishing, reading, unread counts, and prior links still work.

## Completion criteria

- Teachers can access both school updates and class updates from one Announcements page.
- The Class updates navbar shortcut opens the Class updates view on that page.
- Existing announcement records and read states remain available.
- The School ID and full school name are visible on every staff dashboard page reached from the sidebar or navbar, including messages and account settings.
- The identity remains fully readable at desktop and mobile widths.
- School head, coordinator, teacher, and learner announcement permissions remain role-appropriate.
