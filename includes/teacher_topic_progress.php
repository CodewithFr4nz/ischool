<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_approved_lesson_tools.php';
require_once __DIR__ . '/ilaw_lesson_plans.php';

function teacher_topic_progress_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_topic_targets','teacher_topic_units','teacher_topic_deliveries','teacher_topic_delivery_units')");
        $stmt->execute();
        return (int)$stmt->fetchColumn() === 4;
    } catch (Throwable) {
        return false;
    }
}

function teacher_lesson_plan_progress_approval_ready(PDO $pdo): bool
{
    try {
        return ilaw_lesson_workflow_ready($pdo);
    } catch (Throwable) {
        return false;
    }
}

function teacher_lesson_plan_progress_approved_filter(string $planAlias = 'lp'): string
{
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $planAlias)) throw new InvalidArgumentException('Invalid lesson-plan query alias.');
    return "{$planAlias}.workflow_status = 'approved' AND {$planAlias}.ilaw_content IS NOT NULL
        AND EXISTS (SELECT 1 FROM lesson_plan_reviews school_head_approval
            JOIN users school_head_reviewer ON school_head_reviewer.id = school_head_approval.reviewer_id
            WHERE school_head_approval.lesson_plan_id = {$planAlias}.id
              AND school_head_approval.action = 'approved_by_school_head'
              AND school_head_approval.to_status = 'approved'
              AND school_head_reviewer.role = 'school_head')
        AND EXISTS (SELECT 1 FROM lesson_plan_reviews coordinator_review
            JOIN users coordinator_reviewer ON coordinator_reviewer.id = coordinator_review.reviewer_id
            WHERE coordinator_review.lesson_plan_id = {$planAlias}.id
              AND coordinator_review.action = 'approved_by_coordinator'
              AND coordinator_review.to_status = 'school_head_review'
              AND coordinator_reviewer.role = 'subject_coordinator')";
}

function teacher_lesson_plan_progress_require_approved_plan(PDO $pdo, int $teacherId, int $lessonPlanId): void
{
    if ($teacherId < 1 || $lessonPlanId < 1) throw new DomainException('Choose one of your lesson plans.');
    if (!teacher_lesson_plan_progress_approval_ready($pdo)) throw new DomainException('Apply the lesson-plan approval workflow update before using Topic Progress.');
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $plan = $pdo->prepare("SELECT lp.id FROM lesson_plans lp WHERE lp.id = ? AND lp.teacher_id = ? AND {$approvedPlanFilter} LIMIT 1");
    $plan->execute([$lessonPlanId, $teacherId]);
    if (!$plan->fetchColumn()) throw new DomainException('Topic Progress is available for lesson plans reviewed by a subject coordinator and approved by the school head.');
}

function teacher_topic_progress_summary(PDO $pdo, int $teacherId): array
{
    if ($teacherId < 1 || !teacher_topic_progress_schema_ready($pdo)) {
        return ['ready' => false, 'topics' => 0, 'completed_units' => 0, 'total_units' => 0, 'percent' => null, 'follow_up' => 0, 'last_taught' => null];
    }
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT t.id) topics,
            COUNT(DISTINCT u.id) total_units,
            COUNT(DISTINCT CASE WHEN du.unit_id IS NOT NULL THEN u.id END) completed_units,
            MAX(d.taught_on) last_taught
        FROM teacher_topic_targets t
        LEFT JOIN teacher_topic_units u ON u.target_id = t.id
        LEFT JOIN teacher_topic_delivery_units du ON du.unit_id = u.id
        LEFT JOIN teacher_topic_deliveries d ON d.id = du.delivery_id AND d.target_id = t.id
        WHERE t.teacher_id = ? AND t.is_active = 1");
    $stmt->execute([$teacherId]);
    $row = $stmt->fetch() ?: [];
    $topics = (int)($row['topics'] ?? 0);
    $total = (int)($row['total_units'] ?? 0);
    $completed = (int)($row['completed_units'] ?? 0);
    $followUp = 0;
    if ($topics > 0) {
        $follow = $pdo->prepare("SELECT COUNT(DISTINCT t.id) FROM teacher_topic_targets t
            WHERE t.teacher_id = ? AND t.is_active = 1
              AND EXISTS (SELECT 1 FROM teacher_topic_units u JOIN teacher_topic_delivery_units du ON du.unit_id = u.id WHERE u.target_id = t.id)
              AND EXISTS (SELECT 1 FROM teacher_topic_units u WHERE u.target_id = t.id AND NOT EXISTS (SELECT 1 FROM teacher_topic_delivery_units du WHERE du.unit_id = u.id))");
        $follow->execute([$teacherId]);
        $followUp = (int)$follow->fetchColumn();
    }
    return ['ready' => true, 'topics' => $topics, 'completed_units' => $completed, 'total_units' => $total,
        'percent' => $total > 0 ? round($completed * 100 / $total, 1) : null,
        'follow_up' => $followUp, 'last_taught' => $row['last_taught'] ?? null];
}

function teacher_topic_progress_school_summary(PDO $pdo, string $schoolId): array
{
    if (trim($schoolId) === '' || !teacher_lesson_plan_progress_schema_ready($pdo) || !teacher_lesson_plan_progress_approval_ready($pdo)) return ['ready' => false, 'teachers' => []];
    teacher_lesson_plan_topics_ensure_defaults($pdo, 0, $schoolId);
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $stmt = $pdo->prepare("SELECT u.id teacher_id, u.full_name teacher_name,
            COUNT(DISTINCT topic.id) total_topics,
            COUNT(DISTINCT CASE WHEN topic.discussed_on IS NOT NULL THEN topic.id END) discussed_topics,
            MAX(topic.discussed_on) last_discussed
        FROM users u
        LEFT JOIN lesson_plans lp ON lp.teacher_id = u.id AND {$approvedPlanFilter}
        LEFT JOIN teacher_lesson_plan_topics topic ON topic.lesson_plan_id = lp.id AND topic.topic_order > 0
        WHERE u.school_id = ? AND u.role = 'teacher' AND u.status = 'active'
        GROUP BY u.id, u.full_name ORDER BY u.full_name");
    $stmt->execute([$schoolId]);
    $teachers = $stmt->fetchAll();
    foreach ($teachers as &$teacher) {
        $teacher['total_topics'] = (int)$teacher['total_topics'];
        $teacher['discussed_topics'] = (int)$teacher['discussed_topics'];
        $teacher['percent'] = $teacher['total_topics'] > 0 ? round($teacher['discussed_topics'] * 100 / $teacher['total_topics'], 1) : null;
    }
    unset($teacher);
    return ['ready' => true, 'teachers' => $teachers];
}

function teacher_topic_targets(PDO $pdo, int $teacherId): array
{
    $stmt = $pdo->prepare("SELECT t.id, t.class_id, c.class_name, c.grade_level, c.section_name, t.subject_name, t.school_year,
            t.period_kind, t.period_number, t.topic, t.competency, t.planned_sessions, t.target_date,
            COUNT(DISTINCT u.id) total_units, COUNT(DISTINCT du.unit_id) completed_units,
            MAX(d.taught_on) last_taught
        FROM teacher_topic_targets t JOIN teacher_classes c ON c.id = t.class_id AND c.teacher_id = t.teacher_id
        LEFT JOIN teacher_topic_units u ON u.target_id = t.id
        LEFT JOIN teacher_topic_delivery_units du ON du.unit_id = u.id
        LEFT JOIN teacher_topic_deliveries d ON d.id = du.delivery_id AND d.target_id = t.id
        WHERE t.teacher_id = ? AND t.is_active = 1
        GROUP BY t.id, t.class_id, c.class_name, c.grade_level, c.section_name, t.subject_name, t.school_year, t.period_kind, t.period_number, t.topic, t.competency, t.planned_sessions, t.target_date
        ORDER BY t.target_date IS NULL, t.target_date, c.grade_level, c.section_name, t.subject_name, t.topic");
    $stmt->execute([$teacherId]);
    $targets = $stmt->fetchAll();
    $units = $pdo->prepare("SELECT u.id, u.unit_text, EXISTS(SELECT 1 FROM teacher_topic_delivery_units du WHERE du.unit_id = u.id) completed FROM teacher_topic_units u WHERE u.target_id = ? ORDER BY u.unit_order, u.id");
    foreach ($targets as &$target) {
        $target['total_units'] = (int)$target['total_units'];
        $target['completed_units'] = (int)$target['completed_units'];
        $target['percent'] = $target['total_units'] > 0 ? round($target['completed_units'] * 100 / $target['total_units'], 1) : null;
        $units->execute([(int)$target['id']]);
        $target['units'] = $units->fetchAll();
    }
    unset($target);
    return $targets;
}

function teacher_lesson_plan_progress_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_lesson_plan_topics'");
        $stmt->execute();
        return (int)$stmt->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
}

function teacher_lesson_plan_topics_ensure_defaults(PDO $pdo, int $teacherId = 0, string $schoolId = ''): void
{
    if (!teacher_lesson_plan_progress_schema_ready($pdo) || !teacher_lesson_plan_progress_approval_ready($pdo) || ($teacherId < 1 && trim($schoolId) === '')) return;

    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $sql = "INSERT IGNORE INTO teacher_lesson_plan_topics (lesson_plan_id, topic_order, topic, discussed_on)
        SELECT lp.id, 1, COALESCE(NULLIF(TRIM(lp.topic), ''), NULLIF(TRIM(lp.title), ''), 'Lesson topic'), legacy.discussed_on
        FROM lesson_plans lp
        LEFT JOIN teacher_lesson_plan_progress legacy ON legacy.lesson_plan_id = lp.id AND legacy.teacher_id = lp.teacher_id
        LEFT JOIN teacher_lesson_plan_topics existing ON existing.lesson_plan_id = lp.id
        WHERE existing.id IS NULL AND {$approvedPlanFilter}";
    $params = [];
    if ($teacherId > 0) {
        $sql .= ' AND lp.teacher_id = ?';
        $params[] = $teacherId;
    } else {
        $sql .= " AND EXISTS (SELECT 1 FROM users school_teacher WHERE school_teacher.id = lp.teacher_id AND school_teacher.school_id = ? AND school_teacher.role = 'teacher')";
        $params[] = trim($schoolId);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

function teacher_lesson_plan_topic_sync_primary(PDO $pdo, int $teacherId, int $lessonPlanId, string $topicText): void
{
    if ($teacherId < 1 || $lessonPlanId < 1 || !teacher_lesson_plan_progress_schema_ready($pdo)) return;
    $topicText = trim($topicText);
    if ($topicText === '' || strlen($topicText) > 180) return;
    $stmt = $pdo->prepare('UPDATE teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id SET topic.topic = ? WHERE topic.lesson_plan_id = ? AND topic.topic_order = 1 AND lp.teacher_id = ?');
    $stmt->execute([$topicText, $lessonPlanId, $teacherId]);
}

function teacher_lesson_plan_progress_summary(PDO $pdo, int $teacherId): array
{
    $empty = ['ready' => false, 'total_topics' => 0, 'discussed_topics' => 0, 'percent' => null, 'last_discussed' => null];
    if ($teacherId < 1 || !teacher_lesson_plan_progress_schema_ready($pdo) || !teacher_lesson_plan_progress_approval_ready($pdo)) return $empty;
    teacher_lesson_plan_topics_ensure_defaults($pdo, $teacherId);

    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $stmt = $pdo->prepare("SELECT COUNT(topic.id) total_topics,
            COUNT(CASE WHEN topic.discussed_on IS NOT NULL THEN topic.id END) discussed_topics,
            MAX(topic.discussed_on) last_discussed
        FROM teacher_lesson_plan_topics topic
        JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id
        WHERE lp.teacher_id = ? AND topic.topic_order > 0 AND {$approvedPlanFilter}");
    $stmt->execute([$teacherId]);
    $row = $stmt->fetch() ?: [];
    $total = (int)($row['total_topics'] ?? 0);
    $completed = (int)($row['discussed_topics'] ?? 0);
    return ['ready' => true, 'total_topics' => $total, 'discussed_topics' => $completed,
        'in_progress_topics' => max(0, $total - $completed),
        'percent' => $total > 0 ? round($completed * 100 / $total, 1) : null,
        'last_discussed' => $row['last_discussed'] ?? null];
}

function teacher_lesson_plan_progress_plans(PDO $pdo, int $teacherId): array
{
    if ($teacherId < 1 || !teacher_lesson_plan_progress_schema_ready($pdo) || !teacher_lesson_plan_progress_approval_ready($pdo)) return [];
    teacher_lesson_plan_topics_ensure_defaults($pdo, $teacherId);
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $presentationSelect = 'NULL presentation_filename, NULL presentation_updated_at, NULL presentation_reviewed_at';
    $presentationJoins = '';
    if (teacher_lesson_presentation_storage_ready($pdo)) {
        $presentationSelect = 'presentation.original_filename presentation_filename, presentation.updated_at presentation_updated_at, storyboard.reviewed_at presentation_reviewed_at';
        $presentationJoins = ' LEFT JOIN teacher_lesson_presentations presentation ON presentation.lesson_plan_id = lp.id AND presentation.teacher_id = lp.teacher_id
            LEFT JOIN teacher_lesson_presentation_storyboards storyboard ON storyboard.lesson_plan_id = lp.id AND storyboard.teacher_id = lp.teacher_id';
    }
    $stmt = $pdo->prepare("SELECT lp.id plan_id, lp.title, lp.subject, lp.grade_level, lp.topic plan_topic, lp.lesson_date,
            topic.id topic_id, topic.topic_order, topic.topic topic_text, topic.discussed_on,
            {$presentationSelect}
        FROM lesson_plans lp
        LEFT JOIN teacher_lesson_plan_topics topic ON topic.lesson_plan_id = lp.id AND topic.topic_order > 0
        {$presentationJoins}
        WHERE lp.teacher_id = ? AND {$approvedPlanFilter}
        ORDER BY lp.lesson_date DESC, lp.id DESC, topic.topic_order ASC, topic.id ASC");
    $stmt->execute([$teacherId]);
    $plans = [];
    foreach ($stmt->fetchAll() as $row) {
        $planId = (int)$row['plan_id'];
        if (!isset($plans[$planId])) {
            $plans[$planId] = [
                'id' => $planId,
                'title' => (string)$row['title'],
                'subject' => (string)$row['subject'],
                'grade_level' => (string)$row['grade_level'],
                'topic' => (string)$row['plan_topic'],
                'lesson_date' => $row['lesson_date'],
                'presentation_filename' => $row['presentation_filename'],
                'presentation_updated_at' => $row['presentation_updated_at'],
                'presentation_reviewed_at' => $row['presentation_reviewed_at'],
                'topics' => [],
            ];
        }
        if ($row['topic_id'] !== null) {
            $plans[$planId]['topics'][] = [
                'id' => (int)$row['topic_id'],
                'topic_order' => (int)$row['topic_order'],
                'topic' => (string)$row['topic_text'],
                'discussed_on' => $row['discussed_on'],
            ];
        }
    }
    return array_values($plans);
}

function teacher_lesson_plan_topic_add(PDO $pdo, int $teacherId, int $lessonPlanId, string $topic): int
{
    teacher_lesson_plan_progress_require_approved_plan($pdo, $teacherId, $lessonPlanId);
    $topic = trim($topic);
    if ($topic === '') throw new DomainException('Enter a topic name.');
    if (strlen($topic) > 180) throw new DomainException('Topic names must be 180 characters or fewer.');
    teacher_lesson_plan_topics_ensure_defaults($pdo, $teacherId);
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $plan = $pdo->prepare("SELECT lp.id FROM lesson_plans lp WHERE lp.id = ? AND lp.teacher_id = ? AND {$approvedPlanFilter} LIMIT 1 FOR UPDATE");
        $plan->execute([$lessonPlanId, $teacherId]);
        if (!$plan->fetchColumn()) throw new DomainException('That lesson plan is no longer approved for Topic Progress.');
        $order = $pdo->prepare('SELECT COALESCE(MAX(topic_order), 0) + 1 FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ?');
        $order->execute([$lessonPlanId]);
        $nextOrder = (int)$order->fetchColumn();
        $insert = $pdo->prepare('INSERT INTO teacher_lesson_plan_topics (lesson_plan_id, topic_order, topic) VALUES (?, ?, ?)');
        $insert->execute([$lessonPlanId, $nextOrder, $topic]);
        $clearEmptyMarker = $pdo->prepare('DELETE FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order = 0');
        $clearEmptyMarker->execute([$lessonPlanId]);
        if ($nextOrder === 1) {
            $savePlanFocus = $pdo->prepare('UPDATE lesson_plans SET topic = ? WHERE id = ? AND teacher_id = ?');
            $savePlanFocus->execute([$topic, $lessonPlanId, $teacherId]);
        }
        $topicId = (int)$pdo->lastInsertId();
        if ($ownsTransaction) $pdo->commit();
        return $topicId;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_lesson_plan_topics_add_generated(PDO $pdo, int $teacherId, int $lessonPlanId, array $rawTopics): array
{
    teacher_lesson_plan_progress_require_approved_plan($pdo, $teacherId, $lessonPlanId);
    if (!$rawTopics || count($rawTopics) > 6) throw new DomainException('Generate between 1 and 6 topic suggestions.');
    $topics = [];
    foreach ($rawTopics as $rawTopic) {
        if (!is_scalar($rawTopic)) continue;
        $topic = trim((string)$rawTopic);
        if ($topic === '' || mb_strlen($topic) > 180) throw new DomainException('Generated topic names must be 180 characters or fewer.');
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', $topic) ?? $topic);
        $topics[$key] = $topic;
    }
    if (!$topics) throw new DomainException('Select at least one topic to add.');

    teacher_lesson_plan_topics_ensure_defaults($pdo, $teacherId);
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $plan = $pdo->prepare("SELECT lp.id FROM lesson_plans lp WHERE lp.id = ? AND lp.teacher_id = ? AND {$approvedPlanFilter} LIMIT 1 FOR UPDATE");
        $plan->execute([$lessonPlanId, $teacherId]);
        if (!$plan->fetchColumn()) throw new DomainException('That lesson plan is no longer approved for Topic Progress.');
        $existingQuery = $pdo->prepare('SELECT topic FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order > 0');
        $existingQuery->execute([$lessonPlanId]);
        $existing = [];
        foreach ($existingQuery->fetchAll(PDO::FETCH_COLUMN) as $existingTopic) {
            $key = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string)$existingTopic)) ?? trim((string)$existingTopic));
            $existing[$key] = true;
        }
        $orderQuery = $pdo->prepare('SELECT COALESCE(MAX(topic_order), 0) + 1 FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ?');
        $orderQuery->execute([$lessonPlanId]);
        $nextOrder = (int)$orderQuery->fetchColumn();
        $insert = $pdo->prepare('INSERT INTO teacher_lesson_plan_topics (lesson_plan_id, topic_order, topic) VALUES (?, ?, ?)');
        $firstOrder = $nextOrder;
        $added = [];
        $skipped = 0;
        foreach ($topics as $key => $topic) {
            if (isset($existing[$key])) { $skipped++; continue; }
            $insert->execute([$lessonPlanId, $nextOrder++, $topic]);
            $existing[$key] = true;
            $added[] = $topic;
        }
        if ($added) {
            $clearEmptyMarker = $pdo->prepare('DELETE FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order = 0');
            $clearEmptyMarker->execute([$lessonPlanId]);
            if ($firstOrder === 1) {
                $savePlanFocus = $pdo->prepare('UPDATE lesson_plans SET topic = ? WHERE id = ? AND teacher_id = ?');
                $savePlanFocus->execute([$added[0], $lessonPlanId, $teacherId]);
            }
        }
        if ($ownsTransaction) $pdo->commit();
        return ['added' => $added, 'skipped' => $skipped];
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_lesson_plan_topic_update(PDO $pdo, int $teacherId, int $topicId, string $topic): void
{
    $topic = trim($topic);
    if ($topic === '') throw new DomainException('Enter a topic name.');
    if (strlen($topic) > 180) throw new DomainException('Topic names must be 180 characters or fewer.');
    if (!teacher_lesson_plan_progress_approval_ready($pdo)) throw new DomainException('Apply the lesson-plan approval workflow update before using Topic Progress.');
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
    $existing = $pdo->prepare("SELECT topic.topic_order, lp.id lesson_plan_id FROM teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id WHERE topic.id = ? AND lp.teacher_id = ? AND topic.topic_order > 0 AND {$approvedPlanFilter} LIMIT 1 FOR UPDATE");
        $existing->execute([$topicId, $teacherId]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('That topic is not available in your account.');
        $save = $pdo->prepare('UPDATE teacher_lesson_plan_topics SET topic = ? WHERE id = ?');
        $save->execute([$topic, $topicId]);
        if ((int)$row['topic_order'] === 1) {
            $savePlanFocus = $pdo->prepare('UPDATE lesson_plans SET topic = ? WHERE id = ? AND teacher_id = ?');
            $savePlanFocus->execute([$topic, (int)$row['lesson_plan_id'], $teacherId]);
        }
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_lesson_plan_topic_delete(PDO $pdo, int $teacherId, int $topicId): void
{
    if (!teacher_lesson_plan_progress_approval_ready($pdo)) throw new DomainException('Apply the lesson-plan approval workflow update before using Topic Progress.');
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $topic = $pdo->prepare("SELECT topic.lesson_plan_id, topic.topic_order FROM teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id WHERE topic.id = ? AND lp.teacher_id = ? AND {$approvedPlanFilter} LIMIT 1 FOR UPDATE");
        $topic->execute([$topicId, $teacherId]);
        $topicRow = $topic->fetch(PDO::FETCH_ASSOC) ?: [];
        $lessonPlanId = (int)($topicRow['lesson_plan_id'] ?? 0);
        if ($lessonPlanId < 1 || (int)($topicRow['topic_order'] ?? 0) < 1) throw new DomainException('That topic is not available in your account.');
        $planLock = $pdo->prepare('SELECT id FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1 FOR UPDATE');
        $planLock->execute([$lessonPlanId, $teacherId]);
        $count = $pdo->prepare('SELECT COUNT(*) FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order > 0');
        $count->execute([$lessonPlanId]);
        $topicCount = (int)$count->fetchColumn();
        $nextTopic = null;
        if ($topicCount > 1 && (int)$topicRow['topic_order'] === 1) {
            $next = $pdo->prepare('SELECT id, topic FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order > 0 AND id <> ? ORDER BY topic_order, id LIMIT 1 FOR UPDATE');
            $next->execute([$lessonPlanId, $topicId]);
            $nextTopic = $next->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($topicCount <= 1) {
            // Topic order 0 is a private marker: it preserves an intentionally empty plan
            // so the default-topic seeder does not recreate the deleted topic.
            $clearMarker = $pdo->prepare('DELETE FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? AND topic_order = 0 AND id <> ?');
            $clearMarker->execute([$lessonPlanId, $topicId]);
            $remove = $pdo->prepare('UPDATE teacher_lesson_plan_topics SET topic_order = 0, topic = ?, discussed_on = NULL WHERE id = ? AND lesson_plan_id = ?');
            $remove->execute(['', $topicId, $lessonPlanId]);
        } else {
            $remove = $pdo->prepare('DELETE FROM teacher_lesson_plan_topics WHERE id = ?');
            $remove->execute([$topicId]);
        }
        if ($nextTopic) {
            $promote = $pdo->prepare('UPDATE teacher_lesson_plan_topics SET topic_order = 1 WHERE id = ? AND lesson_plan_id = ?');
            $promote->execute([(int)$nextTopic['id'], $lessonPlanId]);
            $savePlanFocus = $pdo->prepare('UPDATE lesson_plans SET topic = ? WHERE id = ? AND teacher_id = ?');
            $savePlanFocus->execute([(string)$nextTopic['topic'], $lessonPlanId, $teacherId]);
        }
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_lesson_plan_progress_set(PDO $pdo, int $teacherId, int $topicId, bool $discussed): void
{
    if ($teacherId < 1 || $topicId < 1) throw new DomainException('Choose one of your lesson plan topics.');
    if (!teacher_lesson_plan_progress_approval_ready($pdo)) throw new DomainException('Apply the lesson-plan approval workflow update before using Topic Progress.');
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $plan = $pdo->prepare("SELECT topic.id FROM teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id WHERE topic.id = ? AND lp.teacher_id = ? AND topic.topic_order > 0 AND {$approvedPlanFilter} LIMIT 1");
    $plan->execute([$topicId, $teacherId]);
    if (!$plan->fetchColumn()) throw new DomainException('That topic is not available in your account.');
    $discussedOn = $discussed ? date('Y-m-d') : null;
    $save = $pdo->prepare('UPDATE teacher_lesson_plan_topics SET discussed_on = ? WHERE id = ?');
    $save->execute([$discussedOn, $topicId]);
}

function teacher_lesson_plan_progress_plan_summary(PDO $pdo, int $teacherId, int $lessonPlanId): array
{
    if (!teacher_lesson_plan_progress_approval_ready($pdo)) return ['total_topics' => 0, 'discussed_topics' => 0, 'percent' => 0];
    $approvedPlanFilter = teacher_lesson_plan_progress_approved_filter('lp');
    $stmt = $pdo->prepare("SELECT COUNT(topic.id) total_topics, COUNT(CASE WHEN topic.discussed_on IS NOT NULL THEN topic.id END) discussed_topics FROM teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id WHERE lp.teacher_id = ? AND lp.id = ? AND topic.topic_order > 0 AND {$approvedPlanFilter}");
    $stmt->execute([$teacherId, $lessonPlanId]);
    $row = $stmt->fetch() ?: [];
    $total = (int)($row['total_topics'] ?? 0);
    $discussed = (int)($row['discussed_topics'] ?? 0);
    return ['total_topics' => $total, 'discussed_topics' => $discussed,
        'percent' => $total > 0 ? round($discussed * 100 / $total, 1) : 0];
}
