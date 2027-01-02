<?php
$lessonAiDeclaration = is_array($lessonAiDeclaration ?? null) ? $lessonAiDeclaration : null;
$lessonAiDeclarationLabel = trim((string)($lessonAiDeclaration['label'] ?? ''));
$lessonAiDeclarationCategory = trim((string)($lessonAiDeclaration['category'] ?? ''));
$lessonAiDeclarationDetails = trim((string)($lessonAiDeclaration['details'] ?? ''));
$lessonAiDeclarationAttestation = $lessonAiDeclarationCategory === 'no_ai' || $lessonAiDeclarationLabel === 'No AI used'
    ? 'Teacher confirmed the plan’s core decisions are theirs and no AI was used to create or edit the plan.'
    : 'Teacher confirmed the plan’s core decisions are theirs and they reviewed AI-assisted output.';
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
        <?php if (!empty($lessonAiDeclaration['teacherAttested'])): ?><p class="lesson-ai-review-attestation"><span aria-hidden="true">✓</span> <?= e($lessonAiDeclarationAttestation) ?></p><?php endif; ?>
        <?php if (!empty($lessonAiDeclaration['declaredAt']) && ($declaredTimestamp = strtotime((string)$lessonAiDeclaration['declaredAt'])) !== false): ?><small class="lesson-ai-review-time">Declared <?= e(date('M j, Y g:i A', $declaredTimestamp)) ?></small><?php endif; ?>
    <?php endif; ?>
</aside>
