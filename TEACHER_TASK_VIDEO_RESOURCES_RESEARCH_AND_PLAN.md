# Teacher task video and link resources: research and plan

**Reviewed:** November 24, 2026  
**Scope:** Let teachers attach video and web resources to assignments, projects, and online assessments, then let eligible learners open or play them from their dashboard.

## Recommendation

Add a **Learning resources** section to the teacher authoring forms. Let a teacher upload a video file or add titled HTTPS links, separately from task directions or assessment instructions. Store uploaded videos in protected file/object storage, not in the database. On the learner detail page, play uploaded videos with the browser’s video controls and render supported provider links in an inline player. Show other URLs as ordinary safe links. Keep a fallback link available.

For the first release, accept MP4 and WebM uploads, recognize YouTube and Vimeo links, and render other URLs as clickable links. Do not accept pasted iframe/embed HTML or try to embed arbitrary websites. Do not autoplay. Load video only when the learner chooses to play it. Keep the file limit configurable and choose durable storage for deployed environments.

## Implementation status

Implemented in the teacher dashboard and learner detail pages. Teachers can add up to five titled HTTPS links and one uploaded video to assignments, projects, and online assessments. Uploaded MP4/WebM videos use a 2 GiB default cap (configurable up to 20 GiB), private storage, chunked transfers, and retry handling. Local XAMPP uses 4 MiB chunks; configured S3-compatible storage receives 8 MiB multipart parts directly from the browser. Learner playback is access checked and supports byte-range seeking for local files; supported YouTube and Vimeo links are embedded with a source-link fallback.

Apply `database/migrate_teacher_work_resources.sql`. Local development defaults to `private/teacher_work_videos`. A serverless or multi-server deployment needs private S3-compatible storage configured as described in [docs/teacher-video-storage-setup.md](docs/teacher-video-storage-setup.md). Syntax checks passed for the changed PHP files and upload JavaScript. Live object-storage upload/playback was not run because this workspace has no configured storage credentials.

## Research findings

### Quipper as a workflow reference

Quipper’s publicly available 2020 manual documents teachers publishing teacher-created materials, opening them in QLink, and selecting topics to send as assignments. It describes QLearn as where students access teacher-provided materials and assignments. This supports the useful product pattern: author or select content in the teacher portal, assign it to classes, and expose it in the learner portal. The manual does **not** establish that Quipper embeds arbitrary external video links in a learner page, so the plan uses it as a workflow reference rather than a claim of feature parity. [Quipper School manual (2020), teacher-created content and QLearn](https://www.quipper.com/id/blog/wp-content/uploads/2020/03/ID-Quipper-Manual-2020.pdf)

### Video playback options

- **YouTube:** Google documents player embeds using a constructed `https://www.youtube.com/embed/VIDEO_ID` URL. Embedded players must be at least 200 × 200 pixels; Google recommends 480 × 270 pixels or larger for 16:9 video. YouTube’s privacy-enhanced mode uses `youtube-nocookie.com`; this reduces personalization from embedded views but is not a promise that no data is sent to the provider. [YouTube embed parameters](https://developers.google.com/youtube/player_parameters/) · [YouTube privacy-enhanced mode](https://support.google.com/youtube/answer/171780)
- **YouTube playback constraints:** Autoplay can be blocked by browsers and causes data collection when enabled, so playback should be learner initiated. YouTube also requires its embedded player to identify the client through a `Referer` or equivalent. Because this is a school portal used by minors, confirm the applicable child-directed designation and YouTube policy requirements before enabling YouTube embeds in production. [YouTube IFrame API reference](https://developers.google.com/youtube/iframe_api_reference) · [YouTube embedded-player requirements](https://developers.google.com/youtube/terms/required-minimum-functionality) · [YouTube API terms on child-directed clients](https://developers.google.com/youtube/terms/api-services-terms-of-service)
- **Vimeo:** Vimeo supports responsive embedded players, but its help documentation notes that custom video URLs cannot be embedded. A video’s privacy or embedding settings can also prevent playback on another site. Keep an external-link fallback. [Vimeo embedding instructions](https://help.vimeo.com/hc/en-us/articles/12426259908881-How-to-embed-my-video) · [About Vimeo embeds](https://help.vimeo.com/hc/en-us/articles/35536537460241-About-embedding-videos)
- **Direct video files:** The browser’s HTML `<video controls>` player can play supported media files, but playback depends on the file format, codecs, browser, and source server. Include a fallback link and limit direct playback to known video extensions rather than assuming every URL ending in a media-like path works. [MDN: HTML video and audio](https://developer.mozilla.org/en-US/docs/Learn_web_development/Core/Structuring_content/HTML_video_and_audio) · [MDN: media types](https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/MIME_types)

### Uploaded video storage

OWASP recommends restricting file types, checking the actual file content rather than trusting the browser-supplied MIME type, generating server-side filenames, enforcing size limits, and storing uploads on a separate host or outside the webroot with access controls. These safeguards are especially important for teacher uploads because the resulting video is displayed inside learner accounts. [OWASP File Upload Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html)

iSchool already stores learner assignment files in a protected `private/assignment_submissions` folder and validates extensions against detected MIME types. Teacher lesson slides are saved as database BLOBs, but video files are much larger; keep video bytes out of MySQL and store only metadata and a storage key in the database. The local Vercel deployment notes state that container filesystem writes are not durable and that `private/` is excluded from deployment. Use private object storage for a deployed environment; a local private directory is suitable only where that filesystem is durable and backed up. [iSchool Vercel deployment notes](deploy/vercel/README.md) · [OWASP storage guidance](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html)

For Vercel Functions, the documented standard request/response body limit is 4.5 MB, and Vercel recommends direct client uploads to Blob for larger files. The repository’s Vercel setup uses a custom Dockerfile, so confirm the actual request path and limits for that deployment before setting an upload cap. In either case, a direct-to-object-storage upload avoids sending large video bytes through the PHP request and supports durable storage. [Vercel Function limits](https://vercel.com/docs/functions/limitations) · [Vercel large-upload guidance](https://vercel.com/docs/errors/function_payload_too_large) · [Vercel storage overview](https://vercel.com/docs/storage)

### Safety and accessibility

Only construct embed URLs from validated provider hostnames and recognized video IDs. Escape rendered values, use `noopener noreferrer` for external links, and never insert a teacher-provided URL or HTML string into the page as executable markup. OWASP recommends validating URLs and avoiding unsafe DOM insertion; it also advises sandboxing untrusted frames. A narrow provider allowlist avoids the need to embed untrusted sites. [OWASP HTML5 Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/HTML5_Security_Cheat_Sheet.html)

Keep captions available through the provider’s controls and give each iframe a meaningful title. W3C’s WCAG 2.1 guidance requires captions for prerecorded synchronized audio/video, except when the video is already an equivalent text alternative. Encourage teachers to choose captioned videos and provide directions or a transcript when possible. [W3C: Understanding captions for prerecorded media](https://www.w3.org/WAI/WCAG21/Understanding/captions-prerecorded)

## Pre-change iSchool baseline

- The teacher dashboard combines assignments, projects, and assessments at [pages/teacher/teacher_assignments.php](pages/teacher/teacher_assignments.php) and [includes/teacher_classroom_tasks_view.php](includes/teacher_classroom_tasks_view.php).
- Assignment/project authoring saves title, instructions, response settings, schedule, and class targets through [includes/teacher_classroom_tasks.php](includes/teacher_classroom_tasks.php). The `teacher_tasks` table stores instructions but has no resource field. The teacher form currently has one directions textarea.
- Learner task details are rendered in [pages/learner/learner_assignment.php](pages/learner/learner_assignment.php). The learner task list is [pages/learner/learner_assignments.php](pages/learner/learner_assignments.php). Task visibility already depends on active class membership and publication status.
- Online assessment authoring uses [includes/teacher_assessment_builder_view.php](includes/teacher_assessment_builder_view.php) and the `save_assessment_builder` handler in [dashboard.php](dashboard.php). The `assessments` table already has a `description` field for instructions, but no resource list.
- Assessment delivery data is assembled in [includes/learner_assessment_delivery.php](includes/learner_assessment_delivery.php); the learner’s assessment list and detail views are [pages/learner/learner_assignments.php](pages/learner/learner_assignments.php) and [pages/learner/learner_assessment.php](pages/learner/learner_assessment.php). The learner assessment detail page already separates directions, lesson-slide download, and questions.
- Existing task instructions and assessment descriptions should remain plain text. Rendering resource links inline inside those text fields would make validation, ordering, previews, and safe player selection harder.

## Implementation plan

### 1. Define the resource behavior

Use the same authoring concept in assignment, project, and assessment forms:

- A repeatable list of up to five resources, each with a short display title and HTTPS URL.
- A preview or provider label in the teacher form, plus a clear note that some videos may disallow embedding.
- Supported YouTube/Vimeo links and direct `.mp4`/`.webm` URLs play inline on the learner detail page. Any other valid HTTPS URL appears as a normal link.
- Keep the embedded player off the assignment/assessment list cards; show a small “Video” or “Resources” indicator there. Render the actual player on the task or assessment detail page to avoid loading several third-party players on dashboard lists.
- Playback starts only after the learner presses play. Keep captions and player controls, and include a provider link for blocked or unsupported playback. Video playback requires internet access; do not imply that externally hosted video is available offline.

### 2. Add resource storage and validation

Create an additive migration, for example `database/migrate_teacher_work_resources.sql`, with ordered resource tables for tasks and assessments. Store `title`, `resource_url`, and `sort_order`; keep provider/player URLs derived at render time from the stored source URL. Use foreign keys to the owning task/assessment and enforce teacher ownership in server-side writes. Extend schema-readiness handling so old installations can still show existing tasks and assessments when the migration has not been applied.

Add a shared server-side URL normalizer/classifier. Require `https`, reject credentials and malformed URLs, cap URL/title lengths and resource count, and recognize only exact approved provider hosts and URL patterns. Derive the video ID and build the iframe URL from fixed provider domains. Never save or render raw embed HTML. Unknown hosts stay as external links. Preserve provider query values only when they are safe and needed (for example, a supported Vimeo privacy hash); otherwise retain the original URL solely for the fallback link.

### 3. Extend teacher authoring and save flows

Add the resource editor to the assignment/project form and assessment builder. Let a teacher attach one uploaded video per work item plus up to five titled web links; replacing or removing the upload should be explicit. Show upload progress and the file size/type before saving. Include saved resources when editing, and retain submitted rows when validation fails. Update save handlers to validate and save the parent and ordered resource rows in one transaction. Draft resources should become visible only when the task or assessment is published under its existing rules.

For uploads, use an upload adapter with two storage backends: a protected local directory for local XAMPP use, and durable private object storage for production. The deployed path should issue a short-lived, teacher-scoped upload authorization so the browser sends the large file directly to storage; a finalization request then verifies the uploaded object and attaches its storage key to the teacher-owned task or assessment. Do not accept public storage URLs as authorization. Validate extension, detected MIME/container, actual byte size, and teacher ownership; generate random object names; set a per-file cap and per-teacher quota; and clean up replaced or removed objects. Prefer MP4 for broad playback compatibility; allow WebM if the target mobile browsers are confirmed to support the uploaded encoding. Do not transcode in the first release.

### 4. Display resources to learners

Fetch task resources only for a task returned by the learner’s existing authorized task query. Fetch assessment resources only after the existing published-assessment, active-roster, and class-target checks succeed. On detail pages, place a “Learning resources” panel with each title, player or ordinary link, and provider fallback before the learner’s response form or assessment questions. Keep the task and assessment list cards lightweight; a resource count or video badge is enough.

Use a responsive 16:9 container for uploaded and embedded videos, meaningful iframe titles, keyboard-accessible controls, and safely escaped URLs. Serve uploaded files through an authorization check that reuses the task class membership or assessment target rules. Support HTTP byte-range requests, or use object storage delivery that supports seeking, so learners can move through a video without downloading it from the beginning each time. For YouTube, use the privacy-enhanced host where supported and preserve the referrer behavior YouTube requires. A provider error or embed restriction must still leave the learner with a visible link to open the source.

### 5. Release and review

Apply the migration and configure durable storage in the target environment, then manually review teacher upload/link, edit, replace, remove, and publish flows. Review learner playback for a small and near-limit MP4, WebM if enabled, YouTube, Vimeo, an ordinary HTTPS link, and a provider URL that cannot be embedded. Confirm range seeking, mobile playback, upload size errors, cleanup, and that resources are hidden from learners outside the assigned active class. Confirm existing work without resources remains unchanged. Review YouTube’s current child-directed and privacy requirements before enabling that provider in production.

## Acceptance criteria

1. Teachers can upload one supported video and attach up to five titled URLs to assignments, projects, and online assessments; they can edit or remove these resources.
2. Uploaded video bytes live in protected durable storage; the database stores metadata and a storage key, not the video payload.
3. Learners in the assigned active class can play uploaded video and view links on the matching detail page; other users cannot retrieve the media through a direct resource URL.
4. Uploaded video plays with native controls after learner action and supports seeking. Supported provider links play inline; unsupported, private, or blocked sources still have a safe external link.
5. Upload size, type, per-teacher storage quota, and ownership are enforced. No autoplay, raw iframe HTML, or arbitrary-site iframe is accepted.
6. Existing tasks and assessments with no resources continue to display and submit normally.
7. The learner can identify the resource, use player controls by keyboard, and find captions when provided by the source.

## Open product decision

Choose the production object-storage provider and upload cap before implementation. The app already documents that Vercel container files are not durable, and the upload mechanism depends on the deployed hosting path. The recommendation is MP4 upload as the initial native video format, with one uploaded video per work item, a configurable per-file limit, direct-to-object-storage upload in production, and YouTube/Vimeo/link support as optional alternatives. A future release can add transcoding, captions, thumbnails, or multiple uploaded videos after storage and bandwidth costs are understood.
