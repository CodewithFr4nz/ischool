document.addEventListener('input', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-sf4-count]')) return;

    const pairCell = input.closest('.sf4-pair-cell');
    const tableRow = input.closest('tr');
    const container = pairCell || tableRow;
    const output = container?.querySelector('[data-sf4-total]');
    if (!container || !output) return;

    const counts = [...container.querySelectorAll('[data-sf4-count]')].map((field) => {
        if (field.value.trim() === '') return null;
        const value = Number(field.value);
        return Number.isSafeInteger(value) && value >= 0 ? value : null;
    });
    const total = counts.length === 2 && counts.every((count) => count !== null)
        ? counts[0] + counts[1]
        : null;
    output.textContent = pairCell
        ? `Total: ${total === null ? '—' : total}`
        : (total === null ? '—' : String(total));
});

const initializeSf4Wizard = (dialog) => {
    const form = dialog.querySelector('[data-sf4-wizard]');
    if (!form || form.dataset.wizardReady === 'true') return;
    form.dataset.wizardReady = 'true';

    const pages = [...form.querySelectorAll('[data-sf4-page]')];
    const previousButton = form.querySelector('[data-sf4-prev-step]');
    const nextButton = form.querySelector('[data-sf4-next-step]');
    const saveButton = form.querySelector('[data-sf4-save-step]');
    const progress = form.querySelector('[data-sf4-progress]');
    const progressFill = progress?.querySelector('span');
    const pageLabel = form.querySelector('[data-sf4-step-label]');
    const footerLabel = form.querySelector('[data-sf4-step-count]');
    const stepField = form.querySelector('[data-sf4-step-value]');
    let currentStep = Math.max(0, Math.min(pages.length - 1, Number(form.dataset.activeStep) || 0));

    const showStep = (step) => {
        currentStep = Math.max(0, Math.min(pages.length - 1, step));
        form.dataset.activeStep = String(currentStep);
        if (stepField) stepField.value = String(currentStep);
        pages.forEach((page, index) => {
            const active = index === currentStep;
            page.hidden = !active;
            page.querySelectorAll('[data-sf4-count]').forEach((input) => {
                input.required = active;
            });
        });

        const title = pages[currentStep]?.dataset.pageTitle || 'Class totals';
        const label = `Step ${currentStep + 1} of ${pages.length} · ${title}`;
        if (pageLabel) pageLabel.textContent = label;
        if (footerLabel) footerLabel.textContent = `Step ${currentStep + 1} of ${pages.length}`;
        if (progress) progress.setAttribute('aria-valuenow', String(currentStep + 1));
        if (progressFill) progressFill.style.width = `${((currentStep + 1) / pages.length) * 100}%`;
        if (previousButton) previousButton.disabled = currentStep === 0;
        if (nextButton) nextButton.hidden = currentStep === pages.length - 1;
        if (saveButton) saveButton.hidden = currentStep !== pages.length - 1;
    };

    previousButton?.addEventListener('click', () => showStep(currentStep - 1));
    nextButton?.addEventListener('click', () => {
        const firstInvalid = [...(pages[currentStep]?.querySelectorAll('[data-sf4-count]') || [])]
            .find((input) => !input.reportValidity());
        if (!firstInvalid) showStep(currentStep + 1);
    });
    form.addEventListener('submit', (event) => {
        const counts = [...form.querySelectorAll('[data-sf4-count]')];
        const firstInvalid = counts.find((input) => input.value.trim() === '' || !input.checkValidity());
        if (!firstInvalid) return;
        event.preventDefault();
        const pageIndex = pages.findIndex((page) => page.contains(firstInvalid));
        showStep(pageIndex < 0 ? 0 : pageIndex);
        requestAnimationFrame(() => firstInvalid.reportValidity());
    });

    showStep(currentStep);
};

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) return;
    const openButton = event.target.closest('[data-sf4-open-dialog]');
    if (openButton) {
        const dialog = document.getElementById(openButton.dataset.sf4OpenDialog);
        if (dialog instanceof HTMLDialogElement) {
            initializeSf4Wizard(dialog);
            if (!dialog.open) dialog.showModal();
        }
        return;
    }

    const closeButton = event.target.closest('[data-sf4-close-dialog]');
    if (closeButton) {
        closeButton.closest('dialog')?.close();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('dialog.school-head-sf4-dialog').forEach(initializeSf4Wizard);
    const dialog = document.querySelector('dialog[data-open-on-load="true"]');
    if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
});
