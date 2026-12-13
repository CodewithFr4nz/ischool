<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/qr_attendance.php';
try {
    $limit = isset($argv[1]) ? (int)$argv[1] : 20;
    $stats = qr_attendance_dispatch_email_queue(db(), $limit);
    echo sprintf("QR attendance email queue: %d sent, %d retrying, %d failed, %d skipped.\n", $stats['sent'], $stats['retrying'], $stats['failed'], $stats['skipped']);
} catch (Throwable $error) {
    fwrite(STDERR, 'QR attendance email worker stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
