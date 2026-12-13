<?php
if ((string)($_GET['report'] ?? '') === 'sf2') {
    $teacherSf2Data = teacher_sf2_data($pdo, $user);
    require __DIR__ . '/teacher_attendance_sf2_view.php';
    return;
}
$attendance = $teacherAttendanceData ?? ['ready' => false];
$attSelected = $attendance['selected_session'] ?? null;
$attSummary = $attendance['summary'] ?? ['present' => 0, 'late' => 0, 'absent' => 0, 'not_recorded' => 0, 'total' => 0];
$attSelectedClassCount = 0;
foreach (($attendance['linked_classes'] ?? []) as $attendanceClass) {
    if ((int)$attendanceClass['id'] === (int)($attendance['selected_class_id'] ?? 0)) $attSelectedClassCount = (int)($attendanceClass['learner_count'] ?? 0);
}
?>
<section class="attendance-dashboard" id="attendance-tools" aria-labelledby="attendance-title">
    <header class="attendance-hero">
        <div>
            <p class="eyebrow">TEACHER REPORTS</p>
            <h2 id="attendance-title">Scheduled class sessions</h2>
            <p>Select a session, review each learner’s entry, then finalize after its cutoff.</p>
        </div>
        <div class="attendance-hero-actions">
            <a class="attendance-quick-action" href="<?= e(tab_url('teacher_attendance.php?report=sf2')) ?>">SF2 monthly prep copy</a>
            <?php if (!empty($attendance['ready'])): ?>
            <button class="attendance-quick-action" type="button" data-open-attendance-dialog="contacts" aria-haspopup="dialog" aria-controls="attendance-contacts-dialog">Guardian contacts</button>
            <button class="attendance-quick-action" type="button" data-open-attendance-dialog="settings" aria-haspopup="dialog" aria-controls="attendance-settings-dialog">Attendance settings</button>
            <?php if ($attSelected && $attSelected['session_state'] === 'open' && $attSelected['session_date'] === teacher_attendance_now()->format('Y-m-d') && !empty($qrAttendanceSchemaReady)): ?><a class="attendance-quick-action" href="#teacher-qr-scan-title">Scan class QR</a><?php endif; ?>
            <?php if ($attSelected && $attSelected['session_state'] === 'open' && $attSelected['session_date'] === teacher_attendance_now()->format('Y-m-d') && !empty($qrAttendanceSchemaReady)): ?><a class="attendance-quick-action" href="<?= e(tab_url('teacher_qr_scanner.php?' . http_build_query(['session_id' => (int)$attSelected['id']]))) ?>">Open phone scanner</a><?php endif; ?>
            <?php endif; ?>
            <span class="attendance-mode"><span aria-hidden="true">●</span> Manual &amp; QR</span>
        </div>
    </header>

    <?php if (empty($attendance['ready'])): ?>
        <div class="attendance-notice attendance-notice-blue" role="status">
            <b>Attendance setup is required</b>
            <p>Import <code>database/migrate_teacher_attendance_workflow.sql</code> after the teacher subject scorebook migration. Existing date-only attendance records remain available in the database as legacy entries.</p>
        </div>
    <?php else: ?>
        <?php if (empty($qrAttendanceSchemaReady)): ?><div class="attendance-notice attendance-notice-blue" role="status"><b>QR scanning is ready after one database update</b><p>Apply <code>database/migrate_qr_attendance.sql</code> to issue learner cards and enable QR scans. Manual attendance continues to work until it is applied.</p></div><?php endif; ?>

        <form class="attendance-filter-bar" method="get" action="<?= e(tab_url('teacher_attendance.php')) ?>" aria-label="Choose attendance session">
            <?= tab_field() ?>
            <label>Subject
                <select name="subject_id" data-attendance-subject required>
                    <option value="">Choose subject</option>
                    <?php foreach ($attendance['subjects'] as $subject): ?>
                        <option value="<?= (int)$subject['id'] ?>" <?= (int)$subject['id'] === (int)$attendance['selected_subject_id'] ? 'selected' : '' ?>><?= e($subject['subject_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Class
                <select name="class_id" data-attendance-class required>
                    <option value="">Choose class</option>
                    <?php foreach ($attendance['linked_classes'] as $class): ?>
                        <option value="<?= (int)$class['id'] ?>" <?= (int)$class['id'] === (int)$attendance['selected_class_id'] ? 'selected' : '' ?>><?= e($class['class_name'] . ' · ' . $class['grade_level'] . ' / ' . $class['section_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Date<input type="date" name="session_date" value="<?= e($attendance['session_date']) ?>" required></label>
            <label>Scheduled session
                <select name="session_id">
                    <option value="">Choose session</option>
                    <?php foreach ($attendance['sessions'] as $session): ?>
                        <option value="<?= (int)$session['id'] ?>" <?= (int)$session['id'] === (int)$attendance['selected_session_id'] ? 'selected' : '' ?>><?= e($session['session_name'] . ' · ' . date('g:i A', strtotime($session['starts_at'])) . ' · ' . ucfirst($session['session_state'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="attendance-button attendance-button-primary" type="submit">Load session <span aria-hidden="true">↗</span></button>
        </form>

        <?php if (!$attendance['subjects']): ?>
            <div class="attendance-empty"><b>No subjects are set up yet</b><p>Add a subject in Subject setup, then import your class roster and link it to the subject.</p><a href="<?= e(tab_url('teacher_subjects.php')) ?>">Open Subject setup <span aria-hidden="true">↗</span></a></div>
        <?php elseif (!$attendance['linked_classes']): ?>
            <div class="attendance-empty"><b>No class is linked to this subject</b><p>Import a class roster, then link it to this subject in Subject setup.</p><a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster <span aria-hidden="true">↗</span></a></div>
        <?php endif; ?>

        <?php if ($attSelected): ?>
            <section class="attendance-session-card" aria-labelledby="attendance-session-title">
                <div class="attendance-session-head">
                    <div>
                        <p class="eyebrow">SESSION REVIEW</p>
                        <h3 id="attendance-session-title"><?= e($attSelected['session_name']) ?></h3>
                        <p><?= e($attSelected['subject_name']) ?> <span aria-hidden="true">·</span> <?= e($attSelected['class_name']) ?> <span aria-hidden="true">·</span> <?= e(date('M j, Y', strtotime($attSelected['session_date']))) ?></p>
                    </div>
                    <span class="attendance-session-state <?= $attSelected['session_state'] === 'finalized' ? 'state-finalized' : 'state-open' ?>"><?= $attSelected['session_state'] === 'finalized' ? 'Finalized' : 'Open for review' ?></span>
                </div>
                <div class="attendance-session-meta">
                    <span>Starts <?= e(date('g:i A', strtotime($attSelected['starts_at']))) ?></span>
                    <span>Cutoff <?= e(date('g:i A', strtotime($attSelected['cutoff_at']))) ?></span>
                    <span>Late after <?= (int)$attendance['late_after_minutes'] ?> min</span>
                    <span><?= $attendance['cutoff_reached'] ? 'Cutoff reached' : 'Cutoff has not been reached' ?></span>
                </div>

                <?php if ($attSelected['session_state'] === 'open' && $attSelected['session_date'] === teacher_attendance_now()->format('Y-m-d') && !empty($qrAttendanceSchemaReady)): ?>
                    <section class="qr-teacher-scan" data-qr-scanner data-qr-mode="class" data-qr-endpoint="teacher_attendance_scan.php" aria-labelledby="teacher-qr-scan-title">
                        <div class="qr-teacher-scan-copy"><p class="eyebrow">CLASS ATTENDANCE</p><h4 id="teacher-qr-scan-title">Scan learner QR cards</h4><p>Scans are saved to <b><?= e($attSelected['subject_name']) ?></b> for this open session. Learners outside this session roster are rejected.</p></div>
                        <div class="qr-teacher-scan-controls"><form class="qr-scan-request" data-qr-scan-form><?= csrf_field() ?><input type="hidden" name="mode" value="class"><input type="hidden" name="session_id" value="<?= (int)$attSelected['id'] ?>"><input type="hidden" name="credential" value=""></form><button class="qr-button qr-button-primary" type="button" data-qr-start>Start camera</button><button class="qr-button qr-button-secondary" type="button" data-qr-stop disabled>Stop camera</button></div>
                        <div class="qr-teacher-video-wrap"><video data-qr-video muted playsinline aria-label="Camera preview for classroom QR attendance"></video><canvas data-qr-canvas hidden></canvas><div class="qr-scan-guide" aria-hidden="true"><i></i><span class="qr-scan-beam"></span></div><div class="qr-scan-hud" data-qr-scan-hud hidden><span class="qr-scan-status"><i aria-hidden="true"></i>Live QR scan</span></div><div class="qr-scan-processing" data-qr-processing hidden role="status"><span class="qr-scan-spinner" aria-hidden="true"></span><b>QR detected</b><span>Checking class attendance…</span></div></div>
                        <div class="qr-scan-result" data-qr-result role="status" aria-live="polite"><span class="qr-result-mark" aria-hidden="true">✓</span><div><b data-qr-result-title>Ready when you are</b><p data-qr-result-copy>Start the camera and scan one learner card at a time.</p></div></div>
                        <dialog class="qr-checkin-dialog" data-qr-checkin-dialog aria-labelledby="teacher-qr-result-title" aria-describedby="teacher-qr-result-description">
                            <div class="qr-checkin-content">
                                <button class="qr-checkin-close" type="button" data-qr-checkin-close aria-label="Close attendance result">&times;</button>
                                <div class="qr-checkin-symbol" aria-hidden="true"><svg data-qr-success-icon viewBox="0 0 32 32" fill="none"><path d="m8 16 5 5L24 10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg><svg data-qr-duplicate-icon viewBox="0 0 32 32" fill="none" hidden><circle cx="16" cy="16" r="10" stroke="currentColor" stroke-width="2.5"/><path d="M16 10v6l4 2" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></div>
                                <p class="qr-checkin-eyebrow" data-qr-checkin-eyebrow>CLASS ATTENDANCE</p>
                                <h2 id="teacher-qr-result-title" data-qr-checkin-title tabindex="-1">Attendance recorded</h2>
                                <p id="teacher-qr-result-description" class="qr-checkin-description" data-qr-checkin-description></p>
                                <div class="qr-checkin-learner"><span class="qr-checkin-avatar" data-qr-checkin-initials aria-hidden="true"></span><h3 data-qr-checkin-name></h3><p><span data-qr-checkin-gender></span> · <span data-qr-checkin-grade></span> · Section: <span data-qr-checkin-section></span></p></div>
                                <div class="qr-class-result-subject"><span>SUBJECT</span><b data-qr-checkin-subject></b><small data-qr-checkin-session></small></div>
                                <div class="qr-class-result-status" data-qr-checkin-status></div>
                                <div class="qr-checkin-time" data-qr-checkin-panel><span data-qr-checkin-time-label>Attendance time</span><strong data-qr-checkin-time></strong><small>Recorded in the school’s local time.</small></div>
                                <div class="qr-checkin-actions"><button class="qr-button qr-button-primary" type="button" data-qr-scan-next>Scan next learner <span aria-hidden="true">→</span></button><button class="qr-button qr-button-secondary" type="button" data-qr-checkin-close>Done</button></div>
                            </div>
                        </dialog>
                    </section>
                <?php endif; ?>

                <div class="attendance-count-grid" aria-label="Attendance summary">
                    <div class="count-present"><span>Present</span><b><?= (int)$attSummary['present'] ?></b></div>
                    <div class="count-late"><span>Late</span><b><?= (int)$attSummary['late'] ?></b></div>
                    <div class="count-absent"><span>Absent</span><b><?= (int)$attSummary['absent'] ?></b></div>
                    <div class="count-unrecorded"><span>Not yet recorded</span><b><?= (int)$attSummary['not_recorded'] ?></b></div>
                </div>

                <div class="attendance-roster-tools">
                    <label class="attendance-search">Search students<input type="search" placeholder="Search by name or section" data-attendance-search></label>
                    <label>Filter status<select data-attendance-status-filter><option value="all">All statuses</option><option value="present">Present</option><option value="late">Late</option><option value="absent">Absent</option><option value="not_recorded">Not yet recorded</option></select></label>
                    <span><?= (int)$attSummary['total'] ?> students in this session roster</span>
                </div>

                <?php if (!$attendance['roster']): ?>
                    <div class="attendance-empty"><b>This session has no roster entries</b><p>Schedule a new session after setting up the class roster.</p></div>
                <?php else: ?>
                    <div class="attendance-table-wrap">
                        <table class="attendance-roster-table">
                            <thead><tr><th>Student</th><th>Status</th><th>Arrival time</th><th>Recorded time</th><th>Manual update</th></tr></thead>
                            <tbody>
                                <?php foreach ($attendance['roster'] as $student):
                                    $statusKey = $student['status'] ?: 'not_recorded';
                                    $statusLabel = $statusKey === 'not_recorded' ? 'Not yet recorded' : ucfirst((string)$statusKey);
                                    $arrivalValue = $student['arrival_at'] ? date('H:i', strtotime($student['arrival_at'])) : '';
                                    $recordedValue = $student['attendance_recorded_at'] ? date('M j, g:i A', strtotime($student['attendance_recorded_at'])) : '—';
                                ?>
                                    <tr data-attendance-row data-attendance-learner-id="<?= (int)$student['learner_user_id'] ?>" data-student-name="<?= e(mb_strtolower($student['full_name'] . ' ' . ($student['grade_level'] ?? '') . ' ' . ($student['section_name'] ?? ''))) ?>" data-student-status="<?= e($statusKey) ?>">
                                        <td><b><?= e($student['full_name']) ?></b><small><?= e(trim((string)($student['grade_level'] ?? '') . ' ' . (string)($student['section_name'] ?? ''))) ?></small></td>
                                        <td><span class="attendance-status-pill status-<?= e($statusKey) ?>"><?= e($statusLabel) ?></span></td>
                                        <td><?= $arrivalValue !== '' ? e(date('g:i A', strtotime($arrivalValue))) : '—' ?></td>
                                        <td><?= e($recordedValue) ?></td>
                                        <td>
                                            <?php if ($attSelected['session_state'] === 'open'): ?>
                                                <form method="post" class="attendance-row-form">
                                                    <?= teacher_attendance_context_fields($attendance) ?>
                                                    <input type="hidden" name="action" value="attendance_mark">
                                                    <input type="hidden" name="session_id" value="<?= (int)$attSelected['id'] ?>">
                                                    <input type="hidden" name="learner_user_id" value="<?= (int)$student['learner_user_id'] ?>">
                                                    <label class="sr-only" for="att-status-<?= (int)$student['learner_user_id'] ?>">Attendance status for <?= e($student['full_name']) ?></label>
                                                    <select id="att-status-<?= (int)$student['learner_user_id'] ?>" name="attendance_status" required>
                                                        <option value="">Set status</option>
                                                        <option value="present" <?= $student['status'] === 'present' ? 'selected' : '' ?>>Present</option>
                                                        <option value="late" <?= $student['status'] === 'late' ? 'selected' : '' ?>>Late</option>
                                                        <option value="absent" <?= $student['status'] === 'absent' ? 'selected' : '' ?> <?= !$attendance['cutoff_reached'] ? 'disabled' : '' ?>>Absent<?= !$attendance['cutoff_reached'] ? ' · after cutoff' : '' ?></option>
                                                    </select>
                                                    <label class="sr-only" for="att-time-<?= (int)$student['learner_user_id'] ?>">Arrival time for <?= e($student['full_name']) ?></label>
                                                    <input id="att-time-<?= (int)$student['learner_user_id'] ?>" type="time" name="arrival_time" value="<?= e($arrivalValue) ?>" aria-label="Arrival time">
                                                    <?php if ($student['attendance_id']): ?><label class="attendance-reason-label" for="att-reason-<?= (int)$student['learner_user_id'] ?>">Correction reason <span>(required when changed)</span></label><?php endif; ?>
                                                    <input id="att-reason-<?= (int)$student['learner_user_id'] ?>" type="text" name="reason" maxlength="500" <?= $student['attendance_id'] ? 'placeholder="Reason for correction (at least 5 characters)"' : 'placeholder="Optional note for this entry"' ?>>
                                                    <button class="attendance-button attendance-button-small" type="submit">Save</button>
                                                </form>
                                            <?php else: ?><span class="attendance-locked">Session locked</span><?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="attendance-finalize-bar">
                    <div><b><?= $attSelected['session_state'] === 'finalized' ? 'Attendance is finalized' : 'Review before finalizing' ?></b><p><?= $attSelected['session_state'] === 'finalized' ? 'The roster is locked. Any text status below reflects the SMS provider record.' : ($attendance['cutoff_reached'] ? 'Unrecorded students will be marked absent only after you confirm this review.' : 'You can record arrivals now. Absent status and finalization unlock after cutoff.') ?></p></div>
                    <?php if ($attSelected['session_state'] === 'open'): ?>
                        <form method="post" class="attendance-finalize-form">
                            <?= teacher_attendance_context_fields($attendance) ?>
                            <input type="hidden" name="action" value="attendance_finalize">
                            <input type="hidden" name="session_id" value="<?= (int)$attSelected['id'] ?>">
                            <label><input type="checkbox" name="confirm_finalize" value="1" required <?= !$attendance['can_finalize'] ? 'disabled' : '' ?>> I reviewed this roster and want to finalize it.</label>
                            <button class="attendance-button attendance-button-primary" type="submit" <?= !$attendance['can_finalize'] ? 'disabled' : '' ?>>Review &amp; finalize</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php elseif ($attendance['selected_class_id'] && $attendance['selected_subject_id']): ?>
            <section class="attendance-session-card attendance-create-session" aria-labelledby="create-session-title">
                <div class="attendance-section-heading"><div><p class="eyebrow">SCHEDULED SESSION</p><h3 id="create-session-title">No session for this class and date</h3><p>Create a session to capture a snapshot of the active class roster.</p></div></div>
                <form method="post" class="attendance-form-grid">
                    <?= teacher_attendance_context_fields($attendance) ?>
                    <input type="hidden" name="action" value="attendance_create_session">
                    <input type="hidden" name="class_id" value="<?= (int)$attendance['selected_class_id'] ?>">
                    <input type="hidden" name="subject_id" value="<?= (int)$attendance['selected_subject_id'] ?>">
                    <label>Session name<input name="session_name" required maxlength="100" placeholder="e.g. Morning class"></label>
                    <label>Date<input type="date" name="session_date" required value="<?= e($attendance['session_date']) ?>"></label>
                    <label>Start time<input type="time" name="starts_at" required value="08:00"></label>
                    <label>Session cutoff<input type="time" name="cutoff_at" required value="09:00"></label>
                    <button class="attendance-button attendance-button-primary" type="submit" <?= $attSelectedClassCount < 1 ? 'disabled' : '' ?>>Create session <span aria-hidden="true">↗</span></button>
                </form>
                <p class="attendance-form-note">The cutoff must be later than the start time. Import learners to the class before creating a session.</p>
            </section>
        <?php endif; ?>

        <div class="attendance-action-dialogs">
                <dialog class="attendance-action-dialog" id="attendance-contacts-dialog" data-attendance-dialog="contacts" aria-labelledby="attendance-contacts-title">
                    <div class="attendance-action-dialog-head">
                        <div><small>ATTENDANCE CONTACTS</small><h3 id="attendance-contacts-title">Parent or guardian contacts</h3><p>Maintain the family contact details used by school attendance notices.</p></div>
                        <button class="attendance-action-dialog-close" type="button" data-close-attendance-dialog aria-label="Close contacts">&times;</button>
                    </div>
                    <div class="attendance-action-dialog-body">
                <?php if (!$attendance['classes']): ?><p>Create a class and add learners in <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster</a> before setting up attendance contacts.</p><?php else: ?>
                    <p>Manage class rosters in <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster</a>. Guardian contacts and consent are managed here.</p>
                    <form method="get" class="attendance-manage-select" action="<?= e(tab_url('teacher_attendance.php')) ?>">
                        <?= tab_field() ?>
                        <input type="hidden" name="subject_id" value="<?= (int)$attendance['selected_subject_id'] ?>"><input type="hidden" name="class_id" value="<?= (int)$attendance['selected_class_id'] ?>"><input type="hidden" name="session_date" value="<?= e($attendance['session_date']) ?>"><input type="hidden" name="session_id" value="<?= (int)$attendance['selected_session_id'] ?>">
                        <label>Choose class<select name="manage_class_id" onchange="this.form.submit()" required><?php foreach ($attendance['classes'] as $class): ?><option value="<?= (int)$class['id'] ?>" <?= (int)$class['id'] === (int)$attendance['manage_class_id'] ? 'selected' : '' ?>><?= e($class['class_name'] . ' · ' . $class['grade_level'] . ' / ' . $class['section_name']) ?></option><?php endforeach; ?></select></label>
                    </form>
                    <?php if ($attendance['manage_class']): ?>
                        <div class="attendance-class-context"><b><?= e($attendance['manage_class']['class_name']) ?></b><span><?= e($attendance['manage_class']['grade_level'] . ' · ' . $attendance['manage_class']['section_name']) ?></span></div>
                        <?php if (!$attendance['class_roster']): ?><p>No active learners in this class yet. Add learners in <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster</a> first.</p><?php else: ?>
                        <form method="post" class="attendance-form-grid attendance-guardian-form">
                            <?= teacher_attendance_context_fields($attendance) ?>
                            <input type="hidden" name="action" value="attendance_save_guardian"><input type="hidden" name="class_id" value="<?= (int)$attendance['manage_class_id'] ?>">
                            <div class="attendance-subheading"><b>Parent or guardian text contact</b><small>Use an international phone number. Store contact details only for families who gave permission for attendance texts.</small></div>
                            <label>Student<select name="learner_user_id" required><option value="">Choose enrolled student</option><?php foreach ($attendance['class_roster'] as $learner): ?><option value="<?= (int)$learner['id'] ?>"><?= e($learner['full_name']) ?></option><?php endforeach; ?></select></label>
                            <label>Parent or guardian name<input name="guardian_name" maxlength="120" required></label>
                            <label>Phone number<input name="phone_e164" type="tel" inputmode="tel" pattern="\+[1-9][0-9]{7,14}" placeholder="+639171234567" required></label>
                            <label class="attendance-consent"><input type="checkbox" name="sms_opt_in" value="1"> Guardian has agreed to receive attendance text messages.</label>
                            <button class="attendance-button attendance-button-secondary" type="submit" <?= !$attendance['class_roster'] ? 'disabled' : '' ?>>Save contact</button>
                        </form>
                        <form method="post" class="attendance-form-grid attendance-guardian-form qr-guardian-email-form">
                            <?= teacher_attendance_context_fields($attendance) ?>
                            <input type="hidden" name="action" value="attendance_save_guardian_email"><input type="hidden" name="class_id" value="<?= (int)$attendance['manage_class_id'] ?>">
                            <div class="attendance-subheading"><b>School-arrival email</b><small>Enter an address provided by the parent or guardian. They must confirm it before arrival notices are sent.</small></div>
                            <label>Student<select name="learner_user_id" required><option value="">Choose enrolled student</option><?php foreach ($attendance['class_roster'] as $learner): ?><option value="<?= (int)$learner['id'] ?>"><?= e($learner['full_name']) ?></option><?php endforeach; ?></select></label>
                            <label>Parent or guardian name<input name="guardian_name" maxlength="120" required></label>
                            <label>Relationship<input name="relationship" maxlength="80" placeholder="Parent, guardian, etc."></label>
                            <label>Gmail or email address<input name="guardian_email" type="email" maxlength="254" autocomplete="email" required placeholder="parent@example.com"></label>
                            <label class="attendance-consent"><input type="checkbox" name="arrival_email_consent" value="1" required> The parent or guardian agreed to school-arrival email notices.</label>
                            <button class="attendance-button attendance-button-secondary" type="submit">Save and send verification link</button>
                        </form>
                        <?php endif; ?>
                        <?php if (!empty($attendance['guardian_email_contacts'])): ?><div class="attendance-contacts-list"><b>School-arrival email contacts</b><?php foreach ($attendance['guardian_email_contacts'] as $emailContact): ?><div><span><b><?= e($emailContact['guardian_name']) ?></b><small><?= e($emailContact['learner_name']) ?> · <?= e($emailContact['masked_email']) ?> · <?= $emailContact['verified_at'] ? 'Verified' : 'Awaiting parent confirmation' ?><?= (int)$emailContact['arrival_notices'] === 1 && (int)$emailContact['is_active'] === 1 ? ' · Arrival notices on' : ' · Notices off' ?></small></span><?php if ((int)$emailContact['is_active'] === 1): ?><form method="post"><?= teacher_attendance_context_fields($attendance) ?><input type="hidden" name="action" value="attendance_disable_guardian_email"><input type="hidden" name="class_id" value="<?= (int)$attendance['manage_class_id'] ?>"><input type="hidden" name="guardian_email_contact_id" value="<?= (int)$emailContact['id'] ?>"><button class="attendance-link-button" type="submit">Disable</button></form><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
                        <?php if ($attendance['guardian_contacts']): ?>
                            <div class="attendance-contacts-list"><b>Saved contacts</b><?php foreach ($attendance['guardian_contacts'] as $contact): ?>
                                <div><span><b><?= e($contact['guardian_name']) ?></b><small><?= e($contact['learner_name']) ?> · <?= e(teacher_attendance_mask_phone($contact['phone_e164'])) ?> · <?= (int)$contact['sms_opt_in'] === 1 && (int)$contact['is_active'] === 1 ? 'SMS consent active' : 'SMS off' ?></small></span><?php if ((int)$contact['is_active'] === 1): ?><form method="post"><?= teacher_attendance_context_fields($attendance) ?><input type="hidden" name="action" value="attendance_disable_guardian"><input type="hidden" name="class_id" value="<?= (int)$attendance['manage_class_id'] ?>"><input type="hidden" name="guardian_contact_id" value="<?= (int)$contact['id'] ?>"><button class="attendance-link-button" type="submit">Disable</button></form><?php endif; ?></div>
                            <?php endforeach; ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
                    </div>
                </dialog>
                <dialog class="attendance-action-dialog" id="attendance-settings-dialog" data-attendance-dialog="settings" aria-labelledby="attendance-settings-title">
                <div class="attendance-action-dialog-head">
                        <div><small>ATTENDANCE SETTINGS</small><h3 id="attendance-settings-title">Late threshold &amp; notifications</h3><p>Set when arrivals count as late and review configured family notices.</p></div>
                    <button class="attendance-action-dialog-close" type="button" data-close-attendance-dialog aria-label="Close attendance settings">&times;</button>
                </div>
                <div class="attendance-action-dialog-body">
                <form method="post" class="attendance-form-grid attendance-settings-form">
                    <?= teacher_attendance_context_fields($attendance) ?>
                    <input type="hidden" name="action" value="attendance_save_settings">
                    <label>Mark arrival late after<input type="number" name="late_after_minutes" min="0" max="180" step="1" value="<?= (int)$attendance['late_after_minutes'] ?>" required></label>
                    <span class="attendance-form-note">Arrival times after the session start plus this threshold are saved as Late.</span>
                    <button class="attendance-button attendance-button-secondary" type="submit">Save threshold</button>
                </form>
                <div class="attendance-sms-setup <?= $attendance['sms_config']['configured'] ? 'sms-configured' : 'sms-not-configured' ?>">
                    <span class="attendance-sms-indicator" aria-hidden="true"></span>
                    <div><b><?= $attendance['sms_config']['configured'] ? e($attendance['sms_config']['provider_name']) . ' configured' : 'SMS setup required' ?></b><p><?= $attendance['sms_config']['configured'] ? 'Finalized attendance texts can be sent to active, opted-in contacts. Provider acceptance and delivery are shown separately.' : 'No provider request will be made until an HTTPS endpoint, token, sender ID, and cURL support are configured.' ?></p></div>
                </div>
                <p class="attendance-form-note">Configure the provider in <code>private/config.php</code>. Never put API credentials in a page or commit them to source control.</p>
                <?php if (!empty($qrAttendanceSchemaReady)): $qrEmailSetup = qr_attendance_email_setup_status(); ?><div class="qr-setup-note"><b>QR card and arrival email setup</b><br>QR/contact encryption: <?= $qrEmailSetup['pii_key'] ? 'ready' : 'key required' ?> · Verification link: <?= $qrEmailSetup['base_url'] ? 'ready' : 'site URL required' ?> · Email sender: <?= $qrEmailSetup['sender'] ? 'ready' : 'provider not configured' ?><br>Learners can view and print their QR card after the protected key is configured. Arrival email stays queued until the secure email worker runs. See <code>docs/qr-attendance-setup.md</code>.</div><?php endif; ?>
                </div>
            </dialog>
        </div>

        <section class="attendance-history-card" aria-labelledby="attendance-history-title">
            <div class="attendance-section-heading"><div><p class="eyebrow">SESSION HISTORY</p><h3 id="attendance-history-title">Recent attendance sessions</h3></div><span class="attendance-history-count"><?= count($attendance['history']) ?> recent</span></div>
            <?php if (!$attendance['history']): ?><div class="attendance-empty compact"><b>No sessions yet</b><p>Scheduled class sessions will appear here after setup.</p></div><?php else: ?>
                <div class="attendance-table-wrap"><table class="attendance-history-table"><thead><tr><th>Date &amp; session</th><th>Subject / class</th><th>Roster</th><th>Text status</th><th>State</th><th></th></tr></thead><tbody>
                    <?php foreach ($attendance['history'] as $history): $historyUrl = tab_url('teacher_attendance.php?' . http_build_query(['subject_id' => $history['subject_id'], 'class_id' => $history['class_id'], 'session_date' => $history['session_date'], 'session_id' => $history['id'], 'manage_class_id' => $history['class_id']])); ?>
                        <tr><td><b><?= e(date('M j, Y', strtotime($history['session_date']))) ?></b><small><?= e($history['session_name']) ?> · <?= e(date('g:i A', strtotime($history['starts_at']))) ?></small></td><td><?= e($history['subject_name']) ?><small><?= e($history['class_name']) ?></small></td><td><?= (int)$history['recorded_count'] ?> / <?= (int)$history['roster_count'] ?> recorded</td><td><?php if ((int)$history['attention_count'] > 0): ?><span class="attendance-status-pill status-not_recorded">Needs attention</span><?php elseif ((int)$history['delivered_count'] > 0): ?><span class="attendance-status-pill status-present">Delivery confirmed</span><?php else: ?><span class="attendance-status-pill status-unavailable">No delivery confirmation</span><?php endif; ?></td><td><span class="attendance-session-state <?= $history['session_state'] === 'finalized' ? 'state-finalized' : 'state-open' ?>"><?= e(ucfirst($history['session_state'])) ?></span></td><td><a class="attendance-history-link" href="<?= e($historyUrl) ?>">Open <span aria-hidden="true">↗</span></a></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>

        <?php if ($attSelected): ?>
            <section class="attendance-detail-grid" aria-label="Attendance activity details">
                <div class="attendance-history-card">
                    <div class="attendance-section-heading"><div><p class="eyebrow">CHANGE HISTORY</p><h3>Manual attendance audit</h3></div></div>
                    <?php if (!$attendance['audit']): ?><div class="attendance-empty compact"><p>No attendance changes are recorded for this session yet.</p></div><?php else: ?>
                        <div class="attendance-audit-list"><?php foreach ($attendance['audit'] as $entry): ?><article><span class="attendance-audit-dot" aria-hidden="true"></span><div><b><?= e($entry['learner_name']) ?> · <?= $entry['previous_status'] ? e(ucfirst($entry['previous_status'])) . ' → ' : '' ?><?= e(ucfirst($entry['new_status'])) ?></b><p><?= e($entry['reason']) ?></p><?php if ($entry['previous_arrival_at'] || $entry['new_arrival_at']): ?><small>Arrival <?= $entry['previous_arrival_at'] ? e(date('g:i A', strtotime($entry['previous_arrival_at']))) : '—' ?> → <?= $entry['new_arrival_at'] ? e(date('g:i A', strtotime($entry['new_arrival_at']))) : '—' ?></small><?php endif; ?><small><?= e($entry['actor_name']) ?> · <?= e(date('M j, Y g:i A', strtotime($entry['changed_at']))) ?></small></div></article><?php endforeach; ?></div>
                    <?php endif; ?>
                </div>
                <div class="attendance-history-card">
                    <div class="attendance-section-heading"><div><p class="eyebrow">PARENT TEXTS</p><h3>Notification status</h3></div></div>
                    <p class="attendance-sms-explainer">Provider acceptance is not a delivery receipt. Delivery is confirmed only when the provider returns that status or sends a verified status update.</p>
                    <?php if (!$attendance['notification_rows']): ?><div class="attendance-empty compact"><b>No text notifications for this session</b><p>Finalization creates notifications only for guardians with active SMS consent.</p></div><?php else: ?>
                        <div class="attendance-notification-list"><?php foreach ($attendance['notification_rows'] as $notification): ?><div><span><b><?= e($notification['learner_name']) ?> · <?= e($notification['guardian_name']) ?></b><small><?= e(date('M j, Y g:i A', strtotime($notification['updated_at']))) ?><?= $notification['error_detail'] ? ' · ' . e(str_replace('_', ' ', $notification['error_detail'])) : '' ?></small></span><span class="attendance-status-pill status-<?= e($notification['delivery_status']) ?>"><?= e(str_replace('_', ' ', ucfirst($notification['delivery_status']))) ?></span></div><?php endforeach; ?></div>
                        <?php if ($attSelected['session_state'] === 'finalized' && ($attendance['notification_counts']['failed'] || $attendance['notification_counts']['not_configured'])): ?>
                            <form method="post" class="attendance-retry-form"><?= teacher_attendance_context_fields($attendance) ?><input type="hidden" name="action" value="attendance_retry_sms"><input type="hidden" name="session_id" value="<?= (int)$attSelected['id'] ?>"><button class="attendance-button attendance-button-secondary" type="submit" <?= !$attendance['sms_config']['configured'] ? 'disabled' : '' ?>>Retry eligible notifications</button><?php if (!$attendance['sms_config']['configured']): ?><small>SMS setup is required before retrying.</small><?php endif; ?></form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if (!empty($attendance['ready'])): ?>
<script>
(() => {
    const subject = document.querySelector('[data-attendance-subject]');
    const classSelect = document.querySelector('[data-attendance-class]');
    if (subject && classSelect) {
        subject.addEventListener('change', () => {
            const current = new URL(window.location.href);
            current.searchParams.set('subject_id', subject.value);
            current.searchParams.delete('class_id');
            current.searchParams.delete('session_id');
            window.location.assign(current.toString());
        });
        classSelect.addEventListener('change', () => {
            const current = new URL(window.location.href);
            current.searchParams.set('class_id', classSelect.value);
            current.searchParams.delete('session_id');
            window.location.assign(current.toString());
        });
    }
    const search = document.querySelector('[data-attendance-search]');
    const filter = document.querySelector('[data-attendance-status-filter]');
    const rows = Array.from(document.querySelectorAll('[data-attendance-row]'));
    const updateRows = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase();
        const state = filter?.value || 'all';
        rows.forEach(row => {
            const matchesText = (row.dataset.studentName || '').includes(query);
            const matchesState = state === 'all' || row.dataset.studentStatus === state;
            row.hidden = !(matchesText && matchesState);
        });
    };
    search?.addEventListener('input', updateRows);
    filter?.addEventListener('change', updateRows);
})();
</script>
<?php endif; ?>
