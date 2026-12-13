<?php if (!$staffAnnouncementsReady): ?>
    <section class="dash-panel staff-announcement-setup">
        <span class="staff-announcement-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17"/></svg></span>
        <div><h2>Announcement setup required</h2><p>Import <code>database/migrate_staff_announcements.sql</code> into <code>ischool_portal</code>. New school head announcements will then appear in each active teacher and subject coordinator’s notification inbox.</p></div>
    </section>
<?php else: ?>
    <div class="school-head-announcement-grid">
        <section class="dash-panel school-head-announcement-compose" aria-labelledby="school-head-announcement-compose-title">
            <div class="panel-heading"><div><p class="eyebrow">SEND A SCHOOL UPDATE</p><h2 id="school-head-announcement-compose-title">New announcement</h2><p>All active teachers and subject coordinators will receive it.</p></div><span class="staff-announcement-compose-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17"/></svg></span></div>
            <form method="post" class="tool-form staff-announcement-compose-form"><?= csrf_field() ?><input type="hidden" name="action" value="publish_staff_announcement">
                <label for="school-announcement-title">Announcement title<input id="school-announcement-title" name="title" maxlength="180" required placeholder="e.g. Updated submission schedule"></label>
                <label for="school-announcement-body">Message<textarea id="school-announcement-body" name="body" maxlength="5000" rows="7" required placeholder="Write the update for teachers and subject coordinators..."></textarea></label>
                <div class="staff-announcement-form-footer"><small>Up to 5,000 characters. Learner accounts are not included.</small><button class="button button-primary" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.5 18-3.6-7.9L2 9.5 21 3Z"/><path d="M10 13.1 21 3"/></svg>Publish announcement</button></div>
            </form>
        </section>
        <section class="dash-panel school-head-announcement-history" aria-labelledby="school-head-announcement-history-title">
            <div class="panel-heading"><div><p class="eyebrow">SENT UPDATES</p><h2 id="school-head-announcement-history-title">Announcement history</h2></div><span class="panel-count"><?= count($schoolHeadAnnouncements) ?> total</span></div>
            <?php if (!$schoolHeadAnnouncements): ?><div class="empty-state"><span class="empty-state-icon"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17"/></svg></span><b>No announcements yet</b><p>Your school updates will be listed here after you publish them.</p></div><?php else: ?>
                <div class="school-head-announcement-list"><?php foreach ($schoolHeadAnnouncements as $announcement): ?><article class="school-head-announcement-item"><div class="school-head-announcement-item-head"><div><h3><?= e($announcement['title']) ?></h3><small><?= e(date('M j, Y · g:i A', strtotime($announcement['published_at']))) ?> · <?= e($announcement['author_name']) ?></small></div><span class="school-head-announcement-delivery"><?= (int)$announcement['recipient_count'] ?> delivered</span></div><p><?= nl2br(e((string)$announcement['body'])) ?></p><small class="school-head-announcement-read-count"><?= max(0, (int)$announcement['recipient_count'] - (int)$announcement['unread_count']) ?> read · <?= (int)$announcement['unread_count'] ?> unread</small></article><?php endforeach; ?></div>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
