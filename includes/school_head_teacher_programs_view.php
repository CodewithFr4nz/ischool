<?php
$teacherProgramReviewReady = teacher_program_schema_ready($pdo);
$teacherProgramQueue = [];
$teacherProgramHistory = [];
if ($teacherProgramReviewReady) {
    $queueQuery = $pdo->query("SELECT p.*, u.full_name AS teacher_name, sp.school_id, sp.school_name, sp.district FROM teacher_programs p JOIN users u ON u.id = p.teacher_id LEFT JOIN teacher_school_profiles sp ON sp.teacher_id = p.teacher_id WHERE p.status = 'submitted' ORDER BY p.submitted_at ASC, p.id ASC");
    $teacherProgramQueue = $queueQuery->fetchAll();
    $historyQuery = $pdo->query("SELECT r.action, r.comment, r.created_at, p.school_year, u.full_name AS teacher_name FROM teacher_program_reviews r JOIN teacher_programs p ON p.id = r.program_id JOIN users u ON u.id = p.teacher_id ORDER BY r.created_at DESC LIMIT 20");
    $teacherProgramHistory = $historyQuery->fetchAll();
    $slotsQuery = $pdo->prepare('SELECT s.*, sub.subject_name, c.grade_level, c.section_name FROM teacher_program_slots s LEFT JOIN teacher_subjects sub ON sub.id = s.subject_id LEFT JOIN teacher_classes c ON c.id = s.class_id WHERE s.program_id = ? ORDER BY s.day_of_week, s.starts_at');
    foreach ($teacherProgramQueue as &$queueProgram) {
        $slotsQuery->execute([(int)$queueProgram['id']]);
        $queueProgram['slots'] = $slotsQuery->fetchAll();
    }
    unset($queueProgram);
}
?>
<section class="dash-panel school-head-program-review" aria-labelledby="school-head-program-review-title">
    <header class="teacher-program-heading"><div><p class="eyebrow">STAFF WORKLOAD</p><h2 id="school-head-program-review-title">Teacher program review</h2><p>Review submitted weekly schedules, subject assignments, and ancillary duties.</p></div><span class="teacher-program-queue-count"><?= count($teacherProgramQueue) ?> awaiting review</span></header>
    <?php if (!$teacherProgramReviewReady): ?><div class="teacher-program-notice"><b>Review workflow is not enabled</b><p>Apply <code>database/migrate_teacher_program_workflow.sql</code> after the SF1 class and attendance workflow migrations.</p></div>
    <?php elseif (!$teacherProgramQueue): ?><div class="teacher-program-empty"><b>No programs are waiting for review</b><p>Teacher submissions will appear here with their school year and version history.</p></div>
    <?php else: foreach ($teacherProgramQueue as $program): $teachingMinutes = teacher_program_load_minutes($program['slots'], 'teaching'); $otherMinutes = teacher_program_load_minutes($program['slots']) - $teachingMinutes; ?>
        <article class="teacher-program-review-card">
            <header><div><p class="eyebrow">SUBMITTED · VERSION <?= (int)$program['version_number'] ?></p><h3><?= e($program['teacher_name']) ?></h3><p><?= e($program['school_year']) ?><?php if (!empty($program['school_name'])): ?> · <?= e($program['school_name']) ?><?php endif; ?><?php if (!empty($program['school_id'])): ?> · School ID <?= e($program['school_id']) ?><?php endif; ?><?php if (!empty($program['district'])): ?> · <?= e($program['district']) ?> District<?php endif; ?></p></div><span><?= count($program['slots']) ?> slots</span></header>
            <?php if (!empty($program['effective_date'])): ?><p class="teacher-program-review-meta">Effective <?= e(date('M j, Y', strtotime($program['effective_date']))) ?></p><?php endif; ?>
            <?php if (!empty($program['designation'])): ?><p class="teacher-program-designation"><b>Designation / ancillary assignments</b><br><?= nl2br(e($program['designation'])) ?></p><?php endif; ?>
            <div class="teacher-program-review-summary"><span><b><?= number_format($teachingMinutes / 60, 2) ?> hrs</b> teaching / week</span><span><b><?= number_format($otherMinutes / 60, 2) ?> hrs</b> other / week</span></div>
            <?php if ($program['slots']): ?><div class="table-wrap teacher-program-review-table-wrap"><table><thead><tr><th>Day</th><th>Time</th><th>Type</th><th>Learning area / activity</th><th>Grade &amp; section</th><th>Room</th></tr></thead><tbody><?php foreach ($program['slots'] as $slot): ?><tr><td><?= e(teacher_program_day_label((int)$slot['day_of_week'])) ?></td><td><?= e(date('g:i A', strtotime($slot['starts_at'])) . '–' . date('g:i A', strtotime($slot['ends_at']))) ?></td><td><?= e(ucfirst((string)$slot['slot_type'])) ?></td><td><?= e($slot['subject_name'] ?: ($slot['activity'] ?? '—')) ?></td><td><?= e(!empty($slot['grade_level']) ? $slot['grade_level'] . ' · ' . $slot['section_name'] : '—') ?></td><td><?= e($slot['room'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
            <form method="post" class="teacher-program-review-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_teacher_program"><input type="hidden" name="program_id" value="<?= (int)$program['id'] ?>"><label>Review note <span class="optional">Required when returning</span><textarea name="comment" maxlength="4000" rows="2" placeholder="Add a reason or correction request"></textarea></label><div><button class="button button-primary" type="submit" name="decision" value="approve">Approve program</button><button class="button button-quiet" type="submit" name="decision" value="return">Return for revision</button></div></form>
        </article>
    <?php endforeach; endif; ?>
    <?php if ($teacherProgramHistory): ?><section class="teacher-program-review-history"><div class="panel-heading"><div><p class="eyebrow">AUDIT HISTORY</p><h3>Recent decisions</h3></div></div><div class="table-wrap"><table><thead><tr><th>Teacher</th><th>School year</th><th>Decision</th><th>Note</th><th>Date</th></tr></thead><tbody><?php foreach ($teacherProgramHistory as $entry): ?><tr><td><?= e($entry['teacher_name']) ?></td><td><?= e($entry['school_year']) ?></td><td><?= e(ucfirst((string)$entry['action'])) ?></td><td><?= e($entry['comment'] ?: '—') ?></td><td><?= e(date('M j, Y g:i A', strtotime($entry['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
</section>
