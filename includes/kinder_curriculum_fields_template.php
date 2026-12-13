<template id="kinder-curriculum-fields-template">
    <fieldset class="kinder-curriculum-fields" data-kinder-curriculum-fields data-catalog-ready="<?= !empty($curriculumSchemaReady) && !empty($curriculumGuide) ? '1' : '0' ?>" hidden>
        <legend>MATATAG Kindergarten curriculum</legend>
        <?php if (empty($curriculumSchemaReady) || empty($curriculumGuide) || empty($curriculumThemes)): ?>
            <p class="kinder-curriculum-note">Run <code>database/migrate_matatag_kinder_curriculum.sql</code> in phpMyAdmin to load the reviewed Kindergarten guide into this form.</p>
        <?php else: ?>
            <p class="kinder-curriculum-note">This <?= e($curriculumGuide['version_label']) ?> guide provides four themes and 46 competencies. It does not assign them to specific quarters or weeks, so choose the school pacing below. Across-quarter contents can be revisited throughout the year.</p>
            <div class="form-row kinder-curriculum-period">
                <label>School year<input type="text" name="curriculum_school_year" value="<?= e($selectedCurriculumSchoolYear ?? (date('Y') . '-' . ((int)date('Y') + 1))) ?>" placeholder="2026-2027" pattern="\d{4}-\d{4}" maxlength="9" data-kinder-required></label>
                <label>Quarter<select name="curriculum_quarter" data-kinder-required><option value="">Choose quarter</option><?php for ($quarterOption = 1; $quarterOption <= 4; $quarterOption++): ?><option value="<?= $quarterOption ?>" <?= (int)($selectedCurriculumQuarter ?? 0) === $quarterOption ? 'selected' : '' ?>>Quarter <?= $quarterOption ?></option><?php endfor; ?></select></label>
                <label>Week<input type="number" name="curriculum_week" min="1" max="20" value="<?= e((string)($selectedCurriculumWeek ?? '')) ?>" placeholder="e.g. 1" data-kinder-required></label>
            </div>
            <label>Curriculum theme<select name="curriculum_theme_id" data-kinder-theme-select data-kinder-required><option value="">Choose a theme</option><?php foreach ($curriculumThemes as $themeOption): ?><option value="<?= (int)$themeOption['id'] ?>" <?= (int)($selectedCurriculumThemeId ?? 0) === (int)$themeOption['id'] ? 'selected' : '' ?>>Theme <?= (int)$themeOption['theme_no'] ?> · <?= e($themeOption['title']) ?></option><?php endforeach; ?></select></label>
            <?php foreach ($curriculumThemes as $themeOption): ?>
                <section class="kinder-curriculum-theme-panel" data-kinder-theme-panel="<?= (int)$themeOption['id'] ?>" hidden>
                    <div class="kinder-standard-grid">
                        <div><b>Content standard</b><p><?= e($themeOption['content_standard']) ?></p></div>
                        <div><b>Performance standard</b><p><?= e($themeOption['performance_standard']) ?></p></div>
                    </div>
                    <small class="kinder-source-pages">Curriculum guide pages <?= (int)$themeOption['source_page_start'] ?>–<?= (int)$themeOption['source_page_end'] ?></small>
                    <details class="kinder-suggested-contents"><summary>View suggested contents and subthemes</summary>
                        <?php foreach ($themeOption['subthemes'] as $subtheme): ?>
                            <div class="kinder-subtheme"><b><?= e($subtheme['title']) ?><?= !empty($subtheme['is_across_quarters']) ? ' · Across quarters' : '' ?></b><ul><?php foreach ($subtheme['suggested_contents'] as $suggestedContent): ?><li><?= e($suggestedContent) ?></li><?php endforeach; ?></ul><small>Curriculum guide page <?= (int)$subtheme['source_page'] ?></small></div>
                        <?php endforeach; ?>
                    </details>
                    <p class="kinder-target-label">Select the learning competencies for this lesson</p>
                    <div class="kinder-target-list">
                        <?php foreach ($themeOption['competencies'] as $competency): ?>
                            <label class="kinder-target-option"><input type="checkbox" name="curriculum_target_ids[]" value="<?= (int)$competency['id'] ?>" data-kinder-target-text="<?= e($competency['competency_text']) ?>" <?= in_array((int)$competency['id'], $selectedCurriculumTargetIds ?? [], true) ? 'checked' : '' ?>><span><b>KCG <?= (int)$competency['competency_no'] ?></b><?= e($competency['competency_text']) ?><small>Source page <?= (int)$competency['source_page'] ?></small></span></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="kinder-objective-action"><button class="button button-quiet" type="button" data-copy-kinder-objectives>Use selected competencies as objectives</button><small>Copies their official text into the objectives field for editing.</small></div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </fieldset>
</template>
