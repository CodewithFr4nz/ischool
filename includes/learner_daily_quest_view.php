<?php
$learnerQuestContext = is_array($learnerDailyQuestContext ?? null) ? $learnerDailyQuestContext : ['ready' => false];
$learnerQuestVariant = (string)($learnerDailyQuestVariant ?? 'page');
$learnerQuest = $learnerQuestContext['quest'] ?? null;
$learnerQuestCollection = $learnerQuestContext['collection'] ?? ['unlocked' => false, 'page_count' => 0, 'progress' => 0, 'reward_name' => ''];
?>
<section class="learner-daily-quest learner-daily-quest-<?= e($learnerQuestVariant) ?><?= !empty($learnerQuestContext['completed']) ? ' is-complete' : '' ?>" data-learner-daily-quest
         data-endpoint="<?= e(tab_url('learner_daily_quest.php')) ?>"
         data-csrf="<?= e(csrf_token()) ?>"
         data-tab="<?= e(current_tab_id()) ?>"
         data-ready="<?= !empty($learnerQuestContext['ready']) && is_array($learnerQuest) ? '1' : '0' ?>"
         data-recovery="<?= !empty($learnerQuestContext['streak_recovery_available']) ? '1' : '0' ?>"
         data-quest-date="<?= e((string)($learnerQuestContext['date'] ?? '')) ?>"
         data-quest-key="<?= is_array($learnerQuest) ? e((string)$learnerQuest['key']) : '' ?>"
         data-explanation="<?= is_array($learnerQuest) ? e((string)$learnerQuest['explanation']) : '' ?>"
         data-reveal="<?= is_array($learnerQuest) ? e((string)$learnerQuest['reveal']) : '' ?>"
         aria-labelledby="learner-daily-quest-title-<?= e($learnerQuestVariant) ?>">
    <div class="learner-daily-quest-heading">
        <div>
            <p class="eyebrow">A LITTLE LEARNING ADVENTURE</p>
            <h2 id="learner-daily-quest-title-<?= e($learnerQuestVariant) ?>">Today’s Quest</h2>
        </div>
        <?php if (!empty($learnerQuestContext['ready']) && is_array($learnerQuest)): ?>
            <span class="learner-daily-quest-stamps" aria-label="<?= (int)($learnerQuestContext['stamp_count'] ?? 0) ?> learning stamps collected">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 2Z"/></svg>
                <span><b data-quest-stamp-count><?= (int)($learnerQuestContext['stamp_count'] ?? 0) ?></b> stamps</span>
            </span>
        <?php endif; ?>
    </div>

    <?php if (empty($learnerQuestContext['ready']) || !is_array($learnerQuest)): ?>
        <div class="learner-daily-quest-unavailable" role="status">Daily quests will appear here after the learner quest database update is applied.</div>
    <?php else: ?>
        <div class="learner-daily-quest-collection<?= !empty($learnerQuestCollection['unlocked']) ? ' is-unlocked' : '' ?>" data-quest-collection>
            <span class="learner-daily-quest-collection-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 2.5 2.7 5.4 6 .9-4.3 4.2 1 6-5.4-2.8-5.4 2.8 1-6-4.3-4.2 6-.9L12 2.5Z"/></svg></span>
            <span class="learner-daily-quest-collection-copy">
                <b data-quest-collection-title><?= !empty($learnerQuestCollection['unlocked']) ? 'In your album: ' . e((string)$learnerQuestCollection['reward_name']) : 'Collect 3 stamps to reveal a scene' ?></b>
                <small data-quest-collection-progress><?= (int)$learnerQuestCollection['progress'] ?> of 3 stamps toward your next scene · <?= (int)$learnerQuestCollection['page_count'] ?> <?= (int)$learnerQuestCollection['page_count'] === 1 ? 'scene' : 'scenes' ?> collected</small>
            </span>
        </div>
        <div class="learner-daily-quest-body">
            <div class="learner-daily-quest-scene" aria-hidden="true">
                <span class="learner-daily-quest-scene-spark learner-daily-quest-scene-spark-one"></span>
                <span class="learner-daily-quest-scene-spark learner-daily-quest-scene-spark-two"></span>
                <span class="learner-daily-quest-scene-illustration">
                    <svg viewBox="0 0 72 72"><path d="M17 53V24a3 3 0 0 1 3-3h32a3 3 0 0 1 3 3v29H17Z"/><path d="M23 29h26M23 36h19M23 43h22M13 53h46"/><path d="m36 9 2.1 4.3 4.7.7-3.4 3.3.8 4.7-4.2-2.2-4.2 2.2.8-4.7-3.4-3.3 4.7-.7L36 9Z"/></svg>
                </span>
                <span class="learner-daily-quest-scene-caption"><?= e(!empty($learnerQuestContext['completed']) ? (string)$learnerQuest['reveal'] : (string)$learnerQuest['subject']) ?></span>
            </div>
            <div class="learner-daily-quest-content">
                <div class="learner-daily-quest-meta">
                    <span><?= e((string)$learnerQuest['duration']) ?></span>
                    <span aria-hidden="true">·</span>
                    <span><?= e(ucfirst((string)$learnerQuestContext['grade_band'])) ?> learner quest</span>
                </div>
                <h3><?= e((string)$learnerQuest['title']) ?></h3>
                <p class="learner-daily-quest-story"><?= e((string)$learnerQuest['story']) ?></p>
                <?php if (!empty($learnerQuestContext['streak_recovery_available']) && empty($learnerQuestContext['completed'])): ?>
                    <p class="learner-daily-quest-recovery" data-quest-recovery-note>This quest can help restore your streak after missed days.</p>
                <?php endif; ?>

                <div class="learner-daily-quest-play" data-quest-play<?= !empty($learnerQuestContext['completed']) ? ' hidden' : '' ?>>
                    <p class="learner-daily-quest-prompt" data-quest-prompt><?= e((string)$learnerQuest['prompt']) ?></p>
                    <div class="learner-daily-quest-choices" role="group" aria-label="Choose an answer">
                        <?php foreach ($learnerQuest['choices'] as $choiceIndex => $choice): ?>
                            <button class="learner-daily-quest-choice" type="button" data-quest-answer="<?= (int)$choiceIndex ?>"><?= e((string)$choice) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <button class="learner-daily-quest-solution" type="button" data-quest-solution>Show me how</button>
                </div>
                <div class="learner-daily-quest-complete" data-quest-complete<?= empty($learnerQuestContext['completed']) ? ' hidden' : '' ?>>
                    <span class="learner-daily-quest-complete-mark" aria-hidden="true">✓</span>
                    <div><b>Stamp earned</b><p><?= e((string)$learnerQuest['explanation']) ?> <?= e((string)$learnerQuest['reveal']) ?></p></div>
                </div>
                <p class="learner-daily-quest-feedback" data-quest-feedback role="status" aria-live="polite"><?= !empty($learnerQuestContext['completed']) ? 'You completed today’s quest.' : '' ?></p>
            </div>
        </div>
    <?php endif; ?>
</section>
