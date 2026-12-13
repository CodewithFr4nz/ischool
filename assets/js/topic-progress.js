(() => {
  const page = document.querySelector('[data-topic-progress-page]');
  if (!page) return;

  const liveMessage = page.querySelector('[data-topic-live-message]');
  let messageTimer = null;
  const deleteDialog = page.querySelector('[data-topic-delete-dialog]');
  const deleteCancel = page.querySelector('[data-topic-delete-cancel]');
  const deleteConfirm = page.querySelector('[data-topic-delete-confirm]');
  let pendingDeleteForm = null;
  let pendingDeleteTrigger = null;

  const showMessage = (message, isError = false) => {
    if (!liveMessage) return;
    liveMessage.textContent = message;
    liveMessage.classList.toggle('is-error', isError);
    liveMessage.hidden = false;
    window.clearTimeout(messageTimer);
    if (!isError) messageTimer = window.setTimeout(() => { liveMessage.hidden = true; }, 4500);
  };

  const updateProgress = (summary, planSummary, planCard) => {
    const total = Number(summary.total_topics || 0);
    const discussed = Number(summary.discussed_topics || 0);
    const inProgress = Number(summary.in_progress_topics ?? Math.max(0, total - discussed));
    const percent = Number(summary.percent || 0);
    const roundedPercent = Math.round(percent);

    page.querySelector('[data-topic-stat="total"]')?.replaceChildren(document.createTextNode(String(total)));
    page.querySelector('[data-topic-stat="discussed"]')?.replaceChildren(document.createTextNode(String(discussed)));
    page.querySelector('[data-topic-stat="in-progress"]')?.replaceChildren(document.createTextNode(String(inProgress)));
    page.querySelector('[data-topic-overall-percent]')?.replaceChildren(document.createTextNode(`${roundedPercent}%`));
    page.querySelector('[data-topic-overall-ratio]')?.replaceChildren(document.createTextNode(`${discussed} of ${total} topics`));

    const overallTrack = page.querySelector('[data-topic-overall-track]');
    const overallFill = page.querySelector('[data-topic-overall-fill]');
    if (overallTrack) overallTrack.setAttribute('aria-valuenow', String(percent));
    if (overallFill) overallFill.style.width = `${percent}%`;

    if (planCard && planSummary) {
      const planTotal = Number(planSummary.total_topics || 0);
      const planDiscussed = Number(planSummary.discussed_topics || 0);
      const planPercent = Number(planSummary.percent || 0);
      planCard.querySelector('[data-plan-topic-ratio]')?.replaceChildren(document.createTextNode(`${planDiscussed} of ${planTotal}`));
      const planTrack = planCard.querySelector('[data-plan-topic-track]');
      const planFill = planCard.querySelector('[data-plan-topic-fill]');
      if (planTrack) planTrack.setAttribute('aria-valuenow', String(planPercent));
      if (planFill) planFill.style.width = `${planPercent}%`;
    }
  };

  page.addEventListener('submit', async (event) => {
    const deleteForm = event.target.closest('[data-topic-delete-form]');
    if (deleteForm) {
      event.preventDefault();
      event.stopImmediatePropagation();
      pendingDeleteForm = deleteForm;
      pendingDeleteTrigger = deleteForm.querySelector('button[type="submit"]');
      const topicName = deleteForm.closest('[data-topic-row]')?.querySelector('[data-topic-name]')?.textContent.trim() || '';
      const topicNameTarget = deleteDialog?.querySelector('[data-topic-delete-name]');
      if (topicNameTarget) topicNameTarget.textContent = topicName || 'this topic';
      const prompt = `Delete "${topicName || 'this topic'}" from this lesson plan? This action cannot be undone.`;
      if (typeof deleteDialog?.showModal === 'function') {
        deleteDialog.showModal();
        deleteCancel?.focus();
      } else if (window.confirm(prompt)) {
        HTMLFormElement.prototype.submit.call(deleteForm);
      } else {
        pendingDeleteForm = null;
        pendingDeleteTrigger = null;
      }
      return;
    }

    const form = event.target.closest('[data-topic-status-form]');
    if (!form) return;
    event.preventDefault();

    const button = form.querySelector('[data-topic-status-button]');
    const row = form.closest('[data-topic-row]');
    const planCard = form.closest('[data-plan-card]');
    const actionField = form.querySelector('input[name="action"]');
    if (!button || !row || !actionField) return;

    const previousAction = actionField.value;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(page.dataset.topicSaveUrl || form.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Topic progress could not be saved.');

      const isDiscussed = result.action === 'mark_discussed';
      row.dataset.topicDiscussed = isDiscussed ? '1' : '0';
      row.classList.toggle('is-discussed', isDiscussed);
      const status = row.querySelector('[data-topic-status]');
      if (status) {
        status.classList.toggle('is-discussed', isDiscussed);
        status.classList.toggle('is-in-progress', !isDiscussed);
        status.innerHTML = isDiscussed ? '<span aria-hidden="true">✓</span>Discussed' : '<span aria-hidden="true">◷</span>In progress';
      }
      const date = row.querySelector('[data-topic-date]');
      if (date) date.textContent = isDiscussed ? `Discussed on ${result.discussed_on}` : 'Not marked as discussed yet';
      actionField.value = isDiscussed ? 'undo_discussed' : 'mark_discussed';
      button.textContent = isDiscussed ? 'Reopen topic' : 'Mark discussed';
      button.classList.toggle('button-primary', !isDiscussed);
      button.classList.toggle('button-quiet', isDiscussed);
      updateProgress(result.summary, result.plan_summary, planCard);
      const filter = page.dataset.topicFilter || 'all';
      const leavesCurrentFilter = (filter === 'in_progress' && isDiscussed) || (filter === 'discussed' && !isDiscussed);
      if (leavesCurrentFilter) {
        row.remove();
        if (planCard && !planCard.querySelector('[data-topic-row]')) {
          const subjectGroup = planCard.closest('[data-subject-group]');
          planCard.remove();
          const remainingPlans = subjectGroup?.querySelectorAll('[data-plan-card]').length || 0;
          const count = subjectGroup?.querySelector('.topic-subject-group-heading span');
          if (count) count.textContent = `${remainingPlans} lesson plan${remainingPlans === 1 ? '' : 's'}`;
          if (subjectGroup && remainingPlans === 0) subjectGroup.remove();
        }
        if (!page.querySelector('[data-plan-card]')) {
          const emptyState = page.querySelector('[data-topic-filter-empty]');
          if (emptyState) emptyState.hidden = false;
        }
      }
      showMessage(isDiscussed ? 'Topic marked as discussed.' : 'Topic reopened.');
    } catch (error) {
      actionField.value = previousAction;
      showMessage(error instanceof Error ? error.message : 'Topic progress could not be saved. Please try again.', true);
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  }, true);
  deleteCancel?.addEventListener('click', () => deleteDialog?.close());
  deleteDialog?.addEventListener('close', () => {
    const trigger = pendingDeleteTrigger;
    pendingDeleteForm = null;
    pendingDeleteTrigger = null;
    if (deleteConfirm) {
      deleteConfirm.disabled = false;
      deleteConfirm.textContent = 'Delete Topic';
    }
    if (trigger?.isConnected) trigger.focus();
  });
  deleteConfirm?.addEventListener('click', () => {
    if (!pendingDeleteForm) return;
    deleteConfirm.disabled = true;
    deleteConfirm.textContent = 'Deleting…';
    HTMLFormElement.prototype.submit.call(pendingDeleteForm);
  });
})();
