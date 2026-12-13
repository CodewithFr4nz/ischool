# Teacher video resources

Teachers can attach up to five HTTPS links and one uploaded video to an assignment, project, or online assessment. Learners see YouTube and Vimeo links in an embedded player, direct MP4/WebM links in a video player, and uploaded videos in an access-controlled player with byte-range seeking.

## One-time database setup

Apply `database/migrate_teacher_work_resources.sql` after the classroom task and learner assessment delivery migrations. The migration adds resource records and upload sessions; it does not store video bytes in MySQL.

## Local development

The default storage driver is `local`. Video bytes are kept outside the public web root under `private/teacher_work_videos`, unless `ISCHOOL_TEACHER_VIDEO_STORAGE_DIR` points to another persistent private directory. Uploads arrive in 4 MiB chunks; the application assembles them as a stream, checks the video signature and MIME type, and keeps the stored file private. Leave enough free disk space for the video plus its temporary upload chunks during assembly.

The default maximum is 2 GiB. Set `ISCHOOL_TEACHER_VIDEO_MAX_BYTES` to a byte count to change it; the application permits a configured maximum up to 20 GiB. Only MP4 and WebM containers are accepted. Playback still depends on the codec inside the file; MP4 with H.264 is recommended for broad browser and device support. Browsers play uploaded videos with standard `<video controls>` support.

## Production object storage

For a serverless deployment or multiple application servers, use a private S3-compatible bucket. The app sends 8 MiB multipart parts directly from the teacher's browser to object storage, so the complete video does not pass through PHP or the web function request body. The app keeps only signed upload/playback requests and metadata in PHP/MySQL.

Set these environment variables on every application instance:

```text
ISCHOOL_VIDEO_STORAGE_DRIVER=s3
ISCHOOL_VIDEO_S3_ENDPOINT=https://s3.example-provider.com
ISCHOOL_VIDEO_S3_BUCKET=private-video-bucket
ISCHOOL_VIDEO_S3_REGION=us-east-1
ISCHOOL_VIDEO_S3_ACCESS_KEY=...
ISCHOOL_VIDEO_S3_SECRET_KEY=...
ISCHOOL_TEACHER_VIDEO_MAX_BYTES=2147483648
```

Use the provider's S3 API endpoint, keep the bucket private, and grant the key only the required multipart upload, object read, and object delete permissions for the `teacher-work-videos/` prefix. Configure bucket CORS for the portal's exact HTTPS origin, allow `PUT` with the `Content-Type` request header, and expose the `ETag` response header. The ETag is required to complete each multipart upload. Do not use a public bucket or put storage credentials in browser code.

The deployed app blocks direct access to `/api/*`; the public alias `/teacher_work_video_upload.php` is routed to the protected teacher upload handler. Uploaded videos are served from `/teacher_work_video.php` after checking the teacher or the learner's active class assignment. Local filesystem storage is suitable for local development and a persistent single server; it is not durable across ephemeral serverless function instances.

## Size and hosting limits

The upload UI enforces the application maximum and transfers small chunks. Local PHP uploads use 4 MiB raw request bodies. S3-compatible uploads use direct 8 MiB multipart parts, avoiding a single large request to the app. For providers with a maximum object size or multipart part count, set the app maximum below that provider limit. Keep sufficient disk or bucket quota available for the school's videos.
