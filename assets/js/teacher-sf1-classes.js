(() => {
    window.__sf1ClassesEnhanced = true;

    const openDialog = (dialog) => {
        if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
        try {
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
                return;
            }
        } catch (error) {
            // Fall back to the open state if modal support is unavailable.
        }
        dialog.setAttribute('open', '');
    };

    const uploadDialog = document.querySelector('#sf1-import-dialog[data-sf1-auto-open]');
    if (uploadDialog) openDialog(uploadDialog);

    const previewDialog = document.querySelector('#sf1-preview-dialog[data-sf1-auto-open-preview]');
    const openPreviewDialog = () => openDialog(previewDialog);
    if (previewDialog) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openPreviewDialog, { once: true });
        else openPreviewDialog();
    }

    const page = document.querySelector('[data-sf1-class-page]');
    const deleteDraftDialog = document.getElementById('sf1-delete-draft-dialog');
    const learnerDetailsDialog = document.getElementById('sf1-learner-details-dialog');
    let pendingDraftDeleteForm = null;
    let confirmedDraftDeleteForm = null;
    const fillLearnerEditForm = (details, submitted = {}) => {
        if (!(learnerDetailsDialog instanceof HTMLDialogElement)) return;
        const values = {
            lrn: details.learner_reference ?? details.lrn ?? '',
            full_name: details.full_name ?? '',
            gender: details.gender ?? '',
            birth_date: details.birth_date ?? '',
            age_as_of_june: details.age_as_of_june ?? '',
            birth_place: details.birth_place ?? '',
            mother_tongue: details.mother_tongue ?? '',
            ip_group: details.ip_group ?? '',
            religion: details.religion ?? '',
            house_street_sitio_purok: details.house_street_sitio_purok ?? '',
            barangay: details.barangay ?? '',
            municipality_city: details.municipality_city ?? '',
            province: details.province ?? '',
            father_name: details.father_name ?? '',
            mother_maiden_name: details.mother_maiden_name ?? '',
            guardian_name: details.guardian_name ?? '',
            guardian_relationship: details.guardian_relationship ?? '',
            parent_guardian_contact: details.parent_guardian_contact ?? '',
            sf1_remarks: details.sf1_remarks ?? '',
            grade_level: details.grade_level ?? '',
            section: details.section_name ?? details.section ?? ''
        };
        Object.assign(values, submitted && typeof submitted === 'object' ? submitted : {});
        learnerDetailsDialog.querySelectorAll('[data-sf1-edit-field]').forEach((field) => {
            const key = field.getAttribute('data-sf1-edit-field') || '';
            if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement) {
                field.value = String(values[key] ?? '');
            }
        });
        const idInput = learnerDetailsDialog.querySelector('[data-sf1-edit-id]');
        if (idInput instanceof HTMLInputElement) idInput.value = String(details.id ?? '');
        const title = learnerDetailsDialog.querySelector('#sf1-learner-details-title');
        if (title) title.textContent = details.full_name ? `SF1 learner record · ${details.full_name}` : 'SF1 learner record';
    };
    if (new URLSearchParams(window.location.search).get('manage_sf1_drafts') === '1') {
        openDialog(document.getElementById('sf1-saved-drafts-dialog'));
    }
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const learnerDetailsTrigger = target?.closest('[data-sf1-learner-details]');
        if (learnerDetailsTrigger && learnerDetailsDialog instanceof HTMLDialogElement) {
            try {
                const learnerDetails = JSON.parse(learnerDetailsTrigger.getAttribute('data-sf1-learner-details') || '{}');
                fillLearnerEditForm(learnerDetails);
                openDialog(learnerDetailsDialog);
            } catch (error) {
                // Keep the roster usable if the learner record cannot be read.
            }
            return;
        }
        const renameTrigger = target?.closest('[data-sf1-rename-draft]');
        if (renameTrigger) {
            const renameDialog = document.getElementById('sf1-rename-draft-dialog');
            const draftId = renameDialog?.querySelector('[data-sf1-rename-id]');
            const draftName = renameDialog?.querySelector('[data-sf1-rename-name]');
            if (draftId instanceof HTMLInputElement) draftId.value = renameTrigger.getAttribute('data-draft-id') || '';
            if (draftName instanceof HTMLInputElement) draftName.value = renameTrigger.getAttribute('data-draft-name') || '';
            renameTrigger.closest('details')?.removeAttribute('open');
            const sourceDialog = renameTrigger.closest('dialog');
            if (sourceDialog instanceof HTMLDialogElement && sourceDialog.open) sourceDialog.close();
            openDialog(renameDialog);
            return;
        }
        const opener = target?.closest('[data-sf1-open-dialog]');
        if (opener) {
            const dialogId = opener.getAttribute('data-sf1-open-dialog');
            const targetDialog = dialogId ? document.getElementById(dialogId) : null;
            const sourceDialog = opener.closest('dialog');
            if (sourceDialog instanceof HTMLDialogElement && sourceDialog.open && targetDialog !== sourceDialog && targetDialog?.id !== 'sf1-saved-drafts-dialog') sourceDialog.close();
            opener.closest('details')?.removeAttribute('open');
            openDialog(targetDialog);
            return;
        }

        const closeButton = target?.closest('[data-sf1-close-dialog]');
        if (closeButton) {
            const dialog = closeButton.closest('dialog');
            if (dialog instanceof HTMLDialogElement && dialog.open) dialog.close();
        }
    });

    if (learnerDetailsDialog instanceof HTMLDialogElement) {
        const openLearnerId = Number(learnerDetailsDialog.getAttribute('data-sf1-edit-open-id') || 0);
        if (openLearnerId > 0) {
            const savedTrigger = [...document.querySelectorAll('[data-sf1-learner-details]')].find((trigger) => {
                try { return Number(JSON.parse(trigger.getAttribute('data-sf1-learner-details') || '{}').id) === openLearnerId; }
                catch (error) { return false; }
            });
            if (savedTrigger) {
                try {
                    const learnerDetails = JSON.parse(savedTrigger.getAttribute('data-sf1-learner-details') || '{}');
                    const submitted = JSON.parse(learnerDetailsDialog.getAttribute('data-sf1-edit-submitted') || '{}');
                    fillLearnerEditForm(learnerDetails, submitted);
                    openDialog(learnerDetailsDialog);
                } catch (error) {
                    // The learner can still be reopened from the roster if saved form values are malformed.
                }
            }
        }
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form === confirmedDraftDeleteForm) {
            confirmedDraftDeleteForm = null;
            return;
        }
        if (!form.hasAttribute('data-sf1-delete-draft') || !(deleteDraftDialog instanceof HTMLDialogElement)) return;
        event.preventDefault();
        form.closest('.sf1-draft-menu')?.removeAttribute('open');
        pendingDraftDeleteForm = form;
        openDialog(deleteDraftDialog);
    });

    deleteDraftDialog?.addEventListener('close', () => {
        pendingDraftDeleteForm = null;
    });
    deleteDraftDialog?.querySelector('[data-sf1-confirm-delete]')?.addEventListener('click', () => {
        if (!(pendingDraftDeleteForm instanceof HTMLFormElement)) {
            deleteDraftDialog.close();
            return;
        }
        confirmedDraftDeleteForm = pendingDraftDeleteForm;
        pendingDraftDeleteForm = null;
        deleteDraftDialog.close();
        confirmedDraftDeleteForm.requestSubmit();
    });

    document.querySelectorAll('dialog.sf1-class-dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog && dialog.open) dialog.close();
        });
    });

    const classSelect = page?.querySelector('[data-sf1-class-select]');
    if (classSelect instanceof HTMLSelectElement) {
        classSelect.addEventListener('change', () => classSelect.form?.requestSubmit());
    }
    const rosterSearch = page?.querySelector('[data-sf1-roster-search]');
    const rosterRows = Array.from(page?.querySelectorAll('[data-sf1-roster-row]') ?? []);
    const rosterNoResults = page?.querySelector('[data-sf1-roster-no-results]');
    const rosterCount = page?.querySelector('[data-sf1-roster-count]');
    if (rosterSearch instanceof HTMLInputElement && rosterRows.length) {
        let rosterSearchBeforePrint = null;
        const updateRosterSearch = () => {
            const query = rosterSearch.value.trim().toLocaleLowerCase();
            let visibleCount = 0;
            rosterRows.forEach((row) => {
                const searchText = (row.getAttribute('data-sf1-search') || row.textContent || '').toLocaleLowerCase();
                const matches = query === '' || searchText.includes(query);
                row.hidden = !matches;
                if (matches) visibleCount += 1;
            });
            if (rosterNoResults instanceof HTMLTableRowElement) rosterNoResults.hidden = visibleCount > 0;
            if (rosterCount) rosterCount.textContent = query ? `Showing ${visibleCount} of ${rosterRows.length} learners` : `${rosterRows.length} learners`;
        };
        rosterSearch.addEventListener('input', updateRosterSearch);
        window.addEventListener('beforeprint', () => {
            if (!rosterSearch.value.trim()) return;
            rosterSearchBeforePrint = rosterSearch.value;
            rosterSearch.value = '';
            updateRosterSearch();
        });
        window.addEventListener('afterprint', () => {
            if (rosterSearchBeforePrint === null) return;
            rosterSearch.value = rosterSearchBeforePrint;
            rosterSearchBeforePrint = null;
            updateRosterSearch();
        });
    }
    page?.querySelector('[data-sf1-print]')?.addEventListener('click', () => {
        page.querySelector('.sf1-more-actions[open]')?.removeAttribute('open');
        window.print();
    });

    const dropzone = document.querySelector('[data-sf1-dropzone]');
    const fileInput = document.querySelector('[data-sf1-file-input]');
    const filename = document.querySelector('[data-sf1-file-name]');
    if (dropzone instanceof HTMLElement && fileInput instanceof HTMLInputElement && filename instanceof HTMLElement) {
        const syncFilename = () => {
            const file = fileInput.files?.[0];
            filename.textContent = file ? file.name : 'No file selected';
            dropzone.classList.toggle('has-file', Boolean(file));
        };
        fileInput.addEventListener('change', syncFilename);
        ['dragenter', 'dragover'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('is-dragging');
        }));
        ['dragleave', 'dragend'].forEach((eventName) => dropzone.addEventListener(eventName, () => dropzone.classList.remove('is-dragging')));
        dropzone.addEventListener('drop', (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-dragging');
            const files = event.dataTransfer?.files;
            if (!files?.length) return;
            try {
                fileInput.files = files;
                fileInput.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (error) {
                filename.textContent = 'Use browse to select the workbook.';
            }
        });
    }

    const previewForm = document.querySelector('.sf1-preview-edit-form');
    if (!(previewForm instanceof HTMLFormElement)) return;

    const learners = Array.from(previewForm.querySelectorAll('[data-sf1-student-page]'));
    const pagers = Array.from(previewForm.querySelectorAll('.sf1-preview-pagination'));
    const currentPageInput = previewForm.querySelector('[data-sf1-current-page]');
    if (!learners.length || !pagers.length || !(currentPageInput instanceof HTMLInputElement)) return;

    let currentPage = Number.parseInt(currentPageInput.value, 10);
    if (!Number.isFinite(currentPage) || currentPage < 1 || currentPage > learners.length) currentPage = 1;

    const renderPage = () => {
        learners.forEach((learner, index) => { learner.hidden = index !== currentPage - 1; });
        const viewport = previewForm.querySelector('.sf1-preview-students');
        if (viewport) viewport.scrollTop = 0;
        currentPageInput.value = String(currentPage);
        const previewUrl = new URL(window.location.href);
        previewUrl.searchParams.set('sf1_page', String(currentPage));
        window.history.replaceState(window.history.state, '', previewUrl);
        pagers.forEach((pager) => {
            pager.hidden = learners.length <= 1;
            const previous = pager.querySelector('[data-sf1-previous]');
            const next = pager.querySelector('[data-sf1-next]');
            const status = pager.querySelector('[data-sf1-page-status]');
            if (previous instanceof HTMLButtonElement) previous.disabled = currentPage === 1;
            if (next instanceof HTMLButtonElement) next.disabled = currentPage === learners.length;
            if (status) status.textContent = `Learner ${currentPage} of ${learners.length}`;
        });
    };

    pagers.forEach((pager) => {
        pager.querySelector('[data-sf1-previous]')?.addEventListener('click', () => {
            if (currentPage > 1) { currentPage -= 1; renderPage(); }
        });
        pager.querySelector('[data-sf1-next]')?.addEventListener('click', () => {
            if (currentPage < learners.length) { currentPage += 1; renderPage(); }
        });
    });
    renderPage();
})();
