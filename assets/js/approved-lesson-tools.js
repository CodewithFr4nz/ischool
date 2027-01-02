(() => {
  const parseData = (element, key) => {
    try { return JSON.parse(element?.dataset?.[key] || 'null'); } catch { return null; }
  };
  const localDate = () => new Date().toISOString().slice(0, 10);
  const xml = (value) => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
  const safeFileName = (value) => String(value || 'lesson-presentation').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'lesson-presentation';

    const tosRoot = document.querySelector('[data-tos-tool]');
  if (tosRoot) {
    const plan = parseData(tosRoot, 'lesson') || {};
    const stored = parseData(tosRoot, 'saved');
    const fields = Object.fromEntries(Array.from(tosRoot.querySelectorAll('[data-tos-field]')).map((field) => [field.dataset.tosField, field]));
    const competencies = tosRoot.querySelector('[data-tos-competency-list]');
    const domainList = tosRoot.querySelector('[data-tos-domain-list]');
    const questionsList = tosRoot.querySelector('[data-tos-question-list]');
    const preview = tosRoot.querySelector('[data-tos-preview]');
    const status = tosRoot.querySelector('[data-tos-status]');
    const payloadInput = tosRoot.querySelector('[data-tos-payload]');
    const domainsDefault = [
      ['Remembering', 30], ['Understanding', 20], ['Applying', 20],
      ['Analyzing', 10], ['Evaluating', 10], ['Creating', 10],
    ];
    let questionData = Array.isArray(stored?.questions) ? stored.questions : [];
    const setStatus = (message, state = '') => { status.textContent = message; status.dataset.state = state; };
    const make = (tag, cls, value = '') => {
      const node = document.createElement(tag);
      if (cls) node.className = cls;
      if (value !== '') node.textContent = value;
      return node;
    };
    const currentCompetencies = () => Array.from(competencies.querySelectorAll('[data-tos-competency-row]')).map((row) => ({
      competency: row.querySelector('[data-comp-text]').value.trim(),
      code: row.querySelector('[data-comp-code]').value.trim(),
      days: Number(row.querySelector('[data-comp-days]').value) || 0,
    }));
    const currentDomains = () => Array.from(domainList.querySelectorAll('[data-tos-domain-row]')).map((row) => ({
      label: row.querySelector('[data-domain-label]').value.trim(),
      percent: Math.max(0, Math.min(100, Math.round(Number(row.querySelector('[data-domain-percent]').value) || 0))),
    }));
    const distribute = (total, weights) => {
      const sum = weights.reduce((a, b) => a + Math.max(0, Number(b) || 0), 0);
      if (!sum || total <= 0) return weights.map(() => 0);
      const exact = weights.map((weight) => total * Math.max(0, Number(weight) || 0) / sum);
      const counts = exact.map(Math.floor);
      let rest = total - counts.reduce((a, b) => a + b, 0);
      const order = exact.map((value, index) => ({ index, fraction: value - counts[index] })).sort((a, b) => b.fraction - a.fraction || a.index - b.index);
      for (let index = 0; index < rest; index++) counts[order[index % order.length].index]++;
      return counts;
    };
    const addCompetency = (value = {}) => {
      const row = make('div', 'tos-competency-row');
      const text = make('input'); text.type = 'text'; text.maxLength = 500; text.placeholder = 'Learning competency'; text.value = value.competency || ''; text.dataset.compText = '';
      const code = make('input'); code.type = 'text'; code.maxLength = 80; code.placeholder = 'Code'; code.value = value.code || ''; code.dataset.compCode = '';
      const days = make('input'); days.type = 'number'; days.min = '0.1'; days.step = '0.1'; days.max = '1000'; days.value = String(value.days || 1); days.setAttribute('aria-label', 'Learning days'); days.dataset.compDays = '';
      const remove = make('button', 'tos-remove-row', '×'); remove.type = 'button'; remove.setAttribute('aria-label', 'Remove competency'); remove.addEventListener('click', () => { row.remove(); update(); });
      row.append(text, code, days, remove); [text, code, days].forEach((input) => input.addEventListener('input', update)); competencies.append(row);
    };
    const addDomain = (value) => {
      const row = make('label', 'tos-domain-row'); row.dataset.tosDomainRow = '';
      const label = make('input'); label.type = 'text'; label.maxLength = 80; label.value = value.label; label.dataset.domainLabel = ''; label.setAttribute('aria-label', 'Cognitive domain name');
      const percentWrap = make('span', 'tos-percent-input');
      const percent = make('input'); percent.type = 'number'; percent.min = '0'; percent.max = '100'; percent.step = '1'; percent.value = String(value.percent); percent.dataset.domainPercent = ''; percent.setAttribute('aria-label', `${value.label} percentage`);
      percentWrap.append(percent, make('span', '', '%')); row.append(label, percentWrap); [label, percent].forEach((field) => field.addEventListener('input', update)); domainList.append(row);
    };
    const addQuestion = (question = {}) => {
      const row = make('article', 'tos-question-row');
      const heading = make('div', 'tos-question-heading');
      const item = make('span', 'tos-question-number', `Item ${question.itemNumber || questionsList.children.length + 1}`);
      const domain = make('input'); domain.type = 'text'; domain.maxLength = 80; domain.placeholder = 'Cognitive level'; domain.value = question.cognitiveLevel || ''; domain.dataset.questionDomain = '';
      const remove = make('button', 'tos-remove-row', 'Remove'); remove.type = 'button'; remove.addEventListener('click', () => { row.remove(); refreshQuestionNumbers(); update(); });
      heading.append(item, domain, remove);
      const questionText = make('textarea'); questionText.rows = 2; questionText.maxLength = 2000; questionText.placeholder = 'Question / test item'; questionText.value = question.question || ''; questionText.dataset.questionText = '';
      const answerText = make('textarea'); answerText.rows = 2; answerText.maxLength = 1000; answerText.placeholder = 'Suggested answer and rationale'; answerText.value = question.answer || ''; answerText.dataset.questionAnswer = '';
      row.append(heading, questionText, answerText);
      [domain, questionText, answerText].forEach((field) => field.addEventListener('input', update));
      questionsList.append(row);
    };
    const refreshQuestionNumbers = () => questionsList.querySelectorAll('.tos-question-number').forEach((node, index) => { node.textContent = `Item ${index + 1}`; });
    const currentQuestions = () => Array.from(questionsList.querySelectorAll('.tos-question-row')).map((row, index) => ({
      itemNumber: index + 1,
      cognitiveLevel: row.querySelector('[data-question-domain]').value.trim(),
      question: row.querySelector('[data-question-text]').value.trim(),
      answer: row.querySelector('[data-question-answer]').value.trim(),
    })).filter((question) => question.question || question.answer);
    const buildPayload = () => ({
      version: 1,
      school: fields.school.value.trim(), schoolId: fields.schoolId.value.trim(), quarter: fields.quarter.value,
      schoolYear: fields.schoolYear.value.trim(), testTitle: fields.testTitle.value.trim(), gradeLevel: fields.gradeLevel.value.trim(),
      learningArea: fields.learningArea.value.trim(), totalItems: Math.max(1, Math.min(300, Math.round(Number(fields.totalItems.value) || 1))),
      language: fields.language.value, instructions: fields.instructions.value.trim(),
      competencies: currentCompetencies(), domains: currentDomains(), questions: currentQuestions(),
    });
    const makeTable = (heads, rows) => {
      const table = make('table', 'tos-matrix'); const thead = make('thead'); const hr = make('tr');
      heads.forEach((head) => hr.append(make('th', '', head))); thead.append(hr); table.append(thead);
      const body = make('tbody'); rows.forEach((values) => { const tr = make('tr'); values.forEach((value, index) => tr.append(make(index === 0 ? 'th' : 'td', '', String(value)))); body.append(tr); }); table.append(body); return table;
    };
    const update = () => {
      const data = buildPayload();
      const domainTotal = data.domains.reduce((sum, item) => sum + item.percent, 0);
      tosRoot.querySelector('[data-tos-domain-total]').textContent = `Total: ${domainTotal}%${domainTotal === 100 ? ' · balanced' : ' · adjust to 100%'}`;
      tosRoot.querySelector('[data-tos-domain-total]').dataset.state = domainTotal === 100 ? 'ready' : 'error';
      const rowCounts = distribute(data.totalItems, data.competencies.map((item) => item.days));
      const domainCounts = data.competencies.map((item, index) => distribute(rowCounts[index], data.domains.map((domain) => domain.percent)));
      const headers = ['Learning competency', 'Code', 'Days', ...data.domains.map((domain) => domain.label), 'No. of items', 'Weight (%)'];
      const rows = data.competencies.map((item, index) => [item.competency || 'Add a learning competency', item.code || '—', item.days, ...domainCounts[index], rowCounts[index], (data.totalItems ? (rowCounts[index] / data.totalItems * 100).toFixed(1) : '0.0') + '%']);
      const totals = ['TOTAL', '', data.competencies.reduce((sum, item) => sum + item.days, 0), ...data.domains.map((_, index) => domainCounts.reduce((sum, row) => sum + (row[index] || 0), 0)), rowCounts.reduce((sum, count) => sum + count, 0), '100%'];
      preview.replaceChildren();
      preview.append(make('h3', 'tos-preview-title', data.testTitle || 'Table of Specifications'));
      preview.append(make('p', 'tos-preview-meta', [data.school, data.schoolId ? `School ID ${data.schoolId}` : '', data.quarter, data.schoolYear].filter(Boolean).join(' · ')));
      preview.append(make('p', 'tos-preview-meta', [data.gradeLevel, data.learningArea, `Teacher: ${plan.teacher || ''}`].filter(Boolean).join(' · ')));
      const tableWrap = make('div', 'tos-matrix-wrap'); tableWrap.append(makeTable(headers, [...rows, totals])); preview.append(tableWrap);
      if (data.instructions) { preview.append(make('h4', 'tos-preview-subhead', 'Instructions')); preview.append(make('p', 'tos-preview-meta', data.instructions)); }
      if (data.questions.length) {
        preview.append(make('h4', 'tos-preview-subhead', 'Draft assessment items'));
        data.questions.forEach((question, index) => {
          const item = make('div', 'tos-preview-question'); item.append(make('b', '', `${index + 1}. ${question.question}`));
          if (question.cognitiveLevel) item.append(make('small', '', question.cognitiveLevel));
          if (question.answer) item.append(make('p', '', `Suggested answer: ${question.answer}`)); preview.append(item);
        });
      }
      payloadInput.value = JSON.stringify(data);
    };
    const seed = stored || {};
    const defaults = {
      school: seed.school ?? plan.school ?? '', schoolId: seed.schoolId ?? plan.schoolId ?? '', quarter: seed.quarter ?? 'Term 1',
      schoolYear: seed.schoolYear ?? plan.schoolYear ?? `${new Date().getFullYear()}-${new Date().getFullYear() + 1}`,
      testTitle: seed.testTitle ?? `${plan.title || 'Lesson'} - Summative Test`, gradeLevel: seed.gradeLevel ?? plan.gradeLevel ?? '',
      learningArea: seed.learningArea ?? plan.subject ?? '', totalItems: seed.totalItems ?? 40, language: seed.language ?? 'English',
      instructions: seed.instructions ?? '',
    };
    Object.entries(fields).forEach(([name, field]) => { if (defaults[name] !== undefined) field.value = String(defaults[name]); field.addEventListener('input', update); field.addEventListener('change', update); });
    (Array.isArray(seed.competencies) && seed.competencies.length ? seed.competencies : (plan.competencies || [{ competency: '', code: '', days: 1 }])).forEach(addCompetency);
    (Array.isArray(seed.domains) && seed.domains.length === 6 ? seed.domains : domainsDefault.map(([label, percent]) => ({ label, percent }))).forEach(addDomain);
    questionData.forEach(addQuestion);
    tosRoot.querySelector('[data-tos-add-competency]').addEventListener('click', () => { addCompetency(); update(); });
    tosRoot.querySelector('[data-tos-print]').addEventListener('click', () => window.print());
    tosRoot.querySelector('[data-tos-clear-questions]').addEventListener('click', () => { questionsList.replaceChildren(); update(); setStatus('Draft questions cleared.'); });
    tosRoot.querySelector('[data-tos-save-form]').addEventListener('submit', update);
    tosRoot.querySelector('[data-tos-generate-questions]')?.addEventListener('click', () => {
      const data = buildPayload();
      if (!data.competencies.some((row) => row.competency)) { setStatus('Add at least one learning competency.', 'error'); return; }
      const expected = Math.max(1, Math.min(data.totalItems, 30));
      const levelCounts = distribute(expected, data.domains.map((domain) => domain.percent));
      const levels = data.domains.flatMap((domain, index) => Array.from({ length: levelCounts[index] }, () => domain.label));
      if (currentQuestions().length && !window.confirm('Replace the current question forms with a new editable outline?')) return;
      questionsList.replaceChildren();
      Array.from({ length: expected }, (_, index) => addQuestion({ itemNumber: index + 1, cognitiveLevel: levels[index] || '' }));
      update();
      setStatus(`${expected} editable question forms added. Write each item and suggested answer before use.`, 'ready');
    });
    tosRoot.querySelector('[data-tos-use-plan-details]')?.addEventListener('click', () => {
      const planRows = (Array.isArray(plan.competencies) ? plan.competencies : []).filter((row) => String(row.competency || '').trim());
      if (!planRows.length) { setStatus('This lesson has no saved competency or objective text to use.', 'error'); return; }
      competencies.replaceChildren();
      planRows.forEach(addCompetency);
      update();
      setStatus(`Lesson details added. Review ${planRows.length} competency row${planRows.length === 1 ? '' : 's'} and the days taught.`, 'ready');
    });
    update();
  }
})();
