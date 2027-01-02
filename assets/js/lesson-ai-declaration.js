(() => {
  const successDialog = document.querySelector('[data-lesson-review-success-dialog]');
  if (successDialog instanceof HTMLDialogElement) {
    successDialog.querySelectorAll('[data-lesson-review-success-close]').forEach((button) => {
      button.addEventListener('click', () => successDialog.close());
    });
    successDialog.addEventListener('click', (event) => {
      if (event.target === successDialog) successDialog.close();
    });
    successDialog.showModal();
  }

  const dialog = document.querySelector('[data-lesson-ai-dialog]');
  if (!(dialog instanceof HTMLDialogElement)) return;

  const category = dialog.querySelector('[data-lesson-ai-category]');
  const detailsWrap = dialog.querySelector('[data-lesson-ai-details-wrap]');
  const details = dialog.querySelector('[data-lesson-ai-details]');
  const attested = dialog.querySelector('[data-lesson-ai-attested]');
  const attestationText = dialog.querySelector('[data-lesson-ai-attestation-text]');
  const confirmButton = dialog.querySelector('[data-lesson-ai-confirm]');
  if (!(category instanceof HTMLSelectElement) || !(detailsWrap instanceof HTMLElement)
    || !(details instanceof HTMLTextAreaElement) || !(attested instanceof HTMLInputElement)
    || !(attestationText instanceof HTMLElement)
    || !(confirmButton instanceof HTMLButtonElement)) return;

  let activeForm = null;
  const updateDetailsVisibility = () => {
    const needsDetails = category.value !== '' && category.value !== 'no_ai';
    detailsWrap.hidden = !needsDetails;
    details.required = needsDetails;
    if (!needsDetails) details.value = '';
    attestationText.textContent = category.value === 'no_ai'
      ? 'I confirm the plan’s core decisions are mine and no AI was used to create or edit this plan.'
      : needsDetails
        ? 'I confirm the plan’s core decisions are mine and I reviewed all AI-assisted output.'
        : 'I confirm the plan’s core decisions are mine and I reviewed the completed plan.';
  };

  const resetDialog = () => {
    category.value = '';
    details.value = '';
    attested.checked = false;
    updateDetailsVisibility();
  };

  document.addEventListener('submit', (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;
    if (!form?.matches('.lesson-submit-review-form') || form.dataset.aiDeclarationReady === '1') return;

    event.preventDefault();
    event.stopImmediatePropagation();
    activeForm = form;
    resetDialog();
    dialog.showModal();
    category.focus();
  }, true);

  category.addEventListener('change', updateDetailsVisibility);

  const closeDialog = () => {
    activeForm = null;
    if (dialog.open) dialog.close();
  };

  dialog.querySelectorAll('[data-lesson-ai-cancel]').forEach((button) => {
    button.addEventListener('click', closeDialog);
  });
  dialog.addEventListener('cancel', () => {
    activeForm = null;
  });
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) closeDialog();
  });

  confirmButton.addEventListener('click', () => {
    if (!activeForm) {
      closeDialog();
      return;
    }
    if (!category.reportValidity()) return;
    if (details.required && !details.reportValidity()) return;
    if (!attested.checked) {
      attested.focus();
      attested.reportValidity();
      return;
    }

    const values = {
      ai_use_declaration: category.value,
      ai_use_details: details.value.trim(),
      ai_use_attested: '1',
    };
    Object.entries(values).forEach(([name, value]) => {
      let input = activeForm.querySelector(`input[type="hidden"][name="${name}"]`);
      if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        activeForm.append(input);
      }
      input.value = value;
    });

    const formToSubmit = activeForm;
    activeForm.dataset.aiDeclarationReady = '1';
    activeForm = null;
    dialog.close();
    formToSubmit.requestSubmit();
  });
})();
