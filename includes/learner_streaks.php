<?php
declare(strict_types=1);

function learner_streak_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;

    try {
        $query = $pdo->prepare("SELECT
            (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('learner_streaks', 'learner_streak_engagement_days')) AS table_count,
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'learner_streaks' AND column_name = 'engagement_version') AS version_column_count");
        $query->execute();
        $schema = $query->fetch(PDO::FETCH_ASSOC) ?: [];
        return $ready = (int)($schema['table_count'] ?? 0) === 2 && (int)($schema['version_column_count'] ?? 0) === 1;
    } catch (Throwable) {
        return $ready = false;
    }
}

function learner_streak_today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
}

function learner_streak_chain_length(PDO $pdo, int $learnerId, string $anchorDate): int
{
    $query = $pdo->prepare('SELECT activity_date FROM learner_streak_engagement_days WHERE learner_user_id = ? AND activity_date <= ? ORDER BY activity_date DESC');
    $query->execute([$learnerId, $anchorDate]);
    $expected = new DateTimeImmutable($anchorDate, new DateTimeZone('Asia/Manila'));
    $count = 0;

    foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $activityDate) {
        $date = (string)$activityDate;
        if ($date !== $expected->format('Y-m-d')) break;
        $count++;
        $expected = $expected->modify('-1 day');
    }

    return $count;
}

function learner_streak_ensure_summary(PDO $pdo, int $learnerId): void
{
    if ($learnerId < 1 || !learner_streak_schema_ready($pdo)) return;
    $ownsTransaction = !$pdo->inTransaction();

    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO learner_streaks (learner_user_id) VALUES (?)')->execute([$learnerId]);
        $stateQuery = $pdo->prepare('SELECT current_streak, longest_streak, last_activity_date, engagement_version FROM learner_streaks WHERE learner_user_id = ? FOR UPDATE');
        $stateQuery->execute([$learnerId]);
        $state = $stateQuery->fetch(PDO::FETCH_ASSOC) ?: ['current_streak' => 0, 'longest_streak' => 0, 'last_activity_date' => null];

        if ((int)($state['engagement_version'] ?? 0) < 1) {
            $datesQuery = $pdo->prepare('SELECT activity_date FROM learner_streak_engagement_days WHERE learner_user_id = ? ORDER BY activity_date');
            $datesQuery->execute([$learnerId]);
            $dates = array_map('strval', $datesQuery->fetchAll(PDO::FETCH_COLUMN));
            if ($dates) {
                $latestDate = $dates[count($dates) - 1];
                $chainLength = learner_streak_chain_length($pdo, $learnerId, $latestDate);
                $longest = 0;
                $run = 0;
                $expectedDate = null;
                foreach ($dates as $activityDate) {
                    $run = $expectedDate === $activityDate ? $run + 1 : 1;
                    $longest = max($longest, $run);
                    $expectedDate = (new DateTimeImmutable($activityDate, new DateTimeZone('Asia/Manila')))->modify('+1 day')->format('Y-m-d');
                }
                $pdo->prepare('UPDATE learner_streaks SET current_streak = ?, longest_streak = ?, last_activity_date = ?, engagement_version = 1 WHERE learner_user_id = ?')
                    ->execute([$chainLength, $longest, $latestDate, $learnerId]);
            } else {
                $pdo->prepare('UPDATE learner_streaks SET current_streak = 0, longest_streak = 0, last_activity_date = NULL, engagement_version = 1 WHERE learner_user_id = ?')
                    ->execute([$learnerId]);
            }
        }

        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function learner_streak_record_activity(PDO $pdo, int $learnerId): int
{
    if ($learnerId < 1 || !learner_streak_schema_ready($pdo)) return 0;
    learner_streak_ensure_summary($pdo, $learnerId);
    $ownsTransaction = !$pdo->inTransaction();
    $today = learner_streak_today()->format('Y-m-d');
    $yesterday = learner_streak_today()->modify('-1 day')->format('Y-m-d');

    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO learner_streaks (learner_user_id) VALUES (?)')->execute([$learnerId]);
        $stateQuery = $pdo->prepare('SELECT current_streak, longest_streak, last_activity_date FROM learner_streaks WHERE learner_user_id = ? FOR UPDATE');
        $stateQuery->execute([$learnerId]);
        $state = $stateQuery->fetch(PDO::FETCH_ASSOC) ?: ['current_streak' => 0, 'longest_streak' => 0, 'last_activity_date' => null];

        $pdo->prepare('INSERT IGNORE INTO learner_streak_engagement_days (learner_user_id, activity_date) VALUES (?, ?)')->execute([$learnerId, $today]);
        if ((string)($state['last_activity_date'] ?? '') === $today) {
            if ($ownsTransaction) $pdo->commit();
            return (int)$state['current_streak'];
        }

        if ($state['last_activity_date'] === null) {
            $current = learner_streak_chain_length($pdo, $learnerId, $today);
        } elseif ((string)$state['last_activity_date'] === $yesterday) {
            $current = (int)$state['current_streak'] + 1;
        } else {
            $current = 1;
        }

        $longest = max((int)$state['longest_streak'], $current);
        $pdo->prepare('UPDATE learner_streaks SET current_streak = ?, longest_streak = ?, last_activity_date = ?, updated_at = CURRENT_TIMESTAMP WHERE learner_user_id = ?')
            ->execute([$current, $longest, $today, $learnerId]);
        if ($ownsTransaction) $pdo->commit();
        return $current;
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function learner_streak_current_days(PDO $pdo, int $learnerId): int
{
    if ($learnerId < 1 || !learner_streak_schema_ready($pdo)) return 0;
    learner_streak_ensure_summary($pdo, $learnerId);

    $query = $pdo->prepare('SELECT current_streak, last_activity_date FROM learner_streaks WHERE learner_user_id = ? LIMIT 1');
    $query->execute([$learnerId]);
    $state = $query->fetch(PDO::FETCH_ASSOC);
    if (!$state || $state['last_activity_date'] === null) return 0;

    $latestDate = (string)$state['last_activity_date'];
    $today = learner_streak_today();
    if ($latestDate !== $today->format('Y-m-d') && $latestDate !== $today->modify('-1 day')->format('Y-m-d')) return 0;
    return (int)$state['current_streak'];
}

/** @return list<array<string, mixed>> */
function learner_streak_classrooms_for_learner(PDO $pdo, int $learnerId): array
{
    try {
        $query = $pdo->prepare("SELECT c.id, c.class_name, c.grade_level, c.section_name, t.full_name AS teacher_name
            FROM teacher_class_learners cl
            JOIN teacher_classes c ON c.id = cl.class_id
            JOIN users t ON t.id = c.teacher_id AND t.role = 'teacher' AND t.status = 'active'
            WHERE cl.learner_user_id = ? AND cl.is_active = 1
            ORDER BY c.grade_level, c.section_name, c.class_name");
        $query->execute([$learnerId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return [];
    }
}

/** @return list<array<string, mixed>> */
function learner_streak_classroom_rankings(PDO $pdo, int $classId, int $currentLearnerId): array
{
    if ($classId < 1 || !learner_streak_schema_ready($pdo)) return [];

    $query = $pdo->prepare("SELECT u.id, u.full_name, s.current_streak, s.last_activity_date, s.engagement_version
        FROM teacher_class_learners cl
        JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active'
        LEFT JOIN learner_streaks s ON s.learner_user_id = u.id
        WHERE cl.class_id = ? AND cl.is_active = 1");
    $query->execute([$classId]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $today = learner_streak_today();
    $todayString = $today->format('Y-m-d');
    $yesterdayString = $today->modify('-1 day')->format('Y-m-d');

    foreach ($rows as &$row) {
        if ($row['last_activity_date'] === null || (int)($row['engagement_version'] ?? 0) < 1) {
            learner_streak_ensure_summary($pdo, (int)$row['id']);
            $stateQuery = $pdo->prepare('SELECT current_streak, last_activity_date FROM learner_streaks WHERE learner_user_id = ? LIMIT 1');
            $stateQuery->execute([(int)$row['id']]);
            $state = $stateQuery->fetch(PDO::FETCH_ASSOC) ?: [];
            $row['current_streak'] = $state['current_streak'] ?? 0;
            $row['last_activity_date'] = $state['last_activity_date'] ?? null;
        }
        $lastDate = (string)($row['last_activity_date'] ?? '');
        $row['streak_days'] = in_array($lastDate, [$todayString, $yesterdayString], true) ? (int)($row['current_streak'] ?? 0) : 0;
        $row['is_current_learner'] = (int)$row['id'] === $currentLearnerId;
    }
    unset($row);

    usort($rows, static function (array $left, array $right): int {
        $streakOrder = (int)$right['streak_days'] <=> (int)$left['streak_days'];
        if ($streakOrder !== 0) return $streakOrder;
        $nameOrder = strcasecmp((string)$left['full_name'], (string)$right['full_name']);
        return $nameOrder !== 0 ? $nameOrder : (int)$left['id'] <=> (int)$right['id'];
    });

    $rank = 0;
    $previousStreak = null;
    foreach ($rows as $index => &$row) {
        $streak = (int)$row['streak_days'];
        if ($previousStreak === null || $streak !== $previousStreak) $rank = $index + 1;
        $row['rank'] = $rank;
        $previousStreak = $streak;
    }
    unset($row);
    return $rows;
}
