<?php
declare(strict_types=1);

function dashboard_school_identity(PDO $pdo, array $user, ?array $existingIdentity = null): ?array
{
    $role = (string)($user['role'] ?? '');
    if (!in_array($role, ['teacher', 'school_head', 'subject_coordinator'], true)) return null;

    $identity = [
        'school_id' => trim((string)($existingIdentity['school_id'] ?? '')),
        'school_name' => trim((string)($existingIdentity['school_name'] ?? '')),
        'district' => trim((string)($existingIdentity['district'] ?? '')),
        'division' => trim((string)($existingIdentity['division'] ?? '')),
        'region' => trim((string)($existingIdentity['region'] ?? '')),
    ];

    try {
        $accountQuery = $pdo->prepare("SELECT school_id, school_name FROM users WHERE id = ? AND role = ? AND status = 'active' LIMIT 1");
        $accountQuery->execute([(int)($user['id'] ?? 0), $role]);
        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
        if (is_array($account)) {
            foreach (['school_id', 'school_name'] as $field) {
                $value = trim((string)($account[$field] ?? ''));
                if ($value !== '') $identity[$field] = $value;
            }
        }
    } catch (Throwable) {
        // Keep any identity already loaded by the page and try the legacy teacher profile below.
    }

    if ($role === 'teacher') {
        try {
            $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_school_profiles'");
            $tableCheck->execute();
            if ((int)$tableCheck->fetchColumn() > 0) {
                $profileQuery = $pdo->prepare('SELECT school_id, school_name, district, division, region FROM teacher_school_profiles WHERE teacher_id = ? LIMIT 1');
                $profileQuery->execute([(int)($user['id'] ?? 0)]);
                $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);
                if (is_array($profile)) {
                    foreach (['school_id', 'school_name', 'district', 'division', 'region'] as $field) {
                        $value = trim((string)($profile[$field] ?? ''));
                        if ($value !== '' && ($field === 'district' || $identity[$field] === '')) $identity[$field] = $value;
                    }
                }
            }
        } catch (Throwable) {
            // School identity still works from users.school_id and users.school_name.
        }
    }

    return $identity['school_id'] !== '' || $identity['school_name'] !== '' ? $identity : null;
}
