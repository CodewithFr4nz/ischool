<?php
$sf4 = $schoolHeadSf4Data ?? ['ready' => false, 'classes' => [], 'school_id' => '', 'month' => date('Y-m'), 'school_year' => ''];
$sf4Groups = school_head_sf4_groups();
$sf4Classes = $sf4['classes'] ?? [];
$sf4SchoolId = (string)($sf4['school_id'] ?? '');
$sf4SchoolYear = (string)($sf4['school_year'] ?? '');
$sf4Month = (string)($sf4['month'] ?? date('Y-m'));
$sf4PostedClassId = $_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'save_school_head_sf4_class'
    ? (filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0)
    : 0;
$sf4PostedStep = $sf4PostedClassId > 0 ? (filter_var($_POST['sf4_step'] ?? null, FILTER_VALIDATE_INT) ?: 0) : 0;
$sf4PostedStep = max(0, min(3, $sf4PostedStep));
if ($sf4PostedClassId > 0) {
    foreach (array_keys(school_head_sf4_groups()) as $movementIndex => $group) {
        $hasMismatch = false;
        foreach (['male', 'female'] as $sex) {
            $previous = filter_var($_POST[$group . '_prev_' . $sex] ?? null, FILTER_VALIDATE_INT);
            $monthCount = filter_var($_POST[$group . '_month_' . $sex] ?? null, FILTER_VALIDATE_INT);
            $end = filter_var($_POST[$group . '_end_' . $sex] ?? null, FILTER_VALIDATE_INT);
            if ($previous !== false && $monthCount !== false && $end !== false && $end !== $previous + $monthCount) $hasMismatch = true;
        }
        if ($hasMismatch) {
            $sf4PostedStep = $movementIndex + 1;
            break;
        }
    }
}
$sf4RequestedClassId = filter_var($_GET['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$sf4ActiveDialogId = $sf4PostedClassId ?: $sf4RequestedClassId;
$sf4InputValue = static function (?array $row, string $field, int $classId) use ($sf4PostedClassId): string {
    if ($classId === $sf4PostedClassId && isset($_POST[$field]) && is_scalar($_POST[$field])) return trim((string)$_POST[$field]);
    return school_head_sf4_value($row, $field);
};
$sf4InputTotal = static function (?array $row, string $group, string $period, int $classId) use ($sf4InputValue): ?int {
    $male = $sf4InputValue($row, $group . '_' . $period . '_male', $classId);
    $female = $sf4InputValue($row, $group . '_' . $period . '_female', $classId);
    if ($male === '' || $female === '' || filter_var($male, FILTER_VALIDATE_INT) === false || filter_var($female, FILTER_VALIDATE_INT) === false) return null;
    return (int)$male + (int)$female;
};
$sf4Percent = static function (?float $average, ?int $registered): ?float {
    if ($average === null || $registered === null || $registered < 1) return null;
    return ($average / $registered) * 100;
};
$sf4Format = static function (?float $value, int $decimals = 2): string {
    return $value === null ? '—' : number_format($value, $decimals);
};
$sf4Triplet = static function (?string $male, ?string $female, int|float|string|null $total): string {
    return ($male === null || $male === '' ? '—' : $male) . ' / ' . ($female === null || $female === '' ? '—' : $female) . ' / ' . ($total === null ? '—' : (string)$total);
};
?>
<section class="dash-panel school-head-sf4" aria-labelledby="school-head-sf4-title">
    <header class="school-head-sf4-heading">
        <div><p class="eyebrow">SCHOOL REPORTS · MONTHLY</p><h2 id="school-head-sf4-title">SF4 consolidation</h2><p>Review every class in one table. Open a class to enter or update its figures.</p></div>
        <button class="button button-primary sf4-print-button" type="button" onclick="window.print()">Print / Save PDF</button>
    </header>
    <div class="school-head-sf4-policy"><b>Internal preparation copy · not an official DepEd or LIS form</b><p>Attendance figures are recalculated from iSchool’s current SF2 preparation records each time this report loads; they are not frozen as a month-end snapshot. Verify every value against the current LIS report and the Schools Division of Southern Leyte instructions before official use or submission.</p></div>

    <?php if (empty($sf4['ready'])): ?>
        <div class="school-head-sf4-notice"><b>SF4 data setup is not complete</b><p>Apply <code>database/migrate_school_head_sf4.sql</code> after the teacher attendance workflow, SF1 class roster, and SF2 monthly attendance migrations. The SF2 migration is an internal preparation source, not an official LIS record.</p></div>
    <?php elseif ($sf4SchoolId === ''): ?>
        <div class="school-head-sf4-notice"><b>School ID is required for school-wide access</b><p>Set the School Head account’s DepEd School ID first. iSchool uses that ID to include only classes assigned to teachers in this school.</p><a class="button button-quiet" href="<?= e(tab_url('account_settings.php?section=school')) ?>">Open school information settings</a></div>
    <?php else: ?>
        <form class="school-head-sf4-filter sf4-tools" method="get" action="<?= e(tab_url('school_head_sf4.php')) ?>">
            <label>Report month<input type="month" name="month" value="<?= e($sf4Month) ?>" required></label>
            <label>School year<input name="school_year" value="<?= e($sf4SchoolYear) ?>" pattern="20\d{2}-20\d{2}" maxlength="9" placeholder="2026-2027" required></label>
            <button class="button button-primary" type="submit">Load report</button>
            <span class="school-head-sf4-school">School ID <?= e($sf4SchoolId) ?><?= !empty($sf4['school_name']) ? ' · ' . e((string)$sf4['school_name']) : '' ?></span>
        </form>

        <?php if (!$sf4Classes): ?>
            <div class="school-head-sf4-notice"><b>No teacher classes were found for this school year</b><p>Only active teacher accounts with the same School ID are included. Confirm the teachers’ school assignments and SF1 class setup.</p></div>
        <?php else: ?>
            <?php if (!empty($sf4['duplicate_groups'])): ?><div class="school-head-sf4-notice is-warning"><b>Check repeated grade and section rows</b><p>More than one teacher-owned class record uses the same grade and section. Reconcile the roster sources before treating the combined report as complete.</p></div><?php endif; ?>
            <div class="school-head-sf4-summary sf4-tools" aria-label="SF4 report summary">
                <article><span>Classes in report</span><b><?= count($sf4Classes) ?></b></article>
                <article><span>Classes with SF2 days</span><b><?= count(array_filter($sf4Classes, static fn($class) => (int)$class['attendance']['school_days'] > 0)) ?></b></article>
                <article><span>Class totals saved</span><b><?= count(array_filter($sf4Classes, static fn($class) => is_array($class['sf4']))) ?></b></article>
            </div>

            <section class="school-head-sf4-preview" aria-labelledby="school-head-sf4-preview-title">
                <div class="school-head-sf4-section-heading"><div><p class="eyebrow">SCHOOL-WIDE SUMMARY</p><h3 id="school-head-sf4-preview-title">Monthly Learner’s Movement and Attendance</h3><p><?= e($sf4Month) ?> · S.Y. <?= e($sf4SchoolYear) ?> · M / F / Total</p></div></div>
                <div class="school-head-sf4-table-wrap">
                    <table class="school-head-sf4-table school-head-sf4-summary-table">
                        <thead><tr>
                            <th scope="col">Class · Section · Adviser</th>
                            <th scope="col">Registered<br><small>M / F / Total</small></th>
                            <th scope="col">Attendance<br><small>Avg. daily · M / F / Total</small></th>
                            <?php foreach ($sf4Groups as $label): ?><th scope="col"><?= e($label) ?><small>Previous · Month · End</small></th><?php endforeach; ?>
                            <th scope="col">Status</th><th scope="col" class="sf4-action-cell">Action</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($sf4Classes as $class):
                            $row = is_array($class['sf4']) ? $class['sf4'] : null;
                            $attendance = $class['attendance'];
                            $schoolDays = (int)$attendance['school_days'];
                            $maleAverage = $schoolDays > 0 ? (int)$attendance['male_present_days'] / $schoolDays : null;
                            $femaleAverage = $schoolDays > 0 ? (int)$attendance['female_present_days'] / $schoolDays : null;
                            $totalPresentDays = (int)$attendance['male_present_days'] + (int)$attendance['female_present_days'] + (int)$attendance['other_gender_present_days'];
                            $totalAverage = $schoolDays > 0 ? $totalPresentDays / $schoolDays : null;
                            $registeredMale = school_head_sf4_value($row, 'registered_male');
                            $registeredFemale = school_head_sf4_value($row, 'registered_female');
                            $registeredMaleValue = $registeredMale === '' ? null : (int)$registeredMale;
                            $registeredFemaleValue = $registeredFemale === '' ? null : (int)$registeredFemale;
                            $registeredTotal = $registeredMaleValue === null || $registeredFemaleValue === null ? null : $registeredMaleValue + $registeredFemaleValue;
                            $maleRate = $sf4Percent($maleAverage, $registeredMaleValue);
                            $femaleRate = $sf4Percent($femaleAverage, $registeredFemaleValue);
                            $totalRate = (int)$attendance['other_gender_present_days'] > 0 ? null : $sf4Percent($totalAverage, $registeredTotal);
                            $duplicateKey = (string)$class['grade_level'] . "\0" . (string)$class['section_name'];
                            $dialogId = 'sf4-edit-dialog-' . (int)$class['id'];
                        ?>
                            <tr>
                                <th scope="row"><b><?= e((string)$class['grade_level']) ?> · <?= e((string)$class['section_name']) ?></b><small><?= e((string)$class['adviser_name']) ?><?= isset($sf4['duplicate_groups'][$duplicateKey]) ? ' · duplicate source; reconcile' : '' ?></small></th>
                                <td><?= e($sf4Triplet($registeredMale, $registeredFemale, $registeredTotal)) ?></td>
                                <td><?= e($sf4Triplet($sf4Format($maleAverage), $sf4Format($femaleAverage), $sf4Format($totalAverage))) ?><small><?= e($sf4Triplet($sf4Format($maleRate, 1), $sf4Format($femaleRate, 1), $sf4Format($totalRate, 1))) ?>% · <?= $schoolDays ?> SF2 days</small></td>
                                <?php foreach ($sf4Groups as $group => $label): ?><td class="sf4-movement-summary">
                                    <span><small>Previous</small><b><?= e($sf4Triplet(school_head_sf4_value($row, $group . '_prev_male'), school_head_sf4_value($row, $group . '_prev_female'), school_head_sf4_total($row, $group . '_prev'))) ?></b></span>
                                    <span><small>This month</small><b><?= e($sf4Triplet(school_head_sf4_value($row, $group . '_month_male'), school_head_sf4_value($row, $group . '_month_female'), school_head_sf4_total($row, $group . '_month'))) ?></b></span>
                                    <span><small>End cumulative</small><b><?= e($sf4Triplet(school_head_sf4_value($row, $group . '_end_male'), school_head_sf4_value($row, $group . '_end_female'), school_head_sf4_total($row, $group . '_end'))) ?></b></span>
                                </td><?php endforeach; ?>
                                <td><span class="sf4-class-state<?= $row ? ' is-saved' : '' ?>"><?= $row ? 'Saved' : 'Needs entry' ?></span></td>
                                <td class="sf4-action-cell"><button class="button button-quiet" type="button" data-sf4-open-dialog="<?= e($dialogId) ?>">Edit counts</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="school-head-sf4-note">Select <b>Edit counts</b> on a class row to update it. Movement totals are calculated from Male and Female counts. A blank value means it has not been entered; it is not treated as zero. Attendance includes Present and Tardy SF2 marks.</p>
            </section>

            <?php foreach ($sf4Classes as $class):
                $row = is_array($class['sf4']) ? $class['sf4'] : null;
                $classId = (int)$class['id'];
                $dialogId = 'sf4-edit-dialog-' . $classId;
                $formId = 'sf4-edit-form-' . $classId;
                $registeredMaleInput = $sf4InputValue($row, 'registered_male', $classId);
                $registeredFemaleInput = $sf4InputValue($row, 'registered_female', $classId);
                $registeredInputTotal = $registeredMaleInput !== '' && $registeredFemaleInput !== '' && filter_var($registeredMaleInput, FILTER_VALIDATE_INT) !== false && filter_var($registeredFemaleInput, FILTER_VALIDATE_INT) !== false
                    ? (int)$registeredMaleInput + (int)$registeredFemaleInput
                    : null;
                $activeOnLoad = $sf4ActiveDialogId === $classId;
                $activeStep = $sf4PostedClassId === $classId ? $sf4PostedStep : 0;
            ?>
                <dialog id="<?= e($dialogId) ?>" class="school-head-sf4-dialog"<?= $activeOnLoad ? ' data-open-on-load="true"' : '' ?> aria-labelledby="<?= e($dialogId) ?>-title">
                    <div class="school-head-sf4-dialog-scroll">
                        <header class="school-head-sf4-dialog-heading"><div><p class="eyebrow">CLASS MOVEMENT AND ATTENDANCE</p><h3 id="<?= e($dialogId) ?>-title"><?= e((string)$class['grade_level']) ?> · <?= e((string)$class['section_name']) ?></h3><p><?= e((string)$class['adviser_name']) ?> · <?= e($sf4Month) ?> · S.Y. <?= e($sf4SchoolYear) ?></p></div><button type="button" class="school-head-sf4-dialog-close" data-sf4-close-dialog aria-label="Close class editor">×</button></header>
                        <form id="<?= e($formId) ?>" class="school-head-sf4-dialog-form" method="post" action="<?= e(tab_url('school_head_sf4.php?' . http_build_query(['month' => $sf4Month, 'school_year' => $sf4SchoolYear, 'class_id' => $classId]))) ?>" data-sf4-wizard data-active-step="<?= $activeStep ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="save_school_head_sf4_class"><input type="hidden" name="class_id" value="<?= $classId ?>"><input type="hidden" name="month" value="<?= e($sf4Month) ?>"><input type="hidden" name="school_year" value="<?= e($sf4SchoolYear) ?>"><input type="hidden" name="sf4_step" value="<?= $activeStep ?>" data-sf4-step-value>
                            <div class="school-head-sf4-step-progress"><div class="school-head-sf4-progress-track" role="progressbar" aria-label="SF4 class editor progress" aria-valuemin="1" aria-valuemax="4" aria-valuenow="<?= $activeStep + 1 ?>" data-sf4-progress><span></span></div><p data-sf4-step-label aria-live="polite">Step <?= $activeStep + 1 ?> of 4</p></div>
                            <p class="school-head-sf4-wizard-note">Complete all four pages. Your class totals are saved together at the end.</p>
                            <fieldset class="school-head-sf4-wizard-page school-head-sf4-enrollment" data-sf4-page data-page-title="Registered learners"<?= $activeStep !== 0 ? ' hidden' : '' ?>><legend>Registered learners at month end</legend>
                                <div class="sf4-pair-cell">
                                    <label><span>Male</span><input data-sf4-count type="number" name="registered_male" min="0" max="10000" step="1" value="<?= e($registeredMaleInput) ?>"></label>
                                    <label><span>Female</span><input data-sf4-count type="number" name="registered_female" min="0" max="10000" step="1" value="<?= e($registeredFemaleInput) ?>"></label>
                                    <output data-sf4-total aria-label="Registered learners total">Total: <?= e($registeredInputTotal === null ? '—' : (string)$registeredInputTotal) ?></output>
                                </div>
                                <p class="school-head-sf4-step-hint">Enter the school’s verified registered learner count for each group.</p>
                            </fieldset>
                            <?php $movementStep = 1; foreach ($sf4Groups as $group => $label): ?>
                                <section class="school-head-sf4-wizard-page" data-sf4-page data-page-title="<?= e($label) ?>"<?= $activeStep !== $movementStep ? ' hidden' : '' ?>>
                                    <div class="school-head-sf4-dialog-section-heading"><div><p class="eyebrow">MOVEMENT TYPE <?= $movementStep ?> OF 3</p><h4><?= e($label) ?></h4><p>Enter Male and Female totals for each period. End cumulative must equal Previous cumulative + This month.</p></div></div>
                                    <div class="school-head-sf4-movement-table-wrap"><table class="school-head-sf4-movement-table">
                                        <thead><tr><th scope="col">Period</th><th scope="col">Male</th><th scope="col">Female</th><th scope="col">Total</th></tr></thead>
                                        <tbody>
                                        <?php foreach (['prev' => 'Previous cumulative', 'month' => 'This month', 'end' => 'Cumulative at month end'] as $period => $periodLabel): $maleField = $group . '_' . $period . '_male'; $femaleField = $group . '_' . $period . '_female'; $periodTotal = $sf4InputTotal($row, $group, $period, $classId); ?>
                                            <tr>
                                                <th scope="row"><?= e($periodLabel) ?></th>
                                                <td><input data-sf4-count type="number" name="<?= e($maleField) ?>" min="0" max="10000" step="1" value="<?= e($sf4InputValue($row, $maleField, $classId)) ?>" aria-label="<?= e($label . ' ' . $periodLabel . ' male count') ?>"></td>
                                                <td><input data-sf4-count type="number" name="<?= e($femaleField) ?>" min="0" max="10000" step="1" value="<?= e($sf4InputValue($row, $femaleField, $classId)) ?>" aria-label="<?= e($label . ' ' . $periodLabel . ' female count') ?>"></td>
                                                <td><output data-sf4-total aria-label="<?= e($label . ' ' . $periodLabel . ' total') ?>"><?= e($periodTotal === null ? '—' : (string)$periodTotal) ?></output></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table></div>
                                    <?php if ($movementStep === 3): ?>
                                        <div class="school-head-sf4-dialog-fields"><label>Source record reference <span>Optional; do not include learner names.</span><input type="text" name="source_reference" maxlength="255" value="<?= e($classId === $sf4PostedClassId && isset($_POST['source_reference']) ? (string)$_POST['source_reference'] : (string)($row['source_reference'] ?? '')) ?>" placeholder="e.g. Official monthly record reference"></label><label>Reason for saving or changing these totals<textarea name="change_reason" rows="2" maxlength="500" minlength="3" required><?= e($classId === $sf4PostedClassId && isset($_POST['change_reason']) ? (string)$_POST['change_reason'] : '') ?></textarea></label></div>
                                    <?php endif; ?>
                                </section>
                            <?php $movementStep++; endforeach; ?>
                            <footer class="school-head-sf4-dialog-actions"><button class="button button-quiet" type="button" data-sf4-prev-step>Previous</button><span data-sf4-step-count>Step <?= $activeStep + 1 ?> of 4</span><button class="button button-primary" type="button" data-sf4-next-step>Next</button><button class="button button-primary" type="submit" data-sf4-save-step hidden>Save class totals</button><button class="button button-quiet" type="button" data-sf4-close-dialog>Cancel</button></footer>
                        </form>
                    </div>
                </dialog>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
