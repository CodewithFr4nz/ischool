<?php
$geminiKeySettings = app_gemini_api_key_settings();
$geminiKeySource = (string)$geminiKeySettings['source'];
$geminiKeyConfigured = $geminiKeySource !== '';
$geminiEnvironmentManaged = in_array($geminiKeySource, ['environment', 'config'], true);
?>
<section class="dash-panel research-list-panel school-head-gemini-settings" aria-labelledby="school-gemini-settings-title">
    <div class="research-panel-heading"><div><p class="eyebrow">SERVER-SIDE GEMINI CONNECTION</p><h2 id="school-gemini-settings-title">Configure Deppy chat</h2><p>The key is kept on the server and is never sent to teachers’ browsers.</p></div><span class="research-status-badge <?= $geminiKeyConfigured ? 'status-endorsed' : 'status-returned' ?>"><?= $geminiKeyConfigured ? 'Connected' : 'Not configured' ?></span></div>
    <div class="research-ai-consent-panel"><div><b>How Deppy uses Gemini</b><p>When a user sends Deppy a question, the chat sends that question through iSchool’s server to Google Gemini. Avoid learner names, LRNs, individual scores, passwords, or other private information. Deppy can also show portal FAQs and dashboard guidance.</p><p>Gemini’s service may process and retain prompts according to the account’s service and billing terms. Review Google’s current data terms before connecting a school key.</p></div><a class="button button-quiet" href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer">Manage key in Google AI Studio ↗</a></div>
    <?php if ($geminiKeyConfigured): ?>
        <div class="research-form-hint"><b>Key source:</b> <?= e($geminiEnvironmentManaged ? ($geminiKeySource === 'environment' ? 'server environment variable' : 'protected server configuration') : 'protected private server file') ?>. The value is never displayed here.</div>
    <?php else: ?>
        <div class="research-form-hint">Deppy’s Gemini chat is unavailable until a server key is configured. Portal FAQs and dashboard guidance remain available.</div>
    <?php endif; ?>

    <?php if (!$geminiEnvironmentManaged): ?>
        <form method="post" class="tool-form gemini-server-key-form">
            <?= csrf_field() ?><input type="hidden" name="settings_section" value="gemini"><input type="hidden" name="action" value="save_gemini_server_key">
            <div class="research-panel-heading"><div><p class="eyebrow">PROTECTED SERVER KEY</p><h3><?= $geminiKeySettings['website_key_configured'] ? 'Replace the configured key' : 'Add a server key' ?></h3></div></div>
            <label>Gemini API key<input type="password" name="gemini_api_key" required minlength="16" maxlength="512" autocomplete="new-password" placeholder="Paste the key from Google AI Studio"><small>The key is stored in the protected <code>private</code> folder and is only used by server-side requests.</small></label>
            <label>Current school-head password<input type="password" name="current_password" required autocomplete="current-password"></label>
            <button class="button button-primary" type="submit">Save protected key <span aria-hidden="true">&#8599;</span></button>
        </form>
        <?php if ($geminiKeySettings['website_key_configured']): ?>
            <form method="post" class="gemini-server-key-remove" data-confirm="Remove the website-managed Gemini server key? Deppy chat will stop unless a higher-priority environment or config key is set."><?= csrf_field() ?><input type="hidden" name="settings_section" value="gemini"><input type="hidden" name="action" value="remove_gemini_server_key"><label>Current school-head password<input type="password" name="current_password" required autocomplete="current-password"></label><button class="research-text-button" type="submit">Remove website-managed key</button></form>
        <?php endif; ?>
    <?php else: ?>
        <div class="research-form-hint">The active key is managed by the deployment environment or protected server configuration. Update it in that secret store; this page cannot replace or reveal it.</div>
    <?php endif; ?>
</section>
