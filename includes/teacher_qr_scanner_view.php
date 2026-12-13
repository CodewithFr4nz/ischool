<?php
$scannerData = $teacherQrScannerData ?? ['ready' => false, 'sessions' => [], 'selected_session' => null, 'requested_session_invalid' => false];
$scannerSession = $scannerData['selected_session'] ?? null;
$scannerSessions = $scannerData['sessions'] ?? [];
$attendanceReturnParams = $scannerSession ? [
    'subject_id' => (int)$scannerSession['subject_id'],
    'class_id' => (int)$scannerSession['class_id'],
    'session_date' => (string)$scannerSession['session_date'],
    'session_id' => (int)$scannerSession['id'],
] : [];
$attendanceReturnUrl = 'teacher_attendance.php' . ($attendanceReturnParams ? '?' . http_build_query($attendanceReturnParams) : '');
?>
<section class="teacher-mobile-qr" aria-labelledby="mobile-qr-title">
    <header class="teacher-mobile-qr-hero">
        <a class="teacher-mobile-qr-back" href="<?= e(tab_url($attendanceReturnUrl)) ?>"><span aria-hidden="true">&#8592;</span> Attendance records</a>
        <div class="teacher-mobile-qr-heading">
            <span class="teacher-mobile-qr-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zm4 0h2v6h-6v-2"/><path d="M6 6h2v2H6zm10 0h2v2h-2zM6 16h2v2H6z"/></svg></span>
            <div><p class="eyebrow">TEACHER ATTENDANCE</p><h2 id="mobile-qr-title">Mobile QR Scanner</h2><p>Scan a learner card with your phone. Each result is saved to the selected class session and appears in Attendance.</p></div>
        </div>
        <div class="teacher-mobile-qr-secure-note"><span aria-hidden="true">i</span><p>Camera access on iPhone requires this page to be opened over HTTPS. Sign in to the teacher account on the phone, then select today’s open session.</p></div>
    </header>

    <?php if (empty($scannerData['ready'])): ?>
        <div class="teacher-mobile-qr-notice" role="status"><b>Class attendance setup is required</b><p>Apply <code>database/migrate_teacher_attendance_workflow.sql</code> before using the teacher QR scanner.</p><a href="<?= e(tab_url('teacher_attendance.php')) ?>">Open Attendance</a></div>
    <?php elseif (empty($qrAttendanceSchemaReady)): ?>
        <div class="teacher-mobile-qr-notice" role="status"><b>QR attendance setup is required</b><p>Apply <code>database/migrate_qr_attendance.sql</code> to activate learner QR cards and scanning.</p><a href="<?= e(tab_url('teacher_attendance.php')) ?>">Open Attendance</a></div>
    <?php elseif (!$scannerSessions): ?>
        <div class="teacher-mobile-qr-empty"><span aria-hidden="true">&#128197;</span><b>No open sessions for today</b><p>Open Attendance and create today’s class session first. This scanner only records learners for an open session owned by your teacher account.</p><a class="qr-button qr-button-primary" href="<?= e(tab_url('teacher_attendance.php')) ?>">Go to Attendance <span aria-hidden="true">&#8594;</span></a></div>
    <?php else: ?>
        <?php if (!empty($scannerData['requested_session_invalid'])): ?><div class="teacher-mobile-qr-notice teacher-mobile-qr-notice-warning" role="status"><b>That session is no longer available</b><p>Choose one of your open sessions for today below. Finalized, past, or another teacher’s sessions cannot be scanned.</p></div><?php endif; ?>

        <form class="teacher-mobile-qr-session-picker" method="get" action="<?= e(tab_url('teacher_qr_scanner.php')) ?>" aria-label="Choose a class session">
            <?= tab_field() ?>
            <label for="teacher-mobile-qr-session">Today’s open session</label>
            <div class="teacher-mobile-qr-session-controls">
                <select id="teacher-mobile-qr-session" name="session_id" required>
                    <option value="">Choose a session</option>
                    <?php foreach ($scannerSessions as $session): ?>
                        <?php $sessionOptionLabel = $session['subject_name'] . ' · ' . $session['grade_level'] . ' / ' . $session['section_name'] . ' · ' . $session['session_name']; ?>
                        <option value="<?= (int)$session['id'] ?>" <?= $scannerSession && (int)$scannerSession['id'] === (int)$session['id'] ? 'selected' : '' ?>><?= e($sessionOptionLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="qr-button qr-button-secondary" type="submit">Load session</button>
            </div>
        </form>

        <?php if ($scannerSession): ?>
            <section class="teacher-mobile-qr-session-card" aria-label="Selected class session">
                <div class="teacher-mobile-qr-session-title"><span class="teacher-mobile-qr-live"><i aria-hidden="true"></i>OPEN SESSION</span><h3><?= e($scannerSession['subject_name']) ?></h3><p><?= e($scannerSession['class_name']) ?> · <?= e($scannerSession['grade_level']) ?> · Section <?= e($scannerSession['section_name']) ?></p></div>
                <div class="teacher-mobile-qr-session-meta"><span><small>SESSION</small><b><?= e($scannerSession['session_name']) ?></b></span><span><small>STARTS</small><b><?= e(date('g:i A', strtotime($scannerSession['starts_at']))) ?></b></span><span><small>ROSTER</small><b><?= (int)$scannerSession['roster_count'] ?> learners</b></span></div>
                <p class="teacher-mobile-qr-session-saved"><span aria-hidden="true">&#10003;</span> Attendance is saved to this session. <?= (int)$scannerSession['recorded_count'] ?> of <?= (int)$scannerSession['roster_count'] ?> records currently saved.</p>
            </section>

            <section class="qr-teacher-scan mobile-qr-camera" data-qr-scanner data-qr-mode="class" data-qr-endpoint="teacher_attendance_scan.php" aria-labelledby="teacher-mobile-qr-camera-title">
                <div class="qr-teacher-scan-copy"><p class="eyebrow">READY TO SCAN</p><h3 id="teacher-mobile-qr-camera-title">Learner QR</h3><p>Keep the whole QR code inside the frame. The scan result will show the learner, subject, attendance status, and time.</p></div>
                <div class="qr-teacher-video-wrap"><video data-qr-video muted playsinline aria-label="Phone camera preview for class QR attendance"></video><canvas data-qr-canvas hidden></canvas><div class="qr-camera-placeholder" data-qr-camera-placeholder><span aria-hidden="true">&#9635;</span><b>Camera ready</b><small>Tap Start camera and allow access to the rear camera.</small></div><div class="qr-scan-guide" aria-hidden="true"><i></i><span class="qr-scan-beam"></span></div><div class="qr-scan-hud" data-qr-scan-hud hidden><span class="qr-scan-status"><i aria-hidden="true"></i>Live QR scan</span></div><div class="qr-scan-processing" data-qr-processing hidden role="status"><span class="qr-scan-spinner" aria-hidden="true"></span><b>QR detected</b><span>Saving attendance…</span></div></div>
                <p class="teacher-mobile-qr-camera-note" data-qr-camera-note aria-live="polite">Hold the QR card steady and avoid screen glare.</p>
                <div class="qr-teacher-scan-controls"><form class="qr-scan-request" data-qr-scan-form><?= csrf_field() ?><input type="hidden" name="mode" value="class"><input type="hidden" name="session_id" value="<?= (int)$scannerSession['id'] ?>"><input type="hidden" name="credential" value=""></form><button class="qr-button qr-button-primary" type="button" data-qr-start>Start camera</button><button class="qr-button qr-button-secondary" type="button" data-qr-stop disabled>Stop camera</button></div>
                <div class="qr-scan-result" data-qr-result role="status" aria-live="polite"><span class="qr-result-mark" aria-hidden="true">&#10003;</span><div><b data-qr-result-title>Ready when you are</b><p data-qr-result-copy>Start the camera and scan one learner card at a time.</p></div></div>
                <dialog class="qr-checkin-dialog" data-qr-checkin-dialog aria-labelledby="teacher-mobile-qr-result-title" aria-describedby="teacher-mobile-qr-result-description">
                    <div class="qr-checkin-content">
                        <button class="qr-checkin-close" type="button" data-qr-checkin-close aria-label="Close attendance result">&times;</button>
                        <div class="qr-checkin-symbol" aria-hidden="true"><svg data-qr-success-icon viewBox="0 0 32 32" fill="none"><path d="m8 16 5 5L24 10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg><svg data-qr-duplicate-icon viewBox="0 0 32 32" fill="none" hidden><circle cx="16" cy="16" r="10" stroke="currentColor" stroke-width="2.5"/><path d="M16 10v6l4 2" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></div>
                        <p class="qr-checkin-eyebrow" data-qr-checkin-eyebrow>CLASS ATTENDANCE</p>
                        <h2 id="teacher-mobile-qr-result-title" data-qr-checkin-title tabindex="-1">Attendance recorded</h2>
                        <p id="teacher-mobile-qr-result-description" class="qr-checkin-description" data-qr-checkin-description></p>
                        <div class="qr-checkin-learner"><span class="qr-checkin-avatar" data-qr-checkin-initials aria-hidden="true"></span><h3 data-qr-checkin-name></h3><p><span data-qr-checkin-gender></span> · <span data-qr-checkin-grade></span> · Section: <span data-qr-checkin-section></span></p></div>
                        <div class="qr-class-result-subject"><span>SUBJECT</span><b data-qr-checkin-subject></b><small data-qr-checkin-session></small></div>
                        <div class="qr-class-result-status" data-qr-checkin-status></div>
                        <div class="qr-checkin-time" data-qr-checkin-panel><span data-qr-checkin-time-label>Attendance time</span><strong data-qr-checkin-time></strong><small data-qr-checkin-time-note>Recorded in the school’s local time.</small></div>
                        <div class="qr-checkin-actions"><button class="qr-button qr-button-primary" type="button" data-qr-scan-next>Scan next learner <span aria-hidden="true">&#8594;</span></button><button class="qr-button qr-button-secondary" type="button" data-qr-checkin-close>Done</button></div>
                    </div>
                </dialog>
            </section>
            <footer class="teacher-mobile-qr-footer"><span>Want to review the full attendance sheet?</span><a href="<?= e(tab_url($attendanceReturnUrl)) ?>">Open this session in Attendance <span aria-hidden="true">&#8599;</span></a></footer>
        <?php endif; ?>
    <?php endif; ?>
</section>
