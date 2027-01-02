(() => {
  const root = document.querySelector('[data-research-workspace]');
  const dialogs = [...document.querySelectorAll('.research-dialog, .research-confirm-dialog')];

  const closeDialog = (dialog) => {
    if (dialog instanceof HTMLDialogElement && dialog.open) dialog.close();
  };

  document.querySelectorAll('[data-open-detail]').forEach((button) => {
    button.addEventListener('click', () => {
      const dialog = document.getElementById(button.dataset.openDetail || '');
      if (dialog instanceof HTMLDialogElement) {
        dialog.showModal();
        const proposalId = dialog.id.match(/^proposal-detail-(\d+)$/)?.[1];
        if (proposalId) {
          const url = new URL(window.location.href);
          url.searchParams.set('proposal', proposalId);
          url.searchParams.set('view', 'detail');
          url.searchParams.delete('editor');
          window.history.replaceState(window.history.state, '', url);
        }
      }
    });
  });

  document.querySelectorAll('[data-close-dialog]').forEach((button) => {
    button.addEventListener('click', () => closeDialog(button.closest('dialog')));
  });

  dialogs.forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeDialog(dialog);
    });
    dialog.addEventListener('close', () => {
      const proposalId = dialog.id.match(/^proposal-detail-(\d+)$/)?.[1];
      if (!proposalId) return;
      const url = new URL(window.location.href);
      if (url.searchParams.get('proposal') !== proposalId || url.searchParams.get('view') !== 'detail') return;
      url.searchParams.delete('proposal');
      url.searchParams.delete('view');
      window.history.replaceState(window.history.state, '', url);
    });
  });

  const proposalDialog = document.querySelector('[data-proposal-dialog]');
  const proposalForm = proposalDialog?.querySelector('[data-proposal-form]');
  const proposalTypeSelect = proposalForm?.querySelector('[data-proposal-type-select]');
  const proposalTitle = proposalDialog?.querySelector('#proposal-form-title');
  const researchFields = proposalForm?.querySelector('[data-research-fields]');
  const projectFields = proposalForm?.querySelector('[data-project-fields]');
  const updateProposalFields = () => {
    if (!proposalTypeSelect || !researchFields || !projectFields) return;
    const isResearch = proposalTypeSelect.value === 'research';
    researchFields.hidden = !isResearch;
    projectFields.hidden = isResearch;
  };

  const openProposalForm = (type = 'research', data = null) => {
    if (!(proposalDialog instanceof HTMLDialogElement) || !proposalForm) return;
    proposalForm.reset();
    proposalForm.elements.namedItem('proposal_id').value = '';
    proposalForm.elements.namedItem('proposal_type').value = type;
    if (data) {
      proposalForm.elements.namedItem('proposal_id').value = data.id ? String(data.id) : '';
      Object.entries(data).forEach(([key, value]) => {
        const field = proposalForm.elements.namedItem(key);
        if (field && value !== null && value !== undefined) field.value = String(value);
      });
      if (proposalTitle) proposalTitle.textContent = 'Edit proposal draft';
    } else if (proposalTitle) {
      proposalTitle.textContent = type === 'project' ? 'New school project proposal' : 'New research proposal';
    }
    updateProposalFields();
    proposalDialog.showModal();
  };

  document.querySelectorAll('[data-open-proposal-form]').forEach((button) => {
    button.addEventListener('click', () => openProposalForm(button.dataset.proposalType || 'research'));
  });

  document.querySelectorAll('[data-edit-proposal]').forEach((button) => {
    button.addEventListener('click', () => {
      let data = null;
      try { data = JSON.parse(button.dataset.editProposal || 'null'); } catch { return; }
      if (!data) return;
      closeDialog(button.closest('dialog'));
      openProposalForm(data.proposal_type || 'research', data);
    });
  });

  proposalTypeSelect?.addEventListener('change', updateProposalFields);
  updateProposalFields();

  const documentDialog = document.querySelector('[data-document-dialog]');
  const documentForm = documentDialog?.querySelector('[data-document-form]');
  const documentRecipient = documentForm?.querySelector('[data-document-recipient]');
  const classWrap = documentForm?.querySelector('[data-document-class-wrap]');
  const classSelect = documentForm?.querySelector('[data-document-class]');
  const learnerGroup = documentRecipient?.querySelector('[data-document-learner-group]');
  const allLearnersOption = documentRecipient?.querySelector('option[value="all"]');
  const individualSharingEnabled = documentRecipient?.dataset.individualSharingEnabled === '1';
  const updateDocumentAudience = () => {
    if (classWrap) classWrap.hidden = false;
    if (classSelect) {
      classSelect.required = true;
    }
    const selectedClass = classSelect?.selectedOptions?.[0];
    const className = classSelect?.value ? selectedClass?.textContent?.trim() || 'selected class' : '';
    if (allLearnersOption) allLearnersOption.textContent = className ? `All learners in ${className}` : 'All learners in the selected class';
    if (learnerGroup) {
      learnerGroup.replaceChildren();
      const learners = selectedClass?.dataset.learners ? JSON.parse(selectedClass.dataset.learners) : [];
      learnerGroup.label = className ? `Students in ${className} (${learners.length})` : 'Students in selected class';
      learnerGroup.disabled = !className;
      if (className && learners.length) {
        learners.forEach((learner) => {
          const option = document.createElement('option');
          option.value = `learner:${learner.learner_id}`;
          option.textContent = learner.name;
          option.disabled = !individualSharingEnabled;
          learnerGroup.append(option);
        });
      } else if (className) {
        const option = document.createElement('option');
        option.textContent = 'No active learners found';
        option.disabled = true;
        learnerGroup.append(option);
      }
    }
  };
  document.querySelectorAll('[data-open-document-form]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!(documentDialog instanceof HTMLDialogElement) || !documentForm) return;
      documentForm.reset();
      updateDocumentAudience();
      documentDialog.showModal();
    });
  });
  classSelect?.addEventListener('change', () => {
    if (documentRecipient) documentRecipient.value = 'all';
    updateDocumentAudience();
  });
  updateDocumentAudience();

  const authoringDialog = document.querySelector('[data-document-authoring-dialog]');
  const generatedType = authoringDialog?.querySelector('[data-generated-document-type]');
  const generatedTitle = authoringDialog?.querySelector('[data-generated-document-title]');
  const generatedContext = authoringDialog?.querySelector('[data-generated-document-context]');
  const generatedNotes = authoringDialog?.querySelector('[data-generated-document-notes]');
  const generatedOutput = authoringDialog?.querySelector('[data-generated-document-output]');
  const generateDocumentButton = authoringDialog?.querySelector('[data-generate-school-document]');
  const downloadDocumentButton = authoringDialog?.querySelector('[data-download-school-document]');
  const saveDocumentButton = authoringDialog?.querySelector('[data-save-school-document]');
  const sendDocumentButton = authoringDialog?.querySelector('[data-send-school-document]');
  const schoolDocumentRecipient = authoringDialog?.querySelector('[data-school-work-document-recipient]');
  const printDocumentButton = authoringDialog?.querySelector('[data-print-school-document]');
  const documentStatus = authoringDialog?.querySelector('[data-school-document-status]');
  const documentPreview = authoringDialog?.querySelector('[data-generated-document-preview]');
  const documentPreviewTitle = authoringDialog?.querySelector('[data-generated-document-preview-title]');
  const documentPreviewBody = authoringDialog?.querySelector('[data-generated-document-preview-body]');
  let generatedDocumentText = '';

  const setGeneratedDocument = (text) => {
    generatedDocumentText = String(text || '');
    if (generatedOutput && generatedOutput.value !== generatedDocumentText) generatedOutput.value = generatedDocumentText;
    const ready = generatedDocumentText.trim().length > 0;
    if (downloadDocumentButton) downloadDocumentButton.disabled = !ready;
    if (saveDocumentButton) saveDocumentButton.disabled = !ready;
    if (printDocumentButton) printDocumentButton.disabled = !ready;
    if (sendDocumentButton) sendDocumentButton.disabled = !ready || !schoolDocumentRecipient?.value;
    if (documentPreview) documentPreview.hidden = !ready;
    if (documentPreviewTitle) documentPreviewTitle.textContent = generatedTitle?.value.trim() || generatedType?.value || 'School document';
    if (documentPreviewBody) documentPreviewBody.textContent = generatedDocumentText;
  };

  document.querySelectorAll('[data-open-document-authoring]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!(authoringDialog instanceof HTMLDialogElement)) return;
      authoringDialog.querySelector('form')?.reset();
      if (generatedTitle) generatedTitle.value = '';
      if (generatedContext) generatedContext.value = '';
      if (generatedNotes) generatedNotes.value = '';
      if (documentStatus) documentStatus.textContent = '';
      setGeneratedDocument('');
      authoringDialog.showModal();
    });
  });

  generatedOutput?.addEventListener('input', () => setGeneratedDocument(generatedOutput.value));
  schoolDocumentRecipient?.addEventListener('change', () => setGeneratedDocument(generatedOutput?.value || ''));
  generatedTitle?.addEventListener('input', () => {
    if (documentPreviewTitle) documentPreviewTitle.textContent = generatedTitle.value.trim() || generatedType?.value || 'School document';
  });

  generateDocumentButton?.addEventListener('click', () => {
    const title = generatedTitle?.value.trim() || '';
    const context = generatedContext?.value.trim() || '';
    const notes = generatedNotes?.value.trim() || '';
    if (!title) {
      if (documentStatus) documentStatus.textContent = 'Enter a working title first.';
      generatedTitle?.focus();
      return;
    }
    const type = generatedType?.value || 'School document';
    const sections = {
      'School memorandum': ['To / From / Date', '[Teacher to complete recipient, sender, and date]', 'Subject', title, 'Purpose and context', context || '[Teacher to add verified purpose and context]', 'Details and requested action', notes || '[Teacher to add verified details and requested action]', 'Prepared by / review', '[Teacher to complete name, role, and review details]'],
      'Narrative report': ['Activity and context', context || '[Teacher to add verified activity and context]', 'Verified details', notes || '[Teacher to add dates, actions, participants by group, and evidence]', 'Results and next steps', '[Teacher to record verified results and proposed next steps]'],
      'Meeting minutes': ['Meeting details', context || '[Teacher to complete date, time, location, and purpose]', 'Attendees by role', '[Teacher to complete]', 'Agenda and discussion', notes || '[Teacher to record agenda items and discussion]', 'Decisions and action items', '[Teacher to record each decision, responsible role, and due date]'],
      'Intervention plan': ['Context and learning goal', context || '[Teacher to add verified class context and goal]', 'Planned steps and resources', notes || '[Teacher to add steps and available resources]', 'Schedule and responsible roles', '[Teacher to complete]', 'Evidence and review date', '[Teacher to define evidence and review date]'],
      'Action plan': ['Goal and context', context || '[Teacher to add verified goal and context]', 'Actions and resources', notes || '[Teacher to add actions and available resources]', 'Timeline and responsible roles', '[Teacher to complete]', 'Evidence of completion', '[Teacher to define evidence]'],
      'Parent or guardian notice': ['Purpose', context || '[Teacher to add the verified purpose of this notice]', 'Important details', notes || '[Teacher to add dates, actions, and materials]', 'Response or contact instructions', '[Teacher to complete approved contact and response details]'],
      'Teacher reflection': ['Teaching context', context || '[Teacher to describe the lesson or activity]', 'Evidence observed', notes || '[Teacher to add verified learner work or class-level evidence]', 'What worked and what needs adjustment', '[Teacher to complete]', 'Next step', '[Teacher to complete]'],
      'Other teaching document': ['Purpose and context', context || '[Teacher to add verified purpose and context]', 'Verified details', notes || '[Teacher to add verified facts]', 'Next steps / review', '[Teacher to complete]'],
    }[type] || ['Purpose and context', context || '[Teacher to add verified purpose and context]', 'Verified details', notes || '[Teacher to add verified facts]', 'Next steps / review', '[Teacher to complete]'];
    const body = [`${title}`, '', `Document type: ${type}`, '', ...Array.from({ length: sections.length / 2 }, (_, index) => `${sections[index * 2]}\n${sections[index * 2 + 1]}${index < sections.length / 2 - 1 ? '\n\n' : ''}`)].join('\n');
    setGeneratedDocument(body);
    if (documentStatus) documentStatus.textContent = 'Editable outline ready from the details you supplied. Complete the bracketed fields and review it before sending.';
  });
  const rtfEscape = (value) => String(value || '').replace(/\\/g, '\\\\').replace(/[{}]/g, '\\$&').replace(/[^\x00-\x7F]/g, (character) => {
    const code = character.charCodeAt(0);
    return `\\u${code > 32767 ? code - 65536 : code}?`;
  });
  const makeRtf = () => {
    const title = generatedTitle?.value.trim() || generatedType?.value || 'School document';
    const body = (generatedOutput?.value || generatedDocumentText).replace(/\r\n?/g, '\n').split('\n').map(rtfEscape).join('\\par\n');
    return `{\\rtf1\\ansi\\deff0{\\fonttbl{\\f0 Calibri;}}\\viewkind4\\uc1\\f0\\fs22\\b ${rtfEscape(title)}\\b0\\par\\par ${body}\\par}`;
  };
  const documentSlug = () => (generatedTitle?.value || 'school-document').trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'school-document';

  downloadDocumentButton?.addEventListener('click', () => {
    if (!generatedDocumentText) return;
    const blob = new Blob([makeRtf()], { type: 'application/rtf;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = `${documentSlug()}-draft.rtf`;
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  });

  saveDocumentButton?.addEventListener('click', () => {
    if (!generatedDocumentText || !(documentDialog instanceof HTMLDialogElement) || !documentForm) return;
    const fileInput = documentForm.querySelector('input[name="school_document"]');
    if (!(fileInput instanceof HTMLInputElement)) return;
    try {
      const file = new File([makeRtf()], `${documentSlug()}-draft.rtf`, { type: 'application/rtf' });
      const transfer = new DataTransfer();
      transfer.items.add(file);
      fileInput.files = transfer.files;
      documentForm.elements.namedItem('title').value = generatedTitle?.value.trim() || generatedType?.value || 'School document draft';
      documentForm.elements.namedItem('category').value = 'Other learning material';
      documentForm.elements.namedItem('description').value = `${generatedType?.value || 'School document'} working draft. Teacher review required.`;
      documentForm.elements.namedItem('audience').value = 'class';
      documentForm.elements.namedItem('recipient').value = 'all';
      updateDocumentAudience();
      closeDialog(authoringDialog);
      documentDialog.showModal();
      if (documentStatus) documentStatus.textContent = 'Choose a class, then share the file with every active learner in that class.';
    } catch {
      if (documentStatus) documentStatus.textContent = 'This browser could not attach the generated file. Download the RTF and upload it using Add document.';
    }
  });

  printDocumentButton?.addEventListener('click', () => {
    if (!generatedDocumentText || !(authoringDialog instanceof HTMLDialogElement)) return;
    const wasOpen = authoringDialog.open;
    if (!wasOpen) authoringDialog.showModal();
    document.documentElement.dataset.printSchoolDocument = '1';
    window.addEventListener('afterprint', () => { delete document.documentElement.dataset.printSchoolDocument; }, { once: true });
    window.print();
    setTimeout(() => { delete document.documentElement.dataset.printSchoolDocument; }, 1500);
  });

  const confirmDialog = document.querySelector('[data-confirm-dialog]');
  const confirmMessage = confirmDialog?.querySelector('[data-confirm-message]');
  const confirmButton = confirmDialog?.querySelector('[data-confirm-submit]');
  const cancelButton = confirmDialog?.querySelector('[data-confirm-cancel]');
  let pendingSubmission = null;

  const requestedProposalId = new URLSearchParams(window.location.search).get('proposal');
  const proposalQuery = new URLSearchParams(window.location.search);
  const requestedEditor = proposalQuery.get('editor') === '1';
  const requestedDetails = proposalQuery.get('view') === 'detail';
  if (requestedProposalId && /^\d+$/.test(requestedProposalId)) {
    const requestedDialog = document.getElementById(`proposal-detail-${requestedProposalId}`);
    const hasEditableProposal = [...document.querySelectorAll('[data-edit-template-proposal]')].some((button) => {
      try { return Number(JSON.parse(button.dataset.editTemplateProposal || 'null')?.id || 0) === Number(requestedProposalId); }
      catch { return false; }
    });
    const shouldOpenEditor = hasEditableProposal && (requestedEditor || !requestedDetails);
    if (!shouldOpenEditor && requestedDialog instanceof HTMLDialogElement) requestedDialog.showModal();
  }

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const submitter = event.submitter instanceof HTMLButtonElement ? event.submitter : null;
    const message = submitter?.dataset.confirm || form.dataset.confirm;
    if (!message || !confirmDialog || !(confirmDialog instanceof HTMLDialogElement)) return;
    if (form.dataset.confirmed === '1') {
      delete form.dataset.confirmed;
      return;
    }
    event.preventDefault();
    pendingSubmission = { form, submitter };
    if (confirmMessage) confirmMessage.textContent = message;
    confirmDialog.showModal();
  });

  confirmButton?.addEventListener('click', () => {
    if (!pendingSubmission) return;
    const { form, submitter } = pendingSubmission;
    pendingSubmission = null;
    if (form instanceof HTMLFormElement) {
      form.dataset.confirmed = '1';
      closeDialog(confirmDialog);
      if (submitter) form.requestSubmit(submitter);
      else form.requestSubmit();
    }
  });

  cancelButton?.addEventListener('click', () => {
    pendingSubmission = null;
    closeDialog(confirmDialog);
  });

  if (root) {
    root.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        const active = dialogs.find((dialog) => dialog instanceof HTMLDialogElement && dialog.open);
        if (active) closeDialog(active);
      }
    });
  }
})();
