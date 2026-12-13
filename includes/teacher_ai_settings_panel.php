<?php
declare(strict_types=1);
?>
<section class="teacher-ai-main teacher-ai-settings" data-ai-settings data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" aria-labelledby="teacher-ai-settings-title">
    <div class="teacher-ai-heading">
        <div>
            <p class="eyebrow">AI FOR YOUR TEACHING</p>
            <h2 id="teacher-ai-settings-title">AI connections</h2>
            <p>Connect your provider API accounts, check which models your keys can use, and choose the default for material generation.</p>
        </div>
    </div>
    <?php if (empty($teacherAiSchemaReady)): ?>
        <div class="inline-hint teacher-ai-migration"><b>One database update is required.</b> Apply <code>database/migrate_teacher_ai_connections.sql</code> in phpMyAdmin, then refresh this page.</div>
    <?php endif; ?>
    <div class="teacher-ai-billing-note"><span class="teacher-ai-note-mark" aria-hidden="true">i</span><p><b>API access and consumer subscriptions are billed separately.</b> Gemini AI Pro, ChatGPT Plus/Pro, and Claude Pro do not automatically provide API credits to this site. Add an API key from the provider's developer console. The provider may charge based on API use.</p></div>
    <div class="teacher-ai-emergency-note"><b>Gemini Flash emergency option</b><p><?= !empty($teacherAiEmergencyGeminiAvailable) ? 'The system-managed Gemini Flash key is available as an emergency choice in the provider selector. Connected teacher models stay preferred when selecting a default.' : 'No system-managed Gemini Flash key is configured, so this emergency choice is currently unavailable.' ?></p></div>
    <?php if (empty($teacherAiCancellationSchemaReady)): ?><p class="teacher-ai-cancel-migration-note">Reapply <code>database/migrate_teacher_ai_connections.sql</code> to enable canceling active AI generations.</p><?php endif; ?>
    <section class="dash-panel teacher-ai-default-card" aria-labelledby="teacher-ai-default-title">
        <div class="teacher-ai-card-heading"><div><p class="eyebrow">MATERIAL GENERATION</p><h3 id="teacher-ai-default-title">Default provider and model</h3><p>Generators also let you change the provider or model for an individual task.</p></div></div>
        <div class="teacher-ai-default-controls">
            <label>Provider<select data-ai-default-provider disabled><option>Loading connections...</option></select></label>
            <label>Model<select data-ai-default-model disabled><option>Connect and test a provider first</option></select></label>
            <p data-ai-default-status role="status" aria-live="polite">Loading your saved AI connections.</p>
        </div>
    </section>
    <div class="teacher-ai-provider-grid">
        <?php foreach (teacher_ai_providers() as $providerId => $provider): ?>
            <section class="dash-panel teacher-ai-provider-card" data-ai-provider="<?= e($providerId) ?>" aria-labelledby="ai-provider-title-<?= e($providerId) ?>">
                <div class="teacher-ai-provider-heading">
                    <div class="teacher-ai-provider-mark teacher-ai-mark-<?= e($providerId) ?>" aria-hidden="true"><?= $providerId === 'gemini' ? '&#10022;' : ($providerId === 'openai' ? '&#9673;' : '&#10039;') ?></div>
                    <div><p class="eyebrow">AI PROVIDER</p><h3 id="ai-provider-title-<?= e($providerId) ?>"><?= e($provider['label']) ?></h3></div>
                    <span class="teacher-ai-connection-badge" data-ai-provider-state>Not connected</span>
                </div>
                <p class="teacher-ai-provider-description"><?php if ($providerId === 'gemini'): ?>Use a Google AI Studio API key. Consumer AI Pro plans do not directly transfer their subscription quota to the Gemini API.<?php elseif ($providerId === 'openai'): ?>Use an OpenAI API Platform key. ChatGPT plans and API Platform billing are separate; API credits are only available when your account explicitly qualifies.<?php else: ?>Use an Anthropic Console API key. Claude Pro access does not include Claude API usage.<?php endif; ?></p>
                <p class="teacher-ai-provider-link"><a href="<?= e($provider['key_url']) ?>" target="_blank" rel="noopener noreferrer">Open <?= e($provider['label']) ?> developer console &rarr;</a></p>
                <label class="teacher-ai-key-label">API key<input type="password" autocomplete="new-password" data-ai-key placeholder="Paste your API key" maxlength="2048" <?= empty($teacherAiSchemaReady) ? 'disabled' : '' ?>></label>
                <div class="teacher-ai-provider-actions"><button class="button button-primary" type="button" data-ai-save-key <?= empty($teacherAiSchemaReady) ? 'disabled' : '' ?>>Save key</button><button class="button button-quiet" type="button" data-ai-refresh-models disabled>Test connection &amp; load models</button><button class="button button-quiet teacher-ai-remove" type="button" data-ai-remove-key hidden>Disconnect</button></div>
                <p class="teacher-ai-provider-status" data-ai-provider-status role="status" aria-live="polite">Your key is encrypted on the server and is never shown again after saving.</p>
                <div class="teacher-ai-models" data-ai-model-summary hidden><b>Models available to this key</b><span data-ai-model-count></span><small data-ai-model-checked></small></div>
            </section>
        <?php endforeach; ?>
    </div>
    <p class="teacher-ai-security-note">Keys are encrypted before storage and are only decrypted on the server when you start an AI request. Requests go only to the provider and model you select. You can disconnect any provider here.</p>
</section>
