(() => {
  const parseData = (element, key) => {
    try { return JSON.parse(element?.dataset?.[key] || 'null'); } catch { return null; }
  };
  const localDate = () => new Date().toISOString().slice(0, 10);
  const xml = (value) => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
  const safeFileName = (value) => String(value || 'lesson-presentation').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'lesson-presentation';
  const aiText = (host, prompt, schema) => window.iSchoolAI.generateJson(host, prompt, schema);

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
    tosRoot.querySelector('[data-tos-generate-questions]').addEventListener('click', async (event) => {
      const aiChoice = window.iSchoolAI?.getChoice(tosRoot); if (!aiChoice?.provider || !aiChoice?.model) { setStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
      const data = buildPayload(); if (!data.competencies.some((row) => row.competency)) { setStatus('Add at least one learning competency.', 'error'); return; }
      const button = event.currentTarget; button.disabled = true; setStatus('Your selected AI model is drafting question examples…');
      const expected = Math.min(data.totalItems, 30);
      try {
        const schema = { type: 'object', properties: { questions: { type: 'array', items: { type: 'object', properties: { question: { type: 'string' }, answer: { type: 'string' }, competency: { type: 'string' }, cognitiveLevel: { type: 'string' }, type: { type: 'string' } }, required: ['question', 'answer', 'competency', 'cognitiveLevel', 'type'] } } }, required: ['questions'] };
        const prompt = `Draft up to ${expected} age-appropriate sample ${data.learningArea} assessment items for ${data.gradeLevel}. Use only these competencies: ${JSON.stringify(data.competencies)}. Distribute questions across these cognitive levels and percentages: ${JSON.stringify(data.domains)}. Include concise suggested answers, do not invent official competency codes, and return only structured JSON. Language: ${data.language}. Instructions: ${data.instructions || 'Use clear learner-facing directions.'}`;
        const result = await aiText(tosRoot, prompt, schema);
        if (!Array.isArray(result.questions) || !result.questions.length) throw new Error('The AI model returned no question examples.');
        questionsList.replaceChildren();
        result.questions.slice(0, expected).forEach((question, index) => addQuestion({ ...question, itemNumber: index + 1 }));
        update(); setStatus('Question examples added. Review and edit every item and answer before classroom use.', 'ready');
      } catch (error) { setStatus(error.message || 'Question drafting failed. Check your key and retry.', 'error'); }
      finally { button.disabled = false; }
    });
    tosRoot.querySelector('[data-tos-read-competencies]').addEventListener('click', async (event) => {
      const aiChoice = window.iSchoolAI?.getChoice(tosRoot); if (!aiChoice?.provider || !aiChoice?.model) { setStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
      const button = event.currentTarget; button.disabled = true; setStatus('Your selected AI model is reading the approved lesson competencies…');
      const schema = { type: 'object', properties: { competencies: { type: 'array', minItems: 1, maxItems: 20, items: { type: 'object', properties: { competency: { type: 'string' }, code: { type: 'string' }, days: { type: 'number' } }, required: ['competency', 'code', 'days'] } } }, required: ['competencies'] };
      const prompt = `Extract the learning competencies explicitly stated in this approved lesson plan. Lesson competency: ${plan.competency || ''}. Topic: ${plan.topic || ''}. Session objectives: ${JSON.stringify(plan.sessions || [])}. Return only competency statements supported by this source; do not invent official codes (leave code blank unless the source gives one). Set a positive days value that totals ${Math.max(1, (plan.sessions || []).length)} teaching days across the extracted rows. Return concise structured JSON.`;
      try {
        const result = await aiText(tosRoot, prompt, schema);
        if (!Array.isArray(result.competencies) || !result.competencies.length) throw new Error('The AI model did not find a competency in this plan.');
        competencies.replaceChildren();
        result.competencies.slice(0, 20).forEach((row) => addCompetency({ competency: String(row.competency || ''), code: String(row.code || ''), days: Number(row.days) > 0 ? Number(row.days) : 1 }));
        update(); setStatus('Competencies drafted from the approved plan. Verify statements, official codes, and days taught.', 'ready');
      } catch (error) { setStatus(error.message || 'Competency reading failed. Check your key and retry.', 'error'); }
      finally { button.disabled = false; }
    });
    update();
  }

  const presentationRoot = document.querySelector('[data-presentation-tool]');
  if (presentationRoot) {
    const plan = parseData(presentationRoot, 'plan') || {};
    const status = presentationRoot.querySelector('[data-pres-status]');
    const slideContainer = presentationRoot.querySelector('[data-pres-slides]');
    const downloadButton = presentationRoot.querySelector('[data-pres-download]');
    let slides = [];
    const make = (tag, cls, value = '') => { const node = document.createElement(tag); if (cls) node.className = cls; if (value !== '') node.textContent = value; return node; };
    const setStatus = (message, state = '') => { status.textContent = message; status.dataset.state = state; };
    const renderSlides = () => {
      slideContainer.replaceChildren();
      if (!slides.length) slideContainer.append(make('div', 'presentation-empty', 'Draft slides from your approved lesson plan to begin.'));
      slides.forEach((slide, index) => {
        const card = make('article', 'presentation-slide-card'); const heading = make('div', 'presentation-slide-heading');
        heading.append(make('span', 'approved-tool-step', String(index + 1)));
        const remove = make('button', 'tos-remove-row', 'Remove'); remove.type = 'button'; remove.addEventListener('click', () => { slides.splice(index, 1); renderSlides(); }); heading.append(remove);
        const title = make('input'); title.type = 'text'; title.maxLength = 150; title.value = slide.title || ''; title.setAttribute('aria-label', `Slide ${index + 1} title`); title.addEventListener('input', () => { slides[index].title = title.value; });
        const body = make('textarea'); body.rows = Math.min(8, Math.max(4, (slide.body || []).length + 1)); body.maxLength = 5000; body.value = Array.isArray(slide.body) ? slide.body.join('\n') : String(slide.body || ''); body.placeholder = 'One key point per line'; body.setAttribute('aria-label', `Slide ${index + 1} content`); body.addEventListener('input', () => { slides[index].body = body.value.split(/\n+/).map((line) => line.trim()).filter(Boolean); });
        card.append(heading, title, body); slideContainer.append(card);
      });
      presentationRoot.querySelector('[data-pres-count]').textContent = `${slides.length} slide${slides.length === 1 ? '' : 's'}`;
      downloadButton.disabled = slides.length < 1;
    };
    presentationRoot.querySelector('[data-pres-add-slide]').addEventListener('click', () => { slides.push({ title: 'New slide', body: ['Add a clear learning point.'] }); renderSlides(); });
    presentationRoot.querySelector('[data-pres-generate]').addEventListener('click', async (event) => {
      const aiChoice = window.iSchoolAI?.getChoice(presentationRoot); if (!aiChoice?.provider || !aiChoice?.model) { setStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
      const button = event.currentTarget; button.disabled = true; setStatus('Your selected AI model is drafting the slide outline…');
      const requested = Math.max(4, Math.min(12, Math.round(Number(presentationRoot.querySelector('[data-pres-slide-count]').value) || 7)));
      const sessionBrief = (plan.sessions || []).map((session, index) => ({ session: index + 1, objectives: session.objectives, lessonActivity: session.learningExperiences || session.procedures || session.procedure || '', assessment: session.assessment || session.evaluation || '' }));
      const schema = { type: 'object', properties: { slides: { type: 'array', minItems: 4, maxItems: 12, items: { type: 'object', properties: { title: { type: 'string' }, body: { type: 'array', items: { type: 'string' } }, speakerNotes: { type: 'string' } }, required: ['title', 'body', 'speakerNotes'] } } }, required: ['slides'] };
      const prompt = `Create exactly ${requested} concise classroom presentation slides as an editable outline for ${plan.gradeLevel || ''} ${plan.subject || ''}. Lesson: ${plan.lessonTitle || ''}. Topic: ${plan.topic || ''}. Competency: ${plan.competency || ''}. Session source: ${JSON.stringify(sessionBrief)}. Emphasis: ${presentationRoot.querySelector('[data-pres-audience]').value.trim() || 'Introduce the topic, explain key ideas, include a learner activity, check understanding, and close with a summary.'}. Keep language age-appropriate, accurate to the provided plan, and avoid unsupported claims. Each slide has a short title, 2-5 body points, and speaker notes. Return JSON only.`;
      try {
        const result = await aiText(presentationRoot, prompt, schema);
        if (!Array.isArray(result.slides) || result.slides.length < 1) throw new Error('The AI model returned no slides.');
        slides = result.slides.slice(0, requested).map((slide) => ({ title: String(slide.title || 'Lesson slide'), body: Array.isArray(slide.body) ? slide.body.map(String) : [String(slide.body || '')], speakerNotes: String(slide.speakerNotes || '') }));
        renderSlides(); setStatus('Slide draft ready. Edit and review the content before download.', 'ready');
      } catch (error) { setStatus(error.message || 'Slide drafting failed. Check your key and retry.', 'error'); }
      finally { button.disabled = false; }
    });

    const crc32 = (bytes) => { let crc = -1; for (const byte of bytes) { crc ^= byte; for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xEDB88320 : 0); } return (crc ^ -1) >>> 0; };
    const le = (size, values) => { const buffer = new ArrayBuffer(size); const view = new DataView(buffer); values.forEach(([offset, value, length]) => length === 4 ? view.setUint32(offset, value >>> 0, true) : view.setUint16(offset, value, true)); return new Uint8Array(buffer); };
    const zip = (files, mime) => {
      const encoder = new TextEncoder(); const local = []; const central = []; let offset = 0;
      files.forEach(({ name, content }) => {
        const filename = encoder.encode(name); const body = encoder.encode(content); const crc = crc32(body);
        const header = le(30, [[0, 0x04034B50, 4], [4, 20, 2], [6, 0, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, crc, 4], [18, body.length, 4], [22, body.length, 4], [26, filename.length, 2], [28, 0, 2]]);
        local.push(header, filename, body);
        const dir = le(46, [[0, 0x02014B50, 4], [4, 20, 2], [6, 20, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, 0, 2], [16, crc, 4], [20, body.length, 4], [24, body.length, 4], [28, filename.length, 2], [30, 0, 2], [32, 0, 2], [34, 0, 2], [36, 0, 4], [42, offset, 4]]);
        central.push(dir, filename); offset += header.length + filename.length + body.length;
      });
      const directoryOffset = offset; const directorySize = central.reduce((sum, part) => sum + part.length, 0);
      const end = le(22, [[0, 0x06054B50, 4], [4, 0, 2], [6, 0, 2], [8, files.length, 2], [10, files.length, 2], [12, directorySize, 4], [16, directoryOffset, 4], [20, 0, 2]]);
      return new Blob([...local, ...central, end], { type: mime });
    };
    const shape = (id, name, x, y, cx, cy, text, options = {}) => {
      const paragraphs = String(text ?? '').split(/\n+/).filter(Boolean).map((line) => `<a:p><a:pPr${options.bullet ? ' marL="304800" indent="-228600"><a:buChar char="•"' : ''}/>${options.bullet ? '</a:pPr>' : ''}<a:r><a:rPr lang="en-US" sz="${options.fontSize || 2000}" b="${options.bold ? 1 : 0}"><a:solidFill><a:srgbClr val="${options.color || '17315E'}"/></a:solidFill><a:latin typeface="Aptos"/></a:rPr><a:t xml:space="preserve">${xml(line)}</a:t></a:r><a:endParaRPr lang="en-US"/></a:p>`).join('');
      return `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="${xml(name)}"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="${x}" y="${y}"/><a:ext cx="${cx}" cy="${cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/><a:ln><a:noFill/></a:ln></p:spPr><p:txBody><a:bodyPr wrap="square" lIns="0" rIns="0" tIns="0" bIns="0" anchor="t"><a:spAutoFit/></a:bodyPr><a:lstStyle/>${paragraphs || '<a:p><a:endParaRPr lang="en-US"/></a:p>'}</p:txBody></p:sp>`;
    };
    const slideXml = (slide, index) => {
      const bodyText = Array.isArray(slide.body) ? slide.body.join('\n') : String(slide.body || '');
      return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld name="Slide ${index + 1}"><p:bg><p:bgPr><a:solidFill><a:srgbClr val="F6F8FC"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr><p:sp><p:nvSpPr><p:cNvPr id="2" name="Accent bar"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="12192000" cy="152400"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:solidFill><a:srgbClr val="173D78"/></a:solidFill><a:ln><a:noFill/></a:ln></p:spPr></p:sp>${shape(3, 'Slide title', 720000, 600000, 10800000, 1050000, slide.title, { fontSize: 3000, bold: true })}${shape(4, 'Lesson content', 900000, 1950000, 10440000, 4200000, bodyText, { fontSize: 2100, bullet: true })}${shape(5, 'Footer', 720000, 6200000, 10800000, 400000, `${plan.subject || 'Learning area'}  ·  ${plan.gradeLevel || ''}  ·  ${index + 1}`, { fontSize: 1100, color: '58708F' })}</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>`;
    };
    const buildPptx = () => {
      const slideIds = slides.map((_, index) => `<p:sldId id="${256 + index}" r:id="rId${index + 2}"/>`).join('');
      const slideRelations = slides.map((_, index) => `<Relationship Id="rId${index + 2}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide${index + 1}.xml"/>`).join('');
      const slideTypes = slides.map((_, index) => `<Override PartName="/ppt/slides/slide${index + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>`).join('');
      const files = [
        { name: '[Content_Types].xml', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/><Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/><Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/><Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>${slideTypes}</Types>` },
        { name: '_rels/.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/></Relationships>' },
        { name: 'ppt/presentation.xml', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:sldIdLst>${slideIds}</p:sldIdLst><p:sldSz cx="12192000" cy="6858000" type="screen16x9"/><p:notesSz cx="6858000" cy="9144000"/><p:defaultTextStyle><a:defPPr><a:defRPr lang="en-US"/></a:defPPr></p:defaultTextStyle></p:presentation>` },
        { name: 'ppt/_rels/presentation.xml.rels', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>${slideRelations}</Relationships>` },
        { name: 'ppt/slideMasters/slideMaster1.xml', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld><p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/><p:sldLayoutIdLst><p:sldLayoutId id="1" r:id="rId1"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:titleStyle><p:bodyStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:bodyStyle><p:otherStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:otherStyle></p:txStyles></p:sldMaster>' },
        { name: 'ppt/slideMasters/_rels/slideMaster1.xml.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/></Relationships>' },
        { name: 'ppt/slideLayouts/slideLayout1.xml', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldLayout xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" type="blank" preserve="1"><p:cSld name="Blank"><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>' },
        { name: 'ppt/slideLayouts/_rels/slideLayout1.xml.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/></Relationships>' },
        { name: 'ppt/theme/theme1.xml', content: '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="DepEd Portal"><a:themeElements><a:clrScheme name="DepEd"><a:dk1><a:srgbClr val="17315E"/></a:dk1><a:lt1><a:srgbClr val="FFFFFF"/></a:lt1><a:dk2><a:srgbClr val="102B50"/></a:dk2><a:lt2><a:srgbClr val="F6F8FC"/></a:lt2><a:accent1><a:srgbClr val="173D78"/></a:accent1><a:accent2><a:srgbClr val="C8102E"/></a:accent2><a:accent3><a:srgbClr val="4B91D1"/></a:accent3><a:accent4><a:srgbClr val="72B7A0"/></a:accent4><a:accent5><a:srgbClr val="EDC76A"/></a:accent5><a:accent6><a:srgbClr val="8493A8"/></a:accent6><a:hlink><a:srgbClr val="0563C1"/></a:hlink><a:folHlink><a:srgbClr val="954F72"/></a:folHlink></a:clrScheme><a:fontScheme name="Aptos"><a:majorFont><a:latin typeface="Aptos Display"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont><a:minorFont><a:latin typeface="Aptos"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont></a:fontScheme><a:fmtScheme name="Office"><a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:fillStyleLst><a:lnStyleLst><a:ln w="6350"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln><a:ln w="12700"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln><a:ln w="19050"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln></a:lnStyleLst><a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst><a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>' },
        ...slides.map((slide, index) => ({ name: `ppt/slides/slide${index + 1}.xml`, content: slideXml(slide, index) })),
        ...slides.map((_, index) => ({ name: `ppt/slides/_rels/slide${index + 1}.xml.rels`, content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/></Relationships>' })),
      ];
      return zip(files, 'application/vnd.openxmlformats-officedocument.presentationml.presentation');
    };
    downloadButton.addEventListener('click', () => {
      if (!slides.length) return;
      const blob = buildPptx(); const url = URL.createObjectURL(blob); const anchor = document.createElement('a');
      anchor.href = url; anchor.download = `${safeFileName(plan.lessonTitle)}.pptx`; document.body.append(anchor); anchor.click(); anchor.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000); setStatus('Editable PowerPoint downloaded. Review it in your presentation app before class.', 'ready');
    });
    renderSlides();
  }
})();
