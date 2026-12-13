<?php if ($sf1CredentialToken !== '' && is_array($sf1CredentialEntry)): ?>
    <?php if (!empty($sf1CredentialEntry['credentials'])): ?>
        <div class="sf1-credential-box sf1-credential-box-page">
            <b>Download the learner sign-in details</b>
            <p>The CSV contains new learners’ LRNs and default passwords. Share it privately. This one-time download expires in 30 minutes.</p>
            <a class="button button-primary" href="<?= e(tab_url($dashboardRoute . '?download_sf1_credentials=' . $sf1CredentialToken)) ?>">Download learner sign-in details <span aria-hidden="true">&#8595;</span></a>
        </div>
    <?php endif; ?>

    <?php $qrCardsToPrint = is_array($sf1CredentialEntry['qr_cards'] ?? null) ? $sf1CredentialEntry['qr_cards'] : []; ?>
    <?php if ($qrCardsToPrint): ?>
        <dialog class="qr-issue-dialog" data-qr-cards-dialog aria-labelledby="qr-issue-cards-title" aria-describedby="qr-issue-cards-description">
            <section class="qr-issue-cards">
                <div class="qr-issue-cards-head">
                    <div>
                        <p class="eyebrow">LEARNER ID CARDS</p>
                        <h3 id="qr-issue-cards-title"><?= count($qrCardsToPrint) ?> learner QR card<?= count($qrCardsToPrint) === 1 ? '' : 's' ?> ready</h3>
                        <p id="qr-issue-cards-description">These QR cards stay active until reissued. You can view a learner’s current card anytime in Student details.</p>
                    </div>
                    <div class="qr-issue-cards-actions">
                        <button class="button button-primary" type="button" data-qr-print>Print QR cards</button>
                        <button class="qr-issue-dialog-close" type="button" data-qr-cards-close aria-label="Close QR card preview">&times;</button>
                    </div>
                </div>
                <div class="qr-card-grid">
                    <?php foreach ($qrCardsToPrint as $qrCard): ?>
                        <article class="qr-learner-card" data-qr-card-token="<?= e((string)$qrCard['qr_token']) ?>">
                            <canvas width="180" height="180" aria-label="QR code for <?= e($qrCard['full_name']) ?>"></canvas>
                            <span class="qr-learner-card-copy">
                                <b><?= e($qrCard['full_name']) ?></b>
                                <small><?= e(trim((string)($qrCard['grade_level'] ?? 'Grade not set') . ' · ' . (string)($qrCard['section'] ?? 'Section not set'))) ?></small>
                                <em>LEARNER ID · QR ATTENDANCE</em>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        </dialog>
    <?php endif; ?>
<?php endif; ?>
