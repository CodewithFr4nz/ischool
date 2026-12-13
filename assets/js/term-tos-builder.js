(() => {
  const root = document.querySelector('[data-tos-tool]');
  if (!root) return;

  const parse = (value, fallback) => { try { return JSON.parse(value || 'null') ?? fallback; } catch { return fallback; } };
  const plans = parse(root.dataset.plans, []);
  const questionsView = root.dataset.view === 'questions';
  const serverSaved = parse(root.dataset.saved, null) || {};
  const localDraftKey = `ischool.termTosDraft.${root.dataset.teacherId || 'teacher'}.${root.dataset.aiCsrfTab || 'tab'}`;
  let saved = { ...serverSaved };
  let restoredLocalDraft = false;
  if (root.dataset.resetDraft !== '1') {
    try {
      const cached = JSON.parse(window.localStorage.getItem(localDraftKey) || 'null');
      const requestedId = Number(root.dataset.savedTosId || 0);
      const cachedId = Number(cached?.tosId || 0);
      const cachedAt = Number(cached?.savedAt || 0);
      const serverUpdatedAt = Number(root.dataset.savedTosUpdated || 0) * 1000;
      const sameDraft = cachedId === requestedId;
      const newerThanServer = cachedAt > serverUpdatedAt;
      const cachedPayload = cached?.payload;
      if (cachedAt > 0 && sameDraft && cachedPayload && typeof cachedPayload === 'object' && (newerThanServer || !Array.isArray(serverSaved.questions) || !serverSaved.questions.length)) {
        saved = { ...serverSaved, ...cachedPayload };
        restoredLocalDraft = true;
        root.dataset.questionDraftSaved = '1';
      }
    } catch { /* Private browsing or disabled storage keeps the server draft available. */ }
  }
  const seed = parse(root.dataset.seed, {});
  const byId = new Map(plans.map((plan) => [Number(plan.id), plan]));
  const fields = Object.fromEntries(Array.from(root.querySelectorAll('[data-tos-field]')).map((field) => [field.dataset.tosField, field]));
  const competencies = root.querySelector('[data-tos-competency-list]');
  const domains = root.querySelector('[data-tos-domain-list]');
  const parts = root.querySelector('[data-tos-test-parts]');
  const questions = root.querySelector('[data-tos-question-list]');
  const preview = root.querySelector('[data-tos-preview]');
  const payloadInput = root.querySelector('[data-tos-payload]') || root.closest('form')?.querySelector('[data-tos-payload]');
  const status = root.querySelector('[data-tos-status]');
  const autosaveStatus = root.querySelector('[data-tos-autosave-status]');
  const autosaveStatuses = Array.from(root.querySelectorAll('[data-tos-autosave-status]'));
  const saveForm = root.closest('form[data-tos-save-form]');
  const competencyStatus = root.querySelector('[data-tos-competency-status]');
  const draftLookupRetry = root.querySelector('[data-tos-draft-lookup-retry]');
  const validationDialog = document.querySelector('[data-tos-validation-dialog]');
  const validationMessage = validationDialog?.querySelector('[data-tos-validation-message]');
  const showValidationDialog = (message) => {
    if (!validationDialog || !validationMessage || !message) return;
    validationMessage.textContent = message;
    if (!validationDialog.open) validationDialog.showModal();
  };
  validationDialog?.querySelector('[data-tos-dialog-close]')?.addEventListener('click', () => validationDialog.close());
  validationDialog?.addEventListener('click', (event) => {
    if (event.target === validationDialog) validationDialog.close();
  });
  const saveButton = document.querySelector('[data-tos-save-submit]');
  const domainDefaults = [
    ['Remembering', 30], ['Understanding', 20], ['Applying', 20],
    ['Analyzing', 10], ['Evaluating', 10], ['Creating', 10],
  ];
  const testTypes = ['Multiple Choice', 'True or False', 'Matching', 'Short Answer', 'Essay'];
  let questionsSeed = Array.isArray(saved.questions) ? saved.questions : [];

  const make = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== '') node.textContent = text;
    return node;
  };
  const setStatus = (message, state = '') => {
    if (!status) return;
    status.textContent = message;
    status.dataset.state = state;
  };
  const setCompetencyStatus = (message, state = '') => {
    if (draftLookupRetry) draftLookupRetry.hidden = true;
    if (!competencyStatus) return;
    competencyStatus.textContent = message;
    competencyStatus.dataset.state = state;
    competencyStatus.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
    competencyStatus.hidden = !message;
  };
  const stepLabels = ['Plans and details', 'Cognitive levels', 'Test questions'];
  let currentStepPage = 1;
  const setStepPage = (page, shouldScroll = false) => {
    currentStepPage = Math.max(1, Math.min(3, page));
    root.dataset.tosCurrentPage = String(currentStepPage);
    root.querySelectorAll('[data-tos-step-panel]').forEach((panel) => {
      panel.hidden = Number(panel.dataset.tosStepPanel) !== currentStepPage;
    });
    root.querySelectorAll('[data-tos-step-status]').forEach((label) => {
      label.textContent = `Step ${currentStepPage} of 3 · ${stepLabels[currentStepPage - 1]}`;
    });
    root.querySelectorAll('[data-tos-page-prev]').forEach((button) => {
      button.disabled = currentStepPage === 1;
      button.textContent = currentStepPage === 1 ? 'Previous' : 'Back';
    });
    root.querySelectorAll('[data-tos-page-next]').forEach((button) => {
      button.textContent = currentStepPage < 3 ? `Next: ${stepLabels[currentStepPage]}` : 'Go to preview';
    });
    if (shouldScroll) {
      const destination = root.querySelector(`[data-tos-step-panel="${currentStepPage}"]`);
      destination?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  };
  root.querySelectorAll('[data-tos-page-prev]').forEach((button) => button.addEventListener('click', () => setStepPage(currentStepPage - 1, true)));
  root.querySelectorAll('[data-tos-page-next]').forEach((button) => button.addEventListener('click', () => {
    if (currentStepPage < 3) setStepPage(currentStepPage + 1, true);
    else root.querySelector('[data-tos-preview-panel]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }));
  const currentCompetencies = () => Array.from(competencies.querySelectorAll('[data-tos-competency-row]')).map((row) => ({
    competency: row.querySelector('[data-comp-text]').value.trim(),
    code: row.querySelector('[data-comp-code]').value.trim(),
    days: Number(row.querySelector('[data-comp-days]').value) || 0,
  }));
  const currentDomains = () => Array.from(domains.querySelectorAll('[data-tos-domain-row]')).map((row) => ({
    label: row.querySelector('[data-domain-label]').value.trim(),
    percent: Math.max(0, Math.min(100, Math.round(Number(row.querySelector('[data-domain-percent]').value) || 0))),
  }));
  const selectedPlans = () => Array.from(root.querySelectorAll('[data-tos-plan-select]:checked')).map((checkbox) => byId.get(Number(checkbox.value))).filter(Boolean);
  const planContext = () => {
    const chosen = selectedPlans();
    const subjects = new Set(chosen.map((plan) => String(plan.subject || '').trim().toLocaleLowerCase()));
    const grades = new Set(chosen.map((plan) => String(plan.gradeLevel || '').trim().toLocaleLowerCase()));
    return { chosen, compatible: subjects.size <= 1 && grades.size <= 1, subject: chosen[0]?.subject || '', grade: chosen[0]?.gradeLevel || '' };
  };
  const currentQuestions = () => Array.from(questions.querySelectorAll('[data-tos-question-row]')).map((row, index) => ({
    itemNumber: index + 1,
    itemType: row.querySelector('[data-question-type]').value,
    cognitiveLevel: row.querySelector('[data-question-domain]').value.trim(),
    question: row.querySelector('[data-question-text]').value.trim(),
    options: row.querySelector('[data-question-type]').value === 'Multiple Choice' ? Array.from(row.querySelectorAll('[data-question-option]')).map((input) => input.value.trim()) : [],
    correctOption: row.querySelector('[data-question-type]').value === 'Multiple Choice' ? row.querySelector('[data-question-correct-option]').value : '',
    answer: row.querySelector('[data-question-answer]').value.trim(),
  })).filter((item) => item.question || item.answer);
  const currentParts = () => Array.from(parts.querySelectorAll('[data-tos-part-row]')).map((row) => ({
    type: row.querySelector('[data-part-type]').value,
    items: Math.max(0, Math.round(Number(row.querySelector('[data-part-items]').value) || 0)),
  }));
  const totalItems = () => Math.max(1, Math.min(300, Math.round(Number(fields.totalItems.value) || 1)));
  const buildPayload = () => ({
    version: 2,
    school: fields.school.value.trim(),
    schoolId: fields.schoolId.value.trim(),
    quarter: fields.quarter.value,
    schoolYear: fields.schoolYear.value.trim(),
    testTitle: fields.testTitle.value.trim(),
    gradeLevel: fields.gradeLevel.value.trim(),
    learningArea: fields.learningArea.value.trim(),
    totalItems: totalItems(),
    language: fields.language.value,
    instructions: fields.instructions.value.trim(),
    learnerDirections: fields.learnerDirections?.value.trim() || '',
    lessonPlanIds: selectedPlans().map((plan) => Number(plan.id)),
    competencies: currentCompetencies(),
    domains: currentDomains(),
    testParts: currentParts(),
    questions: currentQuestions(),
  });
  let autosaveTimer = 0;
  let autosaveRunning = false;
  let autosavePending = null;
  let autosaveEnabled = false;
  let waitingToSubmit = false;
  let autosaveRetryDelay = 2000;
  let saveRequestQueue = Promise.resolve();
  const savedDialog = document.querySelector('[data-tos-saved-dialog]');
  const savedRows = document.querySelector('[data-tos-saved-list]');
  const autosaveDate = () => new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
  let localBackupReady = restoredLocalDraft;
  const clearLocalDraft = () => {
    try { window.localStorage.removeItem(localDraftKey); } catch { /* Storage may be disabled. */ }
    localBackupReady = false;
  };
  const persistLocalDraft = (data) => {
    if (!data.questions.length && root.dataset.questionDraftSaved !== '1' && !localBackupReady) return false;
    try {
      window.localStorage.setItem(localDraftKey, JSON.stringify({ savedAt: Date.now(), tosId: Number(root.dataset.savedTosId || 0), payload: data }));
      localBackupReady = true;
      return true;
    } catch { localBackupReady = false; return false; }
  };
  const routeWithParams = (base, params) => {
    const url = new URL(base || window.location.href, window.location.href);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, String(value)));
    return url.toString();
  };
  const updateMaterialActions = () => {
    const tosId = Number(root.dataset.savedTosId || 0);
    const hasQuestions = Array.from(questions.querySelectorAll('[data-tos-question-row]')).some((row) => Boolean(row.querySelector('[data-question-text]')?.value.trim()));
    const questionsPageLink = document.querySelector('[data-tos-open-questions]');
    if (questionsPageLink) {
      questionsPageLink.hidden = tosId < 1 || !hasQuestions;
      questionsPageLink.href = routeWithParams(root.dataset.questionsUrl, { tos_id: tosId, view: 'questions' });
    }
    for (const [selector, format] of [['[data-tos-paper-download]', 'word'], ['[data-tos-paper-print]', 'print']]) {
      const link = root.querySelector(selector);
      if (!link) continue;
      if (tosId < 1 || !hasQuestions) {
        link.href = '#';
        link.setAttribute('aria-disabled', 'true');
        link.tabIndex = -1;
      } else {
        link.href = routeWithParams(root.dataset.exportUrl, { tos_id: tosId, mode: 'questions', format });
        link.removeAttribute('aria-disabled');
        link.removeAttribute('tabindex');
      }
    }
    root.querySelectorAll('[data-tos-export-link]').forEach((link) => {
      if (tosId < 1 || (link.dataset.mode !== 'blueprint' && !hasQuestions)) {
        link.href = '#';
        link.setAttribute('aria-disabled', 'true');
        link.tabIndex = -1;
        return;
      }
      link.href = routeWithParams(root.dataset.exportUrl, { tos_id: tosId, mode: link.dataset.mode, format: link.dataset.format });
      link.removeAttribute('aria-disabled');
      link.removeAttribute('tabindex');
    });
    const assignmentLink = root.querySelector('[data-tos-online-assignment]');
    if (!assignmentLink) return;
    if (tosId < 1) {
      assignmentLink.href = '#';
      assignmentLink.setAttribute('aria-disabled', 'true');
      assignmentLink.tabIndex = -1;
      return;
    }
    assignmentLink.href = routeWithParams(root.dataset.assessmentUrl, { tos_id: tosId, from_tos: 1 });
    assignmentLink.removeAttribute('aria-disabled');
    assignmentLink.removeAttribute('tabindex');
  };
  const makeSavedDeleteForm = (tosId, title) => {
    const form = make('form', 'tos-saved-delete-form');
    form.method = 'post'; form.action = root.dataset.deleteUrl || saveForm?.getAttribute('action') || window.location.href;
    form.dataset.tosDeleteForm = ''; form.dataset.tosDeleteLabel = title;
    [['_tab', root.dataset.aiCsrfTab || ''], ['_csrf', root.dataset.aiCsrf || ''], ['action', 'delete_teacher_term_tos'], ['teacher_term_tos_id', tosId], ['confirm_delete', '0']].forEach(([name, value]) => {
      const input = make('input'); input.type = 'hidden'; input.name = name; input.value = String(value);
      if (name === 'confirm_delete') input.dataset.tosDeleteConfirmField = '';
      form.append(input);
    });
    const button = make('button', 'button tos-saved-delete-button', 'Delete'); button.type = 'submit'; form.append(button);
    return form;
  };
  const upsertSavedDraftRow = (tosId, data) => {
    if (!savedRows) return;
    savedRows.querySelector('[data-tos-saved-empty]')?.remove();
    let row = savedRows.querySelector(`[data-tos-saved-row][data-tos-id="${Number(tosId)}"]`);
    if (!row) {
      row = make('tr'); row.dataset.tosSavedRow = ''; row.dataset.tosId = String(tosId);
      const titleCell = make('th'); titleCell.scope = 'row'; titleCell.append(make('strong'));
      row.append(titleCell, make('td'), make('td'), make('td'), make('td'));
      const actionsCell = make('td'); const actions = make('div', 'tos-saved-row-actions');
      const open = make('a', 'button button-quiet', 'Open'); open.dataset.tosRowOpen = ''; actions.append(open);
      actions.append(makeSavedDeleteForm(tosId, data.testTitle || 'Saved TOS'));
      actionsCell.append(actions); row.append(actionsCell); savedRows.prepend(row);
    }
    row.querySelector('[data-tos-row-title], th strong')?.replaceChildren(document.createTextNode(data.testTitle || 'Untitled TOS'));
    const cells = row.querySelectorAll('td');
    const questionCount = (Array.isArray(data.questions) ? data.questions : []).filter((item) => item && (String(item.question || '').trim() || String(item.answer || '').trim())).length;
    if (cells.length >= 5) {
      cells[0].textContent = [data.learningArea, data.gradeLevel].filter(Boolean).join(' / ') || '—';
      cells[1].textContent = [data.quarter, data.schoolYear].filter(Boolean).join(' / ') || '—';
      cells[2].textContent = String(questionCount);
      cells[3].textContent = autosaveDate();
      const open = row.querySelector('[data-tos-row-open]');
      if (open) open.href = routeWithParams(root.dataset.tosUrl, { tos_id: tosId });
    }
    const deleteForm = row.querySelector('[data-tos-delete-form]');
    if (deleteForm) {
      deleteForm.dataset.tosDeleteLabel = data.testTitle || 'Saved TOS';
      const idField = deleteForm.querySelector('[name="teacher_term_tos_id"]');
      if (idField) idField.value = String(tosId);
    }
    savedRows.prepend(row);
  };
  const setAutosaveStatus = (message, state = '') => {
    autosaveStatuses.forEach((node) => {
      node.textContent = message;
      node.dataset.state = state;
    });
  };
  const performAutosave = async (data) => {
    if (root.dataset.storageReady !== '1') throw new Error('Account draft storage is unavailable. Apply the TOS storage database update before generating.');
    if (!saveForm) throw new Error('The TOS save form is unavailable. Refresh the page and try again.');
    const formData = new FormData(saveForm);
    formData.set('action', 'autosave_teacher_term_tos');
    formData.set('tos_payload', JSON.stringify(data));
    const saveUrl = saveForm.getAttribute('action') || window.location.href;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 15000);
    let response;
    let responseText;
    try {
      response = await fetch(saveUrl, {
        method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: formData, signal: controller.signal,
      });
      responseText = await response.text();
    } finally { window.clearTimeout(timeout); }
    let result = {};
    try { result = JSON.parse(responseText); } catch { /* Keep server markup out of the interface. */ }
    if (!response.ok || !result.ok) {
      const detail = result.error || (!response.ok ? `Autosave returned HTTP ${response.status}.` : 'The autosave endpoint returned an unexpected response.');
      const error = new Error(detail);
      error.retryable = response.status >= 500 || [408, 429].includes(response.status);
      throw error;
    }
    if (result.tosId) {
      root.dataset.savedTosId = String(result.tosId);
      const nextUrl = routeWithParams(saveForm.getAttribute('action') || window.location.href, { tos_id: result.tosId });
      saveForm.setAttribute('action', nextUrl);
      window.history.replaceState({}, '', nextUrl);
      upsertSavedDraftRow(result.tosId, data);
      updateMaterialActions();
    }
    // A slow response must never overwrite edits made while that request was running.
    const latest = buildPayload();
    const isCurrent = JSON.stringify(latest) === JSON.stringify(data);
    root.dataset.questionDraftSaved = data.questions.length || latest.questions.length || !isCurrent ? '1' : '0';
    if (latest.questions.length || !isCurrent) persistLocalDraft(latest);
    else clearLocalDraft();
    if (isCurrent) setAutosaveStatus(`Automatically saved to your account · ${new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`, 'ready');
  };
  const sendAutosave = (data) => {
    // Serialize pre-generation saves and background saves in their original order.
    const request = saveRequestQueue.catch(() => {}).then(() => performAutosave(data));
    saveRequestQueue = request;
    return request;
  };
  const flushAutosave = async () => {
    if (autosaveRunning || !autosavePending) return;
    autosaveRunning = true;
    try {
      while (autosavePending) {
        const data = autosavePending;
        autosavePending = null;
        setAutosaveStatus('Saving test draft to your account…', 'loading');
        await sendAutosave(data);
        autosaveRetryDelay = 2000;
      }
    } catch (error) {
      autosavePending = buildPayload();
      persistLocalDraft(autosavePending);
      const message = error.name === 'AbortError' ? 'The connection timed out.' : (error.message || 'Account sync failed.');
      const willRetry = error.retryable !== false && !waitingToSubmit;
      setAutosaveStatus(`${localBackupReady ? 'Questions and answers are saved in this browser. ' : ''}${message}${willRetry ? ' Retrying automatically…' : ' Correct the details or sign in again to sync to your account.'}`, 'error');
      if (willRetry) {
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(() => void flushAutosave(), autosaveRetryDelay);
        autosaveRetryDelay = Math.min(autosaveRetryDelay * 2, 30000);
      }
    } finally {
      autosaveRunning = false;
    }
  };
  const scheduleAutosave = (data, immediate = false) => {
    if (!autosaveEnabled || root.dataset.storageReady !== '1') return;
    const hasQuestions = data.questions.length > 0;
    if (!hasQuestions && root.dataset.questionDraftSaved !== '1' && !localBackupReady) return;
    autosavePending = data;
    window.clearTimeout(autosaveTimer);
    if (immediate) void flushAutosave();
    else autosaveTimer = window.setTimeout(() => void flushAutosave(), 350);
  };
  const distribute = (total, weights) => {
    const sum = weights.reduce((acc, weight) => acc + Math.max(0, Number(weight) || 0), 0);
    if (!sum || total <= 0) return weights.map(() => 0);
    const exact = weights.map((weight) => total * Math.max(0, Number(weight) || 0) / sum);
    const counts = exact.map(Math.floor);
    const remaining = total - counts.reduce((acc, count) => acc + count, 0);
    const order = exact.map((value, index) => ({ index, fraction: value - counts[index] })).sort((a, b) => b.fraction - a.fraction || a.index - b.index);
    for (let i = 0; i < remaining; i++) counts[order[i % order.length].index]++;
    return counts;
  };
  const addCompetency = (value = {}) => {
    const row = make('div', 'tos-competency-row');
    row.dataset.tosCompetencyRow = '';
    const text = make('input'); text.type = 'text'; text.maxLength = 500; text.placeholder = 'Learning competency'; text.value = value.competency || ''; text.dataset.compText = ''; text.setAttribute('aria-label', 'Learning competency');
    const code = make('input'); code.type = 'text'; code.maxLength = 80; code.placeholder = 'Code'; code.value = value.code || ''; code.dataset.compCode = ''; code.setAttribute('aria-label', 'Competency code');
    const days = make('input'); days.type = 'number'; days.min = '0.1'; days.step = '0.1'; days.max = '1000'; days.value = String(value.days || 1); days.dataset.compDays = ''; days.setAttribute('aria-label', 'Days taught');
    const remove = make('button', 'tos-remove-row', '×'); remove.type = 'button'; remove.setAttribute('aria-label', 'Remove competency'); remove.addEventListener('click', () => { row.remove(); update(); });
    row.append(text, code, days, remove);
    [text, code, days].forEach((input) => input.addEventListener('input', update));
    competencies.append(row);
  };
  const addDomain = ({ label, percent }) => {
    const row = make('label', 'tos-domain-row'); row.dataset.tosDomainRow = '';
    const name = make('input'); name.type = 'text'; name.maxLength = 80; name.value = label; name.dataset.domainLabel = ''; name.setAttribute('aria-label', 'Cognitive level');
    const percentWrap = make('span', 'tos-percent-input');
    const amount = make('input'); amount.type = 'number'; amount.min = '0'; amount.max = '100'; amount.step = '1'; amount.value = String(percent); amount.dataset.domainPercent = ''; amount.setAttribute('aria-label', `${label} percentage`);
    percentWrap.append(amount, make('span', '', '%')); row.append(name, percentWrap);
    [name, amount].forEach((field) => field.addEventListener('input', update));
    domains.append(row);
  };
  const addPart = (value = {}) => {
    const row = make('div', 'tos-test-part-row'); row.dataset.tosPartRow = '';
    const type = make('select'); type.dataset.partType = ''; type.setAttribute('aria-label', 'Test type');
    testTypes.forEach((label) => { const option = make('option', '', label); option.value = label; type.append(option); });
    type.value = testTypes.includes(value.type) ? value.type : testTypes[0];
    const itemCount = make('input'); itemCount.type = 'number'; itemCount.min = '1'; itemCount.max = '300'; itemCount.step = '1'; itemCount.value = String(value.items || 1); itemCount.dataset.partItems = ''; itemCount.setAttribute('aria-label', 'Items in this test part');
    const remove = make('button', 'tos-remove-row', '×'); remove.type = 'button'; remove.setAttribute('aria-label', 'Remove test part'); remove.addEventListener('click', () => {
      if (parts.children.length < 2) return;
      row.remove();
      if (parts.children.length === 1) fields.totalItems.value = String(Math.max(1, Math.round(Number(parts.querySelector('[data-part-items]')?.value) || 1)));
      update();
    });
    row.append(type, itemCount, remove);
    type.addEventListener('input', update);
    const updatePartCount = () => {
      if (parts.children.length === 1) fields.totalItems.value = String(Math.max(1, Math.min(300, Math.round(Number(itemCount.value) || 1))));
      update();
    };
    itemCount.addEventListener('input', updatePartCount); itemCount.addEventListener('change', updatePartCount); parts.append(row);
  };
  const addQuestion = (value = {}) => {
    const row = make('article', 'tos-question-row'); row.dataset.tosQuestionRow = '';
    const heading = make('div', 'tos-question-heading');
    heading.append(make('span', 'tos-question-number', `Item ${questions.children.length + 1}`));
    const itemType = make('select', 'tos-question-type'); itemType.dataset.questionType = ''; itemType.setAttribute('aria-label', 'Question format');
    testTypes.forEach((label) => { const option = make('option', '', label); option.value = label; itemType.append(option); });
    itemType.value = testTypes.includes(value.itemType) ? value.itemType : (currentParts()[0]?.type || 'Multiple Choice');
    const level = make('input'); level.type = 'text'; level.maxLength = 80; level.placeholder = 'Cognitive level'; level.value = value.cognitiveLevel || ''; level.dataset.questionDomain = '';
    const remove = make('button', 'button button-quiet', 'Remove'); remove.type = 'button'; remove.addEventListener('click', () => { row.remove(); refreshQuestionNumbers(); update(); });
    heading.append(itemType, level, remove);
    const question = make('textarea'); question.rows = 2; question.maxLength = 2000; question.placeholder = 'Question / test item'; question.value = value.question || ''; question.dataset.questionText = '';
    const choices = make('div', 'tos-question-choices'); choices.dataset.questionChoices = ''; choices.hidden = itemType.value !== 'Multiple Choice';
    const initialOptions = Array.isArray(value.options) ? value.options : ['A', 'B', 'C', 'D'].map((letter) => value.options?.[letter] || '');
    ['A', 'B', 'C', 'D'].forEach((letter, index) => {
      const choice = make('label', 'tos-question-choice'); choice.append(make('span', '', `${letter}.`));
      const input = make('input'); input.type = 'text'; input.maxLength = 500; input.placeholder = `Choice ${letter}`; input.value = initialOptions[index] || ''; input.dataset.questionOption = letter;
      input.setAttribute('aria-label', `Choice ${letter}`); choice.append(input); choices.append(choice);
    });
    const correctChoice = make('label', 'tos-question-correct'); correctChoice.append(make('span', '', 'Correct option'));
    const correctOption = make('select'); correctOption.dataset.questionCorrectOption = ''; correctOption.setAttribute('aria-label', 'Correct option');
    const blankCorrect = make('option', '', 'Select answer'); blankCorrect.value = ''; correctOption.append(blankCorrect);
    ['A', 'B', 'C', 'D'].forEach((letter) => { const option = make('option', '', letter); option.value = letter; correctOption.append(option); });
    correctOption.value = ['A', 'B', 'C', 'D'].includes(String(value.correctOption || '').toUpperCase()) ? String(value.correctOption).toUpperCase() : '';
    correctChoice.append(correctOption); correctChoice.hidden = itemType.value !== 'Multiple Choice';
    const answer = make('textarea'); answer.rows = 2; answer.maxLength = 1000; answer.placeholder = 'Suggested answer / teacher note'; answer.value = value.answer || ''; answer.dataset.questionAnswer = '';
    row.append(heading, question, choices, correctChoice, answer);
    [itemType, level, question, correctOption, answer, ...choices.querySelectorAll('input')].forEach((field) => field.addEventListener(field === itemType || field === correctOption ? 'change' : 'input', () => {
      if (field === itemType) { choices.hidden = itemType.value !== 'Multiple Choice'; correctChoice.hidden = itemType.value !== 'Multiple Choice'; }
      update();
    }));
    questions.append(row);
  };
  const renderLearnerPaper = (data) => {
    const paperTitle = root.querySelector('[data-tos-paper-title]');
    if (!paperTitle) return;
    root.querySelector('[data-tos-paper-school]').textContent = data.school || '';
    paperTitle.textContent = data.testTitle || 'Assessment';
    root.querySelector('[data-tos-paper-meta]').textContent = [data.learningArea, data.gradeLevel, data.quarter, data.schoolYear].filter(Boolean).join(' · ');
    const allMultipleChoice = data.testParts.length > 0 && data.testParts.every((part) => part.type === 'Multiple Choice');
    const allTrueFalse = data.testParts.length > 0 && data.testParts.every((part) => part.type === 'True or False');
    root.querySelector('[data-tos-paper-directions]').textContent = data.learnerDirections || (allMultipleChoice ? 'Read each question carefully. Select the best answer and mark its letter.' : allTrueFalse ? 'Read each statement carefully. Mark True or False for each item.' : 'Read each question carefully and follow the directions for each section.');
    const paperQuestions = root.querySelector('[data-tos-paper-questions]');
    paperQuestions.replaceChildren();
    const visibleQuestions = data.questions.filter((item) => item.question);
    visibleQuestions.forEach((item, index) => {
      const row = make('article', 'tos-learner-paper-question');
      row.append(make('h5', '', `Item ${index + 1}`));
      row.append(make('p', '', item.question));
      const options = item.itemType === 'Multiple Choice' && Array.isArray(item.options) ? item.options : [];
      if (options.some((option) => String(option || '').trim())) {
        const list = make('div', 'tos-learner-paper-options');
        ['A', 'B', 'C', 'D'].forEach((letter, optionIndex) => {
          const optionText = String(options[optionIndex] || '').trim();
          if (!optionText) return;
          const choice = make('p', 'tos-learner-paper-option');
          choice.append(make('b', '', `${letter}.`), document.createTextNode(` ${optionText}`)); list.append(choice);
        });
        row.append(list);
      } else if (item.itemType === 'True or False') {
        const list = make('div', 'tos-learner-paper-options tos-learner-paper-binary-options');
        ['True', 'False'].forEach((choice) => list.append(make('p', 'tos-learner-paper-option', `□ ${choice}`)));
        row.append(list);
      }
      row.append(make('div', 'tos-learner-answer-space'));
      paperQuestions.append(row);
    });
    const empty = root.querySelector('[data-tos-paper-empty]');
    empty.hidden = visibleQuestions.length > 0;
    root.querySelector('[data-tos-questions-empty]').hidden = questions.children.length > 0;
    const generateChoicesButton = root.querySelector('[data-tos-generate-choices]');
    if (generateChoicesButton) generateChoicesButton.hidden = !visibleQuestions.some((item) => item.itemType === 'Multiple Choice' && (!(Array.isArray(item.options) && item.options.length === 4 && item.options.every((option) => String(option || '').trim())) || !['A', 'B', 'C', 'D'].includes(String(item.correctOption || '').toUpperCase())));
  };
  const refreshQuestionNumbers = () => questions.querySelectorAll('.tos-question-number').forEach((node, index) => { node.textContent = `Item ${index + 1}`; });
  const table = (heads, rows) => {
    const result = make('table', 'tos-matrix');
    const thead = make('thead'); const heading = make('tr');
    heads.forEach((label) => heading.append(make('th', '', label)));
    thead.append(heading); result.append(thead);
    const tbody = make('tbody');
    rows.forEach((values) => { const tr = make('tr'); values.forEach((value, index) => tr.append(make(index === 0 ? 'th' : 'td', '', String(value)))); tbody.append(tr); });
    result.append(tbody); return result;
  };
  const update = () => {
    const data = buildPayload();
    // Write the recovery copy synchronously, before rendering or sending a request.
    if (autosaveEnabled) persistLocalDraft(data);
    const selectedCount = data.lessonPlanIds.length;
    const selectedContext = planContext();
    const planDetailsMatch = selectedCount > 0
      && fields.learningArea.value.trim().toLocaleLowerCase() === String(selectedContext.subject).trim().toLocaleLowerCase()
      && fields.gradeLevel.value.trim().toLocaleLowerCase() === String(selectedContext.grade).trim().toLocaleLowerCase();
    const planStatus = root.querySelector('[data-tos-plan-status]');
    if (planStatus) {
      planStatus.textContent = selectedCount && !selectedContext.compatible
        ? 'Choose plans from one learning area and one grade level for each TOS.'
        : selectedCount && !planDetailsMatch ? 'Set the learning area and grade to match the selected plans.'
        : selectedCount ? `${selectedCount} approved plan${selectedCount === 1 ? '' : 's'} selected for ${selectedContext.subject}, ${selectedContext.grade}.` : '';
      planStatus.dataset.state = selectedCount && (!selectedContext.compatible || !planDetailsMatch) ? 'error' : 'ready';
    }
    const domainTotal = data.domains.reduce((sum, item) => sum + item.percent, 0);
    const assignedItems = data.testParts.reduce((sum, part) => sum + part.items, 0);
    const competencyRows = data.competencies.filter((row) => row.competency);
    const competencyEmpty = root.querySelector('[data-tos-empty-competencies]');
    if (competencyEmpty) competencyEmpty.hidden = competencyRows.length > 0;
    const domainTotalMessage = root.querySelector('[data-tos-domain-total]');
    domainTotalMessage.textContent = `✓ Total ${domainTotal}%${domainTotal === 100 ? '' : ' · adjust to 100%'}`;
    domainTotalMessage.dataset.state = domainTotal === 100 ? 'ready' : 'error';
    const partTotal = root.querySelector('[data-tos-parts-total]');
    partTotal.textContent = `${assignedItems} of ${data.totalItems} items assigned${assignedItems === data.totalItems ? ' ✓' : ''}`;
    partTotal.dataset.state = assignedItems === data.totalItems ? 'ready' : 'error';
    const previewStatus = root.querySelector('[data-tos-preview-status]');
    previewStatus.textContent = selectedCount ? `${selectedCount} approved plan${selectedCount === 1 ? '' : 's'} selected` : 'Draft preview';
    renderLearnerPaper(data);
    preview.replaceChildren();
    if (!competencyRows.length) {
      preview.append(make('strong', 'tos-preview-empty-title', 'No TOS yet'));
      preview.append(make('p', 'tos-preview-empty-copy', 'Add competencies with the number of days taught to see the Table of Specifications.'));
    } else {
      const counts = distribute(data.totalItems, competencyRows.map((row) => row.days));
      const levelCounts = competencyRows.map((row, index) => distribute(counts[index], data.domains.map((domain) => domain.percent)));
      const headers = ['Learning competency', 'Code', 'Days', ...data.domains.map((domain) => domain.label), 'No. of items', 'Weight (%)'];
      const rows = competencyRows.map((row, index) => [row.competency, row.code || '—', row.days, ...levelCounts[index], counts[index], `${(counts[index] / data.totalItems * 100).toFixed(1)}%`]);
      const totals = ['TOTAL', '', competencyRows.reduce((sum, row) => sum + row.days, 0), ...data.domains.map((_, index) => levelCounts.reduce((sum, item) => sum + item[index], 0)), counts.reduce((sum, count) => sum + count, 0), '100%'];
      preview.append(make('h4', 'tos-preview-title', data.testTitle || 'Table of Specifications'));
      preview.append(make('p', 'tos-preview-meta', [data.school, data.schoolId ? `School ID ${data.schoolId}` : '', data.quarter, data.schoolYear].filter(Boolean).join(' · ')));
      preview.append(make('p', 'tos-preview-meta', [data.gradeLevel, data.learningArea, `Teacher: ${root.dataset.teacher || ''}`].filter(Boolean).join(' · ')));
      preview.append(make('p', 'tos-blueprint-note', 'TOS blueprint · this competency and item distribution is the reference plan. Open the Generated questions & answers page to review and edit assessment items.'));
      const tableWrap = make('div', 'tos-matrix-wrap'); tableWrap.append(table(headers, [...rows, totals])); preview.append(tableWrap);
      if (data.testParts.length) preview.append(make('p', 'tos-preview-meta tos-preview-parts', `Test parts: ${data.testParts.map((part) => `${part.type} (${part.items})`).join(' · ')}`));
      if (data.instructions) { preview.append(make('h4', 'tos-preview-subhead', 'Instructions')); preview.append(make('p', 'tos-preview-meta', data.instructions)); }
    }
    if (payloadInput) payloadInput.value = JSON.stringify(data);
    updateMaterialActions();
    const requiredDetailsReady = Boolean(data.testTitle && data.schoolYear && data.gradeLevel && data.learningArea);
    if (saveButton) {
      saveButton.disabled = root.dataset.storageReady !== '1';
      if (!selectedCount) saveButton.title = 'Select at least one approved lesson plan.';
      else if (!selectedContext.compatible) saveButton.title = 'Select plans from one learning area and one grade level.';
      else if (!planDetailsMatch) saveButton.title = 'Match the learning area and grade level to the selected plans.';
      else if (!competencyRows.length) saveButton.title = 'Add or read at least one learning competency.';
      else if (domainTotal !== 100) saveButton.title = 'Cognitive-level percentages must total 100.';
      else if (assignedItems !== data.totalItems) saveButton.title = 'Test-part counts must equal the total number of items.';
      else if (!requiredDetailsReady) saveButton.title = 'Complete the test title, school year, grade level, and learning area.';
      else saveButton.title = '';
    }
    scheduleAutosave(data);
  };
  const applyPlanDetails = () => {
    const context = planContext();
    fields.gradeLevel.value = context.grade;
    fields.learningArea.value = context.subject;
    const rows = new Map();
    context.chosen.forEach((plan) => {
      const days = Math.max(1, (plan.sessions || []).length);
      const direct = String(plan.competency || '').trim();
      if (direct) {
        const existing = rows.get(direct.toLowerCase()) || { competency: direct, code: '', days: 0 };
        existing.days += days; rows.set(direct.toLowerCase(), existing);
      } else {
        (plan.sessions || []).forEach((session) => (session.objectives || []).forEach((objective) => {
          const text = String(objective || '').trim(); if (!text) return;
          const key = text.toLowerCase(); const existing = rows.get(key) || { competency: text, code: '', days: 0 };
          existing.days += 1; rows.set(key, existing);
        }));
      }
    });
    if (!rows.size) { setCompetencyStatus('The selected plans have no competency or session-objective text to use.', 'error'); return; }
    competencies.replaceChildren();
    Array.from(rows.values()).slice(0, 40).forEach(addCompetency);
    const count = context.chosen.length;
    setCompetencyStatus(`Plan details added from ${count} lesson plan${count === 1 ? '' : 's'}. Review the competencies and days taught.`, 'ready');
    update();
  };
  const aiText = async (prompt, schema) => window.iSchoolAI.generateJson(root, prompt, schema);

    Object.entries(fields).forEach(([name, field]) => {
    const defaults = {
      school: saved.school ?? seed.school ?? '', schoolId: saved.schoolId ?? seed.schoolId ?? '',
      quarter: saved.quarter ?? 'All terms', schoolYear: saved.schoolYear ?? seed.schoolYear ?? `${new Date().getFullYear()}-${new Date().getFullYear() + 1}`,
      testTitle: saved.testTitle ?? 'Summative Test - All terms', gradeLevel: saved.gradeLevel ?? '', learningArea: saved.learningArea ?? '',
      totalItems: saved.totalItems ?? 40, language: saved.language ?? 'English', instructions: saved.instructions ?? '', learnerDirections: saved.learnerDirections ?? '',
    };
    if (defaults[name] !== undefined) field.value = String(defaults[name]);
    field.addEventListener('input', () => {
      if (name === 'totalItems' && parts.children.length === 1) parts.querySelector('[data-part-items]').value = String(totalItems());
      update();
    });
    field.addEventListener('change', update);
  });
  const periodFilter = root.querySelector('[data-tos-period]');
  if (periodFilter) {
    const savedPeriod = String(saved.quarter ?? 'All terms');
    if (!Array.from(fields.quarter.options).some((option) => option.value === savedPeriod)) {
      const legacyOption = make('option', '', savedPeriod);
      legacyOption.value = savedPeriod;
      fields.quarter.append(legacyOption);
      periodFilter.append(legacyOption.cloneNode(true));
    }
    fields.quarter.value = savedPeriod;
    periodFilter.value = savedPeriod;
    periodFilter.addEventListener('change', () => {
      const nextPeriod = periodFilter.value;
      fields.quarter.value = nextPeriod;
      if (/^Summative Test - (All terms|Term \d+|Quarter \d+)$/.test(fields.testTitle.value.trim())) fields.testTitle.value = `Summative Test - ${nextPeriod}`;
      update();
    });
    fields.quarter.addEventListener('change', () => { periodFilter.value = fields.quarter.value; });
  }
  (Array.isArray(saved.domains) && saved.domains.length === 6 ? saved.domains : domainDefaults.map(([label, percent]) => ({ label, percent }))).forEach(addDomain);
  (Array.isArray(saved.competencies) ? saved.competencies : []).forEach(addCompetency);
  (Array.isArray(saved.testParts) && saved.testParts.length ? saved.testParts : [{ type: 'Multiple Choice', items: Number(saved.totalItems) || 40 }]).forEach(addPart);
  questionsSeed.forEach(addQuestion);
  const questionTabs = Array.from(root.querySelectorAll('[data-tos-question-tab]'));
  const setQuestionView = (view) => {
    const showLearnerPaper = view === 'learner';
    root.querySelector('[data-tos-answer-view]')?.toggleAttribute('hidden', showLearnerPaper);
    root.querySelector('[data-tos-learner-paper-view]')?.toggleAttribute('hidden', !showLearnerPaper);
    questionTabs.forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.tosQuestionTab === view)));
  };
  questionTabs.forEach((tab) => tab.addEventListener('click', () => setQuestionView(tab.dataset.tosQuestionTab)));
  setQuestionView('answers');

  const initialIds = Array.isArray(saved.lessonPlanIds) ? saved.lessonPlanIds.map(Number) : [Number(root.dataset.selectedPlan || 0)].filter(Boolean);
  root.querySelectorAll('[data-tos-plan-select]').forEach((checkbox) => {
    checkbox.checked = initialIds.includes(Number(checkbox.value));
    checkbox.addEventListener('change', () => { update(); });
  });
  const initialPlanContext = planContext();
  if (initialPlanContext.compatible && initialPlanContext.chosen.length) {
    if (!fields.gradeLevel.value.trim()) fields.gradeLevel.value = initialPlanContext.grade;
    if (!fields.learningArea.value.trim()) fields.learningArea.value = initialPlanContext.subject;
  }
  root.querySelector('[data-tos-select-all]')?.addEventListener('click', () => {
    const cards = Array.from(root.querySelectorAll('[data-tos-plan-card]:not([hidden])'));
    const current = planContext();
    if (current.chosen.length && !current.compatible) { setStatus('Clear mixed selections first, then select all plans for one learning area and grade.', 'error'); return; }
    const firstCheckbox = cards[0]?.querySelector('[data-tos-plan-select]');
    const group = current.chosen[0] || byId.get(Number(firstCheckbox?.value || 0));
    if (!group) return;
    cards.forEach((card) => {
      const checkbox = card.querySelector('[data-tos-plan-select]');
      const plan = byId.get(Number(checkbox?.value || 0));
      if (plan && String(plan.subject).trim().toLocaleLowerCase() === String(group.subject).trim().toLocaleLowerCase() && String(plan.gradeLevel).trim().toLocaleLowerCase() === String(group.gradeLevel).trim().toLocaleLowerCase()) checkbox.checked = true;
    });
    setCompetencyStatus('');
    update();
  });
  const selectPlanDialog = document.querySelector('[data-tos-select-plan-dialog]');
  selectPlanDialog?.querySelector('[data-tos-choose-plan]').addEventListener('click', () => {
    selectPlanDialog.close();
    root.querySelector('[data-tos-plan-card]:not([hidden]) [data-tos-plan-select]')?.focus();
  });
  const planDraftsDialog = document.querySelector('[data-tos-plan-drafts-dialog]');
  const draftChoice = planDraftsDialog?.querySelector('[data-tos-plan-draft-choice]');
  const showAdditionalPlans = () => {
    const note = planDraftsDialog.querySelector('[data-tos-other-plans]');
    const titles = draftChoice.selectedOptions[0]?.dataset.additionalPlans;
    note.textContent = titles ? `This draft also includes ${titles}.` : '';
    note.hidden = !titles;
  };
  draftChoice?.addEventListener('change', showAdditionalPlans);
  const usePlanButton = root.querySelector('[data-tos-use-plan-details]');
  const usePlanDetails = async () => {
    const context = planContext();
    if (!context.chosen.length) {
      setCompetencyStatus('');
      selectPlanDialog.showModal();
      return;
    }
    if (!context.compatible) { setCompetencyStatus('Choose plans from one learning area and one grade level for each TOS.', 'error'); return; }
    if (context.chosen.length > 40) { setCompetencyStatus('Choose up to 40 lesson plans for one TOS.', 'error'); return; }
    if (root.dataset.storageReady !== '1') { applyPlanDetails(); return; }
    const planIds = context.chosen.map(plan => plan.id).join(',');
    const selectionIsCurrent = () => currentStepPage === 1 && selectedPlans().map(plan => plan.id).join(',') === planIds;
    usePlanButton.disabled = true;
    usePlanButton.setAttribute('aria-busy', 'true');
    setCompetencyStatus('Checking saved drafts…', 'loading');
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 15000);
    try {
      const url = routeWithParams(root.dataset.tosUrl, { drafts_for_plans: planIds });
      const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal });
      const matches = await response.json();
      if (!selectionIsCurrent()) { setCompetencyStatus(''); return; }
      if (!response.ok || !Array.isArray(matches)) throw new Error();
      if (!matches.length) { applyPlanDetails(); return; }
      draftChoice.replaceChildren(...matches.map(draft => {
        const option = new Option([draft.title || 'Untitled TOS', draft.term, draft.schoolYear].filter(Boolean).join(' · '), String(draft.id));
        option.dataset.additionalPlans = draft.additionalPlans.join(', ');
        return option;
      }));
      showAdditionalPlans();
      const selection = context.chosen.length === 1 ? context.chosen[0].title : `all ${context.chosen.length} selected plans`;
      planDraftsDialog.querySelector('[data-tos-plan-drafts-message]').textContent =
        `You have ${matches.length === 1 ? 'a saved draft' : 'saved drafts'} for ${selection}. Choose Edit draft to update its test details, competencies, questions, and answers.`;
      setCompetencyStatus('');
      usePlanButton.disabled = false;
      usePlanButton.focus({ preventScroll: true });
      planDraftsDialog.showModal();
    } catch {
      if (selectionIsCurrent()) {
        setCompetencyStatus('Your saved drafts could not be checked. Try again.', 'error');
        draftLookupRetry.hidden = false;
      } else setCompetencyStatus('');
    } finally {
      window.clearTimeout(timeout);
      usePlanButton.disabled = false;
      usePlanButton.removeAttribute('aria-busy');
    }
  };
  usePlanButton?.addEventListener('click', usePlanDetails);
  draftLookupRetry?.addEventListener('click', usePlanDetails);
  planDraftsDialog?.querySelector('[data-tos-plan-drafts-cancel]').addEventListener('click', () => planDraftsDialog.close());
  planDraftsDialog?.querySelector('[data-tos-plan-drafts-edit]').addEventListener('click', () => {
    const draftId = Number(draftChoice.value);
    planDraftsDialog.close();
    if (draftId === Number(root.dataset.savedTosId)) {
      fields.testTitle.focus();
      return;
    }
    const editUrl = new URL(routeWithParams(root.dataset.tosUrl, { tos_id: draftId }));
    editUrl.hash = 'tos-test-details-title';
    window.location.assign(editUrl);
  });
  root.querySelector('[data-tos-add-competency]')?.addEventListener('click', () => { addCompetency(); update(); });
  root.querySelector('[data-tos-add-question]')?.addEventListener('click', () => { addQuestion(); update(); questions.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'center' }); });
  root.querySelector('[data-tos-add-part]')?.addEventListener('click', () => {
    const current = currentParts();
    const donor = current.reduce((best, part, index) => part.items > current[best].items ? index : best, 0);
    if (current[donor]?.items < 2) { setStatus('Increase a test part to add another part while keeping the assigned item count balanced.', 'error'); return; }
    parts.querySelectorAll('[data-part-items]')[donor].value = String(current[donor].items - 1);
    addPart({ type: 'True or False', items: 1 }); update();
  });
  root.querySelector('[data-tos-clear-questions]')?.addEventListener('click', () => { questions.replaceChildren(); update(); setStatus('Draft questions cleared.'); scheduleAutosave(buildPayload(), true); });
  root.querySelector('[data-tos-plan-list]')?.addEventListener('change', () => {
    const context = planContext();
    setCompetencyStatus('');
    if (context.compatible && context.chosen.length) {
      fields.gradeLevel.value = context.grade;
      fields.learningArea.value = context.subject;
    }
    update();
  });
  root.querySelector('[data-tos-read-competencies]')?.addEventListener('click', async (event) => {
    const aiChoice = window.iSchoolAI?.getChoice(root); const context = planContext(); const chosen = context.chosen;
    if (!aiChoice?.provider || !aiChoice?.model) { setCompetencyStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
    if (!chosen.length) { setCompetencyStatus('Select at least one approved lesson plan first.', 'error'); return; }
    if (!context.compatible) { setCompetencyStatus('Choose plans from one learning area and one grade level for each TOS.', 'error'); return; }
    const button = event.currentTarget; const buttonLabel = button.textContent; button.disabled = true; button.setAttribute('aria-busy', 'true'); button.textContent = 'Reading competencies…'; setCompetencyStatus('Your selected AI model is reading the approved plans and extracting competencies. This can take a few moments.', 'loading');
    const schema = { type: 'object', properties: { competencies: { type: 'array', minItems: 1, maxItems: 40, items: { type: 'object', properties: { competency: { type: 'string' }, code: { type: 'string' }, days: { type: 'number' } }, required: ['competency', 'code', 'days'] } } }, required: ['competencies'] };
    const source = chosen.map((plan) => ({ title: plan.title, subject: plan.subject, gradeLevel: plan.gradeLevel, competency: plan.competency, sessions: plan.sessions }));
    const teachingDays = Math.max(1, chosen.reduce((sum, plan) => sum + (plan.sessions || []).length, 0));
    const prompt = `Read the selected approved lesson plans for one end-of-term assessment. Extract only learning competencies supported by the plan text. Do not invent official codes; use an empty code when none is given. Distribute exactly ${teachingDays} teaching days across the competency rows using positive numbers. Plans: ${JSON.stringify(source)}. Return structured JSON only.`;
    try {
      const result = await aiText(prompt, schema);
      if (!Array.isArray(result.competencies) || !result.competencies.length) throw new Error('The AI model did not find competencies in these plans.');
      competencies.replaceChildren(); result.competencies.slice(0, 40).forEach((row) => addCompetency({ competency: String(row.competency || ''), code: String(row.code || ''), days: Number(row.days) > 0 ? Number(row.days) : 1 }));
      update(); setCompetencyStatus('Competencies read from the selected plans. Verify wording, official codes, and days taught.', 'ready');
    } catch (error) { setCompetencyStatus(error.message || 'The selected model could not read these plans. Check the connection and try again.', 'error'); }
    finally { button.disabled = false; button.removeAttribute('aria-busy'); button.textContent = buttonLabel; }
  });
  const generationDialog = document.querySelector('[data-tos-generation-dialog]');
  const generationLoading = generationDialog?.querySelector('[data-tos-generation-loading]');
  const generationResult = generationDialog?.querySelector('[data-tos-generation-result]');
  const generationMessage = generationDialog?.querySelector('[data-tos-generation-message]');
  const generationClose = generationDialog?.querySelector('[data-tos-generation-close]');
  const generationOpen = generationDialog?.querySelector('[data-tos-generation-open]');
  const setGenerationLoading = (message) => {
    if (!generationDialog) return;
    generationLoading.hidden = false;
    generationResult.hidden = true;
    generationClose.hidden = true;
    generationMessage.textContent = message;
    if (!generationDialog.open) generationDialog.showModal();
  };
  const setGenerationResult = ({ success, title, message, openQuestions = false }) => {
    if (!generationDialog) return;
    generationLoading.hidden = true;
    generationResult.hidden = false;
    generationDialog.querySelector('[data-tos-generation-result-label]').textContent = success ? 'TEST DRAFT READY' : 'GENERATION NEEDS ATTENTION';
    generationDialog.querySelector('[data-tos-generation-result-title]').textContent = title;
    generationDialog.querySelector('[data-tos-generation-result-message]').textContent = message;
    generationOpen.hidden = !openQuestions;
    generationClose.hidden = false;
    if (!generationDialog.open) generationDialog.showModal();
    [generationOpen, generationClose].find((button) => !button.hidden)?.focus();
  };
  generationDialog?.addEventListener('cancel', (event) => {
    if (!generationLoading.hidden) event.preventDefault();
  });
  generationClose?.addEventListener('click', () => generationDialog.close());
  generationOpen?.addEventListener('click', () => {
    if (questionsView) {
      generationDialog.close();
      setQuestionView('learner');
      root.querySelector('[data-tos-learner-paper-view]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    const tosId = Number(root.dataset.savedTosId || 0);
    if (tosId > 0) window.location.assign(routeWithParams(root.dataset.questionsUrl, { tos_id: tosId, view: 'questions' }));
  });
  root.querySelector('[data-tos-generate-choices]')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const aiChoice = window.iSchoolAI?.getChoice(root);
    if (!aiChoice?.provider || !aiChoice?.model) {
      setAutosaveStatus('Choose an available AI provider and model in the TOS settings before generating choices.', 'error');
      return;
    }
    const rows = Array.from(questions.querySelectorAll('[data-tos-question-row]'));
    const missingRows = rows.filter((row) => {
      if (row.querySelector('[data-question-type]').value !== 'Multiple Choice') return false;
      const choices = Array.from(row.querySelectorAll('[data-question-option]')).map((input) => input.value.trim());
      const correctOption = row.querySelector('[data-question-correct-option]').value;
      return choices.length !== 4 || choices.some((choice) => !choice) || !['A', 'B', 'C', 'D'].includes(correctOption);
    });
    if (!missingRows.length) { update(); return; }
    const sourceItems = missingRows.map((row, index) => ({
      itemNumber: rows.indexOf(row) + 1,
      question: row.querySelector('[data-question-text]').value.trim(),
      correctAnswer: row.querySelector('[data-question-answer]').value.trim(),
    }));
    if (sourceItems.some((item) => !item.correctAnswer)) {
      setAutosaveStatus('Add a suggested answer for each item in the teacher answer key before generating its choices.', 'error');
      return;
    }
    const letters = ['A', 'B', 'C', 'D'];
    const schema = { type: 'object', properties: { questions: { type: 'array', items: { type: 'object', properties: { options: { type: 'object', properties: { A: { type: 'string' }, B: { type: 'string' }, C: { type: 'string' }, D: { type: 'string' } }, required: letters, additionalProperties: false }, correctOption: { type: 'string', enum: letters } }, required: ['options', 'correctOption'] } } }, required: ['questions'] };
    const lessonPlanContext = selectedPlans().map((plan) => ({
      title: plan.title, subject: plan.subject, gradeLevel: plan.gradeLevel, topic: plan.topic,
      competency: plan.competency,
      sessions: (Array.isArray(plan.sessions) ? plan.sessions : []).map((session) => ({ number: session.number, objectives: session.objectives })),
    }));
    const prompt = `Add choices to these existing multiple-choice questions without changing their question text. For each item, place its supplied correct answer text exactly once among four options A-D; do not change the correct answer wording. Write three concise, plausible, clearly incorrect distractors tied to the selected lesson-plan topic and objectives. Use nearby concepts or likely misconceptions from this same lesson, never unrelated facts. Keep choices parallel, mutually exclusive, and grammatically consistent with the stem. Avoid “all of the above” or “none of the above”, and distribute correct letters across A-D without a pattern. Return option text without letter labels; the interface adds A-D. Return one result per input item in the same order, with the correctOption letter. Lesson-plan context: ${JSON.stringify(lessonPlanContext)}. Subject: ${fields.learningArea.value.trim()}. Grade: ${fields.gradeLevel.value.trim()}. Language: ${fields.language.value}. Competencies: ${JSON.stringify(currentCompetencies())}. Items: ${JSON.stringify(sourceItems)}. Return structured JSON only.`;
    let choicesApplied = false;
    button.disabled = true; button.setAttribute('aria-busy', 'true');
    try {
      window.clearTimeout(autosaveTimer); autosavePending = null;
      setGenerationLoading('Saving this TOS draft before generating choices…');
      setAutosaveStatus('Saving this TOS draft before generating choices…', 'loading');
      await sendAutosave(buildPayload());
      setGenerationLoading('Generating A–D choices for the existing questions…');
      const result = await aiText(prompt, schema);
      if (!Array.isArray(result.questions) || result.questions.length !== sourceItems.length) throw new Error('The AI model did not return choices for every question. Your saved questions were kept.');
      const preparedChoices = result.questions.map((item, index) => {
        const rawOptions = item?.options || {};
        const options = letters.map((letter, optionIndex) => String(Array.isArray(rawOptions) ? rawOptions[optionIndex] || '' : rawOptions[letter] || '').trim());
        const correctOption = String(item?.correctOption || '').trim().toUpperCase().match(/\b([A-D])\b/)?.[1] || '';
        const correctIndex = letters.indexOf(correctOption);
        const correctAnswer = sourceItems[index].correctAnswer;
        const distractors = options.filter((_, optionIndex) => optionIndex !== correctIndex).map((option) => option.toLocaleLowerCase());
        if (options.some((option) => !option) || correctIndex < 0 || new Set(distractors).size !== 3 || distractors.includes(correctAnswer.toLocaleLowerCase())) {
          throw new Error(`Choices for item ${sourceItems[index].itemNumber} were incomplete or duplicated. Existing questions were kept.`);
        }
        options[correctIndex] = correctAnswer;
        return { options, correctOption };
      });
      preparedChoices.forEach((choiceSet, index) => {
        const row = missingRows[index];
        row.querySelectorAll('[data-question-option]').forEach((input, optionIndex) => { input.value = choiceSet.options[optionIndex]; });
        row.querySelector('[data-question-correct-option]').value = choiceSet.correctOption;
      });
      choicesApplied = true;
      update();
      const updatedData = buildPayload();
      persistLocalDraft(updatedData);
      window.clearTimeout(autosaveTimer); autosavePending = null;
      setGenerationLoading('Saving the new choices to this TOS draft…');
      await sendAutosave(updatedData);
      setAutosaveStatus('A–D choices saved to this TOS draft.', 'ready');
      setGenerationResult({ success: true, title: 'Multiple-choice options are ready', message: 'A–D choices and the correct answer are saved with the existing questions. Open the learner paper to review them.', openQuestions: true });
    } catch (error) {
      if (choicesApplied) {
        const updatedData = buildPayload();
        persistLocalDraft(updatedData);
        autosavePending = updatedData;
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(() => void flushAutosave(), 800);
        setAutosaveStatus('The choices are kept in this browser and will sync automatically when possible.', 'error');
      } else setAutosaveStatus(error.message || 'Could not generate choices for the saved questions.', 'error');
      setGenerationResult({ success: false, title: choicesApplied ? 'Choices are ready to sync' : 'Choices could not be generated', message: choicesApplied ? 'The choices are available in this browser while account sync continues.' : `${error.message || 'Check the AI connection and try again.'} Your existing question text was kept.`, openQuestions: Number(root.dataset.savedTosId || 0) > 0 });
    } finally { button.disabled = false; button.removeAttribute('aria-busy'); }
  });
  root.querySelector('[data-tos-generate-questions]')?.addEventListener('click', async (event) => {
    const aiChoice = window.iSchoolAI?.getChoice(root); const data = buildPayload();
    if (!aiChoice?.provider || !aiChoice?.model) { setStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
    const selectedContext = planContext();
    if (!selectedContext.compatible || !data.lessonPlanIds.length || data.learningArea.trim().toLocaleLowerCase() !== String(selectedContext.subject).trim().toLocaleLowerCase() || data.gradeLevel.trim().toLocaleLowerCase() !== String(selectedContext.grade).trim().toLocaleLowerCase() || !data.competencies.some((row) => row.competency)) { setStatus('Select plans for one learning area and grade, match the test details, then add or read competencies.', 'error'); return; }
    const expected = data.totalItems;
    const generationTypes = data.testParts.flatMap((part) => Array.from({ length: Math.max(0, Math.round(Number(part.items) || 0)) }, () => part.type));
    if (data.testParts.reduce((sum, part) => sum + part.items, 0) !== expected || generationTypes.length !== expected) {
      setStatus('Make the test-part counts add up to the total number of items before generating.', 'error');
      return;
    }
    const button = event.currentTarget; button.disabled = true; button.setAttribute('aria-busy', 'true');
    setStatus('Your selected AI model is drafting sample questions and suggested answers…');
    setGenerationLoading('Saving your TOS before question generation…');
    const schema = { type: 'object', properties: { questions: { type: 'array', items: { type: 'object', properties: { question: { type: 'string' }, answer: { type: 'string' }, cognitiveLevel: { type: 'string' }, options: { type: 'object', properties: { A: { type: 'string' }, B: { type: 'string' }, C: { type: 'string' }, D: { type: 'string' } }, required: ['A', 'B', 'C', 'D'], additionalProperties: false }, correctOption: { type: 'string', enum: ['A', 'B', 'C', 'D', ''] } }, required: ['question', 'answer', 'cognitiveLevel', 'options', 'correctOption'] } } }, required: ['questions'] };
    const generationBatchSize = 20;
    const defaultLearnerDirections = generationTypes.every((type) => type === 'Multiple Choice')
      ? 'Read each question carefully. Select the best answer and mark its letter.'
      : generationTypes.every((type) => type === 'True or False')
          ? 'Read each statement carefully. Mark True or False for each item.'
          : 'Read each question carefully and follow the directions for each section.';
    const buildGenerationPrompt = (batchTypes, offset) => `Draft exactly ${batchTypes.length} age-appropriate test items for a ${data.testTitle}, ${data.learningArea}, ${data.gradeLevel}. These are items ${offset + 1}–${offset + batchTypes.length} of ${expected}. Use only these competencies: ${JSON.stringify(data.competencies)}. Use this test-item format sequence in order: ${JSON.stringify(batchTypes)}. For every item whose format is Multiple Choice, write one clear question stem, exactly four concise options (A-D), one best answer, and three plausible, mutually exclusive distractors. Return option text without letter labels because the interface adds A-D. Set correctOption to the letter of the one best answer, and make answer a concise teacher-only explanation or suggested answer. Avoid “all of the above” and “none of the above”; keep options parallel and avoid clues. For every item whose format is True or False, write one clear declarative statement and set answer to exactly “True” or “False”. For non-multiple-choice items, return empty strings for options A-D and correctOption. Distribute items across these Revised Bloom cognitive levels and percentages: ${JSON.stringify(data.domains)}. Use ${data.language}. Learner-facing directions for the paper: ${data.learnerDirections || defaultLearnerDirections} Teacher instructions for drafting: ${data.instructions || 'Use clear, age-appropriate language.'} Return structured JSON only. These are drafts for a teacher to review.`;
    let accountDraftSaved = false;
    let generatedQuestionsApplied = false;
    try {
      window.clearTimeout(autosaveTimer);
      autosavePending = null;
      setGenerationLoading('Saving your TOS before question generation…');
      setAutosaveStatus('Saving the TOS draft before using AI…', 'loading');
      await sendAutosave(data);
      accountDraftSaved = true;
      const generatedQuestions = [];
      for (let offset = 0; offset < expected; offset += generationBatchSize) {
        const batchTypes = generationTypes.slice(offset, offset + generationBatchSize);
        setGenerationLoading(`Generating test items ${offset + 1}–${offset + batchTypes.length} of ${expected}…`);
        const result = await aiText(buildGenerationPrompt(batchTypes, offset), schema);
        if (!Array.isArray(result.questions) || result.questions.length !== batchTypes.length) {
          throw new Error(`The AI returned ${Array.isArray(result.questions) ? result.questions.length : 0} items for the ${batchTypes.length}-item batch. Existing questions were kept.`);
        }
        result.questions.forEach((item, index) => {
          const itemNumber = offset + index + 1;
          if (!item || typeof item.question !== 'string' || !item.question.trim()) throw new Error(`Item ${itemNumber} has no question text. Existing questions were kept.`);
          const itemType = batchTypes[index];
          const rawOptions = item.options || {};
          const options = ['A', 'B', 'C', 'D'].map((letter, optionIndex) => String(Array.isArray(rawOptions) ? rawOptions[optionIndex] || '' : rawOptions[letter] || '').trim());
          const correctOption = String(item.correctOption || '').trim().toUpperCase().match(/\b([A-D])\b/)?.[1] || '';
          let answer = String(item.answer || '').trim();
          if (itemType === 'Multiple Choice' && (options.some((option) => !option) || !correctOption)) {
            throw new Error(`Item ${itemNumber} did not include four choices and one correct A-D answer. Existing questions were kept.`);
          }
          if (itemType === 'True or False') {
            const trueFalseAnswer = answer.match(/^(true|false)[\s.!]*$/i)?.[1];
            if (!trueFalseAnswer) throw new Error(`Item ${itemNumber} did not include a True or False answer. Existing questions were kept.`);
            answer = trueFalseAnswer[0].toUpperCase() + trueFalseAnswer.slice(1).toLowerCase();
          }
          generatedQuestions.push({ ...item, answer, itemType, options: itemType === 'Multiple Choice' ? options : [], correctOption: itemType === 'Multiple Choice' ? correctOption : '' });
        });
      }
      if (generatedQuestions.length !== expected) throw new Error(`The AI returned ${generatedQuestions.length} of ${expected} requested items. Existing questions were kept.`);
      questions.replaceChildren();
      generatedQuestions.forEach(addQuestion);
      generatedQuestionsApplied = true;
      update();
      const generatedData = buildPayload();
      persistLocalDraft(generatedData);
      window.clearTimeout(autosaveTimer);
      autosavePending = null;
      setGenerationLoading('Saving the generated questions and answer key…');
      await sendAutosave(generatedData);
      setStatus('Draft questions and answers are saved. Review every item before use.', 'ready');
      setGenerationResult({
        success: true,
        title: 'Your test and answer key are ready',
        message: `All ${expected} requested items, including ${generationTypes.filter((type) => type === 'True or False').length} True or False items, are saved to this TOS draft. Open them to review the answer key and learner paper.`,
        openQuestions: true,
      });
    } catch (error) {
      setStatus(error.message || 'Question drafting failed. Check your key and retry.', 'error');
      if (!accountDraftSaved) setAutosaveStatus(`The AI was not called because the TOS draft could not be saved. ${error.message || ''}`, 'error');
      else if (generatedQuestionsApplied) {
        persistLocalDraft(buildPayload());
        setAutosaveStatus('The questions were generated but could not be synced to your account. They are kept in this browser.', 'error');
      } else setAutosaveStatus('The TOS is saved to your account, but question generation did not finish. Your existing questions were kept.', 'error');
      setGenerationResult({
        success: false,
        title: generatedQuestionsApplied ? 'Questions generated, save pending' : 'Questions were not generated',
        message: generatedQuestionsApplied
          ? `Your generated questions are available in this browser. ${error.message || 'Open questions to review them; account sync will continue automatically when possible.'}`
          : `${error.message || 'Check the AI connection and try again.'} Your existing saved questions were kept.`,
        openQuestions: accountDraftSaved,
      });
    }
    finally { button.disabled = false; button.removeAttribute('aria-busy'); }
  });
  saveForm?.addEventListener('submit', (event) => {
    update();
    const data = buildPayload();
    const selectedContext = planContext();
    const planDetailsMatch = data.learningArea.trim().toLocaleLowerCase() === String(selectedContext.subject).trim().toLocaleLowerCase() && data.gradeLevel.trim().toLocaleLowerCase() === String(selectedContext.grade).trim().toLocaleLowerCase();
    const messages = [];
    if (!data.lessonPlanIds.length) messages.push('Select at least one approved lesson plan.');
    else if (!selectedContext.compatible) messages.push('The selected plans include more than one learning area or grade level. Choose plans for a single learning area and grade.');
    else if (!planDetailsMatch) messages.push('Set the learning area and grade level to match the selected approved plans.');
    if (!data.competencies.some((row) => row.competency)) messages.push('Add at least one learning competency.');
    if (!data.testTitle) messages.push('Enter an assessment title.');
    if (!data.schoolYear) messages.push('Enter the school year.');
    if (!data.gradeLevel) messages.push('Enter the grade level.');
    if (!data.learningArea) messages.push('Enter the learning area.');
    if (data.domains.reduce((sum, row) => sum + row.percent, 0) !== 100) messages.push('Adjust the cognitive-level percentages so they total 100%.');
    if (data.testParts.reduce((sum, part) => sum + part.items, 0) !== data.totalItems) messages.push('Make the test-part item counts add up to the total number of items.');
    if (messages.length) {
      event.preventDefault();
      setStatus(messages[0], 'error');
      showValidationDialog(messages.join(' '));
    } else {
      window.clearTimeout(autosaveTimer);
      autosavePending = null;
      if (autosaveRunning) {
        event.preventDefault();
        if (!waitingToSubmit) {
          waitingToSubmit = true;
          const retrySubmit = () => {
            if (autosaveRunning) { window.setTimeout(retrySubmit, 50); return; }
            waitingToSubmit = false;
            if (saveForm.isConnected) {
              if (saveButton) saveForm.requestSubmit(saveButton);
              else saveForm.requestSubmit();
            }
          };
          window.setTimeout(retrySubmit, 50);
        }
      }
    }
  });
  const saveDraftDialog = document.querySelector('[data-tos-save-draft-dialog]');
  root.querySelector('[data-tos-save-draft-open]')?.addEventListener('click', () => {
    if (!saveDraftDialog || saveDraftDialog.open) return;
    saveDraftDialog.showModal();
    saveDraftDialog.querySelector('[data-tos-save-submit]')?.focus();
  });
  saveDraftDialog?.querySelector('[data-tos-save-draft-cancel]')?.addEventListener('click', () => saveDraftDialog.close());
  saveDraftDialog?.querySelector('[data-tos-save-submit]')?.addEventListener('click', (event) => {
    event.preventDefault();
    saveDraftDialog.close();
    if (saveForm && saveButton && !saveButton.disabled) saveForm.requestSubmit(saveButton);
  });
  saveDraftDialog?.addEventListener('click', (event) => { if (event.target === saveDraftDialog) saveDraftDialog.close(); });
  const materialsDialog = document.querySelector('[data-tos-materials-dialog]');
  const materialsStatus = materialsDialog?.querySelector('[data-tos-materials-status]');
  const setMaterialsStatus = (message, state = '') => {
    if (!materialsStatus) return;
    materialsStatus.textContent = message;
    materialsStatus.dataset.state = state;
  };
  const saveCurrentTosBeforeAction = async () => {
    if (root.dataset.storageReady !== '1') {
      setMaterialsStatus('Account draft storage is unavailable. Apply the TOS storage database update before exporting or assigning.', 'error');
      return false;
    }
    if (Number(root.dataset.savedTosId || 0) < 1 && !buildPayload().questions.length) {
      setMaterialsStatus('Save this TOS draft first. Then you can export its blueprint or prepare an assignment.', 'error');
      return false;
    }
    window.clearTimeout(autosaveTimer);
    autosavePending = buildPayload();
    setMaterialsStatus('Saving the latest blueprint and questions to your account…', 'loading');
    if (!autosaveRunning) void flushAutosave();
    while (autosaveRunning) await new Promise((resolve) => window.setTimeout(resolve, 40));
    if (autosavePending || Number(root.dataset.savedTosId || 0) < 1 || autosaveStatus?.dataset.state === 'error') {
      setMaterialsStatus(autosaveStatus?.textContent || 'The latest changes could not be saved. Check the TOS save status and try again.', 'error');
      return false;
    }
    updateMaterialActions();
    setMaterialsStatus('Saved to your account. Learner exports exclude answers; the answer key is a separate teacher copy.', 'ready');
    return true;
  };
  root.querySelector('[data-tos-materials-open]')?.addEventListener('click', async () => {
    if (!materialsDialog || materialsDialog.open) return;
    materialsDialog.showModal();
    materialsDialog.querySelector('[data-tos-materials-close]')?.focus();
    updateMaterialActions();
    await saveCurrentTosBeforeAction();
  });
  materialsDialog?.querySelectorAll('[data-tos-materials-close]').forEach((button) => button.addEventListener('click', () => materialsDialog.close()));
  materialsDialog?.addEventListener('click', (event) => { if (event.target === materialsDialog) materialsDialog.close(); });
  materialsDialog?.querySelectorAll('[data-tos-export-link]').forEach((link) => link.addEventListener('click', async (event) => {
    event.preventDefault();
    if (!await saveCurrentTosBeforeAction()) return;
    window.location.assign(link.href);
  }));
  root.querySelectorAll('[data-tos-paper-download], [data-tos-paper-print]').forEach((link) => link.addEventListener('click', async (event) => {
    if (link.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
    event.preventDefault();
    if (!await saveCurrentTosBeforeAction()) return;
    window.location.assign(link.href);
  }));
  materialsDialog?.querySelector('[data-tos-online-assignment]')?.addEventListener('click', async (event) => {
    event.preventDefault();
    const assignmentLink = event.currentTarget;
    if (!await saveCurrentTosBeforeAction()) return;
    window.location.assign(assignmentLink.href);
  });
  updateMaterialActions();
  const editingPlanDetails = window.location.hash === '#tos-test-details-title';
  setStepPage((questionsView || questions.children.length) && !editingPlanDetails ? 3 : 1);
  if (editingPlanDetails) fields.testTitle.focus();
  update();
  autosaveEnabled = true;
  if (restoredLocalDraft) {
    if (root.dataset.storageReady === '1') {
      setAutosaveStatus('Recovered the latest draft from this browser. Syncing it to your account…', 'loading');
      persistLocalDraft(buildPayload());
      scheduleAutosave(buildPayload(), true);
    } else setAutosaveStatus('Recovered a local draft. Account saving is unavailable until the database update is applied.', 'error');
  } else if (questions.children.length) setAutosaveStatus('Draft restored from your account. Changes save automatically.', 'ready');
  const preserveCurrentDraft = () => {
    if (autosaveEnabled) persistLocalDraft(buildPayload());
  };
  window.addEventListener('pagehide', preserveCurrentDraft);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') preserveCurrentDraft();
    if (autosavePending) scheduleAutosave(buildPayload(), true);
  });
  window.addEventListener('online', () => {
    autosaveRetryDelay = 2000;
    scheduleAutosave(buildPayload(), true);
  });
  const serverError = validationDialog?.dataset.serverError?.trim();
  if (serverError) showValidationDialog(serverError);

  document.querySelector('[data-tos-saved-open]')?.addEventListener('click', () => {
    if (!savedDialog || savedDialog.open) return;
    savedDialog.showModal();
    savedDialog.querySelector('[data-tos-saved-close]')?.focus();
  });
  savedDialog?.querySelectorAll('[data-tos-saved-close]').forEach((button) => button.addEventListener('click', () => savedDialog.close()));
  savedDialog?.addEventListener('click', (event) => {
    if (event.target === savedDialog) savedDialog.close();
  });

  const saveSuccessDialog = document.querySelector('[data-tos-save-success-dialog]');
  if (saveSuccessDialog && root.dataset.resetDraft === '1') clearLocalDraft();
  if (saveSuccessDialog && !saveSuccessDialog.open) saveSuccessDialog.showModal();
  saveSuccessDialog?.querySelector('[data-tos-success-close]')?.addEventListener('click', () => saveSuccessDialog.close());
  saveSuccessDialog?.addEventListener('click', (event) => {
    if (event.target === saveSuccessDialog) saveSuccessDialog.close();
  });

  const deleteDialog = document.querySelector('[data-tos-delete-dialog]');
  const deleteName = deleteDialog?.querySelector('[data-tos-delete-name]');
  const deleteConfirm = deleteDialog?.querySelector('[data-tos-delete-confirm]');
  let pendingDeleteForm = null;
  document.addEventListener('submit', (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target.closest('[data-tos-delete-form]') : null;
    if (!form) return;
    const confirmation = form.querySelector('[data-tos-delete-confirm-field]');
    if (confirmation?.value === '1') return;
    event.preventDefault();
    if (!deleteDialog || !confirmation) return;
    pendingDeleteForm = form;
    if (deleteName) deleteName.textContent = form.dataset.tosDeleteLabel || 'this saved TOS';
    if (!deleteDialog.open) deleteDialog.showModal();
    deleteDialog.querySelector('[data-tos-delete-cancel]')?.focus();
  });
  deleteDialog?.querySelector('[data-tos-delete-cancel]')?.addEventListener('click', () => {
    pendingDeleteForm = null;
    deleteDialog.close();
  });
  deleteConfirm?.addEventListener('click', () => {
    if (!pendingDeleteForm) return;
    const confirmation = pendingDeleteForm.querySelector('[data-tos-delete-confirm-field]');
    if (!confirmation) return;
    confirmation.value = '1';
    pendingDeleteForm.requestSubmit();
  });
  deleteDialog?.addEventListener('click', (event) => {
    if (event.target === deleteDialog) {
      pendingDeleteForm = null;
      deleteDialog.close();
    }
  });
})();
