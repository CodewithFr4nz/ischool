<?php
$teacherProgramReady = teacher_program_schema_ready($pdo) && $sf1ClassesSchemaReady;
$teacherProgramSchoolYear = trim((string)($_GET['school_year'] ?? teacher_program_default_school_year()));
if (!preg_match('/\A20\d{2}-20\d{2}\z/', $teacherProgramSchoolYear)) $teacherProgramSchoolYear = teacher_program_default_school_year();
$teacherProgram = null;
$programClasses = [];
$programSubjects = [];
if ($teacherProgramReady) {
    $teacherProgram = teacher_program_fetch($pdo, (int)$user['id'], $teacherProgramSchoolYear);
    $classesQuery = $pdo->prepare('SELECT id, class_name, grade_level, section_name FROM teacher_classes WHERE teacher_id = ? AND school_year = ? ORDER BY grade_level, section_name');
    $classesQuery->execute([(int)$user['id'], $teacherProgramSchoolYear]);
    $programClasses = $classesQuery->fetchAll();
    $subjectsQuery = $pdo->prepare('SELECT id, subject_name FROM teacher_subjects WHERE teacher_id = ? ORDER BY subject_name');
    $subjectsQuery->execute([(int)$user['id']]);
    $programSubjects = $subjectsQuery->fetchAll();
}
$programStatus = (string)($teacherProgram['status'] ?? 'draft');
$programLocked = $programStatus === 'submitted';
$programSlots = $teacherProgram['slots'] ?? [];
$programTeachingMinutes = teacher_program_load_minutes($programSlots, 'teaching');
$programOtherMinutes = teacher_program_load_minutes($programSlots) - $programTeachingMinutes;
$programStatusLabels = ['draft' => 'Draft', 'submitted' => 'Waiting for school-head review', 'returned' => 'Returned for revision', 'approved' => 'Approved by school head'];
$programPrintSchoolProfile = $teacherProgramReady ? teacher_sf1_school_profile($pdo, (int)$user['id']) : [];
$programPrintLoadRows = [];
foreach ($programSlots as $programSlot) {
    if ((string)($programSlot['slot_type'] ?? '') !== 'teaching') continue;
    $loadKey = (int)($programSlot['subject_id'] ?? 0) . ':' . (int)($programSlot['class_id'] ?? 0);
    if (!isset($programPrintLoadRows[$loadKey])) {
        $programPrintLoadRows[$loadKey] = [
            'subject' => (string)($programSlot['subject_name'] ?? 'Learning area'),
            'class' => trim((string)($programSlot['grade_level'] ?? '') . ' / ' . (string)($programSlot['section_name'] ?? ''), ' /'),
            'sessions' => 0,
            'minutes' => 0,
        ];
    }
    $programPrintLoadRows[$loadKey]['sessions']++;
    $start = strtotime('1970-01-01 ' . (string)($programSlot['starts_at'] ?? ''));
    $end = strtotime('1970-01-01 ' . (string)($programSlot['ends_at'] ?? ''));
    if ($start !== false && $end !== false && $end > $start) {
        $programPrintLoadRows[$loadKey]['minutes'] += (int)(($end - $start) / 60);
    }
}
usort($programPrintLoadRows, static fn(array $a, array $b): int => [$a['subject'], $a['class']] <=> [$b['subject'], $b['class']]);
$programPrintSessions = array_sum(array_column($programPrintLoadRows, 'sessions'));
$programPrintTeachingHours = rtrim(rtrim(number_format($programTeachingMinutes / 60, 2, '.', ''), '0'), '.');
$programPrintDailyHours = rtrim(rtrim(number_format($programTeachingMinutes / 60 / 5, 2, '.', ''), '0'), '.');
$programPrintOtherHours = rtrim(rtrim(number_format($programOtherMinutes / 60, 2, '.', ''), '0'), '.');
$programPrintSchoolName = trim((string)($programPrintSchoolProfile['school_name'] ?? ''));
$programPrintSchoolId = trim((string)($programPrintSchoolProfile['school_id'] ?? ''));
$programPrintTeacherName = trim((string)($user['full_name'] ?? ''));
$programPrintDesignation = trim((string)($teacherProgram['designation'] ?? ''));
?>
<section class="dash-panel teacher-program-page" aria-labelledby="teacher-program-title">
    <?php if ($teacherProgramReady): ?>
    <div class="teacher-program-print-layout">
        <header class="teacher-program-print-heading">
            <p>Republic of the Philippines</p>
            <p><strong>DEPARTMENT OF EDUCATION</strong></p>
            <h1><?= e(trim(($programPrintSchoolId !== '' ? $programPrintSchoolId . ' ' : '') . ($programPrintSchoolName !== '' ? $programPrintSchoolName : 'School name not set'))) ?></h1>
            <h2>TEACHER'S PROGRAM</h2>
            <p>School Year <?= e(str_replace('-', '–', $teacherProgramSchoolYear)) ?></p>
        </header>

        <div class="teacher-program-print-identities">
            <div><strong>Name of Teacher:</strong> <?= e($programPrintTeacherName) ?></div>
            <div><strong>Position / Designation:</strong> <?= $programPrintDesignation !== '' ? nl2br(e($programPrintDesignation)) : 'Teacher' ?></div>
        </div>

        <?php if (!$programPrintLoadRows): ?><p class="teacher-program-print-empty-note">The timetable appears when you add time slots.</p><?php endif; ?>

        <h3 class="teacher-program-print-section-title">Subject Load</h3>
        <table class="teacher-program-print-load-table">
            <thead><tr><th>Learning Area</th><th>Grade &amp; Section</th><th>Sessions / Week</th><th>Minutes / Week</th></tr></thead>
            <tbody>
                <?php foreach ($programPrintLoadRows as $loadRow): ?>
                <tr><td><?= e($loadRow['subject']) ?></td><td><?= e($loadRow['class'] !== '' ? $loadRow['class'] : '—') ?></td><td><?= (int)$loadRow['sessions'] ?></td><td><?= (int)$loadRow['minutes'] ?></td></tr>
                <?php endforeach; ?>
                <tr class="teacher-program-print-total-row"><th colspan="2">TOTAL</th><td><?= (int)$programPrintSessions ?></td><td><?= (int)$programTeachingMinutes ?></td></tr>
            </tbody>
        </table>

        <div class="teacher-program-print-workload">
            <p><strong>Actual teaching:</strong> <?= e($programPrintTeachingHours) ?> hrs per week · <?= e($programPrintDailyHours) ?> hrs per day (average)</p>
            <p><strong>Advisory / ancillary:</strong> <?= e($programPrintOtherHours) ?> hrs per week</p>
        </div>

        <div class="teacher-program-print-signatures">
            <div class="teacher-program-print-signature">
                <p>Prepared by:</p>
                <div class="teacher-program-print-signature-line"></div>
                <strong><?= e($programPrintTeacherName) ?></strong>
                <?php if ($programPrintDesignation !== ''): ?><span><?= nl2br(e($programPrintDesignation)) ?></span><?php else: ?><span>Teacher</span><?php endif; ?>
            </div>
            <div class="teacher-program-print-signature">
                <p>Approved:</p>
                <div class="teacher-program-print-signature-line"></div>
                <span>School Head</span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <header class="teacher-program-heading">
        <div class="teacher-program-title-group"><span class="teacher-program-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 9.5h17M8 13h3m3 0h2m-8 4h3"/></svg></span><div><p class="eyebrow">STAFF WORKLOAD · <?= e($teacherProgramSchoolYear) ?></p><h2 id="teacher-program-title">Weekly timetable</h2><p>Add teaching, advisory, ancillary, and preparation periods for this school year.</p></div></div>
        <a class="button button-quiet teacher-program-manage-button" href="<?= e(tab_url('teacher_sf1_import.php')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.5.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.5-.9l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-1.8l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.5-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.5.9l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 1.7Z"/></svg>Manage classes and school details</a>
    </header>

    <?php if (!$teacherProgramReady): ?>
        <div class="teacher-program-notice"><b>Teacher’s Program setup is not ready</b><p>Apply <code>database/migrate_teacher_program_workflow.sql</code> after the SF1 class and attendance workflow migrations. Add this school year’s class roster and subjects first.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div>
    <?php else: ?>
        <form class="teacher-program-year-picker" method="get" action="teacher_program.php"><?= tab_field() ?><span class="teacher-program-year-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 9.5h17M8 13h3m3 0h2m-8 4h3"/></svg></span><label><span>School Year</span><input name="school_year" value="<?= e($teacherProgramSchoolYear) ?>" pattern="20\d{2}-20\d{2}" required></label><button class="button button-quiet teacher-program-open-year" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 9.5h17M8 13h3m3 0h2"/></svg>Open Year</button><small>Use the school year that matches your SF1 class setup.</small><span class="teacher-program-year-book" aria-hidden="true"><svg viewBox="0 0 72 52"><path d="M36 11C27 4 16 3 5 6v37c12-3 22-2 31 5V11Zm0 0c9-7 20-8 31-5v37c-12-3-22-2-31 5V11Z"/><path d="M11 13c7-1 13 0 18 3m-18 4c7-1 13 0 18 3m30-10c-7-1-13 0-18 3m18 4c-7-1-13 0-18 3"/></svg></span></form>
        <?php if (!$programClasses): ?><div class="teacher-program-notice"><b>No classes found for <?= e($teacherProgramSchoolYear) ?></b><p>Create or import a class for this year before adding teaching slots. Advisory and ancillary slots can be added after the class exists.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Set up this year’s classes</a></div><?php endif; ?>

        <div class="teacher-program-status-row"><span class="teacher-program-status teacher-program-status-<?= e($programStatus) ?>"><?= e($programStatusLabels[$programStatus] ?? 'Draft') ?></span><?php if ($teacherProgram && !empty($teacherProgram['review_comment'])): ?><p><b>School-head note:</b> <?= e($teacherProgram['review_comment']) ?></p><?php endif; ?></div>
        <div class="teacher-program-summary" aria-label="Weekly workload summary">
            <article class="teacher-program-summary-teaching"><span class="teacher-program-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg></span><div><span>Teaching per week</span><b><?= number_format($programTeachingMinutes / 60, 2) ?> hrs</b><small><?= $programTeachingMinutes ?> minutes</small></div></article>
            <article class="teacher-program-summary-other"><span class="teacher-program-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></svg></span><div><span>Advisory / ancillary / preparation</span><b><?= number_format($programOtherMinutes / 60, 2) ?> hrs</b><small><?= $programOtherMinutes ?> minutes</small></div></article>
            <article class="teacher-program-summary-slots"><span class="teacher-program-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 9.5h17M8 13h3m3 0h2m-8 4h3"/></svg></span><div><span>Time slots</span><b><?= count($programSlots) ?></b><small>Recurring weekly assignments</small></div></article>
        </div>
        <?php if ($programStatus === 'approved'): ?><div class="teacher-program-notice teacher-program-notice-success"><b>Approved program</b><p>If you change an approved program, it returns to draft and must be submitted again. Earlier submitted versions and review decisions are retained.</p></div><?php endif; ?>
        <form method="post" class="teacher-program-form" data-teacher-program-form <?= $programLocked ? 'aria-readonly="true"' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_program"><input type="hidden" name="school_year" value="<?= e($teacherProgramSchoolYear) ?>">
            <div class="teacher-program-form-top">
                <label><span>Effective Date</span><input type="date" name="effective_date" value="<?= e((string)($teacherProgram['effective_date'] ?? '')) ?>" <?= $programLocked ? 'disabled' : '' ?>></label>
                <label>Designation / ancillary assignments<textarea name="designation" rows="2" maxlength="4000" placeholder="e.g. Class Adviser – Grade 7 Sampaguita; Science Coordinator" <?= $programLocked ? 'disabled' : '' ?>><?= e((string)($teacherProgram['designation'] ?? '')) ?></textarea></label>
            </div>
            <section class="teacher-program-schedule" aria-labelledby="teacher-program-schedule-title">
                <div class="teacher-program-section-heading"><div class="teacher-program-section-heading-main"><span class="teacher-program-schedule-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 9.5h17M8 13h3m3 0h2m-8 4h3"/></svg></span><div><h3 id="teacher-program-schedule-title">Weekly Schedule</h3><p>Use one row for each weekly class, advisory, ancillary duty, or preparation period. Overlaps are blocked.</p></div></div><?php if (!$programLocked): ?><button class="button button-quiet teacher-program-add-slot" type="button" data-program-add-slot><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Add Time Slot</button><?php endif; ?></div>
                <div class="teacher-program-slot-list" data-program-slot-list>
                    <?php $slotRows = $programSlots ?: [[]]; foreach ($slotRows as $slot): ?>
                    <div class="teacher-program-slot" data-program-slot>
                        <label>Day<select name="day[]" <?= $programLocked ? 'disabled' : '' ?>><option value="">Choose</option><?php for ($day = 1; $day <= 7; $day++): ?><option value="<?= $day ?>" <?= (int)($slot['day_of_week'] ?? 0) === $day ? 'selected' : '' ?>><?= e(teacher_program_day_label($day)) ?></option><?php endfor; ?></select></label>
                        <label>Start<input type="time" name="start[]" value="<?= e(isset($slot['starts_at']) ? substr((string)$slot['starts_at'], 0, 5) : '') ?>" <?= $programLocked ? 'disabled' : '' ?>></label>
                        <label>End<input type="time" name="end[]" value="<?= e(isset($slot['ends_at']) ? substr((string)$slot['ends_at'], 0, 5) : '') ?>" <?= $programLocked ? 'disabled' : '' ?>></label>
                        <label>Type<select name="type[]" <?= $programLocked ? 'disabled' : '' ?>><option value="">Choose</option><?php foreach (['teaching' => 'Teaching', 'advisory' => 'Advisory', 'ancillary' => 'Ancillary', 'preparation' => 'Preparation'] as $key => $label): ?><option value="<?= e($key) ?>" <?= (string)($slot['slot_type'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
                        <label>Learning area<select name="subject[]" <?= $programLocked ? 'disabled' : '' ?>><option value="">Choose</option><?php foreach ($programSubjects as $subject): ?><option value="<?= (int)$subject['id'] ?>" <?= (int)($slot['subject_id'] ?? 0) === (int)$subject['id'] ? 'selected' : '' ?>><?= e($subject['subject_name']) ?></option><?php endforeach; ?></select></label>
                        <label>Grade &amp; section<select name="class[]" <?= $programLocked ? 'disabled' : '' ?>><option value="">Choose</option><?php foreach ($programClasses as $class): ?><option value="<?= (int)$class['id'] ?>" <?= (int)($slot['class_id'] ?? 0) === (int)$class['id'] ? 'selected' : '' ?>><?= e($class['grade_level'] . ' · ' . $class['section_name']) ?></option><?php endforeach; ?></select></label>
                        <label>Activity <span class="optional">For duties</span><input name="activity[]" maxlength="180" value="<?= e((string)($slot['activity'] ?? '')) ?>" placeholder="e.g. Science Coordinator" <?= $programLocked ? 'disabled' : '' ?>></label>
                        <label>Room<input name="room[]" maxlength="100" value="<?= e((string)($slot['room'] ?? '')) ?>" placeholder="Optional" <?= $programLocked ? 'disabled' : '' ?>></label>
                        <?php if (!$programLocked): ?><button class="teacher-program-remove-slot" type="button" data-program-remove-slot aria-label="Remove time slot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16m-10 0V4h4v3m4 0-.8 13H6.8L6 7m3 3v7m6-7v7"/></svg>Remove</button><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$programLocked): ?><template data-program-slot-template><div class="teacher-program-slot" data-program-slot><label>Day<select name="day[]"><option value="">Choose</option><?php for ($day = 1; $day <= 7; $day++): ?><option value="<?= $day ?>"><?= e(teacher_program_day_label($day)) ?></option><?php endfor; ?></select></label><label>Start<input type="time" name="start[]"></label><label>End<input type="time" name="end[]"></label><label>Type<select name="type[]"><option value="">Choose</option><option value="teaching">Teaching</option><option value="advisory">Advisory</option><option value="ancillary">Ancillary</option><option value="preparation">Preparation</option></select></label><label>Learning area<select name="subject[]"><option value="">Choose</option><?php foreach ($programSubjects as $subject): ?><option value="<?= (int)$subject['id'] ?>"><?= e($subject['subject_name']) ?></option><?php endforeach; ?></select></label><label>Grade &amp; section<select name="class[]"><option value="">Choose</option><?php foreach ($programClasses as $class): ?><option value="<?= (int)$class['id'] ?>"><?= e($class['grade_level'] . ' · ' . $class['section_name']) ?></option><?php endforeach; ?></select></label><label>Activity <span class="optional">For duties</span><input name="activity[]" maxlength="180" placeholder="e.g. Science Coordinator"></label><label>Room<input name="room[]" maxlength="100" placeholder="Optional"></label><button class="teacher-program-remove-slot" type="button" data-program-remove-slot aria-label="Remove time slot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16m-10 0V4h4v3m4 0-.8 13H6.8L6 7m3 3v7m6-7v7"/></svg>Remove</button></div></template><?php endif; ?>
            </section>
            <div class="teacher-program-form-actions"><?php if (!$programLocked): ?><button class="button button-primary" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h12l3 3v13H4V4h1Zm3 0v6h8V4M8 20v-7h8v7"/></svg>Save Draft</button><?php endif; ?><button class="button button-quiet" type="button" data-print-working-copy><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8V4h10v4M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v6H7z"/><path d="M17 11h.01"/></svg>Print Teacher’s Program</button><span>Working copy for school review; complete official eSF7 through the authorized DepEd process.</span></div>
        </form>
        <?php if ($teacherProgram && in_array($programStatus, ['draft', 'returned'], true)): ?><form method="post" class="teacher-program-submit-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_teacher_program"><input type="hidden" name="program_id" value="<?= (int)$teacherProgram['id'] ?>"><input type="hidden" name="school_year" value="<?= e($teacherProgramSchoolYear) ?>"><button class="button button-primary" type="submit" <?= !$programSlots ? 'disabled title="Add at least one time slot first."' : '' ?>>Submit to School Head</button></form><?php endif; ?>
        <p class="teacher-program-footnote">Load totals are planning summaries based on your entered slots. They do not determine eligibility for overload or replace school-head workload review.</p>
    <?php endif; ?>
</section>
<script>
document.addEventListener('click', function (event) {
    const printButton = event.target.closest('[data-print-working-copy]');
    if (printButton) {
        const sourceLayout = document.querySelector('.teacher-program-print-layout');
        const printTab = window.open('about:blank', '_blank');
        if (!printTab || !sourceLayout) {
            if (printTab) printTab.close();
            window.print();
            return;
        }

        const printDocument = printTab.document;
        let printStarted = false;
        const startPrint = function () {
            if (printStarted) return;
            printStarted = true;
            window.setTimeout(function () {
                printTab.focus();
                printTab.print();
            }, 150);
        };

        printDocument.open();
        printDocument.write('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Teacher Program Working Copy</title></head><body class="teacher-interface"></body></html>');
        const appStylesheet = document.querySelector('link[href*="teacher-dashboard.css"]');
        if (appStylesheet) {
            const printStylesheet = printDocument.createElement('link');
            printStylesheet.rel = 'stylesheet';
            printStylesheet.href = appStylesheet.href;
            printStylesheet.addEventListener('load', startPrint, { once: true });
            printStylesheet.addEventListener('error', startPrint, { once: true });
            printDocument.head.appendChild(printStylesheet);
        }
        const blankTabStyle = printDocument.createElement('style');
        blankTabStyle.textContent = 'html,body{min-height:100%;margin:0;background:#fff}body.teacher-interface .teacher-program-page{display:block!important;position:static!important;width:100%!important;box-sizing:border-box!important;margin:0!important;padding:12px!important;border:0!important;background:#fff!important;box-shadow:none!important}body.teacher-interface .teacher-program-print-layout{display:block!important;visibility:visible!important}body.teacher-interface .teacher-program-print-layout *{visibility:visible!important;box-sizing:border-box}';
        printDocument.head.appendChild(blankTabStyle);
        const printPage = printDocument.createElement('main');
        printPage.className = 'teacher-program-page';
        printPage.appendChild(sourceLayout.cloneNode(true));
        printDocument.body.appendChild(printPage);
        printTab.addEventListener('load', startPrint, { once: true });
        window.setTimeout(startPrint, 1800);
        printDocument.close();
        return;
    }
    const add = event.target.closest('[data-program-add-slot]');
    if (add) {
        const template = document.querySelector('[data-program-slot-template]');
        const list = document.querySelector('[data-program-slot-list]');
        if (template && list && list.children.length < 80) list.append(template.content.cloneNode(true));
    }
    const remove = event.target.closest('[data-program-remove-slot]');
    if (remove) {
        const list = document.querySelector('[data-program-slot-list]');
        const row = remove.closest('[data-program-slot]');
        if (list && row) {
            if (list.children.length > 1) row.remove();
            else row.querySelectorAll('input,select').forEach(function (field) { field.value = ''; });
        }
    }
});
</script>
