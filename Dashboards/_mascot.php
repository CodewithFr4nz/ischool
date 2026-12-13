<?php
/** Role-aware Deppy helper for the iSchool dashboard workspaces. */
function render_deped_mascot_assistant(array $me, string $slot = ''): void
{
    $roleKey = (string)($me['role'] ?? '');
    $roleLabels = [
        'learner' => 'Learner',
        'teacher' => 'Teacher',
        'school_head' => 'School Head',
        'subject_coordinator' => 'Subject Coordinator',
    ];
    $roleLabel = $roleLabels[$roleKey] ?? 'User';
    ?>
    <div id="deped-mascot-helper" class="deped-mascot-helper" data-role="<?= e($roleKey) ?>" data-role-label="<?= e($roleLabel) ?>" data-tab-id="<?= e($slot !== '' ? $slot : current_tab_id()) ?>" data-ai-url="<?= e(tab_url('Dashboards/api/mascot_ai.php')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-ai-enabled="<?= app_gemini_api_key() !== '' ? '1' : '0' ?>">
      <button class="deped-mascot-launcher" type="button" aria-label="Need help? Open Deppy" aria-expanded="false" aria-controls="deped-mascot-panel">
        <span class="deped-mascot-help-icon" aria-hidden="true">?</span>
        <span data-launcher-label>Need Help?</span>
      </button>
      <div class="deped-mascot-character" aria-hidden="true">
        <img data-mascot-image src="assets/images/depedmascot-idle.png" alt="" width="1122" height="1402">
      </div>
      <section id="deped-mascot-panel" class="deped-mascot-panel" role="dialog" aria-modal="false" aria-labelledby="deped-mascot-title" hidden>
        <header class="deped-mascot-header">
          <span class="deped-mascot-avatar"><img data-mascot-image src="assets/images/depedmascot-idle.png" alt="" width="1122" height="1402"></span>
          <span class="deped-mascot-heading"><small>DEPPY</small><strong id="deped-mascot-title">How can I help?</strong><span data-mascot-role><?= e($roleLabel) ?> dashboard</span></span>
          <button class="deped-mascot-close" type="button" aria-label="Close Deppy">×</button>
        </header>
        <div class="deped-mascot-tabs" role="tablist" aria-label="Help options">
          <button type="button" role="tab" id="deped-tab-faq" aria-controls="deped-view-faq" aria-selected="true" data-mascot-tab="faq">FAQs</button>
          <button type="button" role="tab" id="deped-tab-tour" aria-controls="deped-view-tour" aria-selected="false" data-mascot-tab="tour">Dashboard tour</button>
          <button type="button" role="tab" id="deped-tab-ai" aria-controls="deped-view-ai" aria-selected="false" data-mascot-tab="ai">Ask Deppy</button>
        </div>
        <div class="deped-mascot-view" id="deped-view-faq" role="tabpanel" aria-labelledby="deped-tab-faq" data-mascot-view="faq">
          <label class="deped-mascot-search-label" for="deped-mascot-search">Find an answer</label>
          <input class="deped-mascot-search" id="deped-mascot-search" type="search" placeholder="Search a question…" autocomplete="off">
          <div class="deped-mascot-questions" data-mascot-questions></div>
          <div class="deped-mascot-answer" role="status" aria-live="polite">
            <span data-mascot-answer-text>Choose a question to see a quick answer, or ask Deppy below.</span>
            <form class="deped-mascot-faq-ask" data-mascot-faq-form>
              <label class="deped-mascot-sr-only" for="deped-mascot-faq-input">Ask Deppy a question not listed above</label>
              <input class="deped-mascot-faq-input" id="deped-mascot-faq-input" data-mascot-faq-input type="text" maxlength="900" placeholder="Ask in Cebuano, English, or Filipino…" autocomplete="off" required>
              <button class="deped-mascot-faq-ask-button" type="submit" data-mascot-faq-ask-button>Ask Deppy</button>
            </form>
          </div>
        </div>
        <div class="deped-mascot-view" id="deped-view-tour" role="tabpanel" aria-labelledby="deped-tab-tour" data-mascot-view="tour" hidden>
          <div class="deped-mascot-tour-count" data-tour-count>Dashboard tour</div>
          <h3 data-tour-title>Welcome to your dashboard</h3>
          <p data-tour-copy>Take a short tour of the tools available to your role.</p>
          <div class="deped-mascot-tour-actions">
            <button type="button" class="deped-mascot-secondary" data-tour-back>Back</button>
            <button type="button" class="deped-mascot-primary" data-tour-next>Start tour</button>
          </div>
          <button type="button" class="deped-mascot-tour-close" data-tour-close hidden>Close tour</button>
        </div>
        <div class="deped-mascot-view deped-mascot-ai-view" id="deped-view-ai" role="tabpanel" aria-labelledby="deped-tab-ai" data-mascot-view="ai" hidden>
          <div class="deped-mascot-chat" data-mascot-chat role="log" aria-live="polite" aria-relevant="additions">
            <div class="deped-mascot-chat-message assistant">Hi! I’m Deppy. I can explain your dashboard tools in Cebuano, English, or Filipino/Tagalog. What would you like to know?</div>
          </div>
          <p class="deped-mascot-ai-privacy">Your question is sent to Google Gemini. Free-tier requests may be used by Google to improve its products. Do not include learner names, LRNs, scores, passwords, or other private information.</p>
          <p class="deped-mascot-ai-status" data-mascot-ai-status role="status" aria-live="polite"></p>
          <form class="deped-mascot-ai-form" data-mascot-ai-form>
            <label class="deped-mascot-search-label" for="deped-mascot-ai-input">Your question</label>
            <textarea class="deped-mascot-ai-input" id="deped-mascot-ai-input" data-mascot-ai-input rows="2" maxlength="900" placeholder="Ask a question about using the system…" required></textarea>
            <button type="submit" class="deped-mascot-primary" data-mascot-ai-send>Send question</button>
          </form>
        </div>
        <div class="deped-mascot-footnote">Quick guidance for your <?= e(mb_strtolower($roleLabel)) ?> workspace.</div>
      </section>
    </div>
    <?php
}
