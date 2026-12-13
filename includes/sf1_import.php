<?php
declare(strict_types=1);

const SF1_DEFAULT_LEARNER_PASSWORD = 'abantesouthernleyte';

function sf1_xlsx_entries(string $bytes): array
{
    $length = strlen($bytes);
    $tailLength = min($length, 65557);
    $tail = substr($bytes, -$tailLength);
    $eocdPosition = strrpos($tail, "PK\x05\x06");
    if ($eocdPosition === false || $eocdPosition + 22 > $tailLength) {
        throw new DomainException('This file is not a readable .xlsx workbook. Save the SF1 file as Excel Workbook (.xlsx) and try again.');
    }

    $eocd = unpack('vdisk/vdisk_start/ventries_disk/ventries_total/Vcentral_size/Vcentral_offset/vcomment_length', substr($tail, $eocdPosition + 4, 18));
    if (!$eocd || $eocd['disk'] !== 0 || $eocd['disk_start'] !== 0 || $eocd['entries_disk'] !== $eocd['entries_total'] || $eocd['entries_total'] > 1000) {
        throw new DomainException('This workbook uses a ZIP layout the SF1 importer cannot read. Save it again as a standard .xlsx file.');
    }
    if ($eocd['central_offset'] + $eocd['central_size'] > $length) {
        throw new DomainException('The workbook file is incomplete. Upload it again.');
    }

    $entries = [];
    $offset = (int)$eocd['central_offset'];
    for ($i = 0; $i < (int)$eocd['entries_total']; $i++) {
        if (substr($bytes, $offset, 4) !== "PK\x01\x02") {
            throw new DomainException('The workbook file is damaged. Save it again as .xlsx and try again.');
        }
        $meta = unpack('vversion_made/vversion_needed/vflags/vmethod/vmodified_time/vmodified_date/Vcrc/Vcompressed_size/Vuncompressed_size/vname_length/vextra_length/vcomment_length/vdisk_start/vinternal_attr/Vexternal_attr/Vlocal_offset', substr($bytes, $offset + 4, 42));
        if (!$meta) throw new DomainException('The workbook file is damaged.');
        $name = substr($bytes, $offset + 46, $meta['name_length']);
        if ($name === '' || str_contains($name, "\0") || $meta['disk_start'] !== 0) throw new DomainException('The workbook contains an invalid file entry.');
        $entries[$name] = $meta;
        $offset += 46 + $meta['name_length'] + $meta['extra_length'] + $meta['comment_length'];
    }

    return [$bytes, $entries];
}

function sf1_xlsx_read_entry(string $bytes, array $entries, string $name): string
{
    if (!isset($entries[$name])) throw new DomainException('The uploaded file does not contain the expected SF1 worksheet data.');
    $meta = $entries[$name];
    if (($meta['flags'] & 1) !== 0 || !in_array((int)$meta['method'], [0, 8], true) || $meta['uncompressed_size'] > 5000000) {
        throw new DomainException('The uploaded workbook uses unsupported or unsafe file compression. Save it as a standard .xlsx file and try again.');
    }
    $localOffset = (int)$meta['local_offset'];
    if (substr($bytes, $localOffset, 4) !== "PK\x03\x04") throw new DomainException('The workbook file is damaged.');
    $local = unpack('vversion/vflags/vmethod/vmodified_time/vmodified_date/Vcrc/Vcompressed_size/Vuncompressed_size/vname_length/vextra_length', substr($bytes, $localOffset + 4, 26));
    if (!$local || ($local['flags'] & 1) !== 0 || $local['method'] !== $meta['method']) throw new DomainException('The workbook file is damaged.');
    $dataOffset = $localOffset + 30 + $local['name_length'] + $local['extra_length'];
    $compressed = substr($bytes, $dataOffset, (int)$meta['compressed_size']);
    $contents = $meta['method'] === 0 ? $compressed : gzinflate($compressed, 5000000);
    if (!is_string($contents) || strlen($contents) !== (int)$meta['uncompressed_size']) throw new DomainException('The workbook file is damaged or incomplete.');
    return $contents;
}

function sf1_xml_document(string $xml, string $partName): DOMDocument
{
    $previous = libxml_use_internal_errors(true);
    try {
        $document = new DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT)) {
            throw new DomainException('The workbook contains unreadable ' . $partName . ' data. Save it again as .xlsx and try again.');
        }
        return $document;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function sf1_relationship_target(string $target): string
{
    $target = ltrim(str_replace('\\', '/', $target), '/');
    if (!str_starts_with($target, 'xl/')) $target = 'xl/' . $target;
    $parts = [];
    foreach (explode('/', $target) as $part) {
        if ($part === '' || $part === '.') continue;
        if ($part === '..') throw new DomainException('The workbook contains an invalid worksheet reference.');
        $parts[] = $part;
    }
    return implode('/', $parts);
}

function sf1_workbook_cells(string $uploadedFile): array
{
    $size = filesize($uploadedFile);
    if ($size === false || $size < 100 || $size > 8000000) throw new DomainException('Choose an .xlsx file under 8 MB.');
    $bytes = file_get_contents($uploadedFile);
    if (!is_string($bytes)) throw new DomainException('The uploaded workbook could not be read. Try uploading it again.');
    [$bytes, $entries] = sf1_xlsx_entries($bytes);

    $workbook = sf1_xml_document(sf1_xlsx_read_entry($bytes, $entries, 'xl/workbook.xml'), 'workbook');
    $relationships = sf1_xml_document(sf1_xlsx_read_entry($bytes, $entries, 'xl/_rels/workbook.xml.rels'), 'workbook relationship');
    $workbookXPath = new DOMXPath($workbook);
    $workbookXPath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $workbookXPath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    $relationshipXPath = new DOMXPath($relationships);
    $relationshipXPath->registerNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
    $relationshipMap = [];
    foreach ($relationshipXPath->query('//p:Relationship') as $relationship) {
        if ($relationship->getAttribute('TargetMode') !== 'External') {
            $relationshipMap[$relationship->getAttribute('Id')] = sf1_relationship_target($relationship->getAttribute('Target'));
        }
    }

    $sheetTarget = null;
    foreach ($workbookXPath->query('//x:sheets/x:sheet') as $sheet) {
        $target = $relationshipMap[$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')] ?? null;
        if ($target === null) continue;
        if ($sheetTarget === null) $sheetTarget = $target;
        if (stripos($sheet->getAttribute('name'), 'school form 1') !== false) {
            $sheetTarget = $target;
            break;
        }
    }
    if ($sheetTarget === null) throw new DomainException('No worksheet was found in this workbook.');

    $sharedStrings = [];
    if (isset($entries['xl/sharedStrings.xml'])) {
        $sharedDocument = sf1_xml_document(sf1_xlsx_read_entry($bytes, $entries, 'xl/sharedStrings.xml'), 'shared string');
        $sharedXPath = new DOMXPath($sharedDocument);
        $sharedXPath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach ($sharedXPath->query('//x:si') as $sharedString) $sharedStrings[] = $sharedString->textContent;
    }

    $worksheet = sf1_xml_document(sf1_xlsx_read_entry($bytes, $entries, $sheetTarget), 'worksheet');
    $worksheetXPath = new DOMXPath($worksheet);
    $worksheetXPath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $rows = [];
    foreach ($worksheetXPath->query('//x:sheetData/x:row') as $rowNode) {
        $rowNumber = (int)$rowNode->getAttribute('r');
        $rows[$rowNumber] = [];
        foreach ($worksheetXPath->query('./x:c', $rowNode) as $cell) {
            if (!preg_match('/\A([A-Z]+)\d+\z/i', $cell->getAttribute('r'), $match)) continue;
            $column = strtoupper($match[1]);
            $type = $cell->getAttribute('t');
            $valueNode = $worksheetXPath->query('./x:v', $cell)->item(0);
            if ($type === 'inlineStr') {
                $valueNode = $worksheetXPath->query('./x:is', $cell)->item(0);
                $value = $valueNode ? $valueNode->textContent : '';
            } else {
                $value = $valueNode ? $valueNode->textContent : '';
                if ($type === 's' && $value !== '') $value = $sharedStrings[(int)$value] ?? '';
            }
            $rows[$rowNumber][$column] = trim((string)$value);
        }
    }
    return $rows;
}

function sf1_normalize_lrn(string $value): string
{
    $value = trim($value);
    if (preg_match('/\A\d+\.0+\z/', $value)) $value = strstr($value, '.', true) ?: $value;
    if (!ctype_digit($value)) return '';
    if (strlen($value) < 12) $value = str_pad($value, 12, '0', STR_PAD_LEFT);
    return strlen($value) === 12 && $value !== '000000000000' ? $value : '';
}

function sf1_normalize_birth_date(string $value): ?string
{
    $value = trim($value);
    if ($value === '') return '';

    // Some SF1 workbooks store dates as ISO-8601 text rather than an Excel
    // serial or a display-formatted date (for example 2014-03-14T00:00:00.000Z).
    if (preg_match('/\A(\d{4}-\d{2}-\d{2})T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})\z/i', $value, $match)) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $match[1], new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $date->format('Y-m-d');
        }
        return null;
    }

    // Excel stores dates as the number of days since 1899-12-30. The SF1 reader
    // intentionally reads raw cell values, so convert date serials here.
    if (preg_match('/\A\d+(?:\.\d+)?\z/', $value)) {
        $days = (int)$value;
        if ($days < 1 || $days > 2958465) return null;
        // Excel's 1900 date system counts a fictitious leap day at serial 60.
        // Birth dates in the earlier range need a one-day adjustment.
        if ($days < 60) $days++;
        return (new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC')))
            ->modify('+' . $days . ' days')
            ->format('Y-m-d');
    }

    foreach (['!Y-m-d', '!m/d/Y', '!n/j/Y'] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $date->format('Y-m-d');
        }
    }
    return null;
}

function sf1_validate_preview(array $preview): array
{
    $grade = trim((string)($preview['grade_level'] ?? ''));
    $section = trim((string)($preview['section'] ?? ''));
    if ($grade === '') throw new DomainException('Enter the grade level in the preview.');
    if (mb_strlen($grade) > 40) throw new DomainException('Grade level must be 40 characters or fewer.');
    if (mb_strlen($section) > 80) throw new DomainException('Enter a section name up to 80 characters.');
    if (!isset($preview['rows']) || !is_array($preview['rows']) || count($preview['rows']) < 1 || count($preview['rows']) > 20) {
        throw new DomainException('The learner list changed unexpectedly. Upload the workbook again and review it.');
    }

    $fieldLimits = [
        'age_as_of_june' => 20,
        'birth_place' => 120,
        'mother_tongue' => 120,
        'ip_group' => 120,
        'religion' => 120,
        'house_street_sitio_purok' => 255,
        'barangay' => 120,
        'municipality_city' => 120,
        'province' => 120,
        'father_name' => 180,
        'mother_maiden_name' => 180,
        'guardian_name' => 180,
        'guardian_relationship' => 120,
        'parent_guardian_contact' => 50,
        'sf1_remarks' => 5000,
    ];
    $rows = [];
    $seen = [];
    $errors = [];
    foreach (array_values($preview['rows']) as $learner) {
        if (!is_array($learner)) throw new DomainException('The learner list changed unexpectedly. Upload the workbook again and review it.');
        $sourceRow = max(1, (int)($learner['row'] ?? 0));
        $lrn = sf1_normalize_lrn((string)($learner['lrn'] ?? ''));
        $name = trim(preg_replace('/\s+/u', ' ', (string)($learner['full_name'] ?? '')) ?? (string)($learner['full_name'] ?? ''));
        $gender = strtolower(trim((string)($learner['gender'] ?? '')));
        if ($lrn === '') $errors[] = 'row ' . $sourceRow . ' needs a 12-digit LRN';
        elseif (isset($seen[$lrn])) $errors[] = 'rows ' . $seen[$lrn] . ' and ' . $sourceRow . ' repeat the same LRN';
        else $seen[$lrn] = $sourceRow;
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) $errors[] = 'row ' . $sourceRow . ' needs a learner name from 2 to 120 characters';
        if (in_array($gender, ['m', 'male'], true)) $gender = 'male';
        elseif (in_array($gender, ['f', 'female'], true)) $gender = 'female';
        else $errors[] = 'row ' . $sourceRow . ' needs sex set to Male or Female';

        $normalized = ['row' => $sourceRow, 'lrn' => $lrn, 'full_name' => $name, 'gender' => $gender];
        $birthDateValue = trim((string)($learner['birth_date'] ?? ''));
        $birthDate = sf1_normalize_birth_date($birthDateValue);
        if ($birthDate === null) $errors[] = 'row ' . $sourceRow . ' has an invalid birth date; use MM/DD/YYYY or YYYY-MM-DD';
        $normalized['birth_date'] = $birthDate ?? $birthDateValue;

        foreach ($fieldLimits as $field => $limit) {
            $value = trim((string)($learner[$field] ?? ''));
            if (mb_strlen($value) > $limit) $errors[] = 'row ' . $sourceRow . ' has ' . str_replace('_', ' ', $field) . ' longer than ' . $limit . ' characters';
            $normalized[$field] = $value;
        }
        $rows[] = $normalized;
    }
    if ($errors) throw new DomainException('Fix the preview entries before importing: ' . implode('; ', array_values(array_unique($errors))));
    return ['grade_level' => $grade, 'section' => $section, 'rows' => $rows];
}

function sf1_preview_from_post(array $preview, array $post, int $teacherId): array
{
    $postedRows = $post['rows'] ?? null;
    if (!is_array($postedRows) || count($postedRows) !== count($preview['rows'] ?? [])) {
        throw new DomainException('The learner list changed unexpectedly. Upload the workbook again and review it.');
    }

    $previewFields = ['lrn', 'full_name', 'gender', 'birth_date', 'age_as_of_june', 'birth_place', 'mother_tongue', 'ip_group', 'religion', 'house_street_sitio_purok', 'barangay', 'municipality_city', 'province', 'father_name', 'mother_maiden_name', 'guardian_name', 'guardian_relationship', 'parent_guardian_contact', 'sf1_remarks'];
    $editedRows = [];
    foreach ($preview['rows'] as $index => $originalRow) {
        $postedRow = $postedRows[$index] ?? null;
        if (!is_array($postedRow)) {
            throw new DomainException('The learner list changed unexpectedly. Upload the workbook again and review it.');
        }
        $editedRow = ['row' => (int)$originalRow['row']];
        foreach ($previewFields as $field) $editedRow[$field] = (string)($postedRow[$field] ?? '');
        $editedRows[] = $editedRow;
    }

    return [
        'teacher_id' => $teacherId,
        'created_at' => time(),
        'grade_level' => (string)($post['grade_level'] ?? ''),
        'section' => (string)($post['section'] ?? ''),
        'class_id' => max(0, (int)($preview['class_id'] ?? 0)),
        'rows' => $editedRows,
    ];
}

function sf1_preview_from_local_draft(array $draft, int $teacherId): array
{
    $rawRows = $draft['rows'] ?? null;
    if (!is_array($rawRows) || count($rawRows) < 1 || count($rawRows) > 20) {
        throw new DomainException('The saved SF1 preview is incomplete. Continue from the preview page or upload the workbook again.');
    }

    $previewFields = ['lrn', 'full_name', 'gender', 'birth_date', 'age_as_of_june', 'birth_place', 'mother_tongue', 'ip_group', 'religion', 'house_street_sitio_purok', 'barangay', 'municipality_city', 'province', 'father_name', 'mother_maiden_name', 'guardian_name', 'guardian_relationship', 'parent_guardian_contact', 'sf1_remarks'];
    $rows = [];
    foreach (array_values($rawRows) as $row) {
        if (!is_array($row)) throw new DomainException('The saved SF1 preview is incomplete. Continue from the preview page or upload the workbook again.');
        $normalizedRow = ['row' => max(1, (int)($row['row'] ?? 0))];
        foreach ($previewFields as $field) {
            $value = $row[$field] ?? '';
            $normalizedRow[$field] = is_scalar($value) ? (string)$value : '';
        }
        $rows[] = $normalizedRow;
    }

    $preview = [
        'teacher_id' => $teacherId,
        'created_at' => time(),
        'grade_level' => is_scalar($draft['grade_level'] ?? '') ? (string)($draft['grade_level'] ?? '') : '',
        'section' => is_scalar($draft['section'] ?? '') ? (string)($draft['section'] ?? '') : '',
        'class_id' => max(0, (int)($draft['class_id'] ?? 0)),
        'rows' => $rows,
    ];
    $draftId = (int)($draft['draft_id'] ?? 0);
    if ($draftId > 0) $preview['draft_id'] = $draftId;
    return $preview;
}

function sf1_import_drafts_table_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sf1_import_drafts'");
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function sf1_find_header_column(array $rows, array $headerRows, string $pattern): ?string
{
    foreach ($headerRows as $rowNumber) {
        foreach (($rows[$rowNumber] ?? []) as $column => $header) {
            $normalized = mb_strtolower((string)$header, 'UTF-8');
            $normalized = preg_replace('/[^a-z0-9]+/u', ' ', $normalized) ?? $normalized;
            $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
            if (preg_match($pattern, $normalized)) return (string)$column;
        }
    }
    return null;
}

function sf1_metadata_value_after_label(array $rows, string $targetLabel): string
{
    $labels = ['school name', 'school year', 'grade level', 'section'];
    $targetLabel = mb_strtolower(trim($targetLabel), 'UTF-8');
    $foundTarget = false;
    foreach (($rows[6] ?? []) as $value) {
        $value = trim((string)$value);
        $normalized = mb_strtolower(preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value, 'UTF-8');
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
        if (!$foundTarget) {
            if ($normalized === $targetLabel) $foundTarget = true;
            continue;
        }
        if (in_array($normalized, $labels, true)) return '';
        return $value;
    }
    return '';
}

function sf1_parse_roster(string $uploadedFile, string $gradeOverride = '', string $sectionOverride = ''): array
{
    $rows = sf1_workbook_cells($uploadedFile);
    $columns = [
        'lrn' => sf1_find_header_column($rows, [8], '/^lrn$/'),
        'full_name' => sf1_find_header_column($rows, [8], '/^name\b/'),
        'gender' => sf1_find_header_column($rows, [8], '/^sex\b/'),
        'birth_date' => sf1_find_header_column($rows, [8], '/^birth date\b/'),
        'age_as_of_june' => sf1_find_header_column($rows, [8], '/^age as of\b/'),
        'birth_place' => sf1_find_header_column($rows, [8], '/^birth place\b/'),
        'mother_tongue' => sf1_find_header_column($rows, [8], '/^mother tongue\b/'),
        'ip_group' => sf1_find_header_column($rows, [8], '/^ip ethnic group\b/'),
        'religion' => sf1_find_header_column($rows, [8], '/^religion\b/'),
        'house_street_sitio_purok' => sf1_find_header_column($rows, [9], '/^house street sitio purok\b/'),
        'barangay' => sf1_find_header_column($rows, [9], '/^barangay\b/'),
        'municipality_city' => sf1_find_header_column($rows, [9], '/^municipality city\b/'),
        'province' => sf1_find_header_column($rows, [9], '/^province\b/'),
        'father_name' => sf1_find_header_column($rows, [9], '/^father s name\b/'),
        'mother_maiden_name' => sf1_find_header_column($rows, [9], '/^mother s maiden name\b/'),
        'guardian_name' => sf1_find_header_column($rows, [9], '/^name$/'),
        'guardian_relationship' => sf1_find_header_column($rows, [9], '/^relation ship$/'),
        'parent_guardian_contact' => sf1_find_header_column($rows, [8], '/^contact number of parent or guardian\b/'),
        'sf1_remarks' => sf1_find_header_column($rows, [8], '/^remarks\b/'),
    ];
    if ($columns['lrn'] === null || $columns['full_name'] === null || $columns['gender'] === null) {
        throw new DomainException('This does not look like the provided SF1 School Register. Use its School Form 1 worksheet and try again.');
    }

    $grade = trim($gradeOverride) !== '' ? trim($gradeOverride) : sf1_metadata_value_after_label($rows, 'grade level');
    $section = trim($sectionOverride) !== '' ? trim($sectionOverride) : sf1_metadata_value_after_label($rows, 'section');
    if (mb_strlen($section) > 80) throw new DomainException('The SF1 section is too long. Enter a section name up to 80 characters.');

    $learners = [];
    for ($rowNumber = 10; $rowNumber <= 27; $rowNumber++) {
        $cells = $rows[$rowNumber] ?? [];
        $cellValue = static fn(string $field): string => trim((string)(($columns[$field] ?? null) !== null ? ($cells[$columns[$field]] ?? '') : ''));
        $lrnValue = $cellValue('lrn');
        $nameValue = $cellValue('full_name');
        $name = trim(preg_replace('/\s+/u', ' ', $nameValue) ?? $nameValue);
        $sexValue = strtoupper($cellValue('gender'));
        $learnerFields = [
            'birth_date' => $cellValue('birth_date'),
            'age_as_of_june' => $cellValue('age_as_of_june'),
            'birth_place' => $cellValue('birth_place'),
            'mother_tongue' => $cellValue('mother_tongue'),
            'ip_group' => $cellValue('ip_group'),
            'religion' => $cellValue('religion'),
            'house_street_sitio_purok' => $cellValue('house_street_sitio_purok'),
            'barangay' => $cellValue('barangay'),
            'municipality_city' => $cellValue('municipality_city'),
            'province' => $cellValue('province'),
            'father_name' => $cellValue('father_name'),
            'mother_maiden_name' => $cellValue('mother_maiden_name'),
            'guardian_name' => $cellValue('guardian_name'),
            'guardian_relationship' => $cellValue('guardian_relationship'),
            'parent_guardian_contact' => $cellValue('parent_guardian_contact'),
            'sf1_remarks' => $cellValue('sf1_remarks'),
        ];
        if ($lrnValue === '' && $name === '' && $sexValue === '' && !array_filter($learnerFields, static fn($value) => trim((string)$value) !== '')) continue;
        $lrn = sf1_normalize_lrn($lrnValue);
        $gender = match ($sexValue) { 'M', 'MALE' => 'male', 'F', 'FEMALE' => 'female', default => '' };
        $birthDate = sf1_normalize_birth_date((string)$learnerFields['birth_date']);
        $learners[] = [
            'row' => $rowNumber,
            'lrn' => $lrn !== '' ? $lrn : $lrnValue,
            'full_name' => $name,
            'gender' => $gender,
            'birth_date' => $birthDate ?? trim((string)$learnerFields['birth_date']),
            'age_as_of_june' => trim((string)$learnerFields['age_as_of_june']),
            'birth_place' => trim((string)$learnerFields['birth_place']),
            'mother_tongue' => trim((string)$learnerFields['mother_tongue']),
            'ip_group' => trim((string)$learnerFields['ip_group']),
            'religion' => trim((string)$learnerFields['religion']),
            'house_street_sitio_purok' => trim((string)$learnerFields['house_street_sitio_purok']),
            'barangay' => trim((string)$learnerFields['barangay']),
            'municipality_city' => trim((string)$learnerFields['municipality_city']),
            'province' => trim((string)$learnerFields['province']),
            'father_name' => trim((string)$learnerFields['father_name']),
            'mother_maiden_name' => trim((string)$learnerFields['mother_maiden_name']),
            'guardian_name' => trim((string)$learnerFields['guardian_name']),
            'guardian_relationship' => trim((string)$learnerFields['guardian_relationship']),
            'parent_guardian_contact' => trim((string)$learnerFields['parent_guardian_contact']),
            'sf1_remarks' => trim((string)$learnerFields['sf1_remarks']),
        ];
    }
    if (!$learners) throw new DomainException('No learner records were found in SF1 rows 10–27. Fill in the learner LRN, name, and sex columns, then upload again.');

    return ['grade_level' => $grade, 'section' => $section, 'rows' => $learners];
}

function sf1_csv_cell(string $value): string
{
    return preg_match('/\A[\s]*[=+\-@]/u', $value) ? "'" . $value : $value;
}

function sf1_credentials_csv(array $credentials): string
{
    $stream = fopen('php://temp', 'r+');
    if (!$stream) throw new RuntimeException('Could not prepare the credential download.');
    fputcsv($stream, ['LRN', 'Learner name', 'Grade level', 'Section', 'Default password']);
    foreach ($credentials as $credential) {
        fputcsv($stream, [
            sf1_csv_cell((string)$credential['lrn']),
            sf1_csv_cell((string)$credential['full_name']),
            sf1_csv_cell((string)$credential['grade_level']),
            sf1_csv_cell((string)$credential['section']),
            sf1_csv_cell((string)$credential['password']),
        ]);
    }
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    if (!is_string($csv)) throw new RuntimeException('Could not prepare the credential download.');
    return "\xEF\xBB\xBF" . $csv;
}
