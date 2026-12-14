(() => {
    const root = document.documentElement;
    const themeToggle = document.querySelector('[data-home-theme-toggle]');
    const themeColorMeta = document.querySelector('meta[name="theme-color"]');
    const teacherQrCanvas = document.querySelector('[data-home-teacher-qr]');
    const teacherQrError = document.querySelector('[data-home-teacher-qr-error]');
    const teacherQrUrl = teacherQrCanvas instanceof HTMLCanvasElement
        ? new URL(teacherQrCanvas.dataset.qrUrl || 'index.php?flow=teacher-qr#home-signin', window.location.href).toString()
        : '';

    const renderTeacherQr = () => {
        if (!(teacherQrCanvas instanceof HTMLCanvasElement)) return;
        if (typeof window.QRCode?.toCanvas === 'function') {
            window.QRCode.toCanvas(teacherQrCanvas, teacherQrUrl, {
                width: 148,
                margin: 2,
                errorCorrectionLevel: 'M',
                color: { dark: root.dataset.theme === 'dark' ? '#000000' : '#12294a', light: '#ffffff' },
            }, (error) => {
                if (error) {
                    teacherQrCanvas.hidden = true;
                    if (teacherQrError instanceof HTMLElement) teacherQrError.hidden = false;
                }
            });
        } else {
            teacherQrCanvas.hidden = true;
            if (teacherQrError instanceof HTMLElement) teacherQrError.hidden = false;
        }
    };

    const applyTheme = (theme, persist = false) => {
        const isDark = theme === 'dark';
        root.dataset.theme = isDark ? 'dark' : 'light';
        if (themeToggle instanceof HTMLButtonElement) {
            themeToggle.setAttribute('aria-pressed', String(isDark));
            themeToggle.setAttribute('aria-label', `Switch to ${isDark ? 'light' : 'dark'} mode`);
            themeToggle.title = `Switch to ${isDark ? 'light' : 'dark'} mode`;
        }
        if (themeColorMeta) themeColorMeta.content = isDark ? '#0c1422' : '#ffffff';
        renderTeacherQr();
        if (persist) {
            try { localStorage.setItem('ischool-home-theme', isDark ? 'dark' : 'light'); } catch (error) { /* Theme still applies for this visit. */ }
        }
    };

    applyTheme(root.dataset.theme === 'dark' ? 'dark' : 'light');
    if (themeToggle instanceof HTMLButtonElement) {
        themeToggle.addEventListener('click', () => {
            applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
        });
    }

    const homeSigninForm = document.querySelector('[data-home-signin-form]');
    const mobileLoginLaunch = document.querySelector('[data-home-mobile-login-open]');
    const mobileSigninInput = homeSigninForm?.querySelector('[data-home-mobile-signin]');
    const mobileSigninHistoryKey = '__ischoolHomepageMobileSignin';
    const stateHasMobileSignin = (state) => Boolean(state && typeof state === 'object' && state[mobileSigninHistoryKey] === true);
    let resetMobileSigninMode = null;
    const setMobileLoginView = (enabled, { fromHistory = false } = {}) => {
        if (!window.matchMedia('(max-width: 620px)').matches) return false;
        const wasEnabled = document.body.classList.contains('homepage-mobile-login-active');
        if (!enabled && wasEnabled && !fromHistory && stateHasMobileSignin(window.history.state)) {
            window.history.back();
            return true;
        }
        if (enabled && !wasEnabled) {
            const currentState = window.history.state && typeof window.history.state === 'object' ? window.history.state : {};
            if (!fromHistory) {
                // Make mobile Back/swipe return to the homepage hero and discard stale forward routes.
                window.history.pushState({ ...currentState, [mobileSigninHistoryKey]: true }, '', window.location.href);
            }
        }
        document.body.classList.toggle('homepage-mobile-login-active', enabled);
        if (mobileSigninInput instanceof HTMLInputElement) mobileSigninInput.value = enabled ? '1' : '0';
        if (mobileLoginLaunch instanceof HTMLButtonElement) mobileLoginLaunch.setAttribute('aria-expanded', String(enabled));
        const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        window.scrollTo({ top: 0, behavior });
        window.requestAnimationFrame(() => {
            if (enabled && homeSigninForm instanceof HTMLFormElement) {
                homeSigninForm.querySelector('[data-home-identifier]')?.focus({ preventScroll: true });
            } else if (!enabled && mobileLoginLaunch instanceof HTMLButtonElement) {
                mobileLoginLaunch.focus({ preventScroll: true });
            }
        });
        return true;
    };

    window.addEventListener('popstate', (event) => {
        if (!window.matchMedia('(max-width: 620px)').matches) return;
        const shouldShowSignin = stateHasMobileSignin(event.state);
        const isSigninVisible = document.body.classList.contains('homepage-mobile-login-active');
        if (shouldShowSignin !== isSigninVisible) {
            setMobileLoginView(shouldShowSignin, { fromHistory: true });
            if (!shouldShowSignin && typeof resetMobileSigninMode === 'function') resetMobileSigninMode();
        }
    });

    const initialHomeUrl = new URL(window.location.href);
    const mobileSigninRouteEntry = initialHomeUrl.hash === '#home-signin'
        || initialHomeUrl.searchParams.get('mobile_signin') === '1'
        || initialHomeUrl.searchParams.get('flow') === 'teacher-qr';
    if (window.matchMedia('(max-width: 620px)').matches && (mobileSigninRouteEntry || stateHasMobileSignin(window.history.state))) {
        if (mobileSigninRouteEntry) {
            const cleanHomeUrl = new URL(initialHomeUrl);
            cleanHomeUrl.hash = '';
            cleanHomeUrl.searchParams.delete('flow');
            cleanHomeUrl.searchParams.delete('mobile_signin');
            cleanHomeUrl.searchParams.delete('reason');
            const currentState = window.history.state && typeof window.history.state === 'object' ? window.history.state : {};
            const baseState = { ...currentState };
            delete baseState[mobileSigninHistoryKey];
            window.history.replaceState(baseState, '', cleanHomeUrl.toString());
            setMobileLoginView(true);
        } else {
            setMobileLoginView(true, { fromHistory: true });
        }
    }

    if (mobileLoginLaunch instanceof HTMLButtonElement) {
        mobileLoginLaunch.addEventListener('click', () => setMobileLoginView(true));
    }
    if (homeSigninForm instanceof HTMLFormElement) {
        homeSigninForm.addEventListener('submit', () => {
            if (mobileSigninInput instanceof HTMLInputElement) {
                mobileSigninInput.value = window.matchMedia('(max-width: 620px)').matches
                    && document.body.classList.contains('homepage-mobile-login-active') ? '1' : '0';
            }
        });

        const signinCard = homeSigninForm.closest('.signin-card');
        const signinTitle = document.querySelector('[data-home-signin-title]');
        const signinCopy = document.querySelector('[data-home-signin-copy]');
        const identifierLabel = document.querySelector('[data-home-identifier-label]');
        const identifierInput = document.querySelector('[data-home-identifier]');
        const qrFlowInput = homeSigninForm.querySelector('[data-home-qr-flow]');
        const submitButton = homeSigninForm.querySelector('[data-home-submit-label]');
        const defaultHelp = document.querySelector('[data-home-default-help]');
        const teacherHelp = document.querySelector('[data-home-teacher-help]');
        let signinModeAnimationTimer = 0;

        const animateSigninModeChange = () => {
            if (!signinCard) return;
            window.clearTimeout(signinModeAnimationTimer);
            signinCard.classList.remove('is-signin-mode-animating');
            void signinCard.offsetWidth;
            signinCard.classList.add('is-signin-mode-animating');
            signinModeAnimationTimer = window.setTimeout(() => {
                signinCard.classList.remove('is-signin-mode-animating');
            }, 520);
        };

        const setTeacherQrMode = (enabled) => {
            if (signinCard) signinCard.classList.toggle('is-teacher-qr-mode', enabled);
            if (signinTitle) signinTitle.textContent = enabled ? 'Teacher QR Attendance' : 'DepEd iSchool';
            if (signinCopy) signinCopy.textContent = enabled
                ? 'Sign in with your Teacher account'
                : 'Sign in to your account';
            if (identifierLabel) identifierLabel.textContent = enabled ? 'Teacher email' : 'Email or username';
            if (identifierInput instanceof HTMLInputElement) {
                identifierInput.type = enabled ? 'email' : 'text';
                identifierInput.placeholder = enabled ? 'Enter your school email' : 'Enter your email or username';
                identifierInput.autocomplete = 'username';
            }
            if (qrFlowInput instanceof HTMLInputElement) qrFlowInput.disabled = !enabled;
            if (submitButton instanceof HTMLButtonElement) submitButton.textContent = enabled ? 'Continue to QR Scanner' : 'Sign in';
            if (defaultHelp instanceof HTMLElement) defaultHelp.hidden = enabled;
            if (teacherHelp instanceof HTMLElement) teacherHelp.hidden = !enabled;
            animateSigninModeChange();
            if (enabled && identifierInput instanceof HTMLInputElement) identifierInput.focus({ preventScroll: true });
        };
        resetMobileSigninMode = () => setTeacherQrMode(false);

        document.querySelectorAll('[data-home-qr-mode-open]').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                setMobileLoginView(true);
                setTeacherQrMode(true);
            });
        });
        document.querySelectorAll('[data-home-qr-mode-close]').forEach((button) => {
            button.addEventListener('click', () => setTeacherQrMode(false));
        });

        if (initialHomeUrl.searchParams.get('flow') === 'teacher-qr') setTeacherQrMode(true);
    }

    const workflowSection = document.querySelector('[data-homepage-workflow]');
    if (workflowSection instanceof HTMLElement) {
        const hero = document.querySelector('.homepage-layout');
        let workflowScrollFrame = 0;
        const syncWorkflowScrollState = () => {
            workflowScrollFrame = 0;
            if (!(hero instanceof HTMLElement)) return;
            const hasScrolledPastHero = hero.getBoundingClientRect().bottom <= window.innerHeight * .92;
            document.body.classList.toggle('homepage-workflow-scrolled', hasScrolledPastHero);
        };
        const scheduleWorkflowScrollState = () => {
            if (workflowScrollFrame) return;
            workflowScrollFrame = window.requestAnimationFrame(syncWorkflowScrollState);
        };

        syncWorkflowScrollState();
        window.addEventListener('scroll', scheduleWorkflowScrollState, { passive: true });
        window.addEventListener('resize', scheduleWorkflowScrollState);

        const workflowSteps = document.querySelectorAll('[data-workflow-reveal]');
        if (workflowSteps.length && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.body.classList.add('has-workflow-motion');
            const workflowObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                });
            }, { threshold: .12, rootMargin: '0px 0px -5% 0px' });
            workflowSteps.forEach((step) => workflowObserver.observe(step));
        }
    }

    document.querySelectorAll('[data-home-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls') || '');
            if (!(input instanceof HTMLInputElement)) return;

            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-pressed', String(!showing));
            button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            input.focus({ preventScroll: true });
        });
    });

    const helpDialog = document.getElementById('password-help');
    if (!(helpDialog instanceof HTMLDialogElement)) return;

    document.querySelectorAll('[data-password-help-open]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (!helpDialog.open) helpDialog.showModal();
        });
    });

    document.querySelectorAll('[data-password-help-close]').forEach((button) => {
        button.addEventListener('click', () => helpDialog.close());
    });

    helpDialog.addEventListener('click', (event) => {
        if (event.target === helpDialog) helpDialog.close();
    });
})();
