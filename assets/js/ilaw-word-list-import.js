(() => {
  const list = document.querySelector('[data-ilaw-plan-list]');
  if (!list) return;

  const templateOpenButton = list.querySelector('[data-ilaw-list-template-open]');
  const templateDialog = list.querySelector('[data-ilaw-list-template-dialog]');
  const templateFormat = list.querySelector('[data-ilaw-list-template-format]');
  const templateTitle = list.querySelector('[data-ilaw-list-template-title]');
  const templateStatus = list.querySelector('[data-ilaw-list-template-status]');
  const templateSaveButton = list.querySelector('[data-ilaw-list-template-save]');
  const templateForm = list.querySelector('[data-ilaw-list-template-form]');
  const templateJsonInput = list.querySelector('[data-ilaw-list-template-json]');

  const setTemplateStatus = (message, state = '') => {
    if (!templateStatus) return;
    templateStatus.textContent = message;
    templateStatus.dataset.state = state;
  };

  templateOpenButton?.addEventListener('click', () => {
    if (!templateDialog || templateOpenButton.disabled) return;
    templateFormat.value = 'ilaw';
    templateTitle.value = '';
    setTemplateStatus('');
    templateSaveButton.disabled = false;
    templateSaveButton.textContent = 'Create template';
    templateDialog.showModal();
    templateTitle.focus();
  });
  list.querySelector('[data-ilaw-list-template-cancel]')?.addEventListener('click', () => templateDialog?.close());
  templateDialog?.addEventListener('click', (event) => {
    if (event.target === templateDialog) templateDialog.close();
  });
  templateSaveButton?.addEventListener('click', async () => {
    const title = String(templateTitle?.value || '').trim();
    if (!title) {
      setTemplateStatus('Enter a title for the blank template.', 'error');
      templateTitle?.focus();
      return;
    }
    const labels = {
      ilaw: 'ILAW Lesson Plan (DO 16, s. 2026)',
      dlp: 'DLP (Detailed Lesson Plan)',
      dll: 'DLL (Daily Lesson Log)',
      matatag_exemplar: 'MATATAG Lesson Exemplar',
      semi_detailed: 'Semi-detailed Lesson Plan',
    };
    const formatType = templateFormat?.value || 'ilaw';
    const now = new Date();
    const lessonDate = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    const plan = {
      meta: {
        lessonId: 0,
        lessonTitle: title,
        formatType,
        formatLabel: labels[formatType] || labels.ilaw,
        isBlankTemplate: true,
        subjectId: 0,
        subject: '',
        gradeLevel: '',
        lessonDate,
        topic: '',
        competency: '',
        preparedBy: '',
        checkedBy: '',
        language: 'English',
        framework: '',
        strictMatch: false,
        referenceUrls: '',
      },
      sessions: [],
      templateSections: {},
    };
    templateSaveButton.disabled = true;
    templateSaveButton.textContent = 'Saving…';
    setTemplateStatus('Saving your blank template…');
    try {
      templateJsonInput.value = JSON.stringify(plan);
      const response = await fetch(window.location.href, {
        method: 'POST',
        body: new FormData(templateForm),
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const result = await response.json().catch(() => null);
      if (!response.ok || !result?.ok) {
        throw new Error(result?.error || 'The blank template could not be saved. Try again.');
      }
      const createdPlanId = Number(result.lessonPlanId);
      if (!Number.isInteger(createdPlanId) || createdPlanId < 1) {
        throw new Error('The blank template was saved, but its edit page could not be opened. Find it in My lesson plans and choose Edit.');
      }
      setTemplateStatus('Blank template created and saved as a draft.', 'ready');
      templateSaveButton.textContent = 'Opening editor…';
      const editUrl = new URL(window.location.href);
      editUrl.searchParams.delete('view_ilaw');
      editUrl.searchParams.delete('create');
      editUrl.searchParams.delete('blank_template');
      editUrl.searchParams.delete('ilaw_action');
      editUrl.searchParams.set('open_ilaw', String(createdPlanId));
      editUrl.searchParams.set('focus_edit', '1');
      window.location.assign(editUrl.toString());
    } catch (error) {
      setTemplateStatus(error?.message || 'The blank template could not be saved. Try again.', 'error');
      templateSaveButton.disabled = false;
      templateSaveButton.textContent = 'Create template';
    }
  });

  const openButton = list.querySelector('[data-ilaw-list-import-open]');
  const dialog = list.querySelector('[data-ilaw-list-import-dialog]');
  const target = list.querySelector('[data-ilaw-import-target]');
  const fileInput = list.querySelector('[data-ilaw-import-file]');
  const status = list.querySelector('[data-ilaw-import-status]');
  const submitButton = list.querySelector('[data-ilaw-import-submit]');
  const saveForm = list.querySelector('[data-ilaw-import-save-form]');
  const saveIdInput = list.querySelector('[data-ilaw-import-save-id]');
  const saveJsonInput = list.querySelector('[data-ilaw-import-save-json]');

  const setStatus = (message, state = '') => {
    if (!status) return;
    status.textContent = message;
    status.dataset.state = state;
  };

  openButton?.addEventListener('click', () => {
    if (!dialog || openButton.disabled) return;
    target.value = '';
    fileInput.value = '';
    setStatus('');
    submitButton.disabled = false;
    submitButton.textContent = 'Import edits';
    dialog.showModal();
  });

  list.querySelector('[data-ilaw-import-cancel]')?.addEventListener('click', () => dialog?.close());
  dialog?.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });

  submitButton?.addEventListener('click', async () => {
    const option = target?.selectedOptions?.[0];
    const file = fileInput?.files?.[0];
    const planId = Number(option?.value || 0);
    if (!planId || !option?.dataset.plan) {
      setStatus('Choose the saved lesson-plan draft that matches this Word file.', 'error');
      target?.focus();
      return;
    }
    if (!file) {
      setStatus('Choose the edited .docx file to import.', 'error');
      fileInput?.focus();
      return;
    }
    if (!/\.docx$/i.test(file.name)) {
      setStatus('Choose a Word document with the .docx file extension.', 'error');
      fileInput?.focus();
      return;
    }
    if (!window.ilawWordDocument) {
      setStatus('The Word import tool did not load. Refresh this page and try again.', 'error');
      return;
    }

    submitButton.disabled = true;
    submitButton.textContent = 'Importing…';
    setStatus('Reading the Word document and saving your edits…');
    try {
      const binary = atob(option.dataset.plan);
      const bytes = Uint8Array.from(binary, (character) => character.charCodeAt(0));
      const sourcePlan = JSON.parse(new TextDecoder('utf-8').decode(bytes));
      const documentXml = await window.ilawWordDocument.readWordDocumentXml(file);
      const importedPlan = window.ilawWordDocument.parseWordLessonPlan(documentXml, sourcePlan);
      importedPlan.meta.lessonId = planId;
      importedPlan.meta.workflowStatus = option.dataset.status || 'draft';

      saveIdInput.value = String(planId);
      saveJsonInput.value = JSON.stringify(importedPlan);
      const response = await fetch(window.location.href, {
        method: 'POST',
        body: new FormData(saveForm),
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const result = await response.json().catch(() => null);
      if (!response.ok || !result?.ok) {
        throw new Error(result?.error || 'The Word edits could not be saved. Refresh the lesson-plans page and try again.');
      }

      setStatus('Word edits were imported and saved to the selected draft.', 'ready');
      submitButton.textContent = 'Imported';
      window.setTimeout(() => window.location.reload(), 900);
    } catch (error) {
      setStatus(error?.message || 'The Word edits could not be imported. Check the file and try again.', 'error');
      submitButton.disabled = false;
      submitButton.textContent = 'Import edits';
    }
  });
})();
