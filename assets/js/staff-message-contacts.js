(() => {
    const picker = document.querySelector('[data-staff-contact-picker]');
    if (!picker) return;

    const input = picker.querySelector('[data-staff-contact-search]');
    const recipient = picker.querySelector('[data-staff-recipient-value]');
    const toggle = picker.querySelector('[data-staff-contact-toggle]');
    const results = picker.querySelector('[data-staff-contact-results]');
    const noResults = picker.querySelector('[data-staff-contact-no-results]');
    const feedback = picker.querySelector('[data-staff-contact-feedback]');
    const selectedNote = picker.querySelector('[data-staff-contact-selected]');
    const options = Array.from(picker.querySelectorAll('[data-staff-contact-option]'));
    const groups = Array.from(picker.querySelectorAll('.staff-contact-group'));
    const messageLayout = document.querySelector('[data-staff-message-layout]');
    const messageComposer = document.querySelector('[data-staff-message-composer]');
    const recipientPrompt = document.querySelector('[data-staff-message-recipient-prompt]');
    if (!input || !recipient || !toggle || !results) return;

    let selectedLabel = input.value.trim();
    let suppressFocusOpen = false;

    const syncRecipientState = () => {
        const hasRecipient = Boolean(recipient.value);
        messageLayout?.classList.toggle('has-recipient', hasRecipient);
        messageLayout?.classList.toggle('awaiting-recipient', !hasRecipient);
        if (messageComposer) messageComposer.hidden = !hasRecipient;
        if (recipientPrompt) recipientPrompt.hidden = hasRecipient;
    };

    const setExpanded = (expanded) => {
        results.hidden = !expanded;
        input.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-expanded', String(expanded));
    };

    const filterOptions = () => {
        const query = input.value.trim().toLocaleLowerCase();
        let visibleCount = 0;
        options.forEach((option) => {
            const matches = !query || (option.dataset.contactSearchText || '').toLocaleLowerCase().includes(query);
            option.hidden = !matches;
            if (matches) visibleCount += 1;
            option.setAttribute('aria-selected', option.dataset.contactId === recipient.value ? 'true' : 'false');
        });
        groups.forEach((group) => {
            group.hidden = !group.querySelector('[data-staff-contact-option]:not([hidden])');
        });
        if (noResults) noResults.hidden = visibleCount > 0;
    };

    const openResults = ({clearSelectedLabel = false} = {}) => {
        if (clearSelectedLabel && recipient.value && input.value.trim() === selectedLabel) {
            input.value = '';
            if (selectedNote) selectedNote.hidden = false;
        }
        filterOptions();
        setExpanded(true);
    };

    const chooseOption = (option) => {
        if (!option || option.hidden) return;
        recipient.value = option.dataset.contactId || '';
        selectedLabel = option.dataset.contactLabel || option.textContent.trim();
        input.value = selectedLabel;
        syncRecipientState();
        input.removeAttribute('aria-invalid');
        if (feedback) {
            feedback.hidden = true;
            feedback.textContent = '';
        }
        if (selectedNote) selectedNote.hidden = true;
        options.forEach((item) => item.setAttribute('aria-selected', item === option ? 'true' : 'false'));
        setExpanded(false);
        suppressFocusOpen = document.activeElement !== input;
        input.focus({preventScroll: true});
    };

    input.addEventListener('focus', () => {
        if (suppressFocusOpen) {
            suppressFocusOpen = false;
            return;
        }
        openResults({clearSelectedLabel: true});
    });
    input.addEventListener('click', () => openResults({clearSelectedLabel: true}));
    input.addEventListener('input', () => {
        recipient.value = '';
        syncRecipientState();
        selectedLabel = '';
        input.removeAttribute('aria-invalid');
        if (selectedNote) selectedNote.hidden = true;
        if (feedback) {
            feedback.hidden = true;
            feedback.textContent = '';
        }
        filterOptions();
        setExpanded(true);
    });

    toggle.addEventListener('click', () => {
        if (results.hidden) {
            input.focus();
            openResults({clearSelectedLabel: true});
        } else {
            setExpanded(false);
        }
    });

    options.forEach((option) => {
        option.addEventListener('click', () => chooseOption(option));
        option.addEventListener('keydown', (event) => {
            const visibleOptions = options.filter((item) => !item.hidden);
            const index = visibleOptions.indexOf(option);
            if (event.key === 'ArrowDown' && visibleOptions[index + 1]) {
                event.preventDefault();
                visibleOptions[index + 1].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (visibleOptions[index - 1]) visibleOptions[index - 1].focus();
                else input.focus();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                setExpanded(false);
                input.focus();
            }
        });
    });

    input.addEventListener('keydown', (event) => {
        const visibleOptions = options.filter((item) => !item.hidden);
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (results.hidden) openResults();
            visibleOptions[0]?.focus();
        } else if (event.key === 'Enter' && !results.hidden && visibleOptions.length) {
            event.preventDefault();
            chooseOption(visibleOptions[0]);
        } else if (event.key === 'Escape' && !results.hidden) {
            event.preventDefault();
            setExpanded(false);
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if (!picker.contains(event.target)) setExpanded(false);
    });

    const form = document.querySelector('[data-staff-new-message-form]');
    form?.addEventListener('submit', (event) => {
        if (recipient.value) return;
        event.preventDefault();
        if (feedback) {
            feedback.textContent = 'Choose a name from the contact list before sending.';
            feedback.hidden = false;
        }
        input.setAttribute('aria-invalid', 'true');
        openResults();
        input.focus();
    });

    syncRecipientState();
    filterOptions();
})();
