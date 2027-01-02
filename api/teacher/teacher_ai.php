<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(410);
echo json_encode(['ok' => false, 'error' => 'AI-based teacher drafting has been replaced with editable guided tools.']);