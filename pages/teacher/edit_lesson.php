<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/curriculum.php';
$user = require_login();
$access = db()->prepare('SELECT role, status FROM users WHERE id = ?');
$access->execute([$user['id']]);
$accessState = $access->fetch();
if (!$accessState || $accessState['role'] !== 'teacher' || $accessState['status'] !== 'active') { http_response_code(403); exit('Teacher access required.'); }
$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM lesson_plans WHERE id = ? AND teacher_id = ?');
$stmt->execute([$id, $user['id']]);
$lesson = $stmt->fetch();
if (!$lesson) { flash('notice', 'That lesson plan could not be found.'); redirect('dashboard.php'); }
$subjectsQuery = db()->prepare('SELECT id, subject_name FROM teacher_subjects WHERE teacher_id = ? ORDER BY subject_name');
$subjectsQuery->execute([$user['id']]);
$teacherSubjects = $subjectsQuery->fetchAll();
$curriculumCatalog = matatag_kinder_curriculum_catalog(db());
$curriculumSchemaReady = (bool)$curriculumCatalog['ready'];
$curriculumGuide = $curriculumCatalog['guide'];
$curriculumThemes = $curriculumCatalog['themes'];
$lessonCurriculum = $curriculumSchemaReady ? matatag_kinder_lesson_context(db(), $id) : [];
$firstCurriculumTarget = $lessonCurriculum['competencies'][0] ?? [];
$lessonCurriculumPeriod = $lessonCurriculum['planning_period'] ?? [];
$schoolYearStart = (int)date('Y') - ((int)date('n') < 6 ? 1 : 0);
$selectedCurriculumSchoolYear = (string)($lessonCurriculumPeriod['school_year'] ?? ($schoolYearStart . '-' . ($schoolYearStart + 1)));
$selectedCurriculumQuarter = (int)($lessonCurriculumPeriod['quarter'] ?? 0);
$selectedCurriculumWeek = (string)($lessonCurriculumPeriod['week'] ?? '');
$selectedCurriculumThemeId = (int)($lessonCurriculum['theme']['id'] ?? 0);
$selectedCurriculumTargetIds = array_map(static fn(array $target): int => (int)$target['id'], $lessonCurriculum['competencies'] ?? []);
$pageTitle = 'Edit lesson plan | DepEd School Portal';
include dirname(__DIR__, 2) . '/includes/header.php';
include dirname(__DIR__, 2) . '/includes/kinder_curriculum_fields_template.php';
?>
<main class="dashboard-page"><div class="wrap dashboard-wrap"><a class="back-link" href="dashboard.php">← <span>Back to dashboard</span></a><div class="dashboard-heading"><div><p class="eyebrow">CLASSROOM PLANNING</p><h1>Edit lesson plan</h1><p>Update its topics and objectives. Linked assessment prompts and specifications refresh when you save.</p></div></div><section class="dash-panel edit-page-panel"><?php if (!empty($lesson['ilaw_content'])): ?><div class="inline-hint">This lesson also has a detailed ILAW plan. <a href="<?= e(tab_url('teacher_lessons.php?open_ilaw=' . (int)$lesson['id'])) ?>">Open the ILAW editor</a> to update and export its session matrix.</div><?php endif; ?><form method="post" action="dashboard.php" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_lesson"><input type="hidden" name="lesson_plan_id" value="<?= (int)$lesson['id'] ?>"><div class="form-row"><label>Lesson title<input name="title" required maxlength="180" value="<?= e($lesson['title']) ?>"></label><label>Subject<select name="subject_id" required><?php foreach ($teacherSubjects as $teacherSubject): ?><option value="<?= (int)$teacherSubject['id'] ?>" <?= $teacherSubject['subject_name'] === $lesson['subject'] ? 'selected' : '' ?>><?= e($teacherSubject['subject_name']) ?></option><?php endforeach; ?></select></label></div><div class="form-row"><label>Grade level<input name="grade_level" required maxlength="40" value="<?= e($lesson['grade_level']) ?>"></label><label>Lesson date<input name="lesson_date" type="date" required value="<?= e($lesson['lesson_date']) ?>"></label></div><label>Topic<input name="topic" required maxlength="180" value="<?= e($lesson['topic']) ?>"></label><label>Learning objectives<textarea name="objectives" required rows="5"><?= e($lesson['objectives']) ?></textarea></label><div class="edit-page-actions"><a class="button button-quiet" href="dashboard.php">Cancel</a><button class="button button-primary" type="submit">Save lesson plan <span>↗</span></button></div></form></section></div></main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
