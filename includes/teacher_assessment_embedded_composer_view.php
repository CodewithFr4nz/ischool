<details class="classroom-task-composer classroom-assessment-composer dash-panel" id="assessment-composer"<?= $assessmentWorkspaceComposerOpen ? ' open' : '' ?>>
    <summary class="classroom-task-create-summary"><span class="classroom-task-create-icon" aria-hidden="true">&#43;</span><span><b><?= $assessmentWorkspaceEdit ? 'Edit assessment' : 'Create an assessment' ?></b><small><?= $assessmentWorkspaceEdit ? 'Update the lesson, grading details, and questions.' : 'Build a quiz or examination in two guided steps.' ?></small></span><span class="classroom-task-create-toggle"><span class="classroom-task-create-open">Open</span><span class="classroom-task-create-close">Close</span></span></summary>
    <div class="classroom-task-composer-content">
        <?php require __DIR__ . '/teacher_assessment_builder_view.php'; ?>
    </div>
</details>
