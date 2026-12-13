<?php
$assessmentWorkspaceSection = 'assessment';
$assessmentWorkspaceTosOptions = [];
$assessmentWorkspaceSelectedTosId = max(0, (int)($_GET['tos_id'] ?? 0));
$assessmentWorkspacePane = (string)($_GET['library'] ?? '') === '1' && empty($_GET['assessment_id']) ? 'library' : 'builder';
if (teacher_term_tos_schema_ready($pdo)) {
    $assessmentWorkspaceTosQuery = $pdo->prepare('SELECT id, tos_json FROM teacher_term_tos WHERE teacher_id = ? ORDER BY updated_at DESC, id DESC');
    $assessmentWorkspaceTosQuery->execute([(int)$user['id']]);
    foreach ($assessmentWorkspaceTosQuery->fetchAll() as $tosRow) {
        $tosData = json_decode((string)$tosRow['tos_json'], true);
        if (!is_array($tosData)) continue;
        $questionDrafts = [];
        foreach (array_slice(is_array($tosData['questions'] ?? null) ? $tosData['questions'] : [], 0, 300) as $questionDraft) {
            if (!is_array($questionDraft)) continue;
            $questionPrompt = trim((string)($questionDraft['question'] ?? ''));
            if ($questionPrompt === '') continue;
            $rawChoices = is_array($questionDraft['options'] ?? null) ? $questionDraft['options'] : [];
            $choices = [];
            foreach (['A', 'B', 'C', 'D'] as $choiceIndex => $choiceLetter) {
                $choice = trim((string)($rawChoices[$choiceIndex] ?? $rawChoices[$choiceLetter] ?? ''));
                if ($choice !== '') $choices[] = $choice;
            }
            $correctOption = strtoupper(trim((string)($questionDraft['correctOption'] ?? '')));
            $correctIndex = array_search($correctOption, ['A', 'B', 'C', 'D'], true);
            $answer = $correctIndex !== false ? trim((string)($rawChoices[$correctIndex] ?? $rawChoices[$correctOption] ?? '')) : trim((string)($questionDraft['answer'] ?? ''));
            $questionDrafts[] = [
                'question' => $questionPrompt,
                'answer' => $answer,
                'item_type' => trim((string)($questionDraft['itemType'] ?? '')),
                'choices' => $choices,
                'cognitive_level' => trim((string)($questionDraft['cognitiveLevel'] ?? '')),
            ];
        }
        $assessmentWorkspaceTosOptions[] = [
            'id' => (int)$tosRow['id'],
            'title' => trim((string)($tosData['testTitle'] ?? 'Untitled TOS')),
            'term' => trim((string)($tosData['quarter'] ?? 'Term')),
            'school_year' => trim((string)($tosData['schoolYear'] ?? '')),
            'lesson_plan_ids' => array_values(array_map('intval', is_array($tosData['lessonPlanIds'] ?? null) ? $tosData['lessonPlanIds'] : [])),
            'question_drafts' => $questionDrafts,
            'payload' => array_intersect_key($tosData, array_flip(['testTitle', 'totalItems', 'quarter', 'schoolYear', 'learningArea', 'gradeLevel', 'competencies', 'domains', 'testParts', 'language', 'instructions', 'questions'])),
        ];
    }
}
$assessmentWorkspaceEditId = max(0, (int)($_GET['assessment_id'] ?? 0));
$assessmentWorkspaceEdit = null;
if ($assessmentWorkspaceEditId > 0) {
    foreach ($assessments as $assessmentRow) {
        if ((int)$assessmentRow['id'] === $assessmentWorkspaceEditId) { $assessmentWorkspaceEdit = $assessmentRow; break; }
    }
}
$assessmentWorkspaceInitialLessonId = 0;
if ($assessmentWorkspaceSelectedTosId > 0) {
    foreach ($assessmentWorkspaceTosOptions as $tosOption) {
        if ((int)$tosOption['id'] === $assessmentWorkspaceSelectedTosId && !empty($tosOption['lesson_plan_ids'])) { $assessmentWorkspaceInitialLessonId = (int)$tosOption['lesson_plan_ids'][0]; break; }
    }
}
