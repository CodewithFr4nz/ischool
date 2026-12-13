<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_work_resources.php';

function teacher_classroom_tasks_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $tables = ['teacher_tasks', 'teacher_task_classes', 'teacher_task_submissions', 'teacher_task_submission_versions'];
    $marks = implode(',', array_fill(0, count($tables), '?'));
    $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($marks)");
    $query->execute($tables);
    return $ready = (int)$query->fetchColumn() === count($tables);
}

function teacher_classroom_tasks_notification_schema_ready(PDO $pdo): bool
{
    $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_task_notifications'");
    $query->execute();
    return (int)$query->fetchColumn() === 1;
}

function teacher_classroom_tasks_notification_unread_count(PDO $pdo, int $learnerId): int
{
    if ($learnerId < 1 || !teacher_classroom_tasks_notification_schema_ready($pdo)) return 0;
    $query = $pdo->prepare('SELECT COUNT(*)
        FROM teacher_task_notifications n
        JOIN teacher_task_classes tc ON tc.task_id = n.task_id AND tc.class_id = n.class_id
        JOIN teacher_class_learners cl ON cl.class_id = n.class_id AND cl.learner_user_id = n.learner_user_id AND cl.is_active = 1
        JOIN users u ON u.id = n.learner_user_id AND u.role = \'learner\' AND u.status = \'active\'
        WHERE n.learner_user_id = ? AND n.read_at IS NULL');
    $query->execute([$learnerId]);
    return (int)$query->fetchColumn();
}

/** @return list<array<string, mixed>> */
function teacher_classroom_tasks_notifications_for_learner(PDO $pdo, int $learnerId, int $limit = 8): array
{
    if ($learnerId < 1 || !teacher_classroom_tasks_notification_schema_ready($pdo)) return [];
    $limit = max(1, min(20, $limit));
    $query = $pdo->prepare("SELECT n.id, n.task_id, n.class_id, n.event_type, n.created_at, n.read_at,
            t.task_type, t.title, t.available_from, t.due_at, c.grade_level, c.section_name
        FROM teacher_task_notifications n
        JOIN teacher_task_classes tc ON tc.task_id = n.task_id AND tc.class_id = n.class_id
        JOIN teacher_class_learners cl ON cl.class_id = n.class_id AND cl.learner_user_id = n.learner_user_id AND cl.is_active = 1
        JOIN users u ON u.id = n.learner_user_id AND u.role = 'learner' AND u.status = 'active'
        JOIN teacher_tasks t ON t.id = n.task_id
        JOIN teacher_classes c ON c.id = n.class_id
        WHERE n.learner_user_id = ?
        ORDER BY n.created_at DESC, n.id DESC LIMIT {$limit}");
    $query->execute([$learnerId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_classroom_tasks_mark_notifications_read(PDO $pdo, int $learnerId): void
{
    if ($learnerId < 1 || !teacher_classroom_tasks_notification_schema_ready($pdo)) return;
    $query = $pdo->prepare('UPDATE teacher_task_notifications SET read_at = CURRENT_TIMESTAMP WHERE learner_user_id = ? AND read_at IS NULL');
    $query->execute([$learnerId]);
}

function teacher_classroom_tasks_roster_ready(PDO $pdo): bool
{
    $query = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes','teacher_class_learners')");
    return (int)$query->fetchColumn() === 2;
}

function teacher_classroom_tasks_classes(PDO $pdo, int $teacherId): array
{
    if (!teacher_classroom_tasks_roster_ready($pdo)) return [];
    $query = $pdo->prepare('SELECT c.id, c.class_name, c.grade_level, c.section_name, COUNT(DISTINCT u.id) AS learner_count
        FROM teacher_classes c
        LEFT JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1
        LEFT JOIN users u ON u.id = cl.learner_user_id AND u.role = \'learner\' AND u.status = \'active\'
        WHERE c.teacher_id = ?
        GROUP BY c.id, c.class_name, c.grade_level, c.section_name
        ORDER BY c.grade_level, c.section_name, c.class_name');
    $query->execute([$teacherId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_classroom_tasks_workspace(PDO $pdo, int $teacherId, int $selectedTaskId = 0, int $selectedClassId = 0): array
{
    if (!teacher_classroom_tasks_roster_ready($pdo)) {
        return ['ready' => false, 'classes' => [], 'tasks' => [], 'selected_task' => null, 'task_classes' => [], 'selected_class_id' => 0, 'submissions' => []];
    }
    $classes = teacher_classroom_tasks_classes($pdo, $teacherId);
    if (!teacher_classroom_tasks_schema_ready($pdo)) {
        return ['ready' => false, 'classes' => $classes, 'tasks' => [], 'selected_task' => null, 'task_classes' => [], 'selected_class_id' => 0, 'submissions' => []];
    }

    $tasksQuery = $pdo->prepare('SELECT t.*,
            (SELECT GROUP_CONCAT(CONCAT(c.grade_level, \' · \', c.section_name) ORDER BY c.grade_level, c.section_name SEPARATOR \', \')
             FROM teacher_task_classes tc JOIN teacher_classes c ON c.id = tc.class_id WHERE tc.task_id = t.id) AS class_labels,
            (SELECT COUNT(DISTINCT u.id) FROM teacher_task_classes tc JOIN teacher_class_learners cl ON cl.class_id = tc.class_id AND cl.is_active = 1 JOIN users u ON u.id = cl.learner_user_id AND u.role = \'learner\' AND u.status = \'active\' WHERE tc.task_id = t.id) AS learner_count,
            (SELECT COUNT(*) FROM teacher_task_submissions s WHERE s.task_id = t.id AND s.status IN (\'submitted\',\'returned\',\'graded\')) AS submission_count,
            (SELECT COUNT(*) FROM teacher_task_submissions s WHERE s.task_id = t.id AND s.status = \'submitted\') AS awaiting_review_count
        FROM teacher_tasks t WHERE t.teacher_id = ? ORDER BY FIELD(t.status, \'published\', \'draft\', \'closed\'), t.updated_at DESC, t.id DESC');
    $tasksQuery->execute([$teacherId]);
    $tasks = $tasksQuery->fetchAll(PDO::FETCH_ASSOC);

    $selectedTask = null;
    $taskClasses = [];
    $submissions = [];
    $selectedClass = 0;
    if ($selectedTaskId > 0) {
        $taskQuery = $pdo->prepare('SELECT * FROM teacher_tasks WHERE id = ? AND teacher_id = ? LIMIT 1');
        $taskQuery->execute([$selectedTaskId, $teacherId]);
        $selectedTask = $taskQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if ($selectedTask) {
        $taskClassesQuery = $pdo->prepare('SELECT c.id, c.class_name, c.grade_level, c.section_name,
                (SELECT COUNT(*) FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id AND u.role = \'learner\' AND u.status = \'active\' WHERE cl.class_id = c.id AND cl.is_active = 1) AS learner_count
            FROM teacher_task_classes tc JOIN teacher_classes c ON c.id = tc.class_id
            WHERE tc.task_id = ? AND tc.teacher_id = ? ORDER BY c.grade_level, c.section_name, c.class_name');
        $taskClassesQuery->execute([$selectedTaskId, $teacherId]);
        $taskClasses = $taskClassesQuery->fetchAll(PDO::FETCH_ASSOC);
        $validClassIds = array_map(static fn(array $row): int => (int)$row['id'], $taskClasses);
        if (!$selectedClassId || !in_array($selectedClassId, $validClassIds, true)) $selectedClassId = $validClassIds[0] ?? 0;
        $selectedClass = $selectedClassId;
        if ($selectedClass > 0) {
            $submissionQuery = $pdo->prepare('SELECT u.id AS learner_user_id, u.full_name AS learner_name, s.id, s.status, s.score, s.feedback, s.last_submitted_at,
                    v.id AS version_id, v.version_number, v.response_text, v.response_url, v.storage_filename, v.original_filename, v.mime_type, v.file_size, v.submitted_at AS version_submitted_at
                FROM teacher_class_learners cl
                JOIN users u ON u.id = cl.learner_user_id AND u.role = \'learner\' AND u.status = \'active\'
                LEFT JOIN teacher_task_submissions s ON s.task_id = ? AND s.class_id = ? AND s.learner_user_id = cl.learner_user_id AND s.teacher_id = ?
                LEFT JOIN teacher_task_submission_versions v ON v.submission_id = s.id AND v.version_number = (SELECT MAX(v2.version_number) FROM teacher_task_submission_versions v2 WHERE v2.submission_id = s.id)
                WHERE cl.class_id = ? AND cl.is_active = 1
                ORDER BY FIELD(s.status, \'submitted\', \'returned\', \'draft\', \'graded\'), u.full_name');
            $submissionQuery->execute([$selectedTaskId, $selectedClass, $teacherId, $selectedClass]);
            $submissions = $submissionQuery->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    return ['ready' => true, 'classes' => $classes, 'tasks' => $tasks, 'selected_task' => $selectedTask, 'task_classes' => $taskClasses, 'selected_class_id' => $selectedClass, 'submissions' => $submissions];
}

function teacher_classroom_tasks_parse_datetime(string $value, string $fieldLabel): ?string
{
    $value = trim($value);
    if ($value === '') return null;
    $timezone = new DateTimeZone('Asia/Manila');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $timezone);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException('Enter a valid ' . $fieldLabel . ' date and time.');
    }
    return $date->format('Y-m-d H:i:s');
}

function teacher_classroom_tasks_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
}

function teacher_classroom_tasks_format_datetime(?string $value, string $format): string
{
    if (!$value) return '';
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('Asia/Manila')))->format($format);
    } catch (Throwable) {
        return '';
    }
}

function teacher_classroom_tasks_is_past(?string $value): bool
{
    if (!$value) return false;
    try {
        return new DateTimeImmutable($value, new DateTimeZone('Asia/Manila')) < teacher_classroom_tasks_now();
    } catch (Throwable) {
        return false;
    }
}

function teacher_classroom_tasks_owned_class_ids(PDO $pdo, int $teacherId, array $rawClassIds): array
{
    $classIds = array_values(array_unique(array_filter(array_map(static fn($value): int => filter_var($value, FILTER_VALIDATE_INT) ?: 0, $rawClassIds), static fn(int $value): bool => $value > 0)));
    if (!$classIds) throw new DomainException('Choose at least one class for this task.');
    if (count($classIds) > 40) throw new DomainException('Choose no more than 40 classes for one task.');
    $marks = implode(',', array_fill(0, count($classIds), '?'));
    $query = $pdo->prepare("SELECT id FROM teacher_classes WHERE teacher_id = ? AND id IN ($marks)");
    $query->execute(array_merge([$teacherId], $classIds));
    $owned = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
    if (count($owned) !== count($classIds)) throw new DomainException('One or more selected classes are unavailable. Refresh your class list and try again.');
    return $classIds;
}

function teacher_classroom_tasks_publish_saved(PDO $pdo, int $taskId, int $teacherId): void
{
    if (!teacher_classroom_tasks_notification_schema_ready($pdo)) {
        throw new DomainException('Apply database/migrate_teacher_task_notifications.sql to enable learner assignment alerts before publishing.');
    }
    $classCount = $pdo->prepare('SELECT COUNT(*) FROM teacher_task_classes WHERE task_id = ? AND teacher_id = ?');
    $classCount->execute([$taskId, $teacherId]);
    if ((int)$classCount->fetchColumn() < 1) throw new DomainException('Assign this task to at least one class before publishing.');

    $publish = $pdo->prepare("UPDATE teacher_tasks SET status = 'published', published_at = ? WHERE id = ? AND teacher_id = ? AND status = 'draft'");
    $publish->execute([teacher_classroom_tasks_now()->format('Y-m-d H:i:s'), $taskId, $teacherId]);
    if ($publish->rowCount() !== 1) throw new DomainException('This task is no longer a draft. Refresh the page and try again.');

    $notify = $pdo->prepare("INSERT IGNORE INTO teacher_task_notifications (learner_user_id, task_id, class_id, event_type, event_token)
        SELECT recipients.learner_user_id, ?, MIN(recipients.class_id), 'published', 'published'
        FROM (
            SELECT tc.class_id, cl.learner_user_id
            FROM teacher_task_classes tc
            JOIN teacher_class_learners cl ON cl.class_id = tc.class_id AND cl.is_active = 1
            JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active'
            WHERE tc.task_id = ? AND tc.teacher_id = ?
        ) recipients
        GROUP BY recipients.learner_user_id");
    $notify->execute([$taskId, $taskId, $teacherId]);
}

function teacher_classroom_tasks_handle_teacher_action(PDO $pdo, array $user, string $action, array $input, array $files = []): array
{
    if (($user['role'] ?? '') !== 'teacher') throw new DomainException('Only teachers can manage classroom assignments and projects.');
    if (!teacher_classroom_tasks_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_classroom_tasks.sql to enable classroom assignments and projects.');
    $teacherId = (int)$user['id'];

    if ($action === 'save_teacher_task') {
        $publishAfterSave = (string)($input['task_save_intent'] ?? 'draft') === 'publish';
        $taskId = filter_var($input['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $taskType = (string)($input['task_type'] ?? 'assignment');
        $title = trim((string)($input['title'] ?? ''));
        $subject = trim((string)($input['subject_name'] ?? ''));
        $instructions = trim((string)($input['instructions'] ?? ''));
        $responseMode = (string)($input['response_mode'] ?? 'any');
        $availableFrom = teacher_classroom_tasks_parse_datetime((string)($input['available_from'] ?? ''), 'opening');
        $dueAt = teacher_classroom_tasks_parse_datetime((string)($input['due_at'] ?? ''), 'due');
        $maxPointsRaw = trim((string)($input['max_points'] ?? ''));
        $maxPoints = null;
        if ($maxPointsRaw !== '') {
            if (!is_numeric($maxPointsRaw) || (float)$maxPointsRaw <= 0 || (float)$maxPointsRaw > 10000) throw new DomainException('Points must be greater than 0 and no more than 10,000.');
            $maxPoints = round((float)$maxPointsRaw, 2);
        }
        if (!in_array($taskType, ['assignment', 'project'], true)) throw new DomainException('Choose an assignment or project.');
        if (!in_array($responseMode, ['text', 'link', 'file', 'any'], true)) throw new DomainException('Choose a valid submission type.');
        if ($title === '' || mb_strlen($title) > 180) throw new DomainException('Enter a title up to 180 characters.');
        if ($instructions === '' || mb_strlen($instructions) > 30000) throw new DomainException('Add directions up to 30,000 characters.');
        if (mb_strlen($subject) > 120) throw new DomainException('Subject must be 120 characters or fewer.');
        if ($availableFrom && $dueAt && $dueAt < $availableFrom) throw new DomainException('The due date must be after the opening date.');
        $classIds = teacher_classroom_tasks_owned_class_ids($pdo, $teacherId, is_array($input['class_ids'] ?? null) ? $input['class_ids'] : []);
        $allowLate = (int)($input['allow_late'] ?? 0) === 1 ? 1 : 0;
        $allowResubmit = (int)($input['allow_resubmit'] ?? 0) === 1 ? 1 : 0;
        $resourceLinks = $input['resources'] ?? [];
        $uploadToken = trim((string)($input['video_upload_token'] ?? ''));
        $removeVideo = (int)($input['remove_video'] ?? 0) === 1;
        $resourceChanges = ['delete' => [], 'created' => []];

        $pdo->beginTransaction();
        try {
            if ($taskId > 0) {
                $check = $pdo->prepare("SELECT id FROM teacher_tasks WHERE id = ? AND teacher_id = ? AND status = 'draft' FOR UPDATE");
                $check->execute([$taskId, $teacherId]);
                if (!$check->fetchColumn()) throw new DomainException('Only your own draft tasks can be edited.');
                $save = $pdo->prepare('UPDATE teacher_tasks SET task_type = ?, title = ?, subject_name = ?, instructions = ?, response_mode = ?, available_from = ?, due_at = ?, max_points = ?, allow_late = ?, allow_resubmit = ? WHERE id = ? AND teacher_id = ?');
                $save->execute([$taskType, $title, $subject !== '' ? $subject : null, $instructions, $responseMode, $availableFrom, $dueAt, $maxPoints, $allowLate, $allowResubmit, $taskId, $teacherId]);
                $pdo->prepare('DELETE FROM teacher_task_classes WHERE task_id = ? AND teacher_id = ?')->execute([$taskId, $teacherId]);
            } else {
                $save = $pdo->prepare('INSERT INTO teacher_tasks (teacher_id, task_type, title, subject_name, instructions, response_mode, available_from, due_at, max_points, allow_late, allow_resubmit, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\')');
                $save->execute([$teacherId, $taskType, $title, $subject !== '' ? $subject : null, $instructions, $responseMode, $availableFrom, $dueAt, $maxPoints, $allowLate, $allowResubmit]);
                $taskId = (int)$pdo->lastInsertId();
            }
            $link = $pdo->prepare('INSERT INTO teacher_task_classes (task_id, class_id, teacher_id) VALUES (?, ?, ?)');
            foreach ($classIds as $classId) $link->execute([$taskId, $classId, $teacherId]);
            $resourceChanges = teacher_work_resources_persist($pdo, 'task', $taskId, $teacherId, $resourceLinks, $uploadToken, $removeVideo, $files['resource_files'] ?? null, $input['remove_resource_ids'] ?? []);
            if ($publishAfterSave) teacher_classroom_tasks_publish_saved($pdo, $taskId, $teacherId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($resourceChanges['created'] as $object) teacher_work_resource_storage_delete($object);
            throw $e;
        }
        foreach ($resourceChanges['delete'] as $object) teacher_work_resource_storage_delete($object);
        return [
            'message' => $publishAfterSave ? 'Task published to the selected classes.' : 'Task saved as a draft.',
            'redirect' => tab_url('teacher_assignments.php?task_id=' . $taskId),
        ];
    }

    $taskId = filter_var($input['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    if ($taskId < 1) throw new DomainException('Choose a valid classroom task.');
    if ($action === 'publish_teacher_task') {
        $pdo->beginTransaction();
        try {
            teacher_classroom_tasks_publish_saved($pdo, $taskId, $teacherId);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        return ['message' => 'Task published to the selected classes.', 'redirect' => tab_url('teacher_assignments.php?task_id=' . $taskId)];
    }
    if ($action === 'close_teacher_task') {
        $close = $pdo->prepare("UPDATE teacher_tasks SET status = 'closed' WHERE id = ? AND teacher_id = ? AND status = 'published'");
        $close->execute([$taskId, $teacherId]);
        if ($close->rowCount() !== 1) throw new DomainException('Only a published task can be closed.');
        return ['message' => 'Task closed. Learners can still view its directions and previous submission.', 'redirect' => tab_url('teacher_assignments.php?task_id=' . $taskId)];
    }
    if ($action === 'review_teacher_task_submission') {
        $submissionId = filter_var($input['submission_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $classId = filter_var($input['class_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $newStatus = (string)($input['review_action'] ?? 'graded');
        if (!in_array($newStatus, ['graded', 'returned'], true)) throw new DomainException('Choose grade or return for revision.');
        $submissionQuery = $pdo->prepare('SELECT s.id, s.learner_user_id, s.class_id, t.max_points,
                (SELECT v.id FROM teacher_task_submission_versions v WHERE v.submission_id = s.id ORDER BY v.version_number DESC LIMIT 1) AS latest_version_id
            FROM teacher_task_submissions s
            JOIN teacher_tasks t ON t.id = s.task_id AND t.teacher_id = s.teacher_id
            WHERE s.id = ? AND s.task_id = ? AND s.class_id = ? AND s.teacher_id = ? AND s.status IN (\'submitted\',\'returned\',\'graded\') LIMIT 1');
        $submissionQuery->execute([$submissionId, $taskId, $classId, $teacherId]);
        $submission = $submissionQuery->fetch(PDO::FETCH_ASSOC);
        if (!$submission) throw new DomainException('That learner submission could not be found.');
        $feedback = trim((string)($input['feedback'] ?? ''));
        if (mb_strlen($feedback) > 10000) throw new DomainException('Feedback must be 10,000 characters or fewer.');
        if ($newStatus === 'returned' && $feedback === '') throw new DomainException('Add feedback before returning work for revision.');
        $scoreRaw = trim((string)($input['score'] ?? ''));
        $score = null;
        if ($scoreRaw !== '') {
            if (!is_numeric($scoreRaw) || (float)$scoreRaw < 0 || (float)$scoreRaw > 10000) throw new DomainException('Enter a valid score.');
            $score = round((float)$scoreRaw, 2);
            if ($submission['max_points'] !== null && $score > (float)$submission['max_points']) throw new DomainException('The score cannot exceed the task points.');
        }
        if ($newStatus === 'returned') $score = null;
        $reviewedAt = teacher_classroom_tasks_now()->format('Y-m-d H:i:s');
        if ($newStatus === 'returned' && !teacher_classroom_tasks_notification_schema_ready($pdo)) {
            throw new DomainException('Apply database/migrate_teacher_task_notifications.sql to enable learner return alerts.');
        }
        $pdo->beginTransaction();
        try {
            $saveReview = $pdo->prepare('UPDATE teacher_task_submissions SET status = ?, score = ?, feedback = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ? AND task_id = ? AND class_id = ? AND teacher_id = ?');
            $saveReview->execute([$newStatus, $score, $feedback !== '' ? $feedback : null, $teacherId, $reviewedAt, $submissionId, $taskId, $classId, $teacherId]);
            if ($newStatus === 'returned') {
                $versionId = (int)($submission['latest_version_id'] ?? 0);
                $token = $versionId > 0 ? 'version:' . $versionId : 'review:' . $reviewedAt;
                $notify = $pdo->prepare("INSERT IGNORE INTO teacher_task_notifications (learner_user_id, task_id, class_id, event_type, event_token) VALUES (?, ?, ?, 'returned', ?)");
                $notify->execute([(int)$submission['learner_user_id'], $taskId, $classId, $token]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        return ['message' => $newStatus === 'returned' ? 'Submission returned with your feedback.' : 'Submission graded and feedback saved.', 'redirect' => tab_url('teacher_assignments.php?' . http_build_query(['task_id' => $taskId, 'class_id' => $classId]) . '#task-review')];
    }
    throw new DomainException('That classroom task action is not available.');
}

function teacher_classroom_tasks_learner_list(PDO $pdo, int $learnerId): array
{
    if (!teacher_classroom_tasks_schema_ready($pdo)) return [];
    $query = $pdo->prepare('SELECT t.id AS task_id, t.task_type, t.title, t.subject_name, t.instructions, t.response_mode, t.available_from, t.due_at, t.max_points, t.allow_late, t.allow_resubmit, t.status AS task_status,
            c.id AS class_id, c.class_name, c.grade_level, c.section_name, teacher.full_name AS teacher_name,
            s.id AS submission_id, s.status AS submission_status, s.score, s.feedback, s.reviewed_at, s.last_submitted_at,
            v.id AS version_id, v.version_number, v.response_text, v.response_url, v.storage_filename, v.original_filename, v.submitted_at AS version_submitted_at
        FROM teacher_task_classes tc
        JOIN teacher_tasks t ON t.id = tc.task_id AND t.status IN (\'published\',\'closed\')
        JOIN teacher_classes c ON c.id = tc.class_id
        JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.learner_user_id = ? AND cl.is_active = 1
        JOIN users teacher ON teacher.id = t.teacher_id AND teacher.role = \'teacher\' AND teacher.status = \'active\'
        LEFT JOIN teacher_task_submissions s ON s.task_id = t.id AND s.class_id = c.id AND s.learner_user_id = ?
        LEFT JOIN teacher_task_submission_versions v ON v.submission_id = s.id AND v.version_number = (SELECT MAX(v2.version_number) FROM teacher_task_submission_versions v2 WHERE v2.submission_id = s.id)
        WHERE (t.available_from IS NULL OR t.available_from <= ?)
        ORDER BY CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END, t.due_at, t.published_at DESC, t.id DESC');
    $query->execute([$learnerId, $learnerId, teacher_classroom_tasks_now()->format('Y-m-d H:i:s')]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_classroom_tasks_upload_file(array $file, ?array $previousVersion): ?array
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        if ($previousVersion && !empty($previousVersion['storage_filename'])) {
            return ['storage_filename' => (string)$previousVersion['storage_filename'], 'original_filename' => (string)$previousVersion['original_filename'], 'mime_type' => (string)$previousVersion['mime_type'], 'file_size' => (int)$previousVersion['file_size'], 'new_path' => null];
        }
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) throw new DomainException($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE ? 'The file exceeds the 12 MB limit.' : 'The upload did not complete. Try the file again.');
    $size = (int)($file['size'] ?? 0);
    $tmp = (string)($file['tmp_name'] ?? '');
    $original = trim(str_replace(["\0", "\\", '/'], '', (string)($file['name'] ?? '')));
    if ($size < 1 || $size > 12 * 1024 * 1024 || $tmp === '' || !is_uploaded_file($tmp)) throw new DomainException('Choose a valid file up to 12 MB.');
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'txt' => ['text/plain'],
    ];
    if (!isset($allowed[$extension])) throw new DomainException('Use PDF, Word, PowerPoint, Excel, JPG, PNG, or TXT files.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    if (!in_array($mime, $allowed[$extension], true)) throw new DomainException('The file content does not match its file type. Choose another file.');
    $directory = dirname(__DIR__) . '/private/assignment_submissions';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new DomainException('Private submission storage is unavailable. Contact the site administrator.');
    if (!is_writable($directory)) throw new DomainException('Private submission storage is not writable. Contact the site administrator.');
    $storageFilename = bin2hex(random_bytes(24)) . '.' . $extension;
    $absolutePath = $directory . '/' . $storageFilename;
    if (!move_uploaded_file($tmp, $absolutePath)) throw new DomainException('The file could not be saved. Try again.');
    @chmod($absolutePath, 0600);
    return ['storage_filename' => $storageFilename, 'original_filename' => mb_substr($original, 0, 255), 'mime_type' => $mime, 'file_size' => $size, 'new_path' => $absolutePath];
}

function teacher_classroom_tasks_submit(PDO $pdo, int $learnerId, array $input, array $files, bool $finalSubmit): array
{
    if (!teacher_classroom_tasks_schema_ready($pdo)) throw new DomainException('Classroom assignments are not enabled yet. Ask the site administrator to apply the classroom tasks migration.');
    $taskId = filter_var($input['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $classId = filter_var($input['class_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    if ($taskId < 1 || $classId < 1) throw new DomainException('Choose a valid task.');
    $taskQuery = $pdo->prepare('SELECT t.*, tc.teacher_id FROM teacher_tasks t JOIN teacher_task_classes tc ON tc.task_id = t.id AND tc.class_id = ? JOIN teacher_class_learners cl ON cl.class_id = tc.class_id AND cl.learner_user_id = ? AND cl.is_active = 1 WHERE t.id = ? AND t.status = \'published\' AND (t.available_from IS NULL OR t.available_from <= ?) LIMIT 1');
    $taskQuery->execute([$classId, $learnerId, $taskId, teacher_classroom_tasks_now()->format('Y-m-d H:i:s')]);
    $task = $taskQuery->fetch(PDO::FETCH_ASSOC);
    if (!$task) throw new DomainException('This task is not available in your active class.');
    if ($task['due_at'] !== null && teacher_classroom_tasks_is_past((string)$task['due_at']) && !(int)$task['allow_late']) throw new DomainException('The due date has passed and late submissions are not enabled.');

    $pdo->beginTransaction();
    $uploadedPath = null;
    try {
        $find = $pdo->prepare('SELECT * FROM teacher_task_submissions WHERE task_id = ? AND class_id = ? AND learner_user_id = ? FOR UPDATE');
        $find->execute([$taskId, $classId, $learnerId]);
        $submission = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        $latest = null;
        if ($submission) {
            if ($submission['status'] === 'graded') throw new DomainException('This task has already been graded and cannot be changed.');
            if ($submission['status'] === 'submitted' && !(int)$task['allow_resubmit']) throw new DomainException('Your submission has been received and resubmission is not enabled.');
            $latestQuery = $pdo->prepare('SELECT * FROM teacher_task_submission_versions WHERE submission_id = ? ORDER BY version_number DESC LIMIT 1');
            $latestQuery->execute([(int)$submission['id']]);
            $latest = $latestQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $text = trim((string)($input['response_text'] ?? ''));
        $url = trim((string)($input['response_url'] ?? ''));
        if (mb_strlen($text) > 12000) throw new DomainException('Your written response must be 12,000 characters or fewer.');
        $mode = (string)$task['response_mode'];
        if (!in_array($mode, ['text', 'any'], true) && $text !== '') throw new DomainException('This task does not accept a written response.');
        if (!in_array($mode, ['link', 'any'], true) && $url !== '') throw new DomainException('This task does not accept a web link.');
        $uploadInput = is_array($files['response_file'] ?? null) ? $files['response_file'] : [];
        if (!in_array($mode, ['file', 'any'], true) && (int)($uploadInput['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) throw new DomainException('This task does not accept file uploads.');
        if ($url !== '') {
            if (mb_strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) throw new DomainException('Enter a complete web link beginning with https:// or http://.');
        }
        $upload = teacher_classroom_tasks_upload_file($uploadInput, $latest);
        if (!empty($upload['new_path'])) $uploadedPath = (string)$upload['new_path'];
        $hasText = $text !== '';
        $hasLink = $url !== '';
        $hasFile = $upload !== null;
        $responseIsValid = match ($mode) {
            'text' => $hasText,
            'link' => $hasLink,
            'file' => $hasFile,
            default => $hasText || $hasLink || $hasFile,
        };
        if (!$responseIsValid) {
            $needed = ['text' => 'Write your response before saving.', 'link' => 'Add a web link before saving.', 'file' => 'Choose a file before saving.', 'any' => 'Add a written response, web link, or file before saving.'];
            throw new DomainException($needed[$mode] ?? $needed['any']);
        }

        if (!$submission) {
            $insert = $pdo->prepare('INSERT INTO teacher_task_submissions (task_id, class_id, teacher_id, learner_user_id, status) VALUES (?, ?, ?, ?, \'draft\')');
            $insert->execute([$taskId, $classId, (int)$task['teacher_id'], $learnerId]);
            $submissionId = (int)$pdo->lastInsertId();
            $versionNumber = 1;
        } else {
            $submissionId = (int)$submission['id'];
            $versionNumber = $latest ? (int)$latest['version_number'] + 1 : 1;
        }
        $submittedAt = $finalSubmit ? teacher_classroom_tasks_now()->format('Y-m-d H:i:s') : null;
        $newStatus = $finalSubmit ? 'submitted' : 'draft';
        $version = $pdo->prepare('INSERT INTO teacher_task_submission_versions (submission_id, version_number, response_text, response_url, storage_filename, original_filename, mime_type, file_size, submitted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $version->execute([$submissionId, $versionNumber, $hasText ? $text : null, $hasLink ? $url : null, $upload['storage_filename'] ?? null, $upload['original_filename'] ?? null, $upload['mime_type'] ?? null, $upload['file_size'] ?? null, $submittedAt]);
        $versionId = (int)$pdo->lastInsertId();
        if ($finalSubmit) {
            $save = $pdo->prepare('UPDATE teacher_task_submissions SET status = ?, score = NULL, first_submitted_at = COALESCE(first_submitted_at, ?), last_submitted_at = ?, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?');
            $save->execute([$newStatus, $submittedAt, $submittedAt, $submissionId]);
        } else {
            $pdo->prepare('UPDATE teacher_task_submissions SET status = \'draft\' WHERE id = ?')->execute([$submissionId]);
        }
        $pdo->commit();
        return ['message' => $finalSubmit ? 'Your work was submitted.' : 'Your response was saved as a draft.', 'version_id' => $versionId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($uploadedPath !== null && is_file($uploadedPath)) @unlink($uploadedPath);
        throw $e;
    }
}
