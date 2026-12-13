<?php
$lessonAiDeclaration = is_array($lessonAiDeclaration ?? null) ? $lessonAiDeclaration : null;
$lessonAiDeclarationLabel = trim((string)($lessonAiDeclaration['label'] ?? ''));
$lessonAiDeclarationDetails = trim((string)($lessonAiDeclaration['details'] ?? ''));
?>
<aside class="lesson-ai-review-declaration" aria-label="AI use declaration">
    <div class="lesson-ai-review-heading">
        <div><p class="eyebrow">TEACHER DECLARATION</p><h3>AI use declaration</h3></div>
        <?php if ($lessonAiDeclarationLabel !== ''): ?><span class="lesson-ai-review-badge"><?= e($lessonAiDeclarationLabel) ?></span><?php endif; ?>
    </div>
    <?php if ($lessonAiDeclarationLabel === ''): ?>
        <p class="lesson-ai-review-missing">No AI-use declaration is recorded for this plan.</p>
    <?php else: ?>
        <?php if ($lessonAiDeclarationDetails !== ''): ?><p class="lesson-ai-review-details"><?= nl2br(e($lessonAiDeclarationDetails)) ?></p><?php endif; ?>
        <?php if (!empty($lessonAiDeclaration['teacherAttested'])): ?><p class="lesson-ai-review-attestation"><span aria-hidden="true">✓</span> Teacher confirmed the plan’s core decisions are theirs and reviewed AI-assisted output.</p><?php endif; ?>
        <?php if (!empty($lessonAiDeclaration['declaredAt']) && ($declaredTimestamp = strtotime((string)$lessonAiDeclaration['declaredAt'])) !== false): ?><small class="lesson-ai-review-time">Declared <?= e(date('M j, Y g:i A', $declaredTimestamp)) ?></small><?php endif; ?>
    <?php endif; ?>
</aside>
