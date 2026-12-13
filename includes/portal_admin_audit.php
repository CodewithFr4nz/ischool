<?php
declare(strict_types=1);

function portal_account_audit_schema_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT id FROM portal_account_audit_logs LIMIT 0');
        return true;
    } catch (Throwable) {
        return false;
    }
}

function portal_account_audit_record(
    PDO $pdo,
    array $admin,
    string $action,
    string $targetType,
    ?int $targetAccountId,
    string $targetName,
    ?string $targetIdentifier = null,
    ?string $schoolId = null,
    ?string $schoolName = null
): void {
    $validActions = [
        'school_head_created',
        'school_head_password_reset',
        'portal_admin_password_changed',
    ];
    if (!in_array($action, $validActions, true) || !in_array($targetType, ['school_head', 'portal_admin'], true)) {
        throw new InvalidArgumentException('Invalid portal account audit event.');
    }

    $ipAddress = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $insert = $pdo->prepare(
        'INSERT INTO portal_account_audit_logs '
        . '(actor_admin_id, actor_username, action, target_type, target_account_id, target_name, target_identifier, school_id, school_name, ip_address, user_agent) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        (int)($admin['id'] ?? 0),
        mb_substr((string)($admin['username'] ?? 'admin'), 0, 80),
        $action,
        $targetType,
        $targetAccountId,
        mb_substr($targetName, 0, 120),
        $targetIdentifier !== null ? mb_substr($targetIdentifier, 0, 190) : null,
        $schoolId !== null ? mb_substr($schoolId, 0, 30) : null,
        $schoolName !== null ? mb_substr($schoolName, 0, 180) : null,
        $ipAddress !== '' ? $ipAddress : null,
        $userAgent !== '' ? $userAgent : null,
    ]);
}
