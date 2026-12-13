<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_attendance.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_attendance_sf2.php';

$user = require_login();
if (($user['role'] ?? '') !== 'teacher') {
    http_response_code(404);
    exit('Attendance report not found.');
}

$pdo = db();
if (!teacher_sf2_schema_ready($pdo)) {
    http_response_code(503);
    exit('Apply the monthly attendance preparation migration before exporting this report.');
}

$classId = filter_var($_GET['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$month = trim((string)($_GET['month'] ?? ''));
if (!teacher_sf2_parse_month($month)) {
    http_response_code(400);
    exit('Choose a valid report month.');
}
$class = teacher_sf2_class($pdo, (int)$user['id'], $classId);
if (!$class) {
    http_response_code(404);
    exit('Attendance report not found.');
}

// The data helper reads the validated query parameters and enforces teacher-owned classes.
$_GET['class_id'] = (string)$classId;
$_GET['month'] = $month;
$data = teacher_sf2_data($pdo, $user);
if (empty($data['ready']) || !$data['class']) {
    http_response_code(404);
    exit('Attendance report not found.');
}

$filename = sprintf('sf2-preparation-%s-grade-%s-%s.csv', $month, preg_replace('/[^a-z0-9-]+/i', '-', (string)$class['grade_level']), preg_replace('/[^a-z0-9-]+/i', '-', (string)$class['section_name']));
$filename = trim($filename, '-');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$stream = fopen('php://output', 'wb');
if ($stream === false) {
    http_response_code(500);
    exit('Unable to create the attendance export.');
}
fwrite($stream, "\xEF\xBB\xBF");
$csv = static function (array $row) use ($stream): void {
    $safe = array_map(static function ($value): string {
        $value = (string)($value ?? '');
        // Prevent spreadsheet formula execution when a cell begins with a formula marker.
        if (preg_match('/\A[\s\x00-\x1F]*[=+@-]/u', $value)) $value = "'" . $value;
        return $value;
    }, $row);
    fputcsv($stream, $safe);
};

$record = $data['month_record'] ?? [];
$profile = $data['school_profile'] ?? [];
$csv(['INTERNAL PREPARATION COPY — NOT AN OFFICIAL DEPED OR LIS SCHOOL FORM']);
$csv(['Verify against school records and complete the current official SF2 through LIS.']);
$csv(['School', $profile['school_name'] ?? '', 'School ID', $profile['school_id'] ?? '']);
$csv(['District', $profile['district'] ?? '', 'Division', $profile['division'] ?? '', 'Region', $profile['region'] ?? '']);
$csv(['Grade', $class['grade_level'] ?? '', 'Section', $class['section_name'] ?? '', 'School year', $record['school_year'] ?? $class['school_year'] ?? '']);
$csv(['Report month', $month]);
$csv(['School days recorded', (int)$data['school_day_count'], 'Average daily attendance', $data['average_daily_attendance'] ?? 'Provisional']);
$csv(['Attendance rate (%)', $data['attendance_percentage'] ?? 'Provisional', 'Enrollment rate (%)', $data['enrollment_percentage'] ?? '']);
$csv(['Enrollment as of 1st Friday', $record['first_friday_enrollment_count'] ?? '', 'Late enrollees', $record['late_enrollment_count'] ?? '', 'Registered at month end', $record['registered_end_of_month'] ?? '']);
$csv([]);
$headerRow = ['Learner', 'Learner reference'];
foreach ($data['days'] as $day) $headerRow[] = $day['number'] . ' ' . $day['weekday'];
$headerRow = array_merge($headerRow, ['Present', 'Absent', 'Tardy', 'Remarks']);
$csv($headerRow);
foreach ($data['roster'] as $learner) {
    $learnerId = (int)$learner['learner_user_id'];
    $summary = $data['learner_summary'][$learnerId] ?? ['present' => 0, 'absent' => 0, 'tardy' => 0, 'remarks' => []];
    $row = [(string)$learner['full_name'], (string)($learner['learner_reference'] ?? '')];
    foreach ($data['days'] as $day) {
        $date = (string)$day['date'];
        $isSchoolDay = (int)($data['day_map'][$date]['is_school_day'] ?? 0) === 1;
        $code = (string)($data['marks'][$date][$learnerId]['attendance_code'] ?? 'unrecorded');
        $row[] = $isSchoolDay ? (['present' => 'P', 'absent' => 'A', 'tardy' => 'T'][$code] ?? '') : 'N/S';
    }
    $row[] = (int)$summary['present'];
    $row[] = (int)$summary['absent'];
    $row[] = (int)$summary['tardy'];
    $row[] = implode('; ', array_unique($summary['remarks'] ?? []));
    $csv($row);
}
$csv([]);
$csv(['Formula note', 'Provisional formulas follow DepEd SF2 guidance; verify totals and school calendar before official reporting.']);
fclose($stream);
