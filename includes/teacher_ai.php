<?php
declare(strict_types=1);

function teacher_ai_providers(): array
{
    return [
        'gemini' => ['label' => 'Google Gemini', 'key_url' => 'https://aistudio.google.com/app/apikey'],
        'openai' => ['label' => 'OpenAI', 'key_url' => 'https://platform.openai.com/api-keys'],
        'claude' => ['label' => 'Anthropic Claude', 'key_url' => 'https://console.anthropic.com/settings/keys'],
    ];
}

function teacher_ai_emergency_gemini_model(): string
{
    $configured = getenv('TEACHER_AI_EMERGENCY_GEMINI_MODEL');
    if (!is_string($configured) || trim($configured) === '') $configured = getenv('GEMINI_MODEL');
    $model = is_string($configured) && trim($configured) !== '' ? trim($configured) : 'gemini-3.1-flash-lite';
    return preg_match('/\A[a-zA-Z0-9._-]{3,100}\z/', $model) ? $model : 'gemini-3.1-flash-lite';
}

function teacher_ai_emergency_gemini_available(): bool
{
    return app_gemini_api_key() !== '';
}

function teacher_ai_schema_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_ai_provider_keys','teacher_ai_preferences')");
        return (int)$query->fetchColumn() === 2;
    } catch (Throwable) {
        return false;
    }
}

function teacher_ai_cancellation_schema_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_ai_generation_requests'");
        return (int)$query->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
}

function teacher_ai_begin_generation(PDO $pdo, int $teacherId, string $requestId): void
{
    if (!preg_match('/\A[a-f0-9]{32}\z/i', $requestId)) throw new DomainException('The generation request ID is invalid.');
    $pdo->exec("DELETE FROM teacher_ai_generation_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    $insert = $pdo->prepare("INSERT IGNORE INTO teacher_ai_generation_requests (request_id, teacher_id, status) VALUES (?, ?, 'running')");
    $insert->execute([strtolower($requestId), $teacherId]);
    $query = $pdo->prepare('SELECT status FROM teacher_ai_generation_requests WHERE request_id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([strtolower($requestId), $teacherId]);
    if ($query->fetchColumn() !== 'running') throw new DomainException('This AI generation was canceled before it started.');
}

function teacher_ai_generation_cancelled(PDO $pdo, int $teacherId, string $requestId): bool
{
    $query = $pdo->prepare('SELECT status FROM teacher_ai_generation_requests WHERE request_id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([strtolower($requestId), $teacherId]);
    return $query->fetchColumn() === 'cancelled';
}

function teacher_ai_cancel_generation(PDO $pdo, int $teacherId, string $requestId): void
{
    if (!preg_match('/\A[a-f0-9]{32}\z/i', $requestId)) throw new DomainException('The generation request ID is invalid.');
    $requestId = strtolower($requestId);
    $pdo->exec("DELETE FROM teacher_ai_generation_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    $update = $pdo->prepare("UPDATE teacher_ai_generation_requests SET status = 'cancelled' WHERE request_id = ? AND teacher_id = ? AND status = 'running'");
    $update->execute([$requestId, $teacherId]);
    if ($update->rowCount() === 0) {
        $insert = $pdo->prepare("INSERT IGNORE INTO teacher_ai_generation_requests (request_id, teacher_id, status) VALUES (?, ?, 'cancelled')");
        $insert->execute([$requestId, $teacherId]);
    }
}

function teacher_ai_finish_generation(PDO $pdo, int $teacherId, string $requestId): void
{
    $finish = $pdo->prepare("UPDATE teacher_ai_generation_requests SET status = 'finished' WHERE request_id = ? AND teacher_id = ? AND status = 'running'");
    $finish->execute([strtolower($requestId), $teacherId]);
}

function teacher_ai_encryption_key(): string
{
    $environmentKey = getenv('ISCHOOL_AI_ENCRYPTION_KEY');
    if (is_string($environmentKey) && trim($environmentKey) !== '') {
        return hash('sha256', trim($environmentKey), true);
    }

    $keyPath = dirname(__DIR__) . '/private/ai_encryption_key.php';
    if (is_file($keyPath)) {
        $stored = require $keyPath;
        if (is_string($stored) && strlen($stored) >= 32) return hash('sha256', $stored, true);
    }

    $privateDirectory = dirname(__DIR__) . '/private';
    if (!is_dir($privateDirectory) || !is_writable($privateDirectory)) {
        throw new RuntimeException('Set ISCHOOL_AI_ENCRYPTION_KEY on the server before saving provider keys.');
    }
    $secret = bin2hex(random_bytes(32));
    $written = @file_put_contents($keyPath, "<?php\nreturn " . var_export($secret, true) . ";\n", LOCK_EX);
    if ($written === false) throw new RuntimeException('The server could not initialize private AI key encryption.');
    @chmod($keyPath, 0600);
    return hash('sha256', $secret, true);
}

function teacher_ai_encrypt_key(string $apiKey): string
{
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('OpenSSL is required to protect provider API keys.');
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($apiKey, 'aes-256-gcm', teacher_ai_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag, 'ischool-teacher-ai-v1', 16);
    if (!is_string($ciphertext) || $ciphertext === '') throw new RuntimeException('The provider API key could not be encrypted.');
    return 'v1:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($ciphertext);
}

function teacher_ai_decrypt_key(string $payload): string
{
    if (!function_exists('openssl_decrypt')) throw new RuntimeException('OpenSSL is required to access provider API keys.');
    $parts = explode(':', $payload, 4);
    if (count($parts) !== 4 || $parts[0] !== 'v1') throw new RuntimeException('This saved provider key uses an unsupported encryption format. Reconnect it.');
    $iv = base64_decode($parts[1], true);
    $tag = base64_decode($parts[2], true);
    $ciphertext = base64_decode($parts[3], true);
    if (!is_string($iv) || !is_string($tag) || !is_string($ciphertext)) throw new RuntimeException('The saved provider key could not be read. Reconnect it.');
    $value = openssl_decrypt($ciphertext, 'aes-256-gcm', teacher_ai_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag, 'ischool-teacher-ai-v1');
    if (!is_string($value) || $value === '') throw new RuntimeException('The saved provider key could not be decrypted. Check ISCHOOL_AI_ENCRYPTION_KEY or reconnect it.');
    return $value;
}

function teacher_ai_connection(PDO $pdo, int $teacherId, string $provider): ?array
{
    $query = $pdo->prepare('SELECT api_key_encrypted, key_last4, models_json, models_checked_at FROM teacher_ai_provider_keys WHERE teacher_id = ? AND provider = ? LIMIT 1');
    $query->execute([$teacherId, $provider]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function teacher_ai_save_connection(PDO $pdo, int $teacherId, string $provider, string $apiKey): void
{
    if (!isset(teacher_ai_providers()[$provider])) throw new DomainException('Choose Google Gemini, OpenAI, or Anthropic Claude.');
    $apiKey = trim($apiKey);
    if (strlen($apiKey) < 12 || strlen($apiKey) > 2048 || preg_match('/\s/', $apiKey)) throw new DomainException('Enter a valid API key without spaces or line breaks.');
    $encrypted = teacher_ai_encrypt_key($apiKey);
    $last4 = substr($apiKey, -4);
    $save = $pdo->prepare('INSERT INTO teacher_ai_provider_keys (teacher_id, provider, api_key_encrypted, key_last4) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE api_key_encrypted = VALUES(api_key_encrypted), key_last4 = VALUES(key_last4), models_json = NULL, models_checked_at = NULL');
    $save->execute([$teacherId, $provider, $encrypted, $last4]);
}

function teacher_ai_http_json(string $provider, string $url, string $apiKey, string $method = 'GET', ?array $body = null, ?callable $cancelCheck = null): array
{
    $headers = ['Accept: application/json'];
    if ($provider === 'gemini') $headers[] = 'x-goog-api-key: ' . $apiKey;
    if ($provider === 'openai') $headers[] = 'Authorization: Bearer ' . $apiKey;
    if ($provider === 'claude') {
        $headers[] = 'x-api-key: ' . $apiKey;
        $headers[] = 'anthropic-version: 2023-06-01';
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    } else {
        $encoded = null;
    }

    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_NOPROGRESS => $cancelCheck === null,
        ];
        if ($cancelCheck !== null) {
            $curlOptions[CURLOPT_XFERINFOFUNCTION] = static function ($handle, $downloadTotal, $downloaded, $uploadTotal, $uploaded) use ($cancelCheck): int {
                return $cancelCheck() ? 1 : 0;
            };
        }
        curl_setopt_array($handle, $curlOptions);
        if ($encoded !== null) curl_setopt($handle, CURLOPT_POSTFIELDS, $encoded);
        $raw = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlError = curl_errno($handle);
        curl_close($handle);
        if (!is_string($raw) || $curlError !== 0) {
            if ($cancelCheck !== null && $cancelCheck()) throw new DomainException('AI generation was canceled.');
            throw new RuntimeException('Could not reach the AI provider. Check the server connection and try again.');
        }
    } else {
        $context = stream_context_create(['http' => [
            'method' => strtoupper($method),
            'header' => implode("\r\n", $headers),
            'content' => $encoded ?? '',
            'timeout' => 180,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $header) if (preg_match('/\AHTTP\/\S+\s+(\d{3})/', $header, $match)) $status = (int)$match[1];
        if (!is_string($raw)) throw new RuntimeException('Could not reach the AI provider. Enable cURL or PHP HTTPS streams on the server.');
    }

    $result = json_decode($raw, true);
    if (!is_array($result)) throw new RuntimeException('The AI provider returned an unreadable response. Try again.');
    if ($status < 200 || $status >= 300) {
        $providerMessage = (string)($result['error']['message'] ?? $result['message'] ?? '');
        if ($status === 401 || $status === 403) throw new DomainException('The provider rejected this API key. Check that it is active and has API access.');
        if ($status === 429) throw new DomainException('The provider is busy or its API quota is limited. Check API billing and quota, or choose another connected model.');
        if ($status >= 500) throw new DomainException('The provider is temporarily unavailable. Try again shortly.');
        throw new DomainException($providerMessage !== '' ? mb_substr($providerMessage, 0, 700) : 'The provider request was rejected. Check the key, model, and API account.');
    }
    return $result;
}

function teacher_ai_fetch_models(PDO $pdo, int $teacherId, string $provider): array
{
    $connection = teacher_ai_connection($pdo, $teacherId, $provider);
    if (!$connection) throw new DomainException('Connect this provider first.');
    $apiKey = teacher_ai_decrypt_key((string)$connection['api_key_encrypted']);
    $url = match ($provider) {
        'gemini' => 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000',
        'openai' => 'https://api.openai.com/v1/models',
        'claude' => 'https://api.anthropic.com/v1/models?limit=1000',
        default => throw new DomainException('Choose a supported AI provider.'),
    };
    $result = teacher_ai_http_json($provider, $url, $apiKey);
    $models = [];
    foreach (($result['models'] ?? $result['data'] ?? []) as $model) {
        if (!is_array($model)) continue;
        if ($provider === 'gemini') {
            $id = preg_replace('~^models/~', '', (string)($model['name'] ?? ''));
            $methods = $model['supportedGenerationMethods'] ?? [];
            if (!$id || !in_array('generateContent', $methods, true)) continue;
            $name = (string)($model['displayName'] ?? $id);
        } elseif ($provider === 'openai') {
            $id = (string)($model['id'] ?? '');
            if (!$id || preg_match('/(embedding|whisper|tts|dall-e|image|moderation|realtime|audio|transcri|search|computer-use)/i', $id)) continue;
            $name = $id;
        } else {
            $id = (string)($model['id'] ?? '');
            $modalities = $model['output_modalities'] ?? ['text'];
            $structuredOutputsSupported = $model['capabilities']['structured_outputs']['supported'] ?? true;
            if (!$id || ($model['lifecycle'] ?? '') === 'retired' || $structuredOutputsSupported === false || (is_array($modalities) && !in_array('text', $modalities, true))) continue;
            $name = (string)($model['display_name'] ?? $id);
        }
        $models[$id] = ['id' => $id, 'name' => $name];
    }
    if (!$models) throw new DomainException('The API key worked, but no text-generation models were returned for this account.');
    usort($models, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    $models = array_values($models);
    $save = $pdo->prepare('UPDATE teacher_ai_provider_keys SET models_json = ?, models_checked_at = NOW() WHERE teacher_id = ? AND provider = ?');
    $save->execute([json_encode($models, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $teacherId, $provider]);
    return $models;
}

function teacher_ai_catalog(PDO $pdo, int $teacherId): array
{
    $providers = [];
    foreach (teacher_ai_providers() as $provider => $details) {
        $connection = teacher_ai_connection($pdo, $teacherId, $provider);
        $models = [];
        if ($connection && is_string($connection['models_json'] ?? null)) {
            $decoded = json_decode((string)$connection['models_json'], true);
            if (is_array($decoded)) $models = array_values(array_filter($decoded, static fn($item): bool => is_array($item) && isset($item['id'], $item['name'])));
        }
        $providers[] = [
            'id' => $provider,
            'label' => $details['label'],
            'connected' => (bool)$connection,
            'maskedKey' => $connection ? '•••• ' . (string)$connection['key_last4'] : '',
            'models' => $models,
            'modelsCheckedAt' => (string)($connection['models_checked_at'] ?? ''),
        ];
    }
    if (teacher_ai_emergency_gemini_available()) {
        $emergencyModel = teacher_ai_emergency_gemini_model();
        $providers[] = [
            'id' => 'system_gemini',
            'label' => 'Gemini Flash (iSchool emergency)',
            'connected' => true,
            'maskedKey' => 'Managed by iSchool',
            'models' => [['id' => $emergencyModel, 'name' => $emergencyModel]],
            'modelsCheckedAt' => '',
        ];
    }
    $preferenceQuery = $pdo->prepare('SELECT default_provider, default_model FROM teacher_ai_preferences WHERE teacher_id = ? LIMIT 1');
    $preferenceQuery->execute([$teacherId]);
    $preference = $preferenceQuery->fetch(PDO::FETCH_ASSOC) ?: [];
    $providerIds = array_column($providers, null, 'id');
    $defaultProvider = (string)($preference['default_provider'] ?? '');
    $defaultModel = (string)($preference['default_model'] ?? '');
    if (!isset($providerIds[$defaultProvider]) || !$providerIds[$defaultProvider]['connected'] || !in_array($defaultModel, array_column($providerIds[$defaultProvider]['models'], 'id'), true)) {
        $defaultProvider = '';
        $defaultModel = '';
        foreach ($providers as $provider) if ($provider['connected'] && $provider['models']) { $defaultProvider = $provider['id']; $defaultModel = $provider['models'][0]['id']; break; }
    }
    return ['providers' => $providers, 'default' => ['provider' => $defaultProvider, 'model' => $defaultModel]];
}

function teacher_ai_save_preference(PDO $pdo, int $teacherId, string $provider, string $model): void
{
    if ($provider === 'system_gemini') {
        if (!teacher_ai_emergency_gemini_available() || $model !== teacher_ai_emergency_gemini_model()) throw new DomainException('The iSchool Gemini Flash emergency option is not available.');
        $save = $pdo->prepare('INSERT INTO teacher_ai_preferences (teacher_id, default_provider, default_model) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE default_provider = VALUES(default_provider), default_model = VALUES(default_model)');
        $save->execute([$teacherId, $provider, $model]);
        return;
    }
    if (!isset(teacher_ai_providers()[$provider]) || $model === '' || strlen($model) > 160) throw new DomainException('Choose an available provider and model.');
    $connection = teacher_ai_connection($pdo, $teacherId, $provider);
    $models = $connection ? json_decode((string)($connection['models_json'] ?? ''), true) : null;
    $available = is_array($models) ? array_column($models, 'id') : [];
    if (!$connection || !in_array($model, $available, true)) throw new DomainException('Refresh this provider’s model list and choose a model available to its API key.');
    $save = $pdo->prepare('INSERT INTO teacher_ai_preferences (teacher_id, default_provider, default_model) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE default_provider = VALUES(default_provider), default_model = VALUES(default_model)');
    $save->execute([$teacherId, $provider, $model]);
}

function teacher_ai_normalize_json_schema(array $schema, bool $strictObjects = true): array
{
    foreach (['minItems', 'maxItems', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum'] as $unsupported) unset($schema[$unsupported]);
    if (($schema['type'] ?? '') === 'object' && is_array($schema['properties'] ?? null)) {
        $properties = [];
        foreach ($schema['properties'] as $name => $property) $properties[$name] = is_array($property) ? teacher_ai_normalize_json_schema($property, $strictObjects) : $property;
        $schema['properties'] = $properties;
        $schema['required'] = array_values(array_map('strval', array_keys($properties)));
        if ($strictObjects) $schema['additionalProperties'] = false;
        else unset($schema['additionalProperties']);
    }
    if (($schema['type'] ?? '') === 'array' && is_array($schema['items'] ?? null)) $schema['items'] = teacher_ai_normalize_json_schema($schema['items'], $strictObjects);
    if (is_array($schema['anyOf'] ?? null)) $schema['anyOf'] = array_map(static fn($variant) => is_array($variant) ? teacher_ai_normalize_json_schema($variant, $strictObjects) : $variant, $schema['anyOf']);
    return $schema;
}

function teacher_ai_generate(PDO $pdo, int $teacherId, string $provider, string $model, string $prompt, array $schema, array $documents = [], bool $useUrlContext = false, ?callable $cancelCheck = null): string
{
    if ($cancelCheck !== null && $cancelCheck()) throw new DomainException('AI generation was canceled.');
    $isEmergencyGemini = $provider === 'system_gemini';
    $generationProvider = $isEmergencyGemini ? 'gemini' : $provider;
    if (!$isEmergencyGemini && !isset(teacher_ai_providers()[$provider])) throw new DomainException('Choose Google Gemini, OpenAI, or Anthropic Claude.');
    if (trim($prompt) === '' || strlen($prompt) > 180000 || strlen($model) > 160) throw new DomainException('The AI request is empty or too large.');
    if (strlen(json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '') > 30000) throw new DomainException('The response format is too large.');

    if ($isEmergencyGemini) {
        if (!teacher_ai_emergency_gemini_available()) throw new DomainException('The iSchool Gemini Flash emergency key is not configured.');
        if ($model !== teacher_ai_emergency_gemini_model()) throw new DomainException('Choose the configured iSchool Gemini Flash emergency model.');
        $apiKey = app_gemini_api_key();
    } else {
        $connection = teacher_ai_connection($pdo, $teacherId, $provider);
        if (!$connection) throw new DomainException('Connect an AI provider in Account Settings before generating materials.');
        $models = json_decode((string)($connection['models_json'] ?? ''), true);
        if (!is_array($models) || !in_array($model, array_column($models, 'id'), true)) throw new DomainException('This model is not in the connected account model list. Refresh models or choose another one.');
        $apiKey = teacher_ai_decrypt_key((string)$connection['api_key_encrypted']);
    }
    if ($useUrlContext && $generationProvider !== 'gemini') throw new DomainException('Automatic reference URL reading currently works with Gemini. Choose Gemini or paste the relevant source text into your lesson details.');

    $schemaText = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    if ($generationProvider === 'gemini') {
        $input = [['type' => 'text', 'text' => $prompt]];
        foreach ($documents as $document) {
            if (!is_array($document) || ($document['mime_type'] ?? '') !== 'application/pdf' || !is_string($document['data'] ?? null) || strlen($document['data']) > 12000000) continue;
            $input[] = ['type' => 'document', 'data' => $document['data'], 'mime_type' => 'application/pdf'];
        }
        $body = ['model' => $model, 'store' => false, 'input' => $input, 'response_format' => ['type' => 'text', 'mime_type' => 'application/json', 'schema' => teacher_ai_normalize_json_schema($schema, false)]];
        if ($useUrlContext) $body['tools'] = [['type' => 'url_context']];
        $result = teacher_ai_http_json($generationProvider, 'https://generativelanguage.googleapis.com/v1beta/interactions', $apiKey, 'POST', $body, $cancelCheck);
        if (is_string($result['output_text'] ?? null)) return $result['output_text'];
        foreach (array_reverse($result['steps'] ?? []) as $step) {
            if (($step['type'] ?? '') !== 'model_output') continue;
            foreach (($step['content'] ?? []) as $part) if (($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) return $part['text'];
        }
    } elseif ($generationProvider === 'openai') {
        $content = [['type' => 'input_text', 'text' => $prompt . "\n\nReturn JSON matching this schema exactly: " . $schemaText]];
        foreach ($documents as $document) {
            if (!is_array($document) || ($document['mime_type'] ?? '') !== 'application/pdf' || !is_string($document['data'] ?? null) || strlen($document['data']) > 12000000) continue;
            $content[] = ['type' => 'input_file', 'filename' => 'lesson-reference.pdf', 'file_data' => 'data:application/pdf;base64,' . $document['data']];
        }
        $body = [
            'model' => $model,
            'store' => false,
            'input' => [['role' => 'user', 'content' => $content]],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'generated_material', 'strict' => true, 'schema' => teacher_ai_normalize_json_schema($schema)]],
        ];
        $result = teacher_ai_http_json($generationProvider, 'https://api.openai.com/v1/responses', $apiKey, 'POST', $body, $cancelCheck);
        if (is_string($result['output_text'] ?? null)) return $result['output_text'];
        foreach (($result['output'] ?? []) as $item) foreach (($item['content'] ?? []) as $part) if (($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) return $part['text'];
    } else {
        $content = [['type' => 'text', 'text' => $prompt . "\n\nReturn JSON matching this schema exactly: " . $schemaText]];
        foreach ($documents as $document) {
            if (!is_array($document) || ($document['mime_type'] ?? '') !== 'application/pdf' || !is_string($document['data'] ?? null) || strlen($document['data']) > 12000000) continue;
            $content[] = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $document['data']]];
        }
        $body = [
            'model' => $model,
            'max_tokens' => 12000,
            'system' => 'You create safe, accurate teacher materials from supplied sources. Follow the request and return a single JSON object only.',
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => teacher_ai_normalize_json_schema($schema)]],
        ];
        $result = teacher_ai_http_json($generationProvider, 'https://api.anthropic.com/v1/messages', $apiKey, 'POST', $body, $cancelCheck);
        foreach (($result['content'] ?? []) as $part) if (($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) return $part['text'];
    }
    throw new DomainException(ucfirst($generationProvider) . ' returned no structured text. Try again or choose a different model.');
}
