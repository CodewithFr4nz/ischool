(() => {
    const dialog = document.querySelector('[data-classroom-task-publish-dialog]');
    if (!dialog) return;

    const title = dialog.querySelector('[data-publish-title]');
    const type = dialog.querySelector('[data-publish-type]');
    const classes = dialog.querySelector('[data-publish-classes]');
    const learners = dialog.querySelector('[data-publish-learners]');
    const opens = dialog.querySelector('[data-publish-opens]');
    const due = dialog.querySelector('[data-publish-due]');
    const response = dialog.querySelector('[data-publish-response]');
    const late = dialog.querySelector('[data-publish-late]');
    const resubmit = dialog.querySelector('[data-publish-resubmit]');
    const cancelButton = dialog.querySelector('[data-publish-cancel]');
    const confirmButton = dialog.querySelector('[data-publish-confirm]');
    let pendingForm = null;
    let pendingSubmitter = null;

    const setText = (element, value) => {
        if (element) element.textContent = value || 'Not set';
    };

    const displayDate = (value) => {
        if (!value) return 'Not set';
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
    };

    const fillDialog = (form) => {
        const data = form.dataset;
        if (form.matches('[data-classroom-task-composer]')) {
            const taskType = form.querySelector('[name="task_type"]')?.value || 'assignment';
            const titleValue = form.querySelector('[name="title"]')?.value.trim() || 'Untitled task';
            const selectedClasses = Array.from(form.querySelectorAll('.classroom-task-class-option input:checked'));
            const classNames = selectedClasses.map((input) => input.closest('label')?.querySelector('b')?.textContent.trim()).filter(Boolean);
            const learnerCount = selectedClasses.reduce((total, input) => {
                const countText = input.closest('label')?.querySelector('small')?.textContent || '';
                return total + (Number.parseInt(countText, 10) || 0);
            }, 0);
            const responseModes = { any: 'Written response, link, or file', text: 'Written response', link: 'Web link', file: 'File upload' };
            const formatType = taskType.charAt(0).toUpperCase() + taskType.slice(1);
            setText(title, titleValue);
            setText(type, formatType);
            setText(classes, classNames.join(', '));
            setText(learners, learnerCount + ' active ' + (learnerCount === 1 ? 'learner' : 'learners'));
            setText(opens, displayDate(form.querySelector('[name="available_from"]')?.value));
            setText(due, displayDate(form.querySelector('[name="due_at"]')?.value));
            setText(response, responseModes[form.querySelector('[name="response_mode"]')?.value || 'any']);
            setText(late, form.querySelector('[name="allow_late"]')?.checked ? 'Accepted' : 'Not accepted');
            setText(resubmit, form.querySelector('[name="allow_resubmit"]')?.checked ? 'Allowed before grading' : 'Not allowed');
            if (confirmButton) confirmButton.textContent = 'Publish ' + taskType;
            return;
        }

        const taskType = data.publishType || 'Assignment';
        const learnerCount = Number.parseInt(data.publishLearners || '0', 10) || 0;
        setText(title, data.publishTitle);
        setText(type, taskType);
        setText(classes, data.publishClasses);
        setText(learners, learnerCount + ' active ' + (learnerCount === 1 ? 'learner' : 'learners'));
        setText(opens, data.publishOpens);
        setText(due, data.publishDue);
        setText(response, data.publishResponse);
        setText(late, data.publishLate);
        setText(resubmit, data.publishResubmit);
        if (confirmButton) confirmButton.textContent = 'Publish ' + taskType.toLowerCase();
    };

    document.querySelectorAll('form[data-classroom-task-publish], form[data-classroom-task-composer]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const isComposer = form.matches('[data-classroom-task-composer]');
            if (isComposer && (event.submitter?.name !== 'task_save_intent' || event.submitter.value !== 'publish')) return;

            if (form.dataset.publishConfirmed === 'true') {
                delete form.dataset.publishConfirmed;
                return;
            }

            if (isComposer && !form.querySelector('.classroom-task-class-option input:checked')) {
                event.preventDefault();
                window.alert('Choose at least one class before publishing.');
                form.querySelector('.classroom-task-class-picker')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            event.preventDefault();
            if (typeof dialog.showModal !== 'function') {
                const taskTitle = form.querySelector('[name="title"]')?.value.trim() || 'this task';
                const summary = isComposer ? `Publish "${taskTitle}" to the selected classes? Learners will receive an in-app alert.` : form.dataset.publishSummary;
                if (!window.confirm(summary || 'Publish this task to the selected learners?')) return;
                form.dataset.publishConfirmed = 'true';
                if (typeof form.requestSubmit === 'function') {
                    if (event.submitter) form.requestSubmit(event.submitter);
                    else form.requestSubmit();
                }
                else form.submit();
                return;
            }

            pendingForm = form;
            pendingSubmitter = event.submitter || null;
            fillDialog(form);
            dialog.showModal();
            cancelButton?.focus();
        });
    });

    cancelButton?.addEventListener('click', () => {
        pendingForm = null;
        pendingSubmitter = null;
        dialog.close('cancel');
    });

    confirmButton?.addEventListener('click', () => {
        if (!pendingForm) return;
        const form = pendingForm;
        const submitter = pendingSubmitter;
        pendingForm = null;
        pendingSubmitter = null;
        dialog.close('publish');
        form.dataset.publishConfirmed = 'true';
        if (typeof form.requestSubmit === 'function') {
            if (submitter) form.requestSubmit(submitter);
            else form.requestSubmit();
        }
        else form.submit();
    });

    dialog.addEventListener('cancel', () => {
        pendingForm = null;
        pendingSubmitter = null;
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            pendingForm = null;
            pendingSubmitter = null;
            dialog.close('cancel');
        }
    });

    const closeDialog = document.querySelector('[data-classroom-task-close-dialog]');
    if (closeDialog) {
        const closeTitle = closeDialog.querySelector('[data-close-task-title]');
        const closeCancel = closeDialog.querySelector('[data-close-task-cancel]');
        const closeConfirm = closeDialog.querySelector('[data-close-task-confirm]');
        let pendingCloseForm = null;

        document.querySelectorAll('form[data-classroom-task-close]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (form.dataset.closeConfirmed === 'true') {
                    delete form.dataset.closeConfirmed;
                    return;
                }

                event.preventDefault();
                if (typeof closeDialog.showModal !== 'function') {
                    if (!window.confirm('Close this task? Learners will keep its history but cannot submit new work.')) return;
                    form.dataset.closeConfirmed = 'true';
                    if (typeof form.requestSubmit === 'function') form.requestSubmit();
                    else form.submit();
                    return;
                }

                pendingCloseForm = form;
                if (closeTitle) closeTitle.textContent = form.dataset.closeTaskTitle || 'Untitled task';
                closeDialog.showModal();
                closeCancel?.focus();
            });
        });

        closeCancel?.addEventListener('click', () => {
            pendingCloseForm = null;
            closeDialog.close('cancel');
        });

        closeConfirm?.addEventListener('click', () => {
            if (!pendingCloseForm) return;
            const form = pendingCloseForm;
            pendingCloseForm = null;
            closeDialog.close('close-task');
            form.dataset.closeConfirmed = 'true';
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });

        closeDialog.addEventListener('cancel', () => {
            pendingCloseForm = null;
        });

        closeDialog.addEventListener('click', (event) => {
            if (event.target === closeDialog) {
                pendingCloseForm = null;
                closeDialog.close('cancel');
            }
        });
    }

    const viewDialog = document.querySelector('[data-classroom-task-view-dialog]');
    if (viewDialog) {
        const closeViewButtons = viewDialog.querySelectorAll('[data-task-view-close]');
        if (typeof viewDialog.showModal === 'function') viewDialog.showModal();
        else viewDialog.setAttribute('open', '');

        closeViewButtons.forEach((button) => {
            button.addEventListener('click', () => viewDialog.close());
        });

        viewDialog.addEventListener('click', (event) => {
            if (event.target === viewDialog) viewDialog.close();
        });
    }

    const learnerReviewDialog = document.querySelector('[data-classroom-learner-review-dialog]');
    if (learnerReviewDialog) {
        const learnerTitle = learnerReviewDialog.querySelector('[data-classroom-learner-review-title]');
        const learnerMeta = learnerReviewDialog.querySelector('[data-classroom-learner-review-meta]');
        const learnerBody = learnerReviewDialog.querySelector('[data-classroom-learner-review-body]');
        const learnerClose = learnerReviewDialog.querySelector('[data-classroom-learner-review-close]');

        document.querySelectorAll('[data-task-learner-review-open]').forEach((button) => {
            button.addEventListener('click', () => {
                const submissionCard = button.closest('.classroom-task-submission-card');
                const reviewTemplate = submissionCard?.querySelector('template[data-task-learner-review-template]');
                if (!reviewTemplate || !learnerBody) return;

                learnerBody.replaceChildren(reviewTemplate.content.cloneNode(true));
                if (learnerTitle) learnerTitle.textContent = submissionCard.querySelector('.classroom-task-submission-head h4')?.textContent.trim() || 'Learner submission';
                const submittedAt = submissionCard.querySelector('.classroom-task-submission-head small')?.textContent.trim() || '';
                if (learnerMeta) learnerMeta.textContent = [learnerReviewDialog.dataset.taskTitle, submittedAt].filter(Boolean).join(' · ');
                if (typeof learnerReviewDialog.showModal === 'function') learnerReviewDialog.showModal();
                else learnerReviewDialog.setAttribute('open', '');
                learnerClose?.focus();
            });
        });

        learnerClose?.addEventListener('click', () => learnerReviewDialog.close());
        learnerReviewDialog.addEventListener('click', (event) => {
            if (event.target === learnerReviewDialog) learnerReviewDialog.close();
        });
    }
})();
