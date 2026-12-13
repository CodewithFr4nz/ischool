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
  const proposalAiButton = proposalForm?.querySelector('[data-proposal-ai-draft]');
  const proposalAiStatus = proposalForm?.querySelector('[data-proposal-ai-status]');
  const aiText = (prompt, schema) => window.iSchoolAI.generateJson(root, prompt, schema);

    proposalAiButton?.addEventListener('click', async () => {
    if (!proposalForm || proposalAiButton.disabled) return;
    const aiChoice = window.iSchoolAI?.getChoice(root);
    if (!aiChoice?.provider || !aiChoice?.model) {
      if (proposalAiStatus) proposalAiStatus.textContent = 'Connect and test an AI provider in AI Connections, then choose an available model.';
      return;
    }
    const value = (name) => String(proposalForm.elements.namedItem(name)?.value || '').trim();
    const type = value('proposal_type') === 'project' ? 'project' : 'research';
    const title = value('title');
    if (!title) {
      if (proposalAiStatus) proposalAiStatus.textContent = 'Add a working title before asking the selected model to draft the proposal.';
      proposalForm.elements.namedItem('title')?.focus();
      return;
    }

    const fields = type === 'research'
      ? ['summary', 'problem_statement', 'objectives', 'methodology']
      : ['summary', 'problem_statement', 'objectives', 'work_plan'];
    const blankFields = fields.filter((name) => !value(name));
    if (!blankFields.length) {
      if (proposalAiStatus) proposalAiStatus.textContent = 'All draftable fields already contain text. Clear a field if you want the selected model to draft it.';
      return;
    }

    const schema = {
      type: 'object',
      properties: {
        summary: { type: 'string' },
        problem_statement: { type: 'string' },
        objectives: { type: 'string' },
        methodology: { type: 'string' },
        work_plan: { type: 'string' },
      },
      required: ['summary', 'problem_statement', 'objectives', 'methodology', 'work_plan'],
    };
    const context = {
      type: type === 'research' ? 'teacher research proposal' : 'SIP/AIP-linked school project proposal',
      title,
      overview: value('summary'),
      needOrProblem: value('problem_statement'),
      objectives: value('objectives'),
      researchCategory: value('research_type'),
      researchTheme: value('research_theme'),
      methodAndParticipants: value('methodology'),
      schoolPriority: value('project_priority'),
      workPlanAndTimeline: value('work_plan'),
      fundingSource: value('funding_source'),
    };
    const prompt = `Help a DepEd teacher develop a ${context.type}. Return concise, editable draft text for each requested field. Use only facts and evidence supplied in the teacher's notes. Do not invent local statistics, study results, citations, budgets, dates, participant identities, school approvals, or policy requirements. If required evidence or a decision is missing, write a clear bracketed placeholder such as [teacher to add local evidence] instead of guessing. Keep the wording respectful, feasible, and suitable for a school review draft. Do not include learner names, LRNs, individual scores, or sensitive data. Existing text is context and must not be rewritten. Requested empty fields: ${blankFields.join(', ')}. Teacher context: ${JSON.stringify(context)}`;

    proposalAiButton.disabled = true;
    if (proposalAiStatus) proposalAiStatus.textContent = 'Drafting the empty fields with your selected AI model…';
    try {
      const draft = await aiText(prompt, schema);
      const labels = {
        summary: 'overview', problem_statement: 'problem statement', objectives: 'objectives',
        methodology: 'method and participants', work_plan: 'work plan',
      };
      const inserted = [];
      blankFields.forEach((name) => {
        const field = proposalForm.elements.namedItem(name);
        const text = String(draft?.[name] || '').trim();
        if (field && text && !String(field.value || '').trim()) {
          field.value = text;
          field.dispatchEvent(new Event('input', { bubbles: true }));
          inserted.push(labels[name] || name);
        }
      });
      if (!inserted.length) throw new Error('The selected AI model returned empty text for the requested fields. Try again with more context.');
      if (proposalAiStatus) proposalAiStatus.textContent = `Drafted ${inserted.join(', ')}. Review every statement, replace placeholders with evidence, and add references before submitting.`;
    } catch (error) {
      if (proposalAiStatus) proposalAiStatus.textContent = error?.message || 'The selected AI model could not draft the proposal. Check the connection and try again.';
    } finally {
      proposalAiButton.disabled = false;
    }
  });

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

  generateDocumentButton?.addEventListener('click', async () => {
    const title = generatedTitle?.value.trim() || '';
    const context = generatedContext?.value.trim() || '';
    const notes = generatedNotes?.value.trim() || '';
    const aiChoice = window.iSchoolAI?.getChoice(root);
    if (!aiChoice?.provider || !aiChoice?.model) {
      if (documentStatus) documentStatus.textContent = 'Connect and test an AI provider in AI Connections, then choose an available model.';
      return;
    }
    if (!title || (!context && !notes)) {
      if (documentStatus) documentStatus.textContent = 'Enter a title and some verified context or details before drafting.';
      (title ? generatedContext : generatedTitle)?.focus();
      return;
    }
    const schema = { type: 'object', properties: { document_text: { type: 'string' } }, required: ['document_text'] };
    const prompt = `Draft a concise, editable ${generatedType?.value || 'school document'} for a DepEd teacher. Use only details supplied below. Do not invent dates, people, results, approvals, citations, policy requirements, budgets, or learner details. If a critical fact is missing, insert a short bracketed placeholder for the teacher to complete. Use a clear title and useful section headings in plain text. Do not include learner names, LRNs, individual scores, or sensitive personal information. This is an internal draft and must not be presented as an official DepEd form or approved policy. Title: ${title}\nPurpose and context: ${context}\nVerified details to include: ${notes}`;
    generateDocumentButton.disabled = true;
    if (documentStatus) documentStatus.textContent = 'Drafting the document with your selected AI model…';
    try {
      const draft = await aiText(prompt, schema);
      const text = String(draft?.document_text || '').trim();
      if (!text) throw new Error('The selected AI model returned an empty draft. Add more details and try again.');
      setGeneratedDocument(text);
      if (documentStatus) documentStatus.textContent = 'Draft ready. Review every detail and replace placeholders before sharing or using it.';
    } catch (error) {
      if (documentStatus) documentStatus.textContent = error?.message || 'The selected AI model could not draft the document. Check the connection and try again.';
    } finally {
      generateDocumentButton.disabled = false;
    }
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
      documentForm.elements.namedItem('description').value = `AI-assisted ${generatedType?.value || 'school document'} draft. Teacher review required.`;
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
