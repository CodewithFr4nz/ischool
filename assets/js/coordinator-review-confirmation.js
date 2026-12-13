(() => {
    const dialog = document.querySelector('[data-coordinator-review-confirm]');
    const message = dialog?.querySelector('[data-coordinator-review-confirm-message]');
    const confirmButton = dialog?.querySelector('[data-coordinator-review-submit]');
    const cancelButton = dialog?.querySelector('[data-coordinator-review-cancel]');
    if (!(dialog instanceof HTMLElement) || !message || !confirmButton || !cancelButton) return;

    let pendingForm = null;
    let pendingHref = null;

    const clearPendingAction = () => {
        pendingForm = null;
        pendingHref = null;
    };

    const requestConfirmation = ({ prompt, label, form = null, href = null }) => {
        if (typeof dialog.showModal !== 'function') {
            if (!window.confirm(prompt)) return;
            if (form) {
                form.dataset.coordinatorConfirmBypass = 'true';
                form.requestSubmit();
                delete form.dataset.coordinatorConfirmBypass;
            } else if (href) {
                window.location.assign(href);
            }
            return;
        }

        pendingForm = form;
        pendingHref = href;
        message.textContent = prompt;
        confirmButton.textContent = label;
        dialog.showModal();
        confirmButton.focus();
    };

    document.addEventListener('click', (event) => {
        const reviewLink = event.target instanceof Element
            ? event.target.closest('#review-queue a[href*="open_plan="]')
            : null;
        if (!(reviewLink instanceof HTMLAnchorElement)) return;

        event.preventDefault();
        requestConfirmation({
            prompt: 'Open this lesson plan to review its details?',
            label: 'Open lesson plan',
            href: reviewLink.href,
        });
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.closest('#selected-plan-review')) return;
        if (form.dataset.coordinatorConfirmBypass === 'true') {
            delete form.dataset.coordinatorConfirmBypass;
            return;
        }
        if (!form.querySelector('input[name="action"][value="review_ilaw_coordinator"]')) return;

        const decision = form.querySelector('input[name="decision"]')?.value;
        if (decision !== 'approve' && decision !== 'return') return;

        event.preventDefault();
        requestConfirmation(decision === 'approve'
            ? {
                prompt: 'Approve this lesson plan and send it to the school head for final approval?',
                label: 'Approve lesson plan',
                form,
            }
            : {
                prompt: 'Return this lesson plan to the teacher with the revision note?',
                label: 'Return for revision',
                form,
            });
    });

    confirmButton.addEventListener('click', () => {
        const form = pendingForm;
        const href = pendingHref;
        clearPendingAction();
        dialog.close();

        if (href) {
            window.location.assign(href);
            return;
        }
        if (!form) return;

        form.dataset.coordinatorConfirmBypass = 'true';
        form.requestSubmit();
        delete form.dataset.coordinatorConfirmBypass;
    });

    cancelButton.addEventListener('click', () => dialog.close('cancel'));
    dialog.addEventListener('close', clearPendingAction);
})();
