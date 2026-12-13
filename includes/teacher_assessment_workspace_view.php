<?php require __DIR__ . '/teacher_assessment_workspace_data.php'; ?>
<nav class="assessment-view-tabs" aria-label="Assessment workspace">
    <a href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>" class="<?= $assessmentWorkspacePane === 'builder' ? 'is-active' : '' ?>" <?= $assessmentWorkspacePane === 'builder' ? 'aria-current="page"' : '' ?>>Create assessment</a>
    <a href="<?= e(tab_url('teacher_assignments.php?section=assessment&library=1')) ?>" class="<?= $assessmentWorkspacePane === 'library' ? 'is-active' : '' ?>" <?= $assessmentWorkspacePane === 'library' ? 'aria-current="page"' : '' ?>>Saved assessments <span><?= count($assessments) ?></span></a>
</nav>
<?php if ($assessmentWorkspacePane === 'library'): ?>
    <?php require __DIR__ . '/teacher_assessment_library_view.php'; ?>
<?php else: ?>
    <?php require __DIR__ . '/teacher_assessment_builder_view.php'; ?>
<?php endif; ?>
