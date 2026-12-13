(() => {
    document.querySelectorAll('[data-assessment-class]').forEach((classSelect) => {
        const filterGroup = classSelect.closest('[data-assessment-filter-group]') || classSelect.closest('form');
        const subjectSelect = filterGroup?.querySelector('[data-assessment-subject]');
        const submitButton = filterGroup?.querySelector('[data-assessment-submit]');
        if (!subjectSelect) return;
        const subjectOptions = Array.from(subjectSelect.options).slice(1);
        const updateSubjects = () => {
            const previousSubject = subjectSelect.value;
            const matching = subjectOptions.filter((option) => {
                const sections = JSON.parse(option.dataset.sections);
                return !sections.length || sections.includes(classSelect.value);
            });
            const placeholder = new Option(!classSelect.value ? 'Choose a class first' : matching.length ? 'Choose a subject' : !subjectOptions.length ? 'Add a subject first' : 'No subjects assigned to this class', '');
            subjectSelect.replaceChildren(placeholder, ...matching);
            subjectSelect.value = matching.some((option) => option.value === previousSubject) ? previousSubject : '';
            subjectSelect.disabled = classSelect.disabled || matching.length === 0;
            if (submitButton) submitButton.disabled = subjectSelect.disabled;
        };
        classSelect.addEventListener('change', updateSubjects);
        updateSubjects();
    });

    document.querySelectorAll('[data-assessment-total-points]').forEach((totalInput) => {
        const form = totalInput.closest('form');
        const passingScoreInput = form?.querySelector('[data-assessment-passing-score]');
        if (!passingScoreInput) return;

        const syncPassingScoreLimit = () => {
            const total = Number(totalInput.value);
            const maximum = totalInput.value !== '' && Number.isFinite(total)
                ? total
                : Number(totalInput.max) || 10000;
            passingScoreInput.max = String(maximum);
            if (passingScoreInput.value !== '' && Number(passingScoreInput.value) > maximum) {
                passingScoreInput.value = String(maximum);
            }
        };

        totalInput.addEventListener('input', syncPassingScoreLimit);
        syncPassingScoreLimit();
    });

    const assessmentPager = document.querySelector('[data-assessment-pager]');
    if (assessmentPager) {
        const pages = Array.from(assessmentPager.querySelectorAll('[data-assessment-page]'));
        const previousButton = assessmentPager.querySelector('[data-assessment-previous]');
        const nextButton = assessmentPager.querySelector('[data-assessment-next]');
        const currentPageLabel = assessmentPager.querySelector('[data-assessment-page-current]');
        const lessonPlanSelect = assessmentPager.querySelector('select[name="lesson_plan_id"]');
        const stepItems = Array.from(assessmentPager.querySelectorAll('[data-assessment-step]'));

        if (pages.length && previousButton && nextButton && currentPageLabel) {
            let currentPage = Number(assessmentPager.dataset.initialPage) || 1;
            const validateCurrentPage = () => {
                const activePage = pages[currentPage - 1];
                const invalidControl = Array.from(activePage.querySelectorAll('input, select, textarea'))
                    .find((control) => !control.disabled && !control.checkValidity());
                if (!invalidControl) return true;
                invalidControl.reportValidity();
                return false;
            };
            const showPage = (requestedPage, updateAddress = false) => {
                currentPage = Math.min(pages.length, Math.max(1, Number(requestedPage) || 1));
                pages.forEach((page, index) => {
                    const isCurrentPage = index + 1 === currentPage;
                    page.hidden = !isCurrentPage;
                    page.querySelectorAll('input, select, textarea').forEach((control) => {
                        if (control.dataset.assessmentPagerRequiredCaptured !== 'true') {
                            control.dataset.assessmentPagerRequired = String(control.required);
                            control.dataset.assessmentPagerRequiredCaptured = 'true';
                        }
                        control.required = isCurrentPage && control.dataset.assessmentPagerRequired === 'true';
                    });
                });
                stepItems.forEach((step) => {
                    if (Number(step.dataset.assessmentStep) === currentPage) step.setAttribute('aria-current', 'step');
                    else step.removeAttribute('aria-current');
                });
                currentPageLabel.textContent = String(currentPage);
                previousButton.disabled = currentPage === 1;
                nextButton.hidden = currentPage === pages.length;
                assessmentPager.dataset.currentPage = String(currentPage);

                if (updateAddress) {
                    const url = new URL(window.location.href);
                    url.searchParams.set('step', String(currentPage));
                    window.history.replaceState(window.history.state, '', url.toString());
                    pages[currentPage - 1].scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            };

            previousButton.addEventListener('click', () => showPage(currentPage - 1, true));
            nextButton.addEventListener('click', () => {
                if (!validateCurrentPage()) return;
                showPage(currentPage + 1, true);
            });
            lessonPlanSelect?.addEventListener('invalid', () => {
                if (currentPage !== 1) showPage(1, true);
            }, true);
            showPage(currentPage);
        }
    }

    const assessmentOptionsEditor = document.querySelector('#assessment-option-editor');
    if (assessmentOptionsEditor) {
        const optionOpenButtons = Array.from(document.querySelectorAll('[data-assessment-option-open]'));
        const optionPanels = Array.from(assessmentOptionsEditor.querySelectorAll('[data-assessment-option-panel]'));
        const setOptionEditorGroup = (group) => {
            if (!['type', 'phase'].includes(group)) return;
            if (!assessmentOptionsEditor.open) assessmentOptionsEditor.showModal();
            optionPanels.forEach((panel) => {
                panel.hidden = panel.dataset.assessmentOptionPanel !== group;
            });
            optionOpenButtons.forEach((button) => {
                button.setAttribute('aria-expanded', String(button.dataset.assessmentOptionOpen === group));
            });
        };
        optionOpenButtons.forEach((button) => {
            button.addEventListener('click', () => setOptionEditorGroup(button.dataset.assessmentOptionOpen));
        });
        assessmentOptionsEditor.querySelector('[data-assessment-option-close]')?.addEventListener('click', () => {
            assessmentOptionsEditor.close();
        });
        assessmentOptionsEditor.addEventListener('close', () => {
            optionOpenButtons.forEach((button) => button.setAttribute('aria-expanded', 'false'));
        });
        assessmentOptionsEditor.addEventListener('click', (event) => {
            if (event.target === assessmentOptionsEditor) {
                assessmentOptionsEditor.close();
            }
        });
        const initiallyOpenButton = optionOpenButtons.find((button) => button.getAttribute('aria-expanded') === 'true');
        if (initiallyOpenButton) setOptionEditorGroup(initiallyOpenButton.dataset.assessmentOptionOpen);
    }

    const assessmentOptionConfirmDialog = document.querySelector('#assessment-option-confirm');
    const assessmentOptionConfirmName = assessmentOptionConfirmDialog?.querySelector('[data-assessment-option-confirm-name]');
    let pendingAssessmentOptionDeleteForm = null;
    let confirmedAssessmentOptionDeleteForm = null;
    assessmentOptionConfirmDialog?.querySelector('[data-assessment-option-confirm-cancel]')?.addEventListener('click', () => {
        assessmentOptionConfirmDialog.close();
    });
    assessmentOptionConfirmDialog?.querySelector('[data-assessment-option-confirm-remove]')?.addEventListener('click', () => {
        const form = pendingAssessmentOptionDeleteForm;
        pendingAssessmentOptionDeleteForm = null;
        if (!form || !form.isConnected) {
            assessmentOptionConfirmDialog.close();
            return;
        }
        confirmedAssessmentOptionDeleteForm = form;
        assessmentOptionConfirmDialog.close();
        form.requestSubmit();
    });
    assessmentOptionConfirmDialog?.addEventListener('click', (event) => {
        if (event.target === assessmentOptionConfirmDialog) assessmentOptionConfirmDialog.close();
    });
    assessmentOptionConfirmDialog?.addEventListener('close', () => {
        pendingAssessmentOptionDeleteForm = null;
    });

    const lessonPlanDeleteDialog = document.querySelector('[data-lesson-delete-dialog]');
    const lessonPlanDeleteName = lessonPlanDeleteDialog?.querySelector('[data-lesson-delete-name]');
    let pendingLessonPlanDeleteForm = null;
    let confirmedLessonPlanDeleteForm = null;
    lessonPlanDeleteDialog?.querySelector('[data-lesson-delete-cancel]')?.addEventListener('click', () => {
        lessonPlanDeleteDialog.close();
    });
    lessonPlanDeleteDialog?.querySelector('[data-lesson-delete-confirm]')?.addEventListener('click', () => {
        const form = pendingLessonPlanDeleteForm;
        pendingLessonPlanDeleteForm = null;
        if (!form || !form.isConnected) {
            lessonPlanDeleteDialog.close();
            return;
        }
        const confirmationField = form.querySelector('[name="confirm_delete"]');
        if (confirmationField) confirmationField.value = '1';
        confirmedLessonPlanDeleteForm = form;
        lessonPlanDeleteDialog.close();
        form.requestSubmit();
    });
    lessonPlanDeleteDialog?.addEventListener('click', (event) => {
        if (event.target === lessonPlanDeleteDialog) lessonPlanDeleteDialog.close();
    });
    lessonPlanDeleteDialog?.addEventListener('close', () => {
        pendingLessonPlanDeleteForm = null;
    });

    const subjectDeleteDialog = document.querySelector('[data-subject-delete-dialog]');
    const subjectDeleteName = subjectDeleteDialog?.querySelector('[data-subject-delete-name]');
    let pendingSubjectDeleteForm = null;
    let confirmedSubjectDeleteForm = null;
    subjectDeleteDialog?.querySelector('[data-subject-delete-cancel]')?.addEventListener('click', () => {
        subjectDeleteDialog.close();
    });
    subjectDeleteDialog?.querySelector('[data-subject-delete-confirm]')?.addEventListener('click', () => {
        const form = pendingSubjectDeleteForm;
        pendingSubjectDeleteForm = null;
        if (!form || !form.isConnected) {
            subjectDeleteDialog.close();
            return;
        }
        let confirmationField = form.querySelector('[name="confirm_delete"]');
        if (!confirmationField) {
            confirmationField = document.createElement('input');
            confirmationField.type = 'hidden';
            confirmationField.name = 'confirm_delete';
            form.append(confirmationField);
        }
        confirmationField.value = '1';
        confirmedSubjectDeleteForm = form;
        subjectDeleteDialog.close();
        form.requestSubmit();
    });
    subjectDeleteDialog?.addEventListener('click', (event) => {
        if (event.target === subjectDeleteDialog) subjectDeleteDialog.close();
    });
    subjectDeleteDialog?.addEventListener('close', () => {
        pendingSubjectDeleteForm = null;
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.matches('[data-lesson-delete-form]')) {
            if (confirmedLessonPlanDeleteForm === form) {
                confirmedLessonPlanDeleteForm = null;
                return;
            }
            event.preventDefault();
            if (!lessonPlanDeleteDialog || !lessonPlanDeleteName) {
                if (!window.confirm('Are you sure you want to delete this lesson plan? Its linked assessments, learner scores, and review history will also be permanently removed.')) return;
                const confirmationField = form.querySelector('[name="confirm_delete"]');
                if (confirmationField) confirmationField.value = '1';
                confirmedLessonPlanDeleteForm = form;
                form.requestSubmit();
                return;
            }
            const deleteButton = form.querySelector('[data-confirm-lesson-delete]');
            pendingLessonPlanDeleteForm = form;
            lessonPlanDeleteName.textContent = deleteButton?.dataset.confirmLessonDelete || 'this lesson plan';
            lessonPlanDeleteDialog.showModal();
            return;
        }
        if (form.querySelector('[data-confirm-subject-delete]')) {
            if (confirmedSubjectDeleteForm === form) {
                confirmedSubjectDeleteForm = null;
                return;
            }
            event.preventDefault();
            const subjectName = form.closest('.subject-directory-inventory-row')?.querySelector('.subject-directory-inventory-main h3')?.textContent.trim()
                || form.closest('.scorebook-subject-row')?.querySelector('.scorebook-subject-main > b')?.textContent.trim()
                || 'this subject';
            if (!subjectDeleteDialog || !subjectDeleteName) {
                if (!window.confirm(`Delete ${subjectName}? Subjects with saved records or class links cannot be deleted.`)) return;
                let confirmationField = form.querySelector('[name="confirm_delete"]');
                if (!confirmationField) {
                    confirmationField = document.createElement('input');
                    confirmationField.type = 'hidden';
                    confirmationField.name = 'confirm_delete';
                    form.append(confirmationField);
                }
                confirmationField.value = '1';
                confirmedSubjectDeleteForm = form;
                form.requestSubmit();
                return;
            }
            pendingSubjectDeleteForm = form;
            subjectDeleteName.textContent = subjectName;
            subjectDeleteDialog.showModal();
        }
        const assessmentOptionButton = form.querySelector('[data-confirm-assessment-option-delete]');
        if (assessmentOptionButton) {
            if (confirmedAssessmentOptionDeleteForm === form) {
                confirmedAssessmentOptionDeleteForm = null;
                return;
            }
            event.preventDefault();
            const optionName = assessmentOptionButton.dataset.confirmAssessmentOptionDelete || 'this selection';
            if (!assessmentOptionConfirmDialog || !assessmentOptionConfirmName) {
                if (!window.confirm(`Remove "${optionName}" from future assessments? Existing assessment records keep their saved value.`)) return;
                confirmedAssessmentOptionDeleteForm = form;
                form.requestSubmit();
                return;
            }
            pendingAssessmentOptionDeleteForm = form;
            assessmentOptionConfirmName.textContent = optionName;
            assessmentOptionConfirmDialog.showModal();
        }
    });

    const sf1Dropzone = document.querySelector('[data-sf1-dropzone]');
    const sf1FileInput = document.querySelector('[data-sf1-file-input]');
    const sf1FileName = document.querySelector('[data-sf1-file-name]');
    if (!window.__sf1ClassesEnhanced && sf1Dropzone && sf1FileInput && sf1FileName) {
        const updateSf1FileName = () => {
            const file = sf1FileInput.files && sf1FileInput.files[0];
            sf1FileName.textContent = file ? file.name : 'No file selected';
            sf1Dropzone.classList.toggle('has-file', Boolean(file));
        };

        sf1FileInput.addEventListener('change', updateSf1FileName);
        ['dragenter', 'dragover'].forEach((eventName) => {
            sf1Dropzone.addEventListener(eventName, (event) => {
                event.preventDefault();
                sf1Dropzone.classList.add('is-dragging');
            });
        });
        ['dragleave', 'dragend'].forEach((eventName) => {
            sf1Dropzone.addEventListener(eventName, () => sf1Dropzone.classList.remove('is-dragging'));
        });
        sf1Dropzone.addEventListener('drop', (event) => {
            event.preventDefault();
            sf1Dropzone.classList.remove('is-dragging');
            const files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) return;
            try {
                sf1FileInput.files = files;
                sf1FileInput.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (error) {
                sf1FileName.textContent = 'Choose the workbook using browse to upload.';
            }
        });
    }

    const sidebarToggle = document.querySelector('[data-teacher-sidebar-toggle]');
    const sidebar = document.querySelector('.tool-sidebar');
    if (sidebarToggle && sidebar) {
        sidebar.id = sidebar.id || 'teacher-sidebar';
        sidebarToggle.setAttribute('aria-controls', sidebar.id);

        const collapsedStorageKey = document.body.classList.contains('school-head-interface')
            ? 'ischool-school-head-sidebar-collapsed'
            : document.body.classList.contains('learner-interface')
                ? 'ischool-learner-sidebar-collapsed'
                : document.body.classList.contains('subject-coordinator-interface')
                    ? 'ischool-subject-coordinator-sidebar-collapsed'
                : 'ischool-teacher-sidebar-collapsed';
        const applySidebarState = (collapsed) => {
            document.body.classList.toggle('teacher-sidebar-collapsed', collapsed);
            sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
            sidebarToggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            sidebarToggle.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            sidebar.querySelectorAll('.tool-nav-item').forEach((item) => {
                if (collapsed) item.title = item.textContent.replace(/\s+/g, ' ').trim();
                else item.removeAttribute('title');
            });
        };

        let sidebarIsCollapsed = false;
        try {
            sidebarIsCollapsed = window.localStorage.getItem(collapsedStorageKey) === 'true';
        } catch (error) {
            // Keep the sidebar usable when browser storage is unavailable.
        }
        applySidebarState(sidebarIsCollapsed);

        sidebarToggle.addEventListener('click', () => {
            sidebarIsCollapsed = !sidebarIsCollapsed;
            applySidebarState(sidebarIsCollapsed);
            try {
                window.localStorage.setItem(collapsedStorageKey, String(sidebarIsCollapsed));
            } catch (error) {
                // The in-page toggle still works without persisted state.
            }
        });
    }

    // Keep learner scroll and tablet sidebar offsets in sync with variable-height portal bars.
    if (document.body.classList.contains('learner-interface')) {
        const learnerHeader = document.querySelector('.site-header');
        const learnerMasthead = document.querySelector('.division-masthead');
        const syncLearnerBarHeights = () => {
            if (learnerHeader) {
                document.body.style.setProperty('--teacher-navbar-offset', `${Math.ceil(learnerHeader.getBoundingClientRect().height)}px`);
            }
            document.body.style.setProperty('--teacher-masthead-height', `${learnerMasthead ? Math.ceil(learnerMasthead.getBoundingClientRect().height) : 0}px`);
        };
        syncLearnerBarHeights();
        if ('ResizeObserver' in window) {
            const learnerBarObserver = new ResizeObserver(syncLearnerBarHeights);
            if (learnerHeader) learnerBarObserver.observe(learnerHeader);
            if (learnerMasthead) learnerBarObserver.observe(learnerMasthead);
        } else {
            window.addEventListener('resize', syncLearnerBarHeights);
        }
    }

    const learnerMenuButtons = Array.from(document.querySelectorAll('[data-learner-sidebar-open]'));
    const learnerMenuButton = learnerMenuButtons[0];
    const learnerSidebar = document.querySelector('.learner-sidebar');
    const learnerBackdrop = document.querySelector('.learner-sidebar-backdrop');
    if (learnerMenuButton && learnerSidebar && learnerBackdrop) {
        const phoneLayout = window.matchMedia('(max-width: 760px)');
        const learnerSidebarClose = learnerSidebar.querySelector('.learner-sidebar-close');
        const learnerCloseButtons = document.querySelectorAll('[data-learner-sidebar-close]');
        let learnerDrawerIsOpen = false;
        let lastLearnerMenuButton = learnerMenuButton;

        const setLearnerDrawerState = (open, returnFocus = false) => {
            const isPhone = phoneLayout.matches;
            learnerDrawerIsOpen = isPhone && open;
            document.body.classList.toggle('learner-sidebar-open', learnerDrawerIsOpen);
            learnerMenuButtons.forEach((button) => {
                button.setAttribute('aria-expanded', String(learnerDrawerIsOpen));
                button.setAttribute('aria-label', learnerDrawerIsOpen ? 'Close learner navigation' : 'Open all learner pages');
            });
            learnerSidebar.setAttribute('aria-hidden', String(isPhone && !learnerDrawerIsOpen));
            if ('inert' in learnerSidebar) learnerSidebar.inert = isPhone && !learnerDrawerIsOpen;
            learnerBackdrop.hidden = !learnerDrawerIsOpen;

            if (learnerDrawerIsOpen) learnerSidebarClose?.focus();
            else if (returnFocus && isPhone) lastLearnerMenuButton.focus();
        };

        learnerMenuButtons.forEach((button) => {
            button.addEventListener('click', () => {
                lastLearnerMenuButton = button;
                setLearnerDrawerState(!learnerDrawerIsOpen);
            });
        });

        learnerCloseButtons.forEach((button) => {
            button.addEventListener('click', () => setLearnerDrawerState(false, true));
        });

        // Let anchor navigation proceed normally; reset the drawer after the page starts leaving.
        window.addEventListener('pagehide', () => setLearnerDrawerState(false));

        document.addEventListener('keydown', (event) => {
            if (!phoneLayout.matches || !learnerDrawerIsOpen) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                setLearnerDrawerState(false, true);
                return;
            }
            if (event.key !== 'Tab') return;

            const focusableItems = Array.from(learnerSidebar.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled])'))
                .filter((item) => item.getClientRects().length > 0);
            if (!focusableItems.length) return;
            const firstItem = focusableItems[0];
            const lastItem = focusableItems[focusableItems.length - 1];
            if (event.shiftKey && (document.activeElement === firstItem || !learnerSidebar.contains(document.activeElement))) {
                event.preventDefault();
                lastItem.focus();
            } else if (!event.shiftKey && (document.activeElement === lastItem || !learnerSidebar.contains(document.activeElement))) {
                event.preventDefault();
                firstItem.focus();
            }
        });

        if (typeof phoneLayout.addEventListener === 'function') phoneLayout.addEventListener('change', () => setLearnerDrawerState(false));
        else phoneLayout.addListener(() => setLearnerDrawerState(false));
        setLearnerDrawerState(false);
    }

    const search = document.querySelector('[data-teacher-search], [data-learner-search]');
    if (!search) return;

    const divisionMasthead = document.querySelector('.division-masthead');
    if (divisionMasthead && 'IntersectionObserver' in window) {
        const mastheadObserver = new IntersectionObserver(([entry]) => {
            document.body.classList.toggle('division-masthead-scrolled', !entry.isIntersecting);
        });
        mastheadObserver.observe(divisionMasthead);
    }

    const status = document.querySelector('[data-teacher-search-status], [data-learner-search-status]');
    const targets = Array.from(document.querySelectorAll('.tool-nav-item, .teacher-quick-action, .teacher-stat-card'));

    const applySearch = () => {
        const query = search.value.trim().toLocaleLowerCase();
        let visibleMatches = 0;
        targets.forEach((target) => {
            const matches = query === '' || target.textContent.toLocaleLowerCase().includes(query);
            target.classList.toggle('search-hidden', !matches);
            if (matches && target.getClientRects().length > 0) visibleMatches += 1;
        });
        if (status) {
            status.hidden = query === '';
            status.textContent = query === ''
                ? ''
                : visibleMatches > 0
                    ? `${visibleMatches} matching link${visibleMatches === 1 ? '' : 's'} — press Enter to open the first.`
                    : document.body.classList.contains('learner-interface')
                        ? 'No matching learning links.'
                        : document.body.classList.contains('school-head-interface')
                        ? 'No matching school tools or actions.'
                        : 'No matching classroom tools or actions.';
        }
    };

    search.addEventListener('input', applySearch);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            search.value = '';
            applySearch();
            search.blur();
        }
        if (event.key === 'Enter') {
            const firstMatch = targets.find((target) => !target.classList.contains('search-hidden') && target.getClientRects().length > 0);
            if (firstMatch instanceof HTMLAnchorElement) window.location.assign(firstMatch.href);
        }
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLocaleLowerCase() === 'k') {
            event.preventDefault();
            search.focus();
            search.select();
        }
    });

    const gradeForm = document.querySelector('#gradebook form.tool-form');
    if (gradeForm) {
        gradeForm.addEventListener('submit', (event) => {
            if (!gradeForm.checkValidity()) return;

            const submitButton = gradeForm.querySelector('button[type="submit"]');
            if (!(submitButton instanceof HTMLButtonElement) || submitButton.disabled) return;

            gradeForm.setAttribute('aria-busy', 'true');
            submitButton.disabled = true;
            submitButton.textContent = 'Saving grade…';
        });
    }

    document.querySelectorAll('.teacher-interface .alert-success, .teacher-interface .alert-error').forEach((alertBox) => {
        const dismissButton = document.createElement('button');
        dismissButton.type = 'button';
        dismissButton.className = 'teacher-alert-dismiss';
        dismissButton.setAttribute('aria-label', 'Dismiss notification');
        dismissButton.textContent = '×';
        dismissButton.addEventListener('click', () => {
            alertBox.classList.add('is-dismissing');
            const delay = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 200;
            window.setTimeout(() => alertBox.remove(), delay);
        });
        alertBox.append(dismissButton);
    });
})();

(() => {
    const dialog = document.querySelector('.teacher-student-dialog');
    const form = dialog?.querySelector('[data-teacher-student-edit-form]');
    if (!(dialog instanceof HTMLDialogElement) || !(form instanceof HTMLFormElement)) return;

    const detailsPage = dialog.querySelector('[data-student-details-page]');
    const qrPage = dialog.querySelector('[data-student-qr-page]');
    const detailsActions = dialog.querySelector('[data-student-details-actions]');
    const qrActions = dialog.querySelector('[data-student-qr-actions]');
    const pageButtons = Array.from(dialog.querySelectorAll('[data-student-page-target]'));
    let activeStudentPage = 'details';

    const setStudentPage = (page, moveFocus = false) => {
        activeStudentPage = page === 'qr' ? 'qr' : 'details';
        const showQrPage = activeStudentPage === 'qr';
        if (detailsPage) detailsPage.hidden = showQrPage;
        if (qrPage) qrPage.hidden = !showQrPage;
        if (detailsActions) detailsActions.hidden = showQrPage;
        if (qrActions) qrActions.hidden = !showQrPage;
        pageButtons.forEach((button) => {
            const isCurrent = button.dataset.studentPageTarget === activeStudentPage;
            button.classList.toggle('is-current', isCurrent);
            if (isCurrent) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
        });
        if (moveFocus) pageButtons.find((button) => button.dataset.studentPageTarget === activeStudentPage)?.focus();
    };

    pageButtons.forEach((button) => button.addEventListener('click', () => setStudentPage(button.dataset.studentPageTarget || 'details')));
    dialog.querySelector('[data-student-next-page]')?.addEventListener('click', () => setStudentPage('qr', true));
    dialog.querySelector('[data-student-previous-page]')?.addEventListener('click', () => setStudentPage('details', true));
    form.addEventListener('submit', (event) => {
        if (activeStudentPage === 'qr') {
            event.preventDefault();
            setStudentPage('details', true);
        }
    });

    const setStudent = (details) => {
        setStudentPage('details');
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
        Object.entries(values).forEach(([key, value]) => {
            const control = form.elements.namedItem(`student[${key}]`);
            if (control instanceof HTMLElement && 'value' in control) control.value = String(value ?? '');
        });
        const idInput = form.elements.namedItem('student_id');
        if (idInput instanceof HTMLInputElement) idInput.value = String(details.id ?? '');
        const title = dialog.querySelector('#teacher-student-dialog-title');
        if (title) title.textContent = details.full_name ? `Student details · ${details.full_name}` : 'Student details';

        const qrPanel = dialog.querySelector('[data-student-qr-panel]');
        if (qrPanel) {
            const hasTeacherRoster = Number(details.has_teacher_roster || 0) === 1;
            const qrCard = qrPanel.querySelector('[data-student-qr-card]');
            const qrCanvas = qrPanel.querySelector('[data-student-qr-canvas]');
            const qrEmpty = qrPanel.querySelector('[data-student-qr-empty]');
            const qrUnavailable = dialog.querySelector('[data-student-qr-unavailable]');
            const qrToken = String(details.active_qr_token || '');
            const hasActiveQr = Number(details.qr_active || 0) === 1;
            const validQrToken = /^[A-Za-z0-9_-]{40,48}$/.test(qrToken);
            qrPanel.hidden = !hasTeacherRoster;
            if (qrUnavailable) qrUnavailable.hidden = hasTeacherRoster;

            if (qrCard && qrCanvas && qrEmpty) {
                const canRenderQr = validQrToken && typeof window.QRCode?.toCanvas === 'function';
                qrCard.hidden = !canRenderQr;
                qrEmpty.hidden = canRenderQr;
                if (canRenderQr) {
                    qrPanel.querySelector('[data-student-qr-name]').textContent = details.full_name || 'Learner';
                    qrPanel.querySelector('[data-student-qr-placement]').textContent = [details.grade_level, details.section_name || details.section].filter(Boolean).join(' · ');
                    qrCanvas.setAttribute('aria-label', `QR code for ${details.full_name || 'learner'}`);
                    window.QRCode.toCanvas(qrCanvas, qrToken, { scale: 8, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#000000', light: '#ffffff' } }, (error) => {
                        if (error) {
                            qrCard.hidden = true;
                            qrEmpty.hidden = false;
                            qrEmpty.textContent = 'The QR display could not load. Reload this page and try again.';
                            return;
                        }
                        qrCanvas.style.removeProperty('width');
                        qrCanvas.style.removeProperty('height');
                        qrCanvas.style.imageRendering = 'pixelated';
                    });
                } else {
                    qrEmpty.textContent = !validQrToken && hasActiveQr
                        ? 'The current QR cannot be displayed here. Reissue the card after the QR encryption key is configured.'
                        : (hasActiveQr ? 'The QR display could not load. Reload this page and try again.' : 'No QR card has been issued for this learner yet.');
                }
            }
        }
    };

    document.querySelectorAll('[data-student-details]').forEach((button) => {
        button.addEventListener('click', () => {
            try {
                setStudent(JSON.parse(button.getAttribute('data-student-details') || '{}'));
                dialog.showModal();
            } catch (error) {
                // Keep the roster usable if a malformed record cannot open.
            }
        });
    });

    dialog.querySelectorAll('[data-close-student-dialog]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (!dialog.dataset.openStudentId) return;
        dialog.dataset.openStudentId = '';
    });

    const openStudentId = Number(dialog.dataset.openStudentId || 0);
    if (openStudentId > 0) {
        const button = [...document.querySelectorAll('[data-student-details]')].find((item) => {
            try { return Number(JSON.parse(item.getAttribute('data-student-details') || '{}').id) === openStudentId; }
            catch (error) { return false; }
        });
        if (button) {
            try {
                const details = JSON.parse(button.getAttribute('data-student-details') || '{}');
                const submitted = JSON.parse(dialog.dataset.submittedValues || 'null');
                if (submitted && typeof submitted === 'object') Object.assign(details, submitted, { id: openStudentId });
                setStudent(details);
                dialog.showModal();
            } catch (error) {
                // The record remains available from the table if restore data is malformed.
            }
        }
    }
})();

(() => {
    const filterForm = document.querySelector('[data-scorebook-section-picker]');
    if (!(filterForm instanceof HTMLFormElement)) return;
    const gradeSelect = filterForm.querySelector('[data-scorebook-grade-filter]');
    const sectionSelect = filterForm.querySelector('[data-scorebook-section-filter]');
    if (!(gradeSelect instanceof HTMLSelectElement) || !(sectionSelect instanceof HTMLSelectElement)) return;

    const updateSections = (clearSelection = false) => {
        const grade = gradeSelect.value;
        const sections = Array.from(sectionSelect.options).slice(1);
        let matchingSectionCount = 0;
        sections.forEach((option) => {
            const matchesGrade = Boolean(grade) && option.dataset.grade === grade;
            option.hidden = !matchesGrade;
            option.disabled = !matchesGrade;
            if (matchesGrade) matchingSectionCount++;
        });
        if (clearSelection || sectionSelect.selectedOptions[0]?.disabled) sectionSelect.value = '';
        sectionSelect.disabled = !grade || matchingSectionCount === 0;
    };

    gradeSelect.addEventListener('change', () => updateSections(true));
    updateSections();
})();

(() => {
    const form = document.querySelector('[data-scorebook-entry-form]');
    if (!(form instanceof HTMLFormElement)) return;
    const classSelect = form.querySelector('[data-scorebook-entry-class]');
    const learnerSelect = form.querySelector('[data-scorebook-entry-learner]');
    const targetSelect = form.querySelector('[data-scorebook-entry-target]');
    const gradeInput = form.querySelector('[data-scorebook-entry-grade]');
    const sectionInput = form.querySelector('[data-scorebook-entry-section]');
    const scoreInput = form.querySelector('[data-score-value]');
    const submitButton = form.querySelector('[data-scorebook-entry-submit]');
    const ongoingList = document.querySelector('[data-scorebook-ongoing-assessments]');
    const ongoingItems = Array.from(ongoingList?.querySelectorAll('[data-scorebook-ongoing-assessment]') || []);
    const ongoingEmpty = document.querySelector('[data-scorebook-assessments-empty]');
    if (!(classSelect instanceof HTMLSelectElement) || !(learnerSelect instanceof HTMLSelectElement) || !(targetSelect instanceof HTMLSelectElement)) return;

    const matchesSection = (option, classKey) => {
        try {
            const sections = JSON.parse(option.dataset.sectionKeys || '[]');
            return !sections.length || sections.includes(classKey);
        } catch (error) {
            return false;
        }
    };

    const updateClassChoices = (resetSelection = false) => {
        const classOption = classSelect.selectedOptions[0];
        const grade = classOption?.dataset.grade || '';
        const section = classOption?.dataset.section || '';
        const classKey = classSelect.value;
        if (gradeInput) gradeInput.value = grade;
        if (sectionInput) sectionInput.value = section;

        const learners = Array.from(learnerSelect.options).slice(1);
        let learnerCount = 0;
        learners.forEach((option) => {
            const matches = Boolean(classKey) && option.dataset.grade === grade && option.dataset.section === section;
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches) learnerCount++;
        });
        if (resetSelection || (learnerSelect.selectedOptions[0] && learnerSelect.selectedOptions[0].hidden)) learnerSelect.value = '';
        learnerSelect.disabled = !classKey || learnerCount === 0;

        const targets = Array.from(targetSelect.options).filter((option) => option.value !== '');
        let targetCount = 0;
        targets.forEach((option) => {
            const kind = option.dataset.targetKind || '';
            const matchesGrade = kind !== 'assessment' || option.dataset.grade === grade;
            const matches = Boolean(classKey) && matchesGrade && matchesSection(option, classKey);
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches) targetCount++;
        });
        if (resetSelection || (targetSelect.selectedOptions[0] && targetSelect.selectedOptions[0].hidden)) targetSelect.value = '';
        targetSelect.disabled = !classKey || targetCount === 0;
        if (submitButton) submitButton.disabled = !classKey || learnerCount === 0 || targetCount === 0;

        let visibleAssessments = 0;
        ongoingItems.forEach((item) => {
            const matches = Boolean(classKey) && item.dataset.grade === grade && matchesSection(item, classKey);
            item.hidden = !matches;
            if (matches) visibleAssessments++;
        });
        if (ongoingEmpty) {
            ongoingEmpty.hidden = visibleAssessments > 0;
        }

        if (scoreInput instanceof HTMLInputElement) {
            const total = targetSelect.selectedOptions[0]?.dataset.totalPoints;
            scoreInput.max = total || '10000';
            if (scoreInput.value !== '' && total && Number(scoreInput.value) > Number(total)) scoreInput.value = total;
        }
    };

    classSelect.addEventListener('change', () => updateClassChoices(true));
    targetSelect.addEventListener('change', () => updateClassChoices(false));
    updateClassChoices();
})();

(() => {
    const form = document.querySelector('[data-scorebook-matrix-form]');
    if (!(form instanceof HTMLFormElement)) return;
    const payload = form.querySelector('input[name="matrix_json"]');
    const cells = Array.from(form.querySelectorAll('[data-scorebook-matrix-score]'));
    if (!(payload instanceof HTMLInputElement) || !cells.length) return;

    form.addEventListener('submit', (event) => {
        const matrix = [];
        for (const cell of cells) {
            if (!(cell instanceof HTMLInputElement)) continue;
            if (!cell.checkValidity()) {
                event.preventDefault();
                cell.reportValidity();
                cell.focus();
                return;
            }
            matrix.push({
                source: cell.dataset.scoreSource || 'activity',
                activity_id: Number(cell.dataset.activityId),
                learner_id: Number(cell.dataset.learnerId),
                score: cell.value.trim(),
            });
        }
        payload.value = JSON.stringify(matrix);
    });
})();

(() => {
    const form = document.querySelector('[data-lesson-score-entry-form]');
    if (!(form instanceof HTMLFormElement)) return;
    const classSelect = form.querySelector('[data-lesson-score-class]');
    const assessmentSelect = form.querySelector('[data-lesson-score-assessment]');
    const learnerSelect = form.querySelector('[data-lesson-score-learner]');
    const gradeInput = form.querySelector('[data-lesson-score-grade]');
    const sectionInput = form.querySelector('[data-lesson-score-section]');
    const assessmentNote = form.querySelector('[data-lesson-score-assessment-note]');
    const scoreInput = form.querySelector('[data-lesson-score-value]');
    const submitButton = form.querySelector('[data-lesson-score-submit]');
    if (!(classSelect instanceof HTMLSelectElement) || !(assessmentSelect instanceof HTMLSelectElement) || !(learnerSelect instanceof HTMLSelectElement)) return;

    const matchesSection = (option, classKey) => {
        try {
            const sections = JSON.parse(option.dataset.sectionKeys || '[]');
            return !sections.length || sections.includes(classKey);
        } catch (error) {
            return false;
        }
    };

    const updateClassChoices = (resetSelection = false) => {
        const classOption = classSelect.selectedOptions[0];
        const grade = classOption?.dataset.grade || '';
        const section = classOption?.dataset.section || '';
        const classKey = classSelect.value;
        if (gradeInput) gradeInput.value = grade;
        if (sectionInput) sectionInput.value = section;

        const learnerOptions = Array.from(learnerSelect.options).slice(1);
        let learnerCount = 0;
        learnerOptions.forEach((option) => {
            const matches = Boolean(classKey) && option.dataset.grade === grade && option.dataset.section === section;
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches) learnerCount++;
        });
        if (resetSelection || learnerSelect.selectedOptions[0]?.hidden) learnerSelect.value = '';
        learnerSelect.disabled = !classKey || learnerCount === 0;
        learnerSelect.options[0].textContent = !classKey ? 'Choose a class first' : learnerCount ? 'Choose a learner' : 'No learners in this class';

        const assessmentOptions = Array.from(assessmentSelect.options).slice(1);
        let assessmentCount = 0;
        assessmentOptions.forEach((option) => {
            const matches = Boolean(classKey) && option.dataset.grade === grade && matchesSection(option, classKey);
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches) assessmentCount++;
        });
        if (resetSelection || assessmentSelect.selectedOptions[0]?.hidden) assessmentSelect.value = '';
        assessmentSelect.disabled = !classKey || assessmentCount === 0;
        assessmentSelect.options[0].textContent = !classKey ? (assessmentOptions.length ? 'Choose a class first' : 'No ongoing assessments available') : assessmentCount ? 'Choose an assessment' : 'No ongoing assessments for this class';
        if (assessmentNote) assessmentNote.textContent = !classKey
            ? 'Choose a class to see its ongoing Classroom Tools assessments.'
            : assessmentCount
                ? 'Showing assessments for this grade, filtered by any section assignment.'
                : 'Create an assessment for this grade or check its due date.';

        if (scoreInput instanceof HTMLInputElement) {
            const total = assessmentSelect.selectedOptions[0]?.dataset.totalPoints;
            scoreInput.max = total || '10000';
            if (scoreInput.value !== '' && total && Number(scoreInput.value) > Number(total)) scoreInput.value = total;
        }
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = !classKey || !learnerCount || !assessmentCount || !learnerSelect.value || !assessmentSelect.value;
        }
    };

    classSelect.addEventListener('change', () => updateClassChoices(true));
    learnerSelect.addEventListener('change', () => updateClassChoices(false));
    assessmentSelect.addEventListener('change', () => updateClassChoices(false));
    updateClassChoices();
})();

(() => {
    if (window.__sf1ClassesEnhanced) return;
    const form = document.querySelector('.sf1-preview-edit-form');
    if (!(form instanceof HTMLFormElement)) return;

    const learners = Array.from(form.querySelectorAll('[data-sf1-student-page]'));
    const pagers = Array.from(form.querySelectorAll('.sf1-preview-pagination'));
    const currentPageInput = form.querySelector('[data-sf1-current-page]');
    if (!learners.length || !pagers.length || !(currentPageInput instanceof HTMLInputElement)) return;

    let currentPage = Number.parseInt(currentPageInput.value, 10);
    if (!Number.isFinite(currentPage) || currentPage < 1 || currentPage > learners.length) currentPage = 1;

    const renderPage = () => {
        learners.forEach((learner, index) => {
            learner.hidden = index !== currentPage - 1;
        });
        const previewViewport = form.querySelector('.sf1-preview-students');
        if (previewViewport) previewViewport.scrollTop = 0;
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
            if (currentPage > 1) {
                currentPage -= 1;
                renderPage();
            }
        });
        pager.querySelector('[data-sf1-next]')?.addEventListener('click', () => {
            if (currentPage < learners.length) {
                currentPage += 1;
                renderPage();
            }
        });
    });

    renderPage();
})();

(() => {
    const form = document.querySelector('.sf1-preview-edit-form');
    const recoveryPanel = document.querySelector('[data-sf1-local-recovery]');
    const context = form || recoveryPanel;
    if (!(context instanceof HTMLElement)) return;

    const teacherId = context.dataset.sf1TeacherId;
    if (!teacherId) return;
    const storagePrefix = `ischool-sf1-local:${teacherId}:`;
    const maxAgeMs = 7 * 24 * 60 * 60 * 1000;
    const tokenPattern = /^[a-f0-9]{32}$/i;

    const removeLocalDraft = (token) => {
        if (!tokenPattern.test(token || '')) return;
        try {
            window.localStorage.removeItem(`${storagePrefix}${token}`);
        } catch (error) {
            // Local recovery is best-effort when browser storage is unavailable.
        }
    };

    [context.dataset.sf1CompletedPreview, context.dataset.sf1SavedPreview, context.dataset.sf1RestoredLocal, context.dataset.sf1DiscardedLocal]
        .forEach(removeLocalDraft);

    if (form instanceof HTMLFormElement) {
        const learners = Array.from(form.querySelectorAll('[data-sf1-student-page]'));
        const token = form.dataset.sf1PreviewToken || '';
        const status = form.querySelector('[data-sf1-local-status]');
        const storageKey = tokenPattern.test(token) ? `${storagePrefix}${token}` : '';
        if (!storageKey || !learners.length) return;
        let localDraftCancelled = false;

        const setStatus = (message) => {
            if (status) status.textContent = message;
        };
        const readDraft = () => {
            try {
                const raw = window.localStorage.getItem(storageKey);
                if (!raw) return null;
                const saved = JSON.parse(raw);
                const savedAt = Number(saved && saved.saved_at);
                if (!saved || saved.version !== 1 || String(saved.teacher_id) !== String(teacherId)
                    || saved.preview_token !== token || !Array.isArray(saved.rows)
                    || saved.rows.length !== learners.length || !Number.isFinite(savedAt) || Date.now() - savedAt > maxAgeMs) {
                    window.localStorage.removeItem(storageKey);
                    return null;
                }
                return saved;
            } catch (error) {
                return null;
            }
        };
        const applyDraft = (saved) => {
            if (!saved || !Array.isArray(saved.rows) || saved.rows.length !== learners.length) return false;
            const grade = form.elements.namedItem('grade_level');
            const section = form.elements.namedItem('section');
            if (grade instanceof HTMLInputElement) grade.value = String(saved.grade_level || '');
            if (section instanceof HTMLInputElement) section.value = String(saved.section || '');

            saved.rows.forEach((row, index) => {
                if (!row || typeof row !== 'object') return;
                Object.entries(row).forEach(([field, value]) => {
                    if (field === 'row') return;
                    const control = form.elements.namedItem(`rows[${index}][${field}]`);
                    if (control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement) {
                        control.value = String(value ?? '');
                    }
                });
            });
            return true;
        };
        const collectDraft = () => {
            const rows = learners.map((learner, index) => {
                const row = { row: Number.parseInt(learner.dataset.sf1SourceRow || '', 10) || index + 1 };
                learner.querySelectorAll('[name]').forEach((control) => {
                    const match = control.name.match(/^rows\[(\d+)\]\[([^\]]+)\]$/);
                    if (match) row[match[2]] = control.value;
                });
                return row;
            });
            const grade = form.elements.namedItem('grade_level');
            const section = form.elements.namedItem('section');
            const classId = form.elements.namedItem('class_id');
            return {
                version: 1,
                teacher_id: Number(teacherId),
                draft_id: Number(form.dataset.sf1DraftId || 0),
                preview_token: token,
                saved_at: Date.now(),
                grade_level: grade instanceof HTMLInputElement ? grade.value : '',
                section: section instanceof HTMLInputElement ? section.value : '',
                class_id: classId instanceof HTMLInputElement ? Number(classId.value || 0) : 0,
                rows,
            };
        };
        let saveTimer = 0;
        const saveLocalDraft = () => {
            if (localDraftCancelled) return;
            window.clearTimeout(saveTimer);
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(collectDraft()));
                setStatus(navigator.onLine ? 'Your SF1 preview is saved on this device.' : 'Offline. Your SF1 preview is saved on this device.');
            } catch (error) {
                setStatus('Browser storage is unavailable. Use Save draft while connected to the internet.');
            }
        };
        const queueLocalSave = () => {
            window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(saveLocalDraft, 600);
        };

        const localDraft = readDraft();
        const serverCreatedAt = Number(form.dataset.sf1PreviewCreatedAt || 0) * 1000;
        if (localDraft && Number(localDraft.saved_at) > serverCreatedAt && applyDraft(localDraft)) {
            setStatus('Your latest learner edits were restored from this device.');
        } else {
            saveLocalDraft();
        }

        form.addEventListener('input', queueLocalSave);
        form.addEventListener('change', queueLocalSave);
        const gradeInput = form.elements.namedItem('grade_level');
        if (gradeInput instanceof HTMLInputElement) {
            const updateGradeErrorState = () => {
                gradeInput.setCustomValidity('');
                const gradeValue = gradeInput.value.trim();
                const gradeIsValid = gradeValue !== '' && [...gradeValue].length <= 40;
                if (gradeIsValid) {
                    gradeInput.classList.remove('sf1-field-invalid');
                    gradeInput.removeAttribute('aria-invalid');
                }
            };
            gradeInput.addEventListener('input', updateGradeErrorState);
            gradeInput.addEventListener('change', updateGradeErrorState);
        }
        form.addEventListener('submit', (event) => {
            window.clearTimeout(saveTimer);
            saveLocalDraft();
            const submitter = event.submitter;
            if (!(submitter instanceof HTMLButtonElement && submitter.value === 'cancel_sf1_preview')) {
                if (gradeInput instanceof HTMLInputElement) {
                    gradeInput.setCustomValidity('');
                    const gradeValue = gradeInput.value.trim();
                    if (!gradeValue) gradeInput.setCustomValidity('Enter the grade level.');
                    else if ([...gradeValue].length > 40) gradeInput.setCustomValidity('Grade level must be 40 characters or fewer.');
                    if (!gradeInput.reportValidity()) {
                        gradeInput.classList.add('sf1-field-invalid');
                        gradeInput.setAttribute('aria-invalid', 'true');
                        event.preventDefault();
                        gradeInput.focus();
                        return;
                    }
                    gradeInput.classList.remove('sf1-field-invalid');
                    gradeInput.removeAttribute('aria-invalid');
                }
            }
            if (submitter instanceof HTMLButtonElement && submitter.value === 'cancel_sf1_preview') {
                localDraftCancelled = true;
                removeLocalDraft(token);
            }
        });
        window.addEventListener('pagehide', saveLocalDraft);
        window.addEventListener('offline', () => setStatus('Offline. Your SF1 preview is saved on this device.'));
        window.addEventListener('online', () => setStatus('Connection restored. Choose Save draft to keep this preview in your account.'));
        return;
    }

    if (!(recoveryPanel instanceof HTMLElement)) return;
    const restoreForm = recoveryPanel.querySelector('[data-sf1-local-restore-form]');
    const jsonField = recoveryPanel.querySelector('[data-sf1-local-draft-json]');
    const note = recoveryPanel.querySelector('[data-sf1-local-recovery-note]');
    const discardButton = recoveryPanel.querySelector('[data-sf1-discard-local]');
    if (!(restoreForm instanceof HTMLFormElement) || !(jsonField instanceof HTMLInputElement)) return;

    const snapshots = [];
    try {
        const keys = [];
        for (let index = 0; index < window.localStorage.length; index += 1) {
            const key = window.localStorage.key(index);
            if (key && key.startsWith(storagePrefix)) keys.push(key);
        }
        keys.forEach((key) => {
            try {
                const saved = JSON.parse(window.localStorage.getItem(key) || 'null');
                const savedAt = Number(saved && saved.saved_at);
                if (!saved || saved.version !== 1 || String(saved.teacher_id) !== String(teacherId)
                    || !Array.isArray(saved.rows) || !Number.isFinite(savedAt) || Date.now() - savedAt > maxAgeMs) {
                    window.localStorage.removeItem(key);
                    return;
                }
                snapshots.push({ key, saved });
            } catch (error) {
                window.localStorage.removeItem(key);
            }
        });
    } catch (error) {
        return;
    }

    snapshots.sort((left, right) => Number(right.saved.saved_at) - Number(left.saved.saved_at));
    const newest = snapshots[0];
    if (!newest) return;
    jsonField.value = JSON.stringify(newest.saved);
    recoveryPanel.hidden = false;
    if (note) {
        const savedDate = new Date(Number(newest.saved.saved_at));
        const learnerCount = Array.isArray(newest.saved.rows) ? newest.saved.rows.length : 0;
        const learnerLabel = learnerCount === 1 ? 'learner' : 'learners';
        note.textContent = `${learnerCount} ${learnerLabel} · Last saved on this device ${savedDate.toLocaleString()}. Continue reviewing before importing.`;
    }
    discardButton?.addEventListener('click', () => {
        try {
            window.localStorage.removeItem(newest.key);
        } catch (error) {
            // The recovery card can still be dismissed for this page view.
        }
        recoveryPanel.hidden = true;
    });
})();

(() => {
    if (window.__sf1ClassesEnhanced) return;
    const page = document.querySelector('[data-sf1-class-page]');
    if (!(page instanceof HTMLElement)) return;

    page.querySelectorAll('[data-sf1-open-dialog]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialogId = button.getAttribute('data-sf1-open-dialog');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') dialog.showModal();
        });
    });

    page.querySelectorAll('[data-sf1-close-dialog]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });

    page.querySelectorAll('dialog.sf1-class-dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    });

    const autoOpenImportDialog = page.querySelector('#sf1-import-dialog[data-sf1-auto-open]');
    if (autoOpenImportDialog instanceof HTMLDialogElement && typeof autoOpenImportDialog.showModal === 'function') {
        autoOpenImportDialog.showModal();
    }

    const autoOpenPreviewDialog = document.querySelector('#sf1-preview-dialog[data-sf1-auto-open-preview]');
    if (autoOpenPreviewDialog instanceof HTMLDialogElement && typeof autoOpenPreviewDialog.showModal === 'function') {
        autoOpenPreviewDialog.showModal();
    }

    const classSelect = page.querySelector('[data-sf1-class-select]');
    if (classSelect instanceof HTMLSelectElement) {
        classSelect.addEventListener('change', () => classSelect.form?.requestSubmit());
    }

    page.querySelector('[data-sf1-print]')?.addEventListener('click', () => window.print());
})();

(() => {
    const page = document.querySelector('.teacher-scorebook-page');
    if (!(page instanceof HTMLElement)) return;

    const weightDialog = page.querySelector('[data-class-record-weights-dialog]');
    page.querySelector('[data-class-record-weights-open]')?.addEventListener('click', () => {
        if (weightDialog instanceof HTMLDialogElement && typeof weightDialog.showModal === 'function') weightDialog.showModal();
    });
    page.querySelector('[data-class-record-weights-close]')?.addEventListener('click', () => {
        if (weightDialog instanceof HTMLDialogElement) weightDialog.close();
    });
    weightDialog?.addEventListener('click', (event) => {
        if (event.target === weightDialog) weightDialog.close();
    });

    const entryDialog = page.querySelector('[data-scorebook-entry-dialog]');
    page.querySelector('[data-scorebook-entry-open]')?.addEventListener('click', () => {
        if (entryDialog instanceof HTMLDialogElement && typeof entryDialog.showModal === 'function') entryDialog.showModal();
    });
    page.querySelector('[data-scorebook-entry-close]')?.addEventListener('click', () => {
        if (entryDialog instanceof HTMLDialogElement) entryDialog.close();
    });
    entryDialog?.addEventListener('click', (event) => {
        if (event.target === entryDialog) entryDialog.close();
    });

    page.querySelector('[data-class-record-print]')?.addEventListener('click', () => window.print());
    page.querySelector('[data-class-record-export]')?.addEventListener('click', () => {
        const table = page.querySelector('.teacher-scorebook-grid');
        if (!(table instanceof HTMLTableElement)) {
            window.alert('Choose a class and subject with activities before exporting the score grid.');
            return;
        }
        const escapeCell = (value) => {
            let text = String(value ?? '').replace(/\s+/g, ' ').trim();
            if (/^[=+\-@]/.test(text)) text = `'${text}`;
            return `"${text.replace(/"/g, '""')}"`;
        };
        const lines = [
            ['INTERNAL TEACHER SCOREBOOK — NOT AN OFFICIAL DEPED E-CLASS RECORD'],
            ['Verify grading rules and transfer validated results to the current school-authorized record.'],
            [],
            ...Array.from(table.rows).map((row) => Array.from(row.cells).map((cell) => {
                const input = cell.querySelector('input');
                return escapeCell(input instanceof HTMLInputElement ? input.value : cell.innerText);
            }).join(','))
        ];
        const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        const filenameParts = [page.dataset.exportGrade, page.dataset.exportSection, page.dataset.exportSubject, page.dataset.exportPeriod]
            .filter(Boolean).map((part) => String(part).replace(/[^a-z0-9-]+/gi, '-').replace(/^-+|-+$/g, ''));
        link.href = url;
        link.download = `class-record-${filenameParts.join('-') || 'scores'}.csv`;
        document.body.append(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    });
})();

(() => {
    const dialog = document.querySelector('[data-password-reset-dialog]');
    if (!(dialog instanceof HTMLDialogElement)) return;

    const description = dialog.querySelector('[data-password-reset-description]');
    const cancelButton = dialog.querySelector('[data-password-reset-cancel]');
    const confirmButton = dialog.querySelector('[data-password-reset-confirm]');
    let pendingForm = null;
    let confirmedForm = null;

    document.querySelectorAll('[data-password-reset-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (confirmedForm === form) {
                confirmedForm = null;
                return;
            }

            const accountName = form.closest('.school-head-password-row')
                ?.querySelector('.school-head-password-identity b')?.textContent?.trim();
            const confirmation = accountName
                ? `Are you sure you want to change the password for ${accountName}? This takes effect immediately.`
                : 'Are you sure you want to change this account’s password?';

            if (typeof dialog.showModal !== 'function') {
                event.preventDefault();
                if (window.confirm(confirmation)) {
                    confirmedForm = form;
                    form.requestSubmit();
                }
                return;
            }

            event.preventDefault();
            pendingForm = form;
            if (description) description.textContent = confirmation;
            dialog.showModal();
        });
    });

    cancelButton?.addEventListener('click', () => dialog.close());
    confirmButton?.addEventListener('click', () => {
        const form = pendingForm;
        pendingForm = null;
        dialog.close();
        if (form instanceof HTMLFormElement) {
            confirmedForm = form;
            form.requestSubmit();
        }
    });
    dialog.addEventListener('close', () => {
        pendingForm = null;
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    const successDialog = document.querySelector('[data-password-reset-success-dialog]');
    if (successDialog instanceof HTMLDialogElement) {
        const closeButton = successDialog.querySelector('[data-password-reset-success-close]');
        if (typeof successDialog.showModal === 'function') successDialog.showModal();
        else successDialog.setAttribute('open', '');
        closeButton?.addEventListener('click', () => successDialog.close());
        successDialog.addEventListener('click', (event) => {
            if (event.target === successDialog) successDialog.close();
        });
    }
})();

(() => {
    const endpoint = document.body?.dataset.staffPresenceEndpoint;
    const csrf = document.querySelector('meta[name="ischool-csrf-token"]')?.content;
    if (!endpoint || !csrf) return;

    const sendHeartbeat = async () => {
        if (document.hidden) return;
        try {
            await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                },
                body: new URLSearchParams({ _csrf: csrf }),
            });
        } catch {
            // The next heartbeat will retry if the connection is temporarily unavailable.
        }
    };

    window.setInterval(sendHeartbeat, 60000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) sendHeartbeat();
    });
})();

(() => {
    const panel = document.querySelector('[data-school-head-presence]');
    const endpoint = panel?.dataset.presenceEndpoint;
    if (!(panel instanceof HTMLElement) || !endpoint) return;

    const refreshPresence = async () => {
        if (document.hidden) return;
        try {
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) return;
            const data = await response.json();
            if (!data?.available || !data.statuses) return;

            panel.querySelectorAll('[data-presence-user-id]').forEach((badge) => {
                const status = data.statuses[badge.dataset.presenceUserId];
                if (status !== 'online' && status !== 'offline') return;
                badge.classList.toggle('is-online', status === 'online');
                badge.classList.toggle('is-offline', status === 'offline');
                const label = Array.from(badge.childNodes).find((node) => node.nodeType === Node.TEXT_NODE);
                if (label) label.nodeValue = status === 'online' ? 'Online' : 'Offline';
            });
        } catch {
            // Keep the last known status if a presence refresh is temporarily unavailable.
        }
    };

    window.setInterval(refreshPresence, 30000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshPresence();
    });
})();
