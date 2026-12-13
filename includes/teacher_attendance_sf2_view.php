<?php
$sf2 = $teacherSf2Data ?? ['ready' => false, 'classes' => [], 'class' => null];
$sf2Class = $sf2['class'] ?? null;
$sf2Month = (string)($sf2['month'] ?? date('Y-m'));
$sf2Record = $sf2['month_record'] ?? [];
$sf2Profile = $sf2['school_profile'] ?? [];
$sf2Notice = $notice ?? null;
?>
<section class="attendance-dashboard attendance-sf2-dashboard" aria-labelledby="attendance-sf2-title">
    <header class="attendance-hero">
        <div><p class="eyebrow">MONTHLY LEARNER ATTENDANCE</p><h2 id="attendance-sf2-title">SF2 preparation copy</h2><p>Record advisory-class attendance by school day and review monthly totals.</p></div>
        <div class="attendance-hero-actions"><a class="attendance-quick-action" href="<?= e(tab_url('teacher_attendance.php')) ?>">← Session attendance</a></div>
    </header>
    <div class="attendance-notice attendance-notice-blue attendance-sf2-policy"><b>Internal preparation copy · not an official DepEd or LIS school form</b><p>Use this view to organize attendance data and check monthly totals. Verify it against your school calendar and roster, then complete and submit the current official SF2 through LIS. This page does not create or submit an official form.</p></div>
    <?php if ($sf2Notice): ?><div class="attendance-notice attendance-notice-blue" role="status"><?= e((string)$sf2Notice) ?></div><?php endif; ?>
    <?php if (empty($sf2['ready'])): ?>
        <div class="attendance-notice attendance-notice-blue"><b>Monthly attendance preparation needs a database update</b><p>Apply <code>database/migrate_teacher_sf2_monthly_attendance.sql</code> after the attendance workflow and SF1 class roster migrations.</p></div>
    <?php elseif (!$sf2['classes']): ?>
        <div class="attendance-empty"><b>No class rosters are available</b><p>Create or import a class roster first. Monthly learner attendance uses the roster assigned to your teacher account.</p><a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Class roster ↗</a></div>
    <?php else: ?>
        <form class="attendance-filter-bar attendance-sf2-filter" method="get" action="<?= e(tab_url('teacher_attendance.php')) ?>">
            <input type="hidden" name="report" value="sf2"><?= tab_field() ?>
            <label>Class<select name="class_id" required><?php foreach ($sf2['classes'] as $classOption): ?><option value="<?= (int)$classOption['id'] ?>" <?= (int)$classOption['id'] === (int)$sf2['class_id'] ? 'selected' : '' ?>><?= e($classOption['grade_level'] . ' · ' . ($classOption['section_name'] ?: $classOption['class_name']) . ($classOption['school_year'] ? ' · ' . $classOption['school_year'] : '')) ?></option><?php endforeach; ?></select></label>
            <label>Report month<input type="month" name="month" value="<?= e($sf2Month) ?>" required></label>
            <button class="attendance-button attendance-button-primary" type="submit">Open month ↗</button>
        </form>
        <?php if ($sf2Class): ?>
            <section class="attendance-sf2-sheet" aria-labelledby="attendance-sf2-sheet-title">
                <div class="attendance-sf2-sheet-heading"><div><p class="eyebrow">SCHOOL FORM 2 DATA REVIEW</p><h3 id="attendance-sf2-sheet-title">Daily Attendance Report of Learners · <?= e($sf2Class['grade_level'] . ' · ' . $sf2Class['section_name']) ?></h3><p><?= e((string)($sf2Profile['school_name'] ?: 'School name not set')) ?> · <?= e($sf2Month) ?> · S.Y. <?= e((string)($sf2Record['school_year'] ?? $sf2Class['school_year'] ?? 'Not set')) ?></p></div><div class="attendance-sf2-export-actions"><a class="attendance-button attendance-button-secondary" href="<?= e(tab_url('teacher_attendance_sf2_export.php?' . http_build_query(['class_id' => $sf2['class_id'], 'month' => $sf2Month]))) ?>">Download CSV</a><button class="attendance-button attendance-button-secondary" type="button" onclick="document.documentElement.dataset.printSf2='1';window.print();setTimeout(()=>delete document.documentElement.dataset.printSf2,1500)">Print / Save PDF</button></div></div>
                <div class="attendance-sf2-summary-grid">
                    <article><span>School days recorded</span><b><?= (int)$sf2['school_day_count'] ?></b></article>
                    <article><span>Average daily attendance<?= !$sf2['is_complete'] ? ' · provisional' : '' ?></span><b><?= $sf2['average_daily_attendance'] === null ? '—' : e(number_format((float)$sf2['average_daily_attendance'], 2)) ?></b></article>
                    <article><span>Attendance rate<?= !$sf2['is_complete'] ? ' · provisional' : '' ?></span><b><?= $sf2['attendance_percentage'] === null ? '—' : e(number_format((float)$sf2['attendance_percentage'], 1) . '%') ?></b></article>
                    <article><span>Enrollment rate</span><b><?= $sf2['enrollment_percentage'] === null ? '—' : e(number_format((float)$sf2['enrollment_percentage'], 1) . '%') ?></b></article>
                </div>
                <?php if (!$sf2['is_complete']): ?><p class="attendance-sf2-completeness" role="status"><?php if ((int)$sf2['school_day_count'] === 0): ?>No school days have been recorded for this month yet. Record each school day below.<?php else: ?><?= (int)$sf2['unrecorded_count'] ?> learner-day entries still need a Present, Absent, or Tardy status. Add the enrollment counts to finish this review.<?php endif; ?></p><?php else: ?><p class="attendance-sf2-completeness is-complete" role="status">All roster entries and monthly enrollment counts are present. Review the school calendar and source roster before using this data in LIS.</p><?php endif; ?>
                <form method="post" class="attendance-sf2-month-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="attendance_sf2_save_month"><input type="hidden" name="class_id" value="<?= (int)$sf2['class_id'] ?>"><input type="hidden" name="month" value="<?= e($sf2Month) ?>"><input type="hidden" name="return_url" value="<?= e(teacher_sf2_redirect_url((int)$sf2['class_id'], $sf2Month)) ?>">
                    <div class="attendance-sf2-month-fields">
                        <label>School year<input name="school_year" value="<?= e((string)($sf2Record['school_year'] ?? $sf2Class['school_year'] ?? '')) ?>" placeholder="2026-2027" maxlength="9"></label>
                        <label>Enrollment as of 1st Friday<input name="first_friday_enrollment_count" type="number" min="0" max="10000" value="<?= e((string)($sf2Record['first_friday_enrollment_count'] ?? '')) ?>" placeholder="Required for rate"></label>
                        <label>Late enrollees this month<input name="late_enrollment_count" type="number" min="0" max="10000" value="<?= e((string)($sf2Record['late_enrollment_count'] ?? 0)) ?>"></label>
                        <label>Registered learners at month-end<input name="registered_end_of_month" type="number" min="0" max="10000" value="<?= e((string)($sf2Record['registered_end_of_month'] ?? count($sf2['roster']))) ?>" placeholder="Verify current count"></label>
                        <button class="attendance-button attendance-button-primary" type="submit">Save monthly details</button>
                    </div>
                </form>
                <div class="attendance-sf2-day-entry">
                    <div class="attendance-sf2-section-heading"><div><p class="eyebrow">DAILY ENTRY</p><h4>Record or update one school day</h4><p>Mark each learner once for the selected day. Changes to saved marks require a reason.</p></div></div>
                    <form method="get" action="<?= e(tab_url('teacher_attendance.php')) ?>" class="attendance-sf2-day-picker">
                        <input type="hidden" name="report" value="sf2"><input type="hidden" name="class_id" value="<?= (int)$sf2['class_id'] ?>"><input type="hidden" name="month" value="<?= e($sf2Month) ?>"><?= tab_field() ?>
                        <label>School date<input type="date" name="day" min="<?= e($sf2Month . '-01') ?>" max="<?= e($sf2Month . '-' . count($sf2['days'])) ?>" value="<?= e($sf2['selected_date']) ?>" required></label><button class="attendance-button attendance-button-secondary" type="submit">Load date</button>
                    </form>
                    <form method="post" class="attendance-sf2-day-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="attendance_sf2_save_day"><input type="hidden" name="class_id" value="<?= (int)$sf2['class_id'] ?>"><input type="hidden" name="month" value="<?= e($sf2Month) ?>"><input type="hidden" name="attendance_date" value="<?= e($sf2['selected_date']) ?>"><input type="hidden" name="return_url" value="<?= e(teacher_sf2_redirect_url((int)$sf2['class_id'], $sf2Month, (string)$sf2['selected_date'])) ?>">
                        <div class="attendance-sf2-day-options"><label class="attendance-sf2-school-day"><input type="checkbox" name="is_school_day" value="1" <?= $sf2['selected_day_is_school_day'] || !isset($sf2['day_map'][$sf2['selected_date']]) ? 'checked' : '' ?>> This was a school day</label><label>Day note / holiday reason<input name="day_note" maxlength="255" value="<?= e($sf2['selected_day_note']) ?>" placeholder="Optional; explain a non-school day"></label></div>
                        <div class="attendance-sf2-roster-wrap"><table class="attendance-sf2-roster"><thead><tr><th>Learner</th><th>Daily status</th><th>Optional remark</th></tr></thead><tbody>
                            <?php foreach ($sf2['roster'] as $learner): $learnerId = (int)$learner['learner_user_id']; $dayMark = $sf2['selected_day_marks'][$learnerId] ?? []; $dayCode = (string)($dayMark['attendance_code'] ?? 'unrecorded'); ?>
                                <tr><th scope="row"><?= e((string)$learner['full_name']) ?></th><td><select name="marks[<?= $learnerId ?>]"><option value="unrecorded" <?= $dayCode === 'unrecorded' ? 'selected' : '' ?>>Not recorded</option><option value="present" <?= $dayCode === 'present' ? 'selected' : '' ?>>Present</option><option value="absent" <?= $dayCode === 'absent' ? 'selected' : '' ?>>Absent</option><option value="tardy" <?= $dayCode === 'tardy' ? 'selected' : '' ?>>Tardy / late</option></select></td><td><input name="learner_remark[<?= $learnerId ?>]" maxlength="500" value="<?= e((string)($dayMark['learner_remark'] ?? '')) ?>" placeholder="Optional"></td></tr>
                            <?php endforeach; ?>
                        </tbody></table></div>
                        <label class="attendance-sf2-change-reason">Reason for changing saved marks <span>Required only when a previous status changes</span><textarea name="change_reason" rows="2" maxlength="500" placeholder="For example: corrected after checking the class register"></textarea></label>
                        <button class="attendance-button attendance-button-primary" type="submit">Save this day’s attendance</button>
                    </form>
                </div>
                <section class="attendance-sf2-grid-section" aria-labelledby="attendance-sf2-grid-title">
                    <p class="attendance-sf2-print-label">INTERNAL PREPARATION COPY · NOT AN OFFICIAL DEPED OR LIS SCHOOL FORM</p>
                    <div class="attendance-sf2-section-heading"><div><p class="eyebrow">MONTHLY REVIEW GRID</p><h4 id="attendance-sf2-grid-title">Learner attendance by date</h4><p>P = Present · A = Absent · T = Tardy · — = not recorded or not a school day</p></div></div>
                    <div class="attendance-sf2-grid-wrap"><table class="attendance-sf2-grid"><thead><tr><th class="sf2-name-column">Learner</th><?php foreach ($sf2['days'] as $date): $schoolDay = (int)($sf2['day_map'][$date['date']]['is_school_day'] ?? 0) === 1; ?><th class="<?= $schoolDay ? '' : 'is-not-school-day' ?>"><span><?= (int)$date['number'] ?></span><small><?= e($date['weekday']) ?></small></th><?php endforeach; ?><th>Absent</th><th>Tardy</th><th class="sf2-remark-column">Remarks</th></tr></thead><tbody>
                        <?php foreach ($sf2['roster'] as $learner): $learnerId = (int)$learner['learner_user_id']; $learnerSummary = $sf2['learner_summary'][$learnerId] ?? ['absent' => 0, 'tardy' => 0, 'remarks' => []]; ?>
                            <tr><th scope="row" class="sf2-name-column"><?= e((string)$learner['full_name']) ?></th>
                                <?php foreach ($sf2['days'] as $date): $schoolDay = (int)($sf2['day_map'][$date['date']]['is_school_day'] ?? 0) === 1; $code = (string)($sf2['marks'][$date['date']][$learnerId]['attendance_code'] ?? 'unrecorded'); $letter = ['present' => 'P', 'absent' => 'A', 'tardy' => 'T'][$code] ?? '—'; ?><td class="<?= !$schoolDay ? 'is-not-school-day' : ($code === 'unrecorded' ? 'is-unrecorded' : '') ?>" title="<?= $schoolDay ? e(ucfirst($code)) : 'Not a school day' ?>"><?= e($letter) ?></td><?php endforeach; ?>
                                <td><?= (int)$learnerSummary['absent'] ?></td><td><?= (int)$learnerSummary['tardy'] ?></td><td class="sf2-remark-column"><?= e(implode('; ', array_unique($learnerSummary['remarks'] ?? []))) ?></td></tr>
                        <?php endforeach; ?>
                    </tbody></table></div>
                    <p class="attendance-sf2-formula">Review formulas: average daily attendance = total daily attendance ÷ school days; attendance rate = average daily attendance ÷ registered learners at month-end; enrollment rate = month-end registered learners ÷ enrollment as of the first Friday × 100. Rates remain provisional while learner-day entries are missing.</p>
                </section>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</section>
