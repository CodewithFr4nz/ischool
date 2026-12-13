(() => {
  const root = document.querySelector('[data-assessment-builder]');
  if (!root) return;

  const parse = (value, fallback) => { try { return JSON.parse(value || 'null') ?? fallback; } catch { return fallback; } };
  const form = root.querySelector('#assessment-authoring-form');
  const list = root.querySelector('[data-assessment-question-list]');
  const lessonSelect = root.querySelector('[data-assessment-lesson]');
  const tosSelect = root.querySelector('[data-assessment-tos]');
  const addButton = root.querySelector('[data-assessment-add]');
  const importButton = root.querySelector('[data-assessment-import-tos]');
  const countOutput = root.querySelector('[data-assessment-question-count]');
  const status = root.querySelector('[data-assessment-form-message]');
  const importStatus = root.querySelector('[data-assessment-tos-import-status]');
  const previewDialog = root.querySelector('[data-assessment-preview]');
  const previewTitle = root.querySelector('[data-assessment-preview-title]');
  const previewMeta = root.querySelector('[data-assessment-preview-meta]');
  const previewInstructions = root.querySelector('[data-assessment-preview-instructions]');
  const previewQuestions = root.querySelector('[data-assessment-preview-questions]');
  const maxQuestions = 300;

  const make = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== '') node.textContent = text;
    return node;
  };
  const field = (tag, key, labelText, value = '', className = '') => {
    const label = make('label', className, labelText);
    const control = make(tag);
    control.dataset.itemField = key;
    control.value = value;
    if (tag === 'textarea') control.rows = key === 'question' ? 3 : 2;
    label.append(control);
    return { label, control };
  };
  const setStatus = (message, state = '') => {
    if (!status) return;
    status.textContent = message;
    status.dataset.state = state;
    status.hidden = !message;
  };
  const setImportStatus = (message) => {
    if (!importStatus) return;
    importStatus.textContent = message;
    importStatus.hidden = !message;
  };
  const questionTypeOptions = [
    ['multiple_choice', 'Multiple choice'], ['true_false', 'True or false'], ['matching', 'Matching'], ['short_answer', 'Short answer'], ['essay', 'Essay'],
  ];
  const questionTypeName = Object.fromEntries(questionTypeOptions);
  const cognitiveLevelCode = (label) => ({
    remember: 'remember', remembering: 'remember', knowledge: 'remember',
    understand: 'understand', understanding: 'understand',
    apply: 'apply', applying: 'apply',
    analyze: 'analyze', analyzing: 'analyze', analyse: 'analyze', analysing: 'analyze',
    evaluate: 'evaluate', evaluating: 'evaluate',
    create: 'create', creating: 'create',
  }[String(label || '').trim().toLocaleLowerCase()] || 'understand');
  const getSelectedTosDrafts = () => parse(tosSelect?.selectedOptions[0]?.dataset.questionDrafts, []);
  const updateTosImportButton = () => {
    if (!importButton) return;
    const draftCount = getSelectedTosDrafts().length;
    importButton.hidden = draftCount === 0;
    importButton.disabled = draftCount === 0 || list.querySelectorAll('[data-assessment-question]').length >= maxQuestions;
  };

  const updateCard = (card) => {
    const type = card.querySelector('[data-item-field="question_type"]')?.value || 'short_answer';
    const isMultipleChoice = type === 'multiple_choice';
    const isMatching = type === 'matching';
    const needsChoices = isMultipleChoice || isMatching;
    const needsAnswer = needsChoices || type === 'true_false';
    const choicesInput = card.querySelector('[data-item-field="choices"]');
    const choicesLabel = choicesInput?.closest('label');
    const choicesHint = choicesLabel?.querySelector('[data-assessment-choices-hint]');
    const choicesLabelText = choicesLabel && Array.from(choicesLabel.childNodes).find((node) => node.nodeType === Node.TEXT_NODE);
    if (choicesLabel) choicesLabel.hidden = !needsChoices;
    if (choicesInput) choicesInput.required = needsChoices;
    if (choicesLabelText) choicesLabelText.nodeValue = isMatching ? 'Matching pairs ' : 'Answer choices ';
    if (choicesHint) choicesHint.textContent = isMatching ? 'One pair per line, format: prompt — match (2–8 pairs)' : 'One answer per line (2–8 options)';
    if (choicesInput) {
      const choices = choicesInput.value.split(/\r\n|\r|\n/).map((choice) => choice.trim()).filter(Boolean);
      const choiceError = !needsChoices || choices.length >= 2 && choices.length <= 8
        ? ''
        : choices.length < 2
          ? `${isMatching ? 'Matching questions need' : 'Multiple-choice questions need'} at least two ${isMatching ? 'pairs' : 'answer choices'}.`
          : 'Each question can have at most eight answer choices or matching pairs.';
      choicesInput.setCustomValidity(choiceError);
    }

    const answer = card.querySelector('[data-item-field="answer_key"]');
    const answerLabel = card.querySelector('[data-assessment-answer-label]');
    const answerNote = card.querySelector('[data-assessment-answer-note]');
    if (answer) {
      answer.required = needsAnswer;
      answer.placeholder = type === 'true_false' ? 'Enter True or False' : isMultipleChoice ? 'Enter one choice exactly' : isMatching ? 'Enter the correct pairs' : 'Suggested answer';
      const answerValue = answer.value.trim();
      const choices = (choicesInput?.value || '').split(/\r\n|\r|\n/).map((choice) => choice.trim()).filter(Boolean);
      const answerError = isMultipleChoice && answerValue && !choices.includes(answerValue)
        ? 'The answer key must exactly match one of the answer choices.'
        : type === 'true_false' && answerValue && !['true', 'false'].includes(answerValue.toLocaleLowerCase())
          ? 'Enter True or False as the answer key.'
          : '';
      answer.setCustomValidity(answerError);
    }
    if (answerLabel) answerLabel.textContent = needsAnswer ? 'Correct answer' : 'Answer key';
    if (answerNote) {
      answerNote.textContent = needsAnswer ? 'Required' : 'Optional for written response';
      answerNote.hidden = needsAnswer;
    }
  };

  const refresh = () => {
    let total = 0;
    const cards = Array.from(list.querySelectorAll('[data-assessment-question]'));
    cards.forEach((card, index) => {
      const number = card.querySelector('[data-assessment-question-number]');
      if (number) number.textContent = `Question ${index + 1}`;
      card.querySelectorAll('[data-item-field]').forEach((control) => {
        const key = control.dataset.itemField;
        control.name = `items[${index}][${key === 'choices' ? 'choices_text' : key}]`;
      });
      updateCard(card);
      total += Number(card.querySelector('[data-item-field="points"]')?.value || 0);
      const up = card.querySelector('[data-assessment-move="up"]');
      const down = card.querySelector('[data-assessment-move="down"]');
      if (up) up.disabled = index === 0;
      if (down) down.disabled = index === cards.length - 1;
    });
    total = Math.round(total * 100) / 100;
    const passingScore = root.querySelector('[data-assessment-passing-score]');
    if (passingScore) {
      passingScore.max = String(total);
      const value = Number(passingScore.value || 0);
      passingScore.setCustomValidity(value > total ? `Passing score cannot exceed the question total of ${total} points.` : '');
    }
    if (countOutput) countOutput.textContent = `${cards.length} ${cards.length === 1 ? 'question' : 'questions'}`;
    list.querySelectorAll('[data-assessment-remove]').forEach((button) => { button.disabled = cards.length < 2; });
    if (addButton) addButton.disabled = cards.length >= maxQuestions;
    updateTosImportButton();
  };

  const addQuestion = (value = {}) => {
    if (list.querySelectorAll('[data-assessment-question]').length >= maxQuestions) return null;
    const seed = { question_type: 'short_answer', ...value };
    const card = make('article', 'assessment-question-card');
    card.dataset.assessmentQuestion = '';
    card.dataset.generationSource = 'manual';

    const heading = make('header');
    const number = make('b', '', 'Question');
    number.dataset.assessmentQuestionNumber = '';
    const tools = make('div', 'assessment-question-tools');
    const order = make('div', 'assessment-question-order');
    [['up', '↑', 'Move question up'], ['down', '↓', 'Move question down']].forEach(([direction, label, ariaLabel]) => {
      const button = make('button', '', label);
      button.type = 'button';
      button.dataset.assessmentMove = direction;
      button.setAttribute('aria-label', ariaLabel);
      button.title = direction === 'up' ? 'Move up' : 'Move down';
      order.append(button);
    });
    const remove = make('button', 'assessment-question-remove', 'Remove');
    remove.type = 'button';
    remove.dataset.assessmentRemove = '';
    tools.append(order, remove);
    heading.append(number, tools);

    const typeLabel = make('label', '', 'Question type');
    const type = make('select'); type.dataset.itemField = 'question_type';
    questionTypeOptions.forEach(([key, label]) => { const option = make('option', '', label); option.value = key; type.append(option); });
    type.value = questionTypeOptions.some(([key]) => key === seed.question_type) ? seed.question_type : 'short_answer';
    typeLabel.append(type);

    const questionField = field('textarea', 'question', 'Question or prompt', seed.question || '', 'assessment-field-wide');
    questionField.control.required = true; questionField.control.maxLength = 4000; questionField.control.placeholder = 'Write a clear question for learners';
    const choicesField = field('textarea', 'choices', 'Answer choices ', Array.isArray(seed.choices) ? seed.choices.join('\n') : '', 'assessment-field-wide');
    choicesField.label.dataset.assessmentChoicesLabel = '';
    choicesField.control.maxLength = 2000; choicesField.control.placeholder = 'Choice 1\nChoice 2';
    const choicesHint = make('span', 'optional', 'One answer per line (2–8 options)'); choicesHint.dataset.assessmentChoicesHint = '';
    choicesField.label.insertBefore(choicesHint, choicesField.control);

    const answerLabel = make('label');
    const answerLabelText = make('span', '', 'Answer key'); answerLabelText.dataset.assessmentAnswerLabel = '';
    const answerNote = make('span', 'optional', 'Optional for written response'); answerNote.dataset.assessmentAnswerNote = '';
    const answerInput = make('input'); answerInput.dataset.itemField = 'answer_key'; answerInput.maxLength = 3000; answerInput.value = seed.answer_key || '';
    answerLabel.append(answerLabelText, answerNote, answerInput);
    const pointsField = field('input', 'points', 'Points', String(seed.points || 1));
    pointsField.control.type = 'number'; pointsField.control.min = '0.01'; pointsField.control.max = '10000'; pointsField.control.step = '0.01'; pointsField.control.required = true;
    const rubricField = field('textarea', 'scoring_rubric', 'Scoring rubric — optional', seed.scoring_rubric || '', 'assessment-field-wide'); rubricField.control.maxLength = 4000;
    const source = make('input'); source.type = 'hidden'; source.dataset.itemField = 'generation_source'; source.value = 'manual';
    const objective = make('input'); objective.type = 'hidden'; objective.dataset.itemField = 'objective_focus'; objective.value = seed.objective_focus || '';
    const cognitiveLevel = make('input'); cognitiveLevel.type = 'hidden'; cognitiveLevel.dataset.itemField = 'cognitive_level'; cognitiveLevel.value = seed.cognitive_level || 'understand';

    card.append(heading, typeLabel, questionField.label, choicesField.label);
    const firstRow = make('div', 'assessment-question-row'); firstRow.append(answerLabel, pointsField.label);
    card.append(firstRow, rubricField.label, source, objective, cognitiveLevel);
    list.append(card);
    refresh();
    return card;
  };

  const formatPoints = (value) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
  const renderPreview = () => {
    if (!form || !previewQuestions) return;
    const titleInput = form.elements.namedItem('title');
    const title = titleInput?.value.trim() || 'Untitled assessment';
    const instructionsInput = form.elements.namedItem('description');
    const instructions = instructionsInput?.value.trim() || '';
    const dueDate = form.elements.namedItem('due_date')?.value || '';
    const cards = Array.from(list.querySelectorAll('[data-assessment-question]'));
    previewTitle.textContent = title;
    const metaParts = [];
    const selectedType = form.elements.namedItem('assessment_type')?.selectedOptions?.[0]?.textContent.trim();
    if (selectedType) metaParts.push(selectedType);
    metaParts.push(`${cards.length} ${cards.length === 1 ? 'question' : 'questions'}`);
    if (dueDate) metaParts.push(`Due ${new Date(`${dueDate}T00:00:00`).toLocaleDateString()}`);
    previewMeta.textContent = metaParts.join(' · ');
    previewInstructions.textContent = instructions;
    previewInstructions.hidden = !instructions;
    previewQuestions.replaceChildren();

    cards.forEach((card, index) => {
      const type = card.querySelector('[data-item-field="question_type"]')?.value || 'short_answer';
      const prompt = card.querySelector('[data-item-field="question"]')?.value.trim() || 'Question prompt will appear here.';
      const points = card.querySelector('[data-item-field="points"]')?.value || '0';
      const previewCard = make('article', 'assessment-preview-question');
      const heading = make('div', 'assessment-preview-question-heading');
      heading.append(make('span', '', `Question ${index + 1} · ${questionTypeName[type] || 'Question'}`), make('b', '', `${formatPoints(points)} ${Number(points) === 1 ? 'point' : 'points'}`));
      previewCard.append(heading, make('p', 'assessment-preview-prompt', prompt));

      if (type === 'multiple_choice' || type === 'true_false') {
        const choices = type === 'true_false' ? ['True', 'False'] : (card.querySelector('[data-item-field="choices"]')?.value || '').split(/\r\n|\r|\n/).map((choice) => choice.trim()).filter(Boolean);
        const options = make('div', 'assessment-preview-choices');
        choices.forEach((choice) => {
          const label = make('label');
          const input = make('input'); input.type = 'radio'; input.disabled = true;
          label.append(input, document.createTextNode(choice));
          options.append(label);
        });
        if (choices.length) previewCard.append(options);
      } else if (type === 'matching') {
        const pairs = (card.querySelector('[data-item-field="choices"]')?.value || '').split(/\r\n|\r|\n/).map((pair) => pair.trim()).filter(Boolean);
        if (pairs.length) {
          const parsedPairs = pairs.map((pair) => {
            const parts = pair.match(/^(.*?)\s*(?:—|–|->|\|)\s*(.+)$/);
            return { prompt: parts ? parts[1].trim() : pair, match: parts ? parts[2].trim() : '' };
          });
          const matchOptions = parsedPairs.map((pair) => pair.match).filter(Boolean);
          for (let index = matchOptions.length - 1; index > 0; index -= 1) {
            const swapIndex = Math.floor(Math.random() * (index + 1));
            [matchOptions[index], matchOptions[swapIndex]] = [matchOptions[swapIndex], matchOptions[index]];
          }
          const pairList = make('div', 'assessment-preview-matching');
          parsedPairs.forEach((pair) => {
            const row = make('div', 'assessment-preview-matching-row');
            row.append(make('span', '', pair.prompt));
            const select = make('select'); select.disabled = true;
            const placeholder = make('option', '', 'Choose a match'); placeholder.selected = true; select.append(placeholder);
            matchOptions.forEach((optionText) => select.append(make('option', '', optionText)));
            row.append(select);
            pairList.append(row);
          });
          previewCard.append(pairList);
        }
      } else if (type === 'essay') {
        const response = make('textarea', 'assessment-preview-response'); response.rows = 4; response.placeholder = 'Your response'; response.disabled = true;
        previewCard.append(response);
      } else {
        const response = make('input', 'assessment-preview-response'); response.type = 'text'; response.placeholder = 'Your response'; response.disabled = true;
        previewCard.append(response);
      }
      previewQuestions.append(previewCard);
    });
    if (!cards.length) previewQuestions.append(make('p', 'assessment-preview-empty', 'Add a question to see it in the learner preview.'));
  };

  list.addEventListener('input', refresh);
  list.addEventListener('change', refresh);
  list.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-assessment-remove]');
    if (remove && list.querySelectorAll('[data-assessment-question]').length > 1) {
      remove.closest('[data-assessment-question]')?.remove();
      refresh();
      return;
    }
    const move = event.target.closest('[data-assessment-move]');
    if (!move || move.disabled) return;
    const card = move.closest('[data-assessment-question]');
    if (move.dataset.assessmentMove === 'up' && card?.previousElementSibling) list.insertBefore(card, card.previousElementSibling);
    if (move.dataset.assessmentMove === 'down' && card?.nextElementSibling) list.insertBefore(card.nextElementSibling, card);
    refresh();
  });

  refresh();
  root.querySelector('[data-assessment-passing-score]')?.addEventListener('input', refresh);
  addButton?.addEventListener('click', () => {
    const card = addQuestion();
    card?.querySelector('[data-item-field="question"]')?.focus();
  });
  tosSelect?.addEventListener('change', () => {
    const option = tosSelect.selectedOptions[0];
    const planIds = parse(option?.dataset.lessonPlanIds, []);
    if (planIds.length && lessonSelect && !planIds.includes(Number(lessonSelect.value))) {
      const firstMatchingOption = Array.from(lessonSelect.options).find((item) => planIds.includes(Number(item.value)));
      if (firstMatchingOption) lessonSelect.value = firstMatchingOption.value;
    }
    updateTosImportButton();
    setImportStatus('');
    setStatus(tosSelect.value && !planIds.length
      ? 'This saved TOS has no linked lesson plan. Clear the TOS link or choose another one before saving.'
      : tosSelect.value
        ? 'Saved TOS linked to this assessment. Review its blueprint and copy any draft questions you want to use.'
        : 'Manual question authoring is ready.', tosSelect.value && !planIds.length ? 'error' : 'ready');
  });
  importButton?.addEventListener('click', () => {
    const drafts = getSelectedTosDrafts().filter((draft) => typeof draft?.question === 'string' && draft.question.trim());
    if (!drafts.length) return;
    const cards = Array.from(list.querySelectorAll('[data-assessment-question]'));
    const allCardsUntouched = cards.every((card) => {
      const textFields = ['question', 'choices', 'answer_key', 'scoring_rubric'];
      const noText = textFields.every((key) => !(card.querySelector(`[data-item-field="${key}"]`)?.value.trim()));
      const defaultType = card.querySelector('[data-item-field="question_type"]')?.value === 'short_answer';
      const defaultPoints = Number(card.querySelector('[data-item-field="points"]')?.value || 0) === 1;
      return noText && defaultType && defaultPoints;
    });
    if (allCardsUntouched) cards.forEach((card) => card.remove());
    const available = Math.max(0, maxQuestions - list.querySelectorAll('[data-assessment-question]').length);
    const importedType = { 'Multiple Choice': 'multiple_choice', 'True or False': 'true_false', Matching: 'matching', 'Short Answer': 'short_answer', Essay: 'essay' };
    const copied = drafts.slice(0, available).reduce((count, draft) => count + (addQuestion({
      question: draft.question.trim(), question_type: importedType[draft.item_type] || 'short_answer', points: 1,
      choices: Array.isArray(draft.choices) ? draft.choices : [],
      answer_key: typeof draft.answer === 'string' ? draft.answer.trim() : '',
      cognitive_level: cognitiveLevelCode(draft.cognitive_level),
    }) ? 1 : 0), 0);
    setImportStatus(copied < drafts.length
      ? `Copied ${copied} question ${copied === 1 ? 'prompt' : 'prompts'}. The 300-question limit was reached; the remaining TOS prompts were not copied.`
      : `Copied ${copied} ${copied === 1 ? 'question' : 'questions'}, including available choices and correct answers. Review each item and its teacher-only answer key before publishing.`);
    updateTosImportButton();
  });

  if (root.dataset.importTosDrafts === '1' && tosSelect?.value) {
    tosSelect.dispatchEvent(new Event('change', { bubbles: true }));
    window.setTimeout(() => importButton?.click(), 0);
  }

  root.querySelector('[data-assessment-preview-open]')?.addEventListener('click', () => {
    renderPreview();
    previewDialog?.showModal();
  });
  root.querySelectorAll('[data-assessment-preview-close]').forEach((button) => button.addEventListener('click', () => previewDialog?.close()));
  form?.querySelectorAll('[data-assessment-submit-status]').forEach((button) => button.addEventListener('click', () => {
    form.querySelector('[data-assessment-status]').value = button.dataset.assessmentSubmitStatus;
  }));
  form?.addEventListener('invalid', (event) => {
    const field = event.target;
    if (field === root.querySelector('[data-assessment-passing-score]')) setStatus(field.validationMessage, 'error');
    else if (field.name === 'title') setStatus('Enter a title for this assessment.', 'error');
    else if (field.name === 'lesson_plan_id') setStatus('Choose a lesson plan for this assessment.', 'error');
    else if (field.dataset?.itemField === 'points') setStatus(field.validationMessage || 'Set a point value greater than zero for this question.', 'error');
    else if (field.dataset?.itemField === 'question') setStatus('Enter a prompt for this question before saving.', 'error');
    else if (field.dataset?.itemField === 'choices' || field.dataset?.itemField === 'answer_key') setStatus(field.validationMessage, 'error');
  }, true);
  form?.addEventListener('submit', (event) => {
    if (event.submitter?.dataset.assessmentSubmitStatus) {
      form.elements.namedItem('assessment_status').value = event.submitter.dataset.assessmentSubmitStatus;
    }
    const selectedOption = tosSelect?.selectedOptions[0];
    const planIds = parse(selectedOption?.dataset.lessonPlanIds, []);
    if (tosSelect?.value && !planIds.length) {
      event.preventDefault(); setStatus('This saved TOS has no linked lesson plan. Clear the TOS link or choose another one before saving.', 'error'); tosSelect.focus(); return;
    }
    if (planIds.length && !planIds.includes(Number(lessonSelect?.value || 0))) {
      event.preventDefault(); setStatus('Choose a lesson plan included in the selected TOS reference.', 'error'); lessonSelect?.focus(); return;
    }
    const isTosAssignmentFlow = form.elements.namedItem('tos_assignment_flow')?.value === '1';
    const isPublishing = form.elements.namedItem('assessment_status')?.value === 'published';
    if (isTosAssignmentFlow && isPublishing && root.dataset.deliveryReady !== '1') {
      event.preventDefault(); setStatus('Online learner delivery is unavailable until its database update is applied.', 'error'); return;
    }
    if (isTosAssignmentFlow && isPublishing && !form.querySelector('[name="class_ids[]"]:checked')) {
      event.preventDefault();
      setStatus('Choose at least one class before publishing. Saving as a draft does not send it to learners.', 'error');
      const targets = root.querySelector('[data-assessment-delivery-targets]');
      targets?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    const cards = Array.from(list.querySelectorAll('[data-assessment-question]'));
    if (!cards.length) { event.preventDefault(); setStatus('Add at least one question before saving.', 'error'); return; }
    if (cards.length > maxQuestions) { event.preventDefault(); setStatus(`An assessment can have no more than ${maxQuestions} questions.`, 'error'); return; }
    const emptyPrompt = cards.findIndex((card) => !(card.querySelector('[data-item-field="question"]')?.value.trim()));
    if (emptyPrompt !== -1) {
      event.preventDefault(); setStatus(`Enter a prompt for Question ${emptyPrompt + 1}, or remove that question before saving.`, 'error');
      cards[emptyPrompt].querySelector('[data-item-field="question"]')?.focus(); return;
    }
    const total = cards.reduce((sum, card) => sum + Number(card.querySelector('[data-item-field="points"]')?.value || 0), 0);
    if (total > 10000) { event.preventDefault(); setStatus('The question points total cannot exceed 10,000.', 'error'); return; }
    const passingScore = Number(root.querySelector('[data-assessment-passing-score]')?.value || 0);
    if (passingScore > total) {
      event.preventDefault(); setStatus(`The passing score is ${formatPoints(passingScore)} points, but this assessment totals ${formatPoints(total)} points.`, 'error');
      root.querySelector('[data-assessment-passing-score]')?.focus(); return;
    }
  });
  form?.addEventListener('input', () => { if (status?.dataset.state === 'error') setStatus(''); });
})();
