<?php
declare(strict_types=1);

function teacher_work_resources_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_task_resources','teacher_assessment_resources','teacher_video_upload_sessions')");
    $query->execute();
    return $ready = (int)$query->fetchColumn() === 3;
}

function teacher_work_attachments_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('teacher_task_resources','teacher_assessment_resources') AND column_name = 'resource_type' AND column_type LIKE '%file%'");
        $query->execute();
        return $ready = (int)$query->fetchColumn() === 2;
    } catch (Throwable) {
        return $ready = false;
    }
}

function teacher_work_video_max_bytes(): int
{
    $configured = getenv('ISCHOOL_TEACHER_VIDEO_MAX_BYTES');
    $value = is_string($configured) && ctype_digit($configured) ? (int)$configured : 2147483648;
    return max(1024, min($value, 20 * 1024 * 1024 * 1024));
}

function teacher_work_video_storage_driver(): string
{
    $driver = strtolower(trim((string)(getenv('ISCHOOL_VIDEO_STORAGE_DRIVER') ?: 'local')));
    return in_array($driver, ['local', 's3'], true) ? $driver : 'local';
}

function teacher_work_video_local_root(): string
{
    $configured = trim((string)(getenv('ISCHOOL_TEACHER_VIDEO_STORAGE_DIR') ?: ''));
    return $configured !== '' ? rtrim($configured, '/\\') : dirname(__DIR__) . '/private/teacher_work_videos';
}

function teacher_work_video_local_directory(string $folder, bool $create = false): string
{
    if (!in_array($folder, ['pending', 'files'], true)) throw new DomainException('Invalid video storage location.');
    $root = teacher_work_video_local_root();
    $path = $root . DIRECTORY_SEPARATOR . $folder;
    if ($create && !is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new DomainException('Private video storage could not be created.');
    if ($create && !is_writable($path)) throw new DomainException('Private video storage is not writable.');
    return $path;
}

function teacher_work_video_local_session_dir(string $token, bool $create = false): string
{
    if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) throw new DomainException('The video upload session is invalid.');
    $path = teacher_work_video_local_directory('pending', $create) . DIRECTORY_SEPARATOR . $token;
    if ($create && !is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new DomainException('The temporary video upload folder could not be created.');
    return $path;
}

function teacher_work_video_s3_config(): ?array
{
    $endpoint = rtrim(trim((string)(getenv('ISCHOOL_VIDEO_S3_ENDPOINT') ?: '')), '/');
    $bucket = trim((string)(getenv('ISCHOOL_VIDEO_S3_BUCKET') ?: ''));
    $region = trim((string)(getenv('ISCHOOL_VIDEO_S3_REGION') ?: 'us-east-1'));
    $access = trim((string)(getenv('ISCHOOL_VIDEO_S3_ACCESS_KEY') ?: ''));
    $secret = trim((string)(getenv('ISCHOOL_VIDEO_S3_SECRET_KEY') ?: ''));
    $parsed = $endpoint !== '' ? parse_url($endpoint) : false;
    if (!$parsed || ($parsed['scheme'] ?? '') !== 'https' || empty($parsed['host']) || $bucket === '' || $access === '' || $secret === '') return null;
    if (!preg_match('/\A[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\z/i', $bucket)) return null;
    if (!preg_match('/\A[a-z0-9-]{1,40}\z/i', $region)) return null;
    return [
        'endpoint' => $endpoint,
        'endpoint_parts' => $parsed,
        'bucket' => $bucket,
        'region' => $region,
        'access_key' => $access,
        'secret_key' => $secret,
    ];
}

function teacher_work_video_s3_key(string $storageKey): string
{
    if (!preg_match('/\A[a-f0-9]{64}\.(?:mp4|webm)\z/', $storageKey)) throw new DomainException('The stored video reference is invalid.');
    return 'teacher-work-videos/' . $storageKey;
}

function teacher_work_video_s3_host(array $config): string
{
    $parts = $config['endpoint_parts'];
    $host = strtolower((string)$parts['host']);
    $port = isset($parts['port']) ? (int)$parts['port'] : null;
    if ($port !== null && $port !== 443) $host .= ':' . $port;
    return $host;
}

function teacher_work_video_s3_uri(array $config, string $key): string
{
    $basePath = trim((string)($config['endpoint_parts']['path'] ?? ''), '/');
    $segments = array_merge($basePath !== '' ? explode('/', $basePath) : [], [$config['bucket'], ...explode('/', $key)]);
    return '/' . implode('/', array_map(static fn(string $part): string => rawurlencode(rawurldecode($part)), $segments));
}

function teacher_work_video_s3_query(array $query): string
{
    $pairs = [];
    foreach ($query as $key => $value) $pairs[rawurlencode((string)$key)] = rawurlencode((string)$value);
    ksort($pairs, SORT_STRING);
    $parts = [];
    foreach ($pairs as $key => $value) $parts[] = $key . '=' . $value;
    return implode('&', $parts);
}

function teacher_work_video_s3_signing_key(array $config, string $date): string
{
    $dateKey = hash_hmac('sha256', $date, 'AWS4' . $config['secret_key'], true);
    $regionKey = hash_hmac('sha256', $config['region'], $dateKey, true);
    $serviceKey = hash_hmac('sha256', 's3', $regionKey, true);
    return hash_hmac('sha256', 'aws4_request', $serviceKey, true);
}

function teacher_work_video_s3_presigned_url(array $config, string $method, string $key, array $query = [], int $expires = 900): string
{
    $now = gmdate('Ymd\THis\Z');
    $date = substr($now, 0, 8);
    $scope = $date . '/' . $config['region'] . '/s3/aws4_request';
    $host = teacher_work_video_s3_host($config);
    $uri = teacher_work_video_s3_uri($config, $key);
    $query['X-Amz-Algorithm'] = 'AWS4-HMAC-SHA256';
    $query['X-Amz-Credential'] = $config['access_key'] . '/' . $scope;
    $query['X-Amz-Date'] = $now;
    $query['X-Amz-Expires'] = (string)max(60, min(604800, $expires));
    $query['X-Amz-SignedHeaders'] = 'host';
    $canonicalQuery = teacher_work_video_s3_query($query);
    $canonicalRequest = strtoupper($method) . "\n" . $uri . "\n" . $canonicalQuery . "\nhost:" . $host . "\n\nhost\nUNSIGNED-PAYLOAD";
    $stringToSign = "AWS4-HMAC-SHA256\n" . $now . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
    $signature = hash_hmac('sha256', $stringToSign, teacher_work_video_s3_signing_key($config, $date));
    $scheme = (string)$config['endpoint_parts']['scheme'];
    return $scheme . '://' . $host . $uri . '?' . $canonicalQuery . '&X-Amz-Signature=' . $signature;
}

/** @return array{status:int,headers:array<string,string>,body:string} */
function teacher_work_video_s3_request(array $config, string $method, string $key, array $query = [], string $body = '', array $extraHeaders = []): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('The cURL extension is required for object-storage video uploads.');
    $method = strtoupper($method);
    $uri = teacher_work_video_s3_uri($config, $key);
    $host = teacher_work_video_s3_host($config);
    $dateTime = gmdate('Ymd\THis\Z');
    $date = substr($dateTime, 0, 8);
    $payloadHash = hash('sha256', $body);
    $headers = ['host' => $host, 'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $dateTime];
    foreach ($extraHeaders as $name => $value) $headers[strtolower(trim((string)$name))] = trim((string)$value);
    ksort($headers, SORT_STRING);
    $canonicalHeaders = '';
    foreach ($headers as $name => $value) $canonicalHeaders .= $name . ':' . preg_replace('/\s+/', ' ', $value) . "\n";
    $signedHeaders = implode(';', array_keys($headers));
    $canonicalQuery = teacher_work_video_s3_query($query);
    $canonicalRequest = $method . "\n" . $uri . "\n" . $canonicalQuery . "\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;
    $scope = $date . '/' . $config['region'] . '/s3/aws4_request';
    $stringToSign = "AWS4-HMAC-SHA256\n" . $dateTime . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
    $signature = hash_hmac('sha256', $stringToSign, teacher_work_video_s3_signing_key($config, $date));
    $authorization = 'AWS4-HMAC-SHA256 Credential=' . $config['access_key'] . '/' . $scope . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;
    $httpHeaders = ['Authorization: ' . $authorization];
    foreach ($headers as $name => $value) {
        if ($name === 'host') $httpHeaders[] = 'Host: ' . $value;
        else $httpHeaders[] = $name . ': ' . $value;
    }
    $url = rtrim($config['endpoint'], '/') . $uri . ($canonicalQuery !== '' ? '?' . $canonicalQuery : '');
    $handle = curl_init($url);
    $options = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => $httpHeaders,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
    ];
    if ($method === 'POST' || $method === 'PUT') $options[CURLOPT_POSTFIELDS] = $body;
    if ($method === 'HEAD') $options[CURLOPT_NOBODY] = true;
    curl_setopt_array($handle, $options);
    $raw = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $headerSize = (int)curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($raw)) throw new RuntimeException('Object storage request failed: ' . ($error !== '' ? $error : 'network error') . '.');
    $rawHeaders = substr($raw, 0, $headerSize);
    $responseBody = substr($raw, $headerSize);
    $parsedHeaders = [];
    foreach (preg_split("/\r?\n/", trim($rawHeaders)) ?: [] as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($name))] = trim($value);
        }
    }
    return ['status' => $status, 'headers' => $parsedHeaders, 'body' => $responseBody];
}

function teacher_work_video_s3_multipart_start(array $config, string $storageKey, string $mimeType): string
{
    $response = teacher_work_video_s3_request($config, 'POST', teacher_work_video_s3_key($storageKey), ['uploads' => ''], '', ['content-type' => $mimeType]);
    if ($response['status'] < 200 || $response['status'] >= 300 || !preg_match('~<UploadId>([^<]+)</UploadId>~', $response['body'], $match)) throw new RuntimeException('Object storage did not start the video upload.');
    $uploadId = html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
    if ($uploadId === '' || strlen($uploadId) > 1200 || preg_match('/[\x00-\x1f]/', $uploadId)) throw new RuntimeException('Object storage returned an invalid upload identifier.');
    return $uploadId;
}

function teacher_work_video_s3_abort(array $config, string $storageKey, string $uploadId): void
{
    $response = teacher_work_video_s3_request($config, 'DELETE', teacher_work_video_s3_key($storageKey), ['uploadId' => $uploadId]);
    if ($response['status'] < 200 || $response['status'] >= 300) throw new RuntimeException('Object storage could not cancel the unfinished upload.');
}

function teacher_work_video_s3_complete(array $config, string $storageKey, string $uploadId, array $parts): void
{
    if (!$parts || count($parts) > 10000) throw new DomainException('The video upload has an invalid number of parts.');
    $xml = '<CompleteMultipartUpload>';
    foreach (array_values($parts) as $index => $part) {
        $partNumber = (int)($part['part_number'] ?? 0);
        $etag = trim((string)($part['etag'] ?? ''), " \t\n\r\0\x0B\"");
        if ($partNumber !== $index + 1 || !preg_match('/\A[a-f0-9-]{8,100}\z/i', $etag)) throw new DomainException('The video upload parts are incomplete or invalid.');
        $xml .= '<Part><PartNumber>' . $partNumber . '</PartNumber><ETag>&quot;' . htmlspecialchars($etag, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '&quot;</ETag></Part>';
    }
    $xml .= '</CompleteMultipartUpload>';
    $response = teacher_work_video_s3_request($config, 'POST', teacher_work_video_s3_key($storageKey), ['uploadId' => $uploadId], $xml, ['content-type' => 'application/xml']);
    if ($response['status'] < 200 || $response['status'] >= 300 || str_contains($response['body'], '<Error>')) throw new RuntimeException('Object storage could not finish the video upload.');
}

function teacher_work_video_s3_verify_object(array $config, string $storageKey, int $expectedSize, string $extension): void
{
    $key = teacher_work_video_s3_key($storageKey);
    $head = teacher_work_video_s3_request($config, 'HEAD', $key);
    if ($head['status'] !== 200 || (int)($head['headers']['content-length'] ?? 0) !== $expectedSize) throw new RuntimeException('The completed video in object storage did not match its expected size.');
    $range = teacher_work_video_s3_request($config, 'GET', $key, [], '', ['range' => 'bytes=0-31']);
    if (!in_array($range['status'], [200, 206], true)) throw new RuntimeException('The uploaded video could not be checked.');
    if (!teacher_work_video_magic_is_valid($range['body'], $extension)) throw new DomainException('The uploaded file content is not a supported MP4 or WebM video.');
}

function teacher_work_video_s3_presigned_part(array $config, string $storageKey, string $uploadId, int $partNumber): string
{
    if ($partNumber < 1 || $partNumber > 10000) throw new DomainException('The video upload part number is invalid.');
    return teacher_work_video_s3_presigned_url($config, 'PUT', teacher_work_video_s3_key($storageKey), ['partNumber' => (string)$partNumber, 'uploadId' => $uploadId], 900);
}

function teacher_work_video_s3_presigned_get(array $config, string $storageKey, string $mimeType): string
{
    return teacher_work_video_s3_presigned_url($config, 'GET', teacher_work_video_s3_key($storageKey), ['response-content-type' => $mimeType, 'response-content-disposition' => 'inline'], 21600);
}

function teacher_work_video_storage_delete(string $driver, string $storageKey, ?string $uploadId = null): void
{
    if (!preg_match('/\A[a-f0-9]{64}\.(?:mp4|webm)\z/', $storageKey)) return;
    if ($driver === 's3') {
        $config = teacher_work_video_s3_config();
        if (!$config) return;
        if ($uploadId !== null && $uploadId !== '') {
            try { teacher_work_video_s3_abort($config, $storageKey, $uploadId); } catch (Throwable) {}
        } else {
            try { teacher_work_video_s3_request($config, 'DELETE', teacher_work_video_s3_key($storageKey)); } catch (Throwable) {}
        }
        return;
    }
    $path = teacher_work_video_local_directory('files') . DIRECTORY_SEPARATOR . $storageKey;
    if (is_file($path)) @unlink($path);
}

function teacher_work_video_magic_is_valid(string $bytes, string $extension): bool
{
    if ($extension === 'mp4') return strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp';
    if ($extension === 'webm') return str_starts_with($bytes, "\x1A\x45\xDF\xA3");
    return false;
}

function teacher_work_video_safe_original_name(string $filename, string $extension): string
{
    $filename = basename(str_replace(["\0", "\\"], ['', '/'], $filename));
    $filename = preg_replace('/[\x00-\x1f\x7f]/', '', $filename) ?? '';
    $filename = trim(mb_substr($filename, 0, 250, 'UTF-8'));
    if ($filename === '' || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== $extension) $filename = 'class-video.' . $extension;
    return $filename;
}

function teacher_work_video_extension(string $filename): string
{
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($extension, ['mp4', 'webm'], true)) throw new DomainException('Upload an MP4 video. WebM is accepted when the browser can play it.');
    return $extension;
}

function teacher_work_video_mime(string $extension): string
{
    return $extension === 'webm' ? 'video/webm' : 'video/mp4';
}

function teacher_work_attachment_parse_ini_bytes(string $value): int
{
    $value = trim($value);
    if (!preg_match('/\A([0-9]+(?:\.[0-9]+)?)\s*([KMG]?)\z/i', $value, $match)) return PHP_INT_MAX;
    $bytes = (float)$match[1] * match (strtoupper($match[2] ?? '')) { 'G' => 1073741824, 'M' => 1048576, 'K' => 1024, default => 1 };
    return $bytes <= 0 ? PHP_INT_MAX : (int)min(PHP_INT_MAX, $bytes);
}

function teacher_work_attachment_max_bytes(): int
{
    $configured = getenv('ISCHOOL_TEACHER_ATTACHMENT_MAX_BYTES');
    $value = is_string($configured) && ctype_digit($configured) ? (int)$configured : 26214400;
    $uploadLimit = teacher_work_attachment_parse_ini_bytes((string)ini_get('upload_max_filesize'));
    $postLimit = teacher_work_attachment_parse_ini_bytes((string)ini_get('post_max_size'));
    $requestSafeLimit = $postLimit === PHP_INT_MAX ? PHP_INT_MAX : max(1024, $postLimit - 2 * 1024 * 1024);
    return max(1024, min($value, $uploadLimit, $requestSafeLimit, 250 * 1024 * 1024));
}

function teacher_work_attachment_total_max_bytes(): int
{
    $postLimit = teacher_work_attachment_parse_ini_bytes((string)ini_get('post_max_size'));
    $requestSafeLimit = $postLimit === PHP_INT_MAX ? PHP_INT_MAX : max(1024, $postLimit - 2 * 1024 * 1024);
    return max(1024, min(teacher_work_attachment_max_bytes() * 2, $requestSafeLimit));
}

function teacher_work_attachment_directory(bool $create = false): string
{
    $path = dirname(__DIR__) . '/private/teacher_work_attachments';
    if ($create && !is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new DomainException('Private attachment storage could not be created.');
    if ($create && !is_writable($path)) throw new DomainException('Private attachment storage is not writable.');
    return $path;
}

function teacher_work_attachment_mime(string $extension): string
{
    return match (strtolower($extension)) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        default => throw new DomainException('Choose a PowerPoint, Word, PDF, or image file.'),
    };
}

function teacher_work_attachment_key_valid(string $storageKey): bool
{
    return preg_match('/\A[a-f0-9]{64}\.(?:doc|docx|ppt|pptx|pdf|png|jpe?g|gif|webp)\z/', $storageKey) === 1;
}

function teacher_work_attachment_delete(string $storageKey): void
{
    if (!teacher_work_attachment_key_valid($storageKey)) return;
    $path = teacher_work_attachment_directory() . DIRECTORY_SEPARATOR . $storageKey;
    if (is_file($path)) @unlink($path);
}

function teacher_work_resource_storage_delete(array $object): void
{
    if (($object['type'] ?? '') === 'file') teacher_work_attachment_delete((string)($object['key'] ?? ''));
    elseif (!empty($object['key'])) teacher_work_video_storage_delete((string)($object['driver'] ?? 'local'), (string)$object['key']);
}

function teacher_work_attachment_safe_name(string $filename, string $extension): string
{
    $filename = basename(str_replace(["\0", "\\"], ['', '/'], $filename));
    $filename = preg_replace('/[\x00-\x1f\x7f]/', '', $filename) ?? '';
    $filename = trim(mb_substr($filename, 0, 255, 'UTF-8'));
    if ($filename === '' || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== $extension) $filename = 'class-resource.' . $extension;
    return $filename;
}

function teacher_work_attachment_file_valid(string $path, string $extension): bool
{
    if (!is_file($path) || !is_readable($path)) return false;
    $expectedMime = teacher_work_attachment_mime($extension);
    if (str_starts_with($expectedMime, 'image/')) {
        $image = @getimagesize($path);
        return is_array($image) && ($image['mime'] ?? '') === $expectedMime;
    }
    $handle = fopen($path, 'rb');
    if (!$handle) return false;
    $prefix = (string)fread($handle, 16);
    fclose($handle);
    if ($extension === 'pdf') return str_starts_with($prefix, '%PDF-');
    if (in_array($extension, ['docx', 'pptx'], true)) return str_starts_with($prefix, "PK\x03\x04");
    return in_array($extension, ['doc', 'ppt'], true) && str_starts_with($prefix, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
}

/** @return list<array{name:string,extension:string,mime:string,tmp_name:string,size:int}> */
function teacher_work_attachment_uploads_normalize(mixed $rawFiles): array
{
    if ($rawFiles === null) return [];
    if (!is_array($rawFiles) || !is_array($rawFiles['name'] ?? null)) throw new DomainException('The attachment upload could not be read. Choose the files again.');
    $uploads = [];
    $totalBytes = 0;
    foreach (array_keys($rawFiles['name']) as $index) {
        $error = (int)($rawFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) throw new DomainException('An attachment exceeds the server upload limit. Choose a smaller file.');
        if ($error !== UPLOAD_ERR_OK) throw new DomainException('An attachment could not be uploaded. Choose it again and retry.');
        $tmpName = (string)($rawFiles['tmp_name'][$index] ?? '');
        $originalName = basename(str_replace('\\', '/', (string)($rawFiles['name'][$index] ?? '')));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mime = teacher_work_attachment_mime($extension);
        $safeName = teacher_work_attachment_safe_name($originalName, $extension);
        $size = (int)($rawFiles['size'][$index] ?? 0);
        $actualSize = @filesize($tmpName);
        if ($actualSize === false || (int)$actualSize !== $size) throw new DomainException('An attachment size could not be verified. Choose it again and retry.');
        if ($size < 1 || $size > teacher_work_attachment_max_bytes()) throw new DomainException('Each attachment must be no larger than ' . number_format(teacher_work_attachment_max_bytes() / 1048576, 0) . ' MB.');
        if ($tmpName === '' || !is_uploaded_file($tmpName) || !teacher_work_attachment_file_valid($tmpName, $extension)) throw new DomainException('One of the selected files does not match its file type. Choose a valid PowerPoint, Word, PDF, or image file.');
        $totalBytes += $size;
        if ($totalBytes > teacher_work_attachment_total_max_bytes()) throw new DomainException('Attachments together must be no larger than ' . number_format(teacher_work_attachment_total_max_bytes() / 1048576, 0) . ' MB per save.');
        $uploads[] = ['name' => $safeName, 'extension' => $extension, 'mime' => $mime, 'tmp_name' => $tmpName, 'size' => $size];
        if (count($uploads) > 5) throw new DomainException('Attach no more than five files to one assignment, project, or assessment.');
    }
    return $uploads;
}

/** @return list<array{title:string,url:string}> */
function teacher_work_resource_links_normalize(mixed $rawLinks): array
{
    if ($rawLinks === null || $rawLinks === '') return [];
    if (!is_array($rawLinks)) throw new DomainException('Enter learning resources as a list of links.');
    $links = [];
    foreach ($rawLinks as $raw) {
        if (!is_array($raw)) continue;
        $title = trim((string)($raw['title'] ?? ''));
        $url = trim((string)($raw['url'] ?? ''));
        if ($title === '' && $url === '') continue;
        if ($title === '' || $url === '') throw new DomainException('Add both a title and URL for each learning resource.');
        if (mb_strlen($title, 'UTF-8') > 160) throw new DomainException('Resource titles must be 160 characters or fewer.');
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) throw new DomainException('Enter a valid HTTPS link for each learning resource.');
        $parts = parse_url($url);
        if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) throw new DomainException('Learning resource links must use HTTPS and cannot contain login credentials.');
        $links[] = ['title' => $title, 'url' => $url];
        if (count($links) > 5) throw new DomainException('Add no more than five web links to one task or assessment.');
    }
    return $links;
}

function teacher_work_resource_player(string $url): array
{
    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    $path = (string)($parts['path'] ?? '');
    $query = [];
    parse_str((string)($parts['query'] ?? ''), $query);
    $youtubeId = '';
    if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
        $youtubeId = trim($path, '/');
    } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
        if (in_array($path, ['/watch', '/'], true)) $youtubeId = (string)($query['v'] ?? '');
        elseif (preg_match('~\A/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})(?:/|\z)~', $path, $match)) $youtubeId = $match[1];
    }
    if (preg_match('/\A[A-Za-z0-9_-]{11}\z/', $youtubeId)) return ['kind' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $youtubeId];

    if (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)) {
        if (preg_match('~\A/(?:video/)?([0-9]+)(?:/([A-Za-z0-9]+))?/?\z~', $path, $match)) {
            $src = 'https://player.vimeo.com/video/' . $match[1];
            $hash = (string)($query['h'] ?? ($match[2] ?? ''));
            if ($hash !== '' && preg_match('/\A[A-Za-z0-9]+\z/', $hash)) $src .= '?h=' . rawurlencode($hash);
            return ['kind' => 'vimeo', 'src' => $src];
        }
    }

    if (preg_match('/\.(mp4|webm)\z/i', $path)) return ['kind' => strtolower(pathinfo($path, PATHINFO_EXTENSION)), 'src' => $url];
    return ['kind' => 'link', 'src' => $url];
}

function teacher_work_resource_table(string $workType): array
{
    return match ($workType) {
        'task' => ['table' => 'teacher_task_resources', 'work_id' => 'task_id'],
        'assessment' => ['table' => 'teacher_assessment_resources', 'work_id' => 'assessment_id'],
        default => throw new DomainException('Choose a valid classroom work type.'),
    };
}

/** @return list<array<string,mixed>> */
function teacher_work_resources_list(PDO $pdo, string $workType, int $workId, ?int $teacherId = null): array
{
    if ($workId < 1 || !teacher_work_resources_schema_ready($pdo)) return [];
    $map = teacher_work_resource_table($workType);
    $sql = 'SELECT id, ' . $map['work_id'] . ' AS work_id, teacher_id, resource_type, title, resource_url, storage_driver, storage_key, original_filename, mime_type, file_size, sort_order FROM ' . $map['table'] . ' WHERE ' . $map['work_id'] . ' = ?';
    $params = [$workId];
    if ($teacherId !== null) { $sql .= ' AND teacher_id = ?'; $params[] = $teacherId; }
    $sql .= ' ORDER BY sort_order, id';
    $query = $pdo->prepare($sql);
    $query->execute($params);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array{delete:list<array{type:string,driver?:string,key:string}>,created:list<array{type:string,driver?:string,key:string}>} */
function teacher_work_resources_persist(PDO $pdo, string $workType, int $workId, int $teacherId, mixed $rawLinks, string $uploadToken, bool $removeVideo, mixed $rawFiles = null, mixed $rawRemoveFileIds = []): array
{
    $links = teacher_work_resource_links_normalize($rawLinks);
    $uploads = teacher_work_attachment_uploads_normalize($rawFiles);
    $removeFileIds = [];
    if ($rawRemoveFileIds !== null && $rawRemoveFileIds !== '') {
        if (!is_array($rawRemoveFileIds)) throw new DomainException('Choose valid attachments to remove.');
        foreach ($rawRemoveFileIds as $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) throw new DomainException('Choose valid attachments to remove.');
            $removeFileIds[(int)$id] = (int)$id;
        }
    }
    if (!teacher_work_resources_schema_ready($pdo)) {
        if ($uploadToken !== '' || $removeVideo || $links || $uploads || $removeFileIds) throw new DomainException('Apply database/migrate_teacher_work_resources.sql before attaching videos or links.');
        return ['delete' => [], 'created' => []];
    }
    if (($uploads || $removeFileIds) && !teacher_work_attachments_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_work_attachments.sql before attaching or removing PowerPoint, Word, PDF, or image files.');
    $map = teacher_work_resource_table($workType);
    $table = $map['table'];
    $workColumn = $map['work_id'];
    $existingQuery = $pdo->prepare("SELECT storage_driver, storage_key FROM {$table} WHERE {$workColumn} = ? AND teacher_id = ? AND resource_type = 'video' FOR UPDATE");
    $existingQuery->execute([$workId, $teacherId]);
    $existingVideo = $existingQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    $upload = null;
    if ($uploadToken !== '') {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $uploadToken)) throw new DomainException('The uploaded video is not ready to save. Upload it again.');
        $session = $pdo->prepare("SELECT * FROM teacher_video_upload_sessions WHERE upload_token = ? AND teacher_id = ? AND status = 'ready' AND expires_at > CURRENT_TIMESTAMP FOR UPDATE");
        $session->execute([$uploadToken, $teacherId]);
        $upload = $session->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$upload || (string)$upload['work_type'] !== $workType || ((int)($upload['work_id'] ?? 0) > 0 && (int)$upload['work_id'] !== $workId)) throw new DomainException('This uploaded video belongs to a different work item or has expired. Upload it again.');
    }
    $changes = ['delete' => [], 'created' => []];
    try {
        if ($existingVideo && ($upload !== null || $removeVideo)) {
            if (!empty($existingVideo['storage_key'])) $changes['delete'][] = ['type' => 'video', 'driver' => (string)$existingVideo['storage_driver'], 'key' => (string)$existingVideo['storage_key']];
            $pdo->prepare("DELETE FROM {$table} WHERE {$workColumn} = ? AND teacher_id = ? AND resource_type = 'video'")->execute([$workId, $teacherId]);
        }
        if ($upload !== null) {
            $insertVideo = $pdo->prepare("INSERT INTO {$table} ({$workColumn}, teacher_id, resource_type, title, storage_driver, storage_key, original_filename, mime_type, file_size, sort_order) VALUES (?, ?, 'video', ?, ?, ?, ?, ?, ?, 0)");
            $insertVideo->execute([$workId, $teacherId, (string)$upload['title'], (string)$upload['storage_driver'], (string)$upload['storage_key'], (string)$upload['original_filename'], (string)$upload['mime_type'], (int)$upload['file_size']]);
            $mark = $pdo->prepare("UPDATE teacher_video_upload_sessions SET status = 'attached', work_id = ?, expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 DAY) WHERE upload_token = ? AND teacher_id = ? AND status = 'ready'");
            $mark->execute([$workId, $uploadToken, $teacherId]);
            if ($mark->rowCount() !== 1) throw new DomainException('The uploaded video could not be attached. Upload it again.');
        }
        $pdo->prepare("DELETE FROM {$table} WHERE {$workColumn} = ? AND teacher_id = ? AND resource_type = 'link'")->execute([$workId, $teacherId]);
        $insertLink = $pdo->prepare("INSERT INTO {$table} ({$workColumn}, teacher_id, resource_type, title, resource_url, sort_order) VALUES (?, ?, 'link', ?, ?, ?)");
        foreach ($links as $index => $link) $insertLink->execute([$workId, $teacherId, $link['title'], $link['url'], $index + 1]);

        if (teacher_work_attachments_schema_ready($pdo)) {
            $fileQuery = $pdo->prepare("SELECT id, storage_key FROM {$table} WHERE {$workColumn} = ? AND teacher_id = ? AND resource_type = 'file' FOR UPDATE");
            $fileQuery->execute([$workId, $teacherId]);
            $existingFiles = $fileQuery->fetchAll(PDO::FETCH_ASSOC);
            $existingFileIds = array_map(static fn(array $row): int => (int)$row['id'], $existingFiles);
            if (array_diff(array_values($removeFileIds), $existingFileIds)) throw new DomainException('One of the selected attachments is no longer available. Refresh and try again.');
            foreach ($existingFiles as $existingFile) {
                $id = (int)$existingFile['id'];
                if (!isset($removeFileIds[$id])) continue;
                if (!empty($existingFile['storage_key'])) $changes['delete'][] = ['type' => 'file', 'key' => (string)$existingFile['storage_key']];
                $pdo->prepare("DELETE FROM {$table} WHERE id = ? AND {$workColumn} = ? AND teacher_id = ? AND resource_type = 'file'")->execute([$id, $workId, $teacherId]);
            }
            $remainingCount = count($existingFiles) - count($removeFileIds);
            if ($remainingCount + count($uploads) > 5) throw new DomainException('Attach no more than five files to one assignment, project, or assessment. Remove an existing file first.');
            if ($uploads) {
                $directory = teacher_work_attachment_directory(true);
                $insertFile = $pdo->prepare("INSERT INTO {$table} ({$workColumn}, teacher_id, resource_type, title, storage_driver, storage_key, original_filename, mime_type, file_size, sort_order) VALUES (?, ?, 'file', ?, 'local', ?, ?, ?, ?, ?)");
                foreach ($uploads as $index => $attachment) {
                    $storageKey = bin2hex(random_bytes(32)) . '.' . $attachment['extension'];
                    $path = $directory . DIRECTORY_SEPARATOR . $storageKey;
                    if (!move_uploaded_file($attachment['tmp_name'], $path)) throw new DomainException('An attachment could not be moved into protected storage. Choose it again and retry.');
                    @chmod($path, 0600);
                    $changes['created'][] = ['type' => 'file', 'key' => $storageKey];
                    $insertFile->execute([$workId, $teacherId, mb_substr($attachment['name'], 0, 160, 'UTF-8'), $storageKey, $attachment['name'], $attachment['mime'], $attachment['size'], 100 + $index]);
                }
            }
        }
        return $changes;
    } catch (Throwable $exception) {
        foreach ($changes['created'] as $object) teacher_work_resource_storage_delete($object);
        throw $exception;
    }
}
