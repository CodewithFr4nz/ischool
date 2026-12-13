(() => {
    const dialog = document.querySelector('[data-school-head-lesson-approved-dialog]');
    if (!(dialog instanceof HTMLElement)) return;

    const closeButton = dialog.querySelector('[data-school-head-lesson-approved-close]');
    const closeDialog = () => {
        if (typeof dialog.close === 'function') dialog.close();
        else dialog.removeAttribute('open');
    };

    closeButton?.addEventListener('click', closeDialog);
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog();
    });

    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    closeButton?.focus();
})();
