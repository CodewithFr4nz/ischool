<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_research_projects.php';

$user = require_login();
if (!in_array(($user['role'] ?? ''), ['teacher', 'subject_coordinator'], true)) {
    http_response_code(404);
    exit('Proposal not found.');
}

$pdo = db();
$proposalId = filter_var($_GET['proposal'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if (!teacher_research_schema_ready($pdo) || $proposalId < 1) {
    http_response_code(404);
    exit('Proposal not found.');
}

$proposal = teacher_research_get_proposal($pdo, $user, $proposalId);
$canExport = $proposal && ((($user['role'] ?? '') === 'teacher' && (int)$proposal['teacher_id'] === (int)$user['id']) || (($user['role'] ?? '') === 'subject_coordinator' && $proposal['status'] === 'coordinator_review'));
if (!$canExport) {
    http_response_code(404);
    exit('Proposal not found.');
}

$title = trim((string)$proposal['title']) ?: 'Teacher proposal';
$slug = strtolower(trim((string)(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? ''), '-'));
$filename = ($slug !== '' ? $slug : 'teacher-proposal') . '-internal-draft.doc';
$templateType = (string)$proposal['template_type'];
$template = teacher_research_template_definitions()[$templateType] ?? null;
if (!$template) {
    http_response_code(404);
    exit('Proposal template not found.');
}
$status = teacher_research_status_label((string)$proposal['status']);
$content = $proposal['template_content']['sections'] ?? [];
$printMode = (string)($_GET['print'] ?? '') === '1';
$returnToProposalUrl = ($user['role'] ?? '') === 'subject_coordinator'
    ? tab_url('subject_coordinator_dashboard.php?section=research&open_proposal=' . $proposalId . '#selected-research-review')
    : tab_url('teacher_research_projects.php?proposal=' . $proposalId . '&view=detail');
$templateHeading = match ($templateType) {
    'basic_research' => 'A. BASIC RESEARCH PROPOSAL TEMPLATE',
    'action_research' => 'B. ACTION RESEARCH TEMPLATE',
    default => 'INNOVATION PROPOSAL TEMPLATE',
};
$sectionsById = [];
foreach ($template['sections'] as $section) $sectionsById[$section['id']] = $section;
$display = static function ($value) use ($printMode): string {
    $value = trim((string)($value ?? ''));
    if ($value === '') return $printMode ? '&nbsp;' : '<em>Not supplied</em>';
    return nl2br(e($value));
};

if ($printMode) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: inline');
} else {
    header('Content-Type: application/msword; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?= e($title) ?></title>
<style>
@page{size:A4;margin:19mm 17mm 22mm;@bottom-right{content:"Page " counter(page);font:8pt "Times New Roman",serif;color:#444}}
*{box-sizing:border-box}body{margin:0;background:#eef1f4;color:#111;font-family:"Times New Roman",Georgia,serif;font-size:10.5pt;line-height:1.35}.document-sheet{width:210mm;min-height:297mm;margin:20px auto;padding:19mm 17mm 22mm;background:#fff;box-shadow:0 5px 24px rgba(19,37,60,.13)}
h1{margin:8pt 0 13pt;text-align:center;font-size:15pt;font-weight:bold;letter-spacing:.15pt}h2{margin:17pt 0 6pt;font-size:11.5pt;page-break-after:avoid}h3{margin:10pt 0 3pt;font-size:10.5pt;font-style:italic;page-break-after:avoid}.document-meta{margin:0 0 12pt;text-align:center;font-size:9pt}.proposal-title{margin:0 0 10pt;text-align:center;font-size:11pt;font-weight:bold}.regional-running-head{display:none}.regional-footer{display:none}
.field-content{margin:0;white-space:normal;overflow-wrap:anywhere}.narrative-box{min-height:25mm;padding:8pt;border:1px solid #777;overflow-wrap:anywhere}.template-table{width:100%;border-collapse:collapse;table-layout:fixed;margin:5pt 0 12pt;font-size:9.5pt;page-break-inside:auto}.template-table thead{display:table-header-group}.template-table tr{page-break-inside:avoid;page-break-after:auto}.template-table th,.template-table td{height:12mm;padding:5pt 6pt;border:1px solid #777;text-align:left;vertical-align:top;overflow-wrap:anywhere}.template-table th{font-weight:normal}.template-table .row-label{width:27%;font-weight:normal}.template-table .title-cell{height:auto;font-weight:bold}.project-phase-table th{text-align:center;vertical-align:middle}.toolbar{display:flex;justify-content:center;gap:10px;margin:16px auto}.toolbar a,.toolbar button{padding:9px 15px;border:1px solid #334b68;border-radius:5px;background:#fff;color:#183653;font:600 14px Arial,sans-serif;text-decoration:none;cursor:pointer}.toolbar .primary{background:#183653;color:#fff}.screen-note{margin:0 0 15pt;padding:8pt 10pt;border:1px solid #c7d1dc;background:#f7f9fb;font:9pt/1.45 Arial,sans-serif}.process-reminders,.internal-review{font:9pt/1.45 Arial,sans-serif}.regional-process-note{font-size:9pt}.internal-draft-footer{margin-top:15pt;padding-top:5pt;border-top:1px solid #777;text-align:center;font-size:8pt}
@media screen{.print-mode .document-sheet{min-height:297mm}.print-mode .document-main{max-width:210mm;margin:0 auto}}
@media print{html,body{width:auto;margin:0;background:#fff}.document-sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}.toolbar,.screen-only{display:none!important}.regional-running-head{position:fixed;top:-13mm;left:0;right:0;display:block;padding-bottom:4pt;border-bottom:1px solid #222;text-align:center;font-size:8pt;letter-spacing:.3pt}.regional-footer{position:fixed;bottom:-16mm;left:0;right:0;display:block;padding-top:4pt;border-top:1px solid #222;text-align:center;font-size:7.5pt;line-height:1.2}.template-table{page-break-inside:auto}.template-table tr{page-break-inside:avoid}h2,h3{break-after:avoid-page}.narrative-box{break-inside:avoid}.regional-process-note{break-inside:avoid}.internal-draft-footer{margin-top:12pt}}
</style>
</head>
<body class="<?= $printMode ? 'print-mode' : 'word-mode' ?>">
<?php if ($printMode): ?>
<div class="toolbar screen-only"><button class="primary" type="button" onclick="window.print()">Print proposal</button><a href="<?= e(tab_url('teacher_research_proposal_export.php?proposal=' . $proposalId)) ?>">Download editable Word copy</a><a data-return-to-proposal href="<?= e($returnToProposalUrl) ?>">Back to proposal</a></div>
<?php endif; ?>
<main class="document-sheet">
    <?php if ($templateType === 'project_innovation'): ?>
    <div class="regional-running-head">DEPARTMENT OF EDUCATION REGION VIII - EASTERN VISAYAS</div>
    <div class="regional-footer">Address: Government Center, Candahug, Palo, Leyte &nbsp; | &nbsp; Telephone No.: (053) 832-5738<br>Email Address: region8@deped.gov.ph &nbsp; | &nbsp; Website: region8.deped.gov.ph</div>
    <?php endif; ?>
    <div class="document-main">
        <p class="document-meta"><?= e((string)($proposal['school_name'] ?: 'School name not recorded')) ?> · Prepared by <?= e((string)($proposal['teacher_name'] ?? $user['full_name'])) ?> · <?= e($status) ?></p>
        <h1><?= e($templateHeading) ?></h1>
        <?php if ($templateType !== 'project_innovation'): ?><p class="proposal-title"><?= e($title) ?></p><?php endif; ?>
        <p class="screen-note screen-only"><b>Internal draft.</b> Review all facts, references, dates, costs, and attachments. Confirm the latest official requirements before external submission.</p>

        <?php if ($templateType === 'project_innovation'): ?>
            <?php $profile = $content['proponents_profile'] ?? []; $summary = $content['executive_summary']['executive_summary'] ?? ''; $intro = $content['introduction'] ?? []; ?>
            <h2>I. Proponent’s Profile</h2>
            <table class="template-table profile-table"><tbody>
                <tr><th class="row-label">Name:</th><td><?= $display($profile['proponent_names'] ?? '') ?><div class="template-instruction">For an innovation with two or more proponents, attach the terms of reference.</div><?php if (trim((string)($profile['terms_reference'] ?? '')) !== ''): ?><div class="field-content"><?= $display($profile['terms_reference']) ?></div><?php endif; ?></td></tr>
                <tr><th class="row-label">Office/School:</th><td><?= $display($profile['office_school'] ?? '') ?></td></tr>
                <tr><th class="row-label">Office Address:</th><td><?= $display($profile['office_address'] ?? '') ?></td></tr>
                <tr><th class="row-label">Contact Number:</th><td><?= $display($profile['contact_number'] ?? '') ?></td></tr>
                <tr><th class="row-label">DepEd Email Address:</th><td><?= $display($profile['deped_email'] ?? '') ?></td></tr>
            </tbody></table>

            <h2>II. Executive Summary</h2>
            <table class="template-table summary-table"><tbody><tr><th class="title-cell" colspan="2">TITLE: <?= e($title) ?></th></tr><tr><td class="summary-cell" colspan="2"><?= $display($summary) ?></td></tr></tbody></table>

            <h2>III. Introduction</h2>
            <table class="template-table introduction-table"><tbody>
                <?php foreach ($sectionsById['introduction']['fields'] ?? [] as $field): ?>
                    <tr><th class="row-label"><?= e($field['label']) ?></th><td><?= $display($intro[$field['id']] ?? '') ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>

            <h2>IV. Implementation Plan</h2>
            <?php foreach (['planning_phase' => 'Planning Phase', 'implementation_phase' => 'Implementation Phase', 'post_implementation_phase' => 'Post-Implementation Phase'] as $phaseId => $phaseLabel): $phase = $sectionsById[$phaseId]; $phaseValues = $content[$phaseId] ?? []; $phaseRows = is_array($phaseValues['rows'] ?? null) ? $phaseValues['rows'] : []; ?>
                <h3><?= e($phaseLabel) ?></h3>
                <table class="template-table project-phase-table"><thead><tr><?php foreach ($phase['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
                    <?php if ($phaseRows): foreach ($phaseRows as $row): ?><tr><?php foreach ($phase['table']['columns'] as $column): ?><td><?= $display($row[$column['id']] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; else: for ($blank = 0; $blank < 4; $blank++): ?><tr><?php foreach ($phase['table']['columns'] as $column): ?><td>&nbsp;</td><?php endforeach; ?></tr><?php endfor; endif; ?>
                </tbody></table>
            <?php endforeach; ?>

            <?php $funds = $content['fund_sources'] ?? []; $fundRows = is_array($funds['rows'] ?? null) ? $funds['rows'] : []; ?>
            <h2>V. Fund Sources</h2>
            <table class="template-table project-phase-table"><thead><tr><?php foreach ($sectionsById['fund_sources']['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
                <?php if ($fundRows): foreach ($fundRows as $row): ?><tr><?php foreach ($sectionsById['fund_sources']['table']['columns'] as $column): ?><td><?= $display($row[$column['id']] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; else: for ($blank = 0; $blank < 4; $blank++): ?><tr><?php foreach ($sectionsById['fund_sources']['table']['columns'] as $column): ?><td>&nbsp;</td><?php endforeach; ?></tr><?php endfor; endif; ?>
            </tbody></table>
        <?php else: ?>
            <?php foreach ($template['sections'] as $section): $values = $content[$section['id']] ?? []; ?>
                <h2><?= e($section['title']) ?></h2>
                <?php if (!empty($section['fields']) && count($section['fields']) === 1): $field = $section['fields'][0]; ?>
                    <div class="narrative-box"><?= $display($values[$field['id']] ?? '') ?></div>
                <?php elseif (!empty($section['fields'])): ?>
                    <table class="template-table"><tbody><?php foreach ($section['fields'] as $field): ?><tr><th class="row-label"><?= e($field['label']) ?></th><td><?= $display($values[$field['id']] ?? '') ?></td></tr><?php endforeach; ?></tbody></table>
                <?php endif; ?>
                <?php if (isset($section['table'])): $rows = is_array($values['rows'] ?? null) ? $values['rows'] : []; ?>
                    <table class="template-table"><thead><tr><?php foreach ($section['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
                    <?php if ($rows): foreach ($rows as $row): ?><tr><?php foreach ($section['table']['columns'] as $column): ?><td><?= $display($row[$column['id']] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; else: for ($blank = 0; $blank < 4; $blank++): ?><tr><?php foreach ($section['table']['columns'] as $column): ?><td>&nbsp;</td><?php endforeach; ?></tr><?php endfor; endif; ?>
                    </tbody></table>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($templateType === 'project_innovation'): ?>
            <section class="process-reminders screen-only"><h2>Region VIII Process Reminders</h2><p>In accordance with Regional Memorandum No. 761, s. 2026, attach the Anti-Plagiarism Declaration (Annex B) and Absence of Conflict of Interest Declaration (Annex C). Route the proposal through the Schools Division Office’s designated Secretariat before Innovation Review Committee evaluation. Endorsement requires the memorandum’s minimum 75% rating and prescribed requirements; authorized reviewers make that decision.</p></section>
        <?php endif; ?>

        <section class="internal-review screen-only"><h2>School Review and Supporting Attachments</h2><p><b>Review note:</b> <?= $display($proposal['review_comment']) ?></p><p><b>Supporting files:</b> <?php if (!empty($proposal['files'])): ?><?php foreach ($proposal['files'] as $fileIndex => $file): ?><?= $fileIndex > 0 ? '; ' : '' ?><?= e((string)$file['title']) ?> (<?= e((string)$file['original_filename']) ?>)<?php endforeach; ?><?php else: ?>None listed.<?php endif; ?></p></section>
        <p class="internal-draft-footer">iSchool internal draft · AI-assisted text, if used, remains unapproved and must be checked against verified evidence and the current official template.</p>
    </div>
</main>
<script>
document.querySelector('[data-return-to-proposal]')?.addEventListener('click', (event) => {
    const link = event.currentTarget;
    try {
        if (!window.opener || window.opener.closed || window.opener.location.origin !== window.location.origin) return;
        window.opener.location.href = link.href;
        event.preventDefault();
        window.close();
    } catch { /* Fall back to the link when the browser blocks opener access. */ }
});
</script>
</body>
</html>
