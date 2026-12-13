<div class="teacher-workspace school-head-workspace">
    <aside class="tool-sidebar school-head-sidebar" id="school-head-sidebar">
        <button class="teacher-sidebar-toggle" type="button" data-teacher-sidebar-toggle aria-controls="school-head-sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="sidebar-profile school-head-profile">
            <?php include __DIR__ . '/profile_photo_picker.php'; ?>
            <div class="sidebar-profile-details">
                <b><?= e($user['full_name']) ?></b><small>School Head</small>
                <span class="sidebar-online school-head-online"><i aria-hidden="true"></i>Online</span>
            </div>
        </div>
        <nav class="tool-sidebar-nav" aria-label="School head dashboard navigation">
            <p class="eyebrow">OVERVIEW</p>
            <a class="tool-nav-item dashboard-nav-item<?= $activeSchoolHeadPage === 'overview' ? ' active' : '' ?>" href="<?= e(tab_url('dashboard.php')) ?>"<?= $activeSchoolHeadPage === 'overview' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M9.5 20v-6h5v6"/></svg></span>Dashboard
            </a>
            <p class="eyebrow">SCHOOL MANAGEMENT</p>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'password-resets' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['password-resets']['file'])) ?>"<?= $activeSchoolHeadPage === 'password-resets' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 20v-1.5a5 5 0 0 0-10 0V20M11 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM18 8v6M15 11h6"/></svg></span>Staff accounts
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'gate-guards' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['gate-guards']['file'])) ?>"<?= $activeSchoolHeadPage === 'gate-guards' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20h16M6 20V8h12v12M9 8V5l3-2 3 2v3M9 12h6m-6 4h6"/><circle cx="12" cy="6" r="1"/></svg></span>Gate guard accounts
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'lesson-plans' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['lesson-plans']['file'])) ?>"<?= $activeSchoolHeadPage === 'lesson-plans' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/><path d="m8 8 1.4 1.4L12 7"/></svg></span>Lesson plan approvals
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'teaching-progress' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['teaching-progress']['file'])) ?>"<?= $activeSchoolHeadPage === 'teaching-progress' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6 16V8m4 8V4m4 12v-5m4 5V7"/><path d="m4 7 5-3 4 7 6-4"/></svg></span>Teaching progress
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'research-proposals' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['research-proposals']['file'])) ?>"<?= $activeSchoolHeadPage === 'research-proposals' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4V21H6zM14 3.5v4h4M9 12h6M9 16h6"/><path d="m8 8 1.5 1.5L12 7"/></svg></span>Proposal review
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'document-submissions' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['document-submissions']['file'])) ?>"<?= $activeSchoolHeadPage === 'document-submissions' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M14 17h6m-3-3 3 3-3 3"/></svg></span>Document Submissions
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'teacher-programs' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['teacher-programs']['file'])) ?>"<?= $activeSchoolHeadPage === 'teacher-programs' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 2v4m8-4v4M3 9h18M7 13h3m4 0h3m-10 4h3m4 0h3"/></svg></span>Teacher program review
            </a>
            <p class="eyebrow">SCHOOL REPORTS</p>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'sf4' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['sf4']['file'])) ?>"<?= $activeSchoolHeadPage === 'sf4' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="4" width="17" height="17" rx="2"/><path d="M7.5 2.5v3m9-3v3M3.5 9h17M7 13h3m-3 4h3m4-4h3m-3 4h3"/></svg></span>SF4 consolidation
            </a>
            <p class="eyebrow">FINANCE</p>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'allocation' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['allocation']['file'])) ?>"<?= $activeSchoolHeadPage === 'allocation' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6 16V8m4 8V4m4 12v-5m4 5V7"/><path d="m4 7 5-3 4 7 6-4"/></svg></span>Budget allocation
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'add-budget' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['add-budget']['file'])) ?>"<?= $activeSchoolHeadPage === 'add-budget' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 4v16M4 12h16"/></svg></span>Add a budget
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'record-expense' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['record-expense']['file'])) ?>"<?= $activeSchoolHeadPage === 'record-expense' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4m8-4v4M4 9h16M8 13h8"/></svg></span>Record an expense
            </a>
            <a class="tool-nav-item<?= $activeSchoolHeadPage === 'budget-records' ? ' active' : '' ?>" href="<?= e(tab_url($schoolHeadPages['budget-records']['file'])) ?>"<?= $activeSchoolHeadPage === 'budget-records' ? ' aria-current="page"' : '' ?>>
                <span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h8"/></svg></span>Budget records
            </a>
        </nav>
    </aside>

    <div class="teacher-main school-head-main" id="school-head-overview">
        <?php if (!in_array($activeSchoolHeadPage, ['overview', 'document-submissions'], true)): $schoolHeadPageMeta = $schoolHeadPages[$activeSchoolHeadPage]; ?>
            <div class="teacher-tool-page-heading school-head-page-heading">
                <p class="eyebrow"><?= e($schoolHeadPageMeta['eyebrow']) ?></p>
                <h2><?= e($schoolHeadPageMeta['title']) ?></h2>
                <p><?= e($schoolHeadPageMeta['description']) ?></p>
            </div>
        <?php endif; ?>

        <?php if ($activeSchoolHeadPage === 'overview'): ?>
            <?php $schoolHeadTopicProgress = teacher_topic_progress_school_summary($pdo, (string)($user['school_id'] ?? '')); ?>
            <div class="head-grid school-head-overview-grid">
                <section class="dash-panel budget-overview" data-mascot-tour="school-head-budget">
                    <div class="panel-heading"><div><p class="eyebrow">FINANCIAL OVERVIEW</p><h2>Budget allocation</h2></div><a class="panel-count" href="<?= e(tab_url($schoolHeadPages['allocation']['file'])) ?>">View details &#8599;</a></div>
                    <?php if (!$allocationRows): ?><div class="empty-state"><span class="empty-state-icon">&#9676;</span><b>No allocations recorded</b><p>Add categories to organize the school budget.</p></div><?php else: ?>
                        <div class="allocation-list"><?php foreach (array_slice($allocationRows, 0, 5) as $allocation): ?><div class="allocation-row"><div class="allocation-info"><b><?= e($allocation['category']) ?></b><span><?= e(format_money($allocation['total'])) ?></span></div><div class="allocation-track"><span style="width: <?= e((string)max(5, ((float)$allocation['total'] / $allocationTop) * 100)) ?>%"></span></div></div><?php endforeach; ?></div>
                    <?php endif; ?>
                    <div class="budget-meter"><div><span>Recorded expenses</span><b><?= number_format($usage, 1) ?>%</b></div><div class="progress-track"><span style="width: <?= e((string)$usage) ?>%"></span></div><small><?= e(format_money($spentTotal)) ?> used of <?= e(format_money($budgetTotal)) ?></small></div>
                </section>
                <section class="dash-panel topic-progress-school-summary" aria-labelledby="school-topic-progress-title">
                    <div class="panel-heading"><div><p class="eyebrow">TEACHING COVERAGE</p><h2 id="school-topic-progress-title">Topic progress by teacher</h2><p>Approved lesson plans only</p></div><a class="panel-count" href="<?= e(tab_url($schoolHeadPages['teaching-progress']['file'])) ?>">View all &#8599;</a></div>
                    <?php if (empty($schoolHeadTopicProgress['ready'])): ?><div class="inline-hint"><b>Topic progress is unavailable.</b><p>Set a school ID on this account and apply <code>database/migrate_teacher_topic_progress.sql</code> and <code>database/migrate_lesson_plan_approval_workflow.sql</code>.</p></div><?php elseif (!$schoolHeadTopicProgress['teachers']): ?><div class="empty-state compact-empty"><b>No active teachers found</b><p>Teacher coverage will appear here when approved lesson plans are available.</p></div><?php else: ?><div class="school-topic-progress-list"><?php foreach (array_slice($schoolHeadTopicProgress['teachers'], 0, 5) as $teacher): ?><a class="school-topic-progress-row" href="<?= e(tab_url($schoolHeadPages['teaching-progress']['file'] . '?teacher_id=' . (int)$teacher['teacher_id'])) ?>"><span><b><?= e($teacher['teacher_name']) ?></b><small><?= $teacher['total_topics'] ? (int)$teacher['discussed_topics'] . ' of ' . (int)$teacher['total_topics'] . ' topics discussed' : 'No topics tracked yet' ?></small></span><?php if ($teacher['percent'] === null): ?><em>No topics yet</em><?php else: ?><strong><?= e(number_format((float)$teacher['percent'], 0)) ?>%</strong><?php endif; ?></a><?php if ($teacher['percent'] !== null): ?><div class="school-topic-progress-track"><span style="width: <?= e((string)$teacher['percent']) ?>%"></span></div><?php endif; ?><?php endforeach; ?></div><?php endif; ?>
                </section>
            </div>

        <?php elseif ($activeSchoolHeadPage === 'password-resets'): ?>
            <?php require __DIR__ . '/school_head_password_reset_view.php'; ?>

        <?php elseif ($activeSchoolHeadPage === 'gate-guards'): ?>
            <?php
            $gateGuards = [];
            $schoolHeadSchoolId = trim((string)($user['school_id'] ?? ''));
            if ($schoolHeadSchoolId !== '') {
                $guardListQuery = $pdo->prepare("SELECT id, full_name, email, status, created_at FROM users WHERE school_id = ? AND role = 'gate_guard' ORDER BY status = 'active' DESC, full_name");
                $guardListQuery->execute([$schoolHeadSchoolId]);
                $gateGuards = $guardListQuery->fetchAll();
            }
            ?>
            <section class="dash-panel school-head-page-panel" aria-labelledby="gate-guard-accounts-title">
                <div class="panel-heading"><div><p class="eyebrow">LIMITED SCHOOL ACCESS</p><h2 id="gate-guard-accounts-title">Gate guard accounts</h2></div><span class="panel-count"><?= count(array_filter($gateGuards, static fn($guard) => $guard['status'] === 'active')) ?> active</span></div>
                <?php if ($schoolHeadSchoolId === ''): ?><div class="qr-migration-note"><b>Add the school ID to this school-head account first.</b><p>Guard access is limited to the school ID attached to the school-head account.</p></div><?php else: ?>
                    <p class="qr-setup-note">Guard accounts can scan and review today’s school arrivals for <?= e((string)($user['school_name'] ?? 'this school')) ?>. They cannot search learner records or view guardian contacts.</p>
                    <form method="post" class="qr-school-head-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_gate_guard"><label>Guard’s full name<input name="full_name" maxlength="120" required autocomplete="name"></label><label>Staff email<input name="email" type="email" maxlength="190" required autocomplete="email"></label><label class="qr-form-wide">Initial password<input name="password" type="password" minlength="10" maxlength="200" required autocomplete="new-password"></label><div class="qr-form-wide"><button class="button button-primary" type="submit">Create guard account</button></div></form>
                    <div class="qr-account-list" aria-label="Guard accounts"><?php if (!$gateGuards): ?><div class="empty-state compact-empty"><b>No gate guard accounts yet</b><p>Create an account for each authorized gate scanner.</p></div><?php else: ?><?php foreach ($gateGuards as $guard): ?><article class="qr-account-row"><div><b><?= e($guard['full_name']) ?></b><small><?= e($guard['email']) ?> · Created <?= e(date('M j, Y', strtotime((string)$guard['created_at']))) ?></small></div><span class="qr-account-status<?= $guard['status'] === 'active' ? '' : ' inactive' ?>"><?= e(ucfirst((string)$guard['status'])) ?></span><?php if ($guard['status'] === 'active'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="deactivate_gate_guard"><input type="hidden" name="guard_user_id" value="<?= (int)$guard['id'] ?>"><button type="submit">Suspend access</button></form><?php endif; ?></article><?php endforeach; ?><?php endif; ?></div>
                <?php endif; ?>
            </section>

        <?php elseif ($activeSchoolHeadPage === 'announcements'): ?>
            <?php require __DIR__ . '/../views/school-head/school_head_announcements_view.php'; ?>

        <?php elseif ($activeSchoolHeadPage === 'lesson-plans'): ?>
            <?php require __DIR__ . '/school_head_lesson_plans_view.php'; ?>
        <?php elseif ($activeSchoolHeadPage === 'teaching-progress'): ?>
            <?php require __DIR__ . '/school_head_topic_progress_view.php'; ?>
        <?php elseif ($activeSchoolHeadPage === 'research-proposals'): ?>
            <?php require __DIR__ . '/teacher_research_school_head_view.php'; ?>
        <?php elseif ($activeSchoolHeadPage === 'document-submissions'): ?>
            <?php require __DIR__ . '/school_work_document_inbox_view.php'; ?>
        <?php elseif ($activeSchoolHeadPage === 'allocation'): ?>
            <div class="head-grid school-head-overview-grid school-head-detail-grid">
                <section class="dash-panel budget-overview" aria-labelledby="school-head-allocation-title">
                    <div class="panel-heading"><div><p class="eyebrow">FINANCIAL OVERVIEW</p><h2 id="school-head-allocation-title">Budget allocation</h2></div><span class="panel-count"><?= count($allocationRows) ?> categories</span></div>
                    <?php if (!$allocationRows): ?><div class="empty-state"><span class="empty-state-icon">&#9676;</span><b>No allocations recorded</b><p>Choose a budget and add categories to assign funds.</p></div><?php else: ?><div class="allocation-list"><?php foreach ($allocationRows as $allocation): ?><div class="allocation-row"><div class="allocation-info"><b><?= e($allocation['category']) ?></b><span><?= e(format_money($allocation['total'])) ?></span></div><div class="allocation-track"><span style="width: <?= e((string)max(5, ((float)$allocation['total'] / $allocationTop) * 100)) ?>%"></span></div></div><?php endforeach; ?></div><?php endif; ?>
                    <div class="budget-meter"><div><span>Recorded expenses</span><b><?= number_format($usage, 1) ?>%</b></div><div class="progress-track"><span style="width: <?= e((string)$usage) ?>%"></span></div><small><?= e(format_money($spentTotal)) ?> used of <?= e(format_money($budgetTotal)) ?></small></div>
                </section>
                <section class="dash-panel form-panel" id="allocate-funds"><div class="panel-heading"><div><p class="eyebrow">PLAN WHERE IT GOES</p><h2>Allocate funds</h2></div></div>
                    <?php if (!$budgets): ?><div class="inline-hint">Create a budget before assigning allocations.</div><?php endif; ?>
                    <form method="post" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_allocation"><label>Budget<select name="budget_id" required <?= !$budgets ? 'disabled' : '' ?>><option value="">Choose a budget</option><?php foreach ($budgets as $budget): ?><option value="<?= (int)$budget['id'] ?>"><?= e($budget['title'] . ' Â· ' . $budget['school_year']) ?></option><?php endforeach; ?></select></label><div class="form-row"><label>Category<input name="category" required maxlength="120" placeholder="e.g. Learning materials"></label><label>Amount<input name="amount" type="number" min="0.01" step="0.01" required placeholder="0.00"></label></div><label>Notes <span class="optional">Optional</span><input name="notes" maxlength="255" placeholder="Add context for this allocation"></label><button class="button button-primary" type="submit" <?= !$budgets ? 'disabled' : '' ?>>Save allocation <span>&#8599;</span></button></form>
                </section>
            </div>

        <?php elseif ($activeSchoolHeadPage === 'add-budget'): ?>
            <section class="dash-panel form-panel school-head-page-panel" id="add-budget"><div class="panel-heading"><div><p class="eyebrow">SET THE YEAR IN CONTEXT</p><h2>Add a school budget</h2></div></div>
                <form method="post" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_budget"><label>Budget name<input name="title" required maxlength="180" placeholder="e.g. School operating budget"></label><div class="form-row"><label>School year<input name="school_year" required placeholder="2026-2027" pattern="\d{4}(-\d{4})?"></label><label>Total amount<input name="amount" type="number" min="0.01" step="0.01" required placeholder="0.00"></label></div><label>Funding source <span class="optional">Optional</span><input name="funding_source" maxlength="120" placeholder="e.g. School fund"></label><button class="button button-primary" type="submit">Add budget <span>&#8599;</span></button></form>
            </section>

        <?php elseif ($activeSchoolHeadPage === 'record-expense'): ?>
            <section class="dash-panel form-panel school-head-page-panel" id="record-expense"><div class="panel-heading"><div><p class="eyebrow">KEEP A CLEAR RECORD</p><h2>Record an expense</h2></div></div>
                <?php if (!$budgets): ?><div class="inline-hint">Create a budget before recording expenses.</div><?php endif; ?>
                <form method="post" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_expense"><label>Budget<select name="budget_id" required <?= !$budgets ? 'disabled' : '' ?>><option value="">Choose a budget</option><?php foreach ($budgets as $budget): ?><option value="<?= (int)$budget['id'] ?>"><?= e($budget['title'] . ' Â· ' . $budget['school_year']) ?></option><?php endforeach; ?></select></label><div class="form-row"><label>Category<input name="category" required maxlength="120" placeholder="e.g. Supplies"></label><label>Amount<input name="amount" type="number" min="0.01" step="0.01" required placeholder="0.00"></label></div><div class="form-row"><label>Description<input name="description" required maxlength="255" placeholder="What was purchased or paid?"></label><label>Date<input name="expense_date" type="date" required value="<?= e($today) ?>"></label></div><button class="button button-primary" type="submit" <?= !$budgets ? 'disabled' : '' ?>>Save expense <span>&#8599;</span></button></form>
            </section>

        <?php elseif ($activeSchoolHeadPage === 'budget-records'): ?>
            <div class="school-head-records-grid school-head-records-page-grid">
                <section class="dash-panel school-head-budget-records" id="budget-records"><div class="panel-heading"><div><p class="eyebrow">SCHOOL YEAR SNAPSHOT</p><h2>Budgets in view</h2></div><span class="panel-count"><?= count($budgets) ?> budgets</span></div>
                    <?php if (!$budgets): ?><div class="empty-state"><span class="empty-state-icon">&#8369;</span><b>Your budget overview starts here</b><p>Add a budget to begin tracking allocations and expenses.</p></div><?php else: ?><div class="budget-list"><?php foreach ($budgets as $budget): $spentPercent = (float)$budget['amount'] > 0 ? min(100, ((float)$budget['spent'] / (float)$budget['amount']) * 100) : 0; ?><article class="budget-row"><div class="budget-row-top"><span class="budget-icon">&#8369;</span><div class="budget-title"><b><?= e($budget['title']) ?></b><small><?= e($budget['school_year']) ?><?= $budget['funding_source'] ? ' Â· ' . e($budget['funding_source']) : '' ?></small></div><div class="budget-numbers"><b><?= e(format_money($budget['amount'])) ?></b><small><?= e(format_money($budget['spent'])) ?> spent</small></div></div><div class="budget-progress"><span style="width: <?= e((string)$spentPercent) ?>%"></span></div><div class="budget-row-foot"><span><?= e(format_money($budget['allocations'])) ?> allocated across categories</span><span><?= number_format($spentPercent, 1) ?>% used</span></div></article><?php endforeach; ?></div><?php endif; ?>
                </section>
                <section class="dash-panel expense-panel" id="expenses"><div class="panel-heading"><div><p class="eyebrow">MOST RECENT ACTIVITY</p><h2>Expense tracking</h2></div><span class="panel-count"><?= count($expenses) ?> recent</span></div>
                    <?php if (!$expenses): ?><div class="empty-state"><span class="empty-state-icon">&#8600;</span><b>No expenses recorded yet</b><p>Recorded expenses will be summarized here.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Expense</th><th>Budget</th><th>Date</th><th>Amount</th></tr></thead><tbody><?php foreach ($expenses as $expense): ?><tr><td><b><?= e($expense['description']) ?></b><small class="table-subtitle"><?= e($expense['category']) ?></small></td><td><?= e($expense['budget_title']) ?></td><td><?= e(date('M j, Y', strtotime($expense['expense_date']))) ?></td><td><b><?= e(format_money($expense['amount'])) ?></b></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                </section>
            </div>
        <?php elseif ($activeSchoolHeadPage === 'teacher-programs'): ?>
            <?php require __DIR__ . '/school_head_teacher_programs_view.php'; ?>
        <?php elseif ($activeSchoolHeadPage === 'sf4'): ?>
            <?php require __DIR__ . '/school_head_sf4_view.php'; ?>
        <?php endif; ?>
    </div>
</div>
