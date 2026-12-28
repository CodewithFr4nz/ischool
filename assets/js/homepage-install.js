(() => {
    if (!window.isSecureContext) return;

    const button = document.getElementById('home-install');
    const help = document.getElementById('home-install-help');
    const mobile = matchMedia('(max-width: 620px)');
    const standalone = matchMedia('(display-mode: standalone)');
    const ua = navigator.userAgent;
    const appleMobile = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const safari = appleMobile && /Version\/.+Safari\//.test(ua);
    const androidChrome = /Android/.test(ua) && /Chrome\//.test(ua) && !/; wv\)|SamsungBrowser|EdgA|OPR\//.test(ua);
    const manualSteps = safari ? help.querySelector('[data-install-ios]') :
        androidChrome ? help.querySelector('[data-install-android]') : null;
    if (manualSteps) manualSteps.hidden = false;
    const canGuide = Boolean(manualSteps && typeof help.showModal === 'function');
    let pendingPrompt = null;
    let installed = false;

    function refreshButton() {
        button.hidden = installed || standalone.matches || navigator.standalone === true || !(pendingPrompt || canGuide);
    }

    window.addEventListener('beforeinstallprompt', event => {
        if (mobile.matches) event.preventDefault();
        pendingPrompt = event;
        refreshButton();
    });

    button.addEventListener('click', async () => {
        if (!pendingPrompt) {
            if (canGuide && !help.open) help.showModal();
            return;
        }
        const prompt = pendingPrompt;
        pendingPrompt = null;
        button.disabled = true;
        try {
            await prompt.prompt();
            const choice = await prompt.userChoice;
            if (choice.outcome === 'accepted') installed = true;
        } catch {
            if (canGuide && !installed && !help.open) help.showModal();
        } finally {
            button.disabled = false;
            refreshButton();
        }
    });

    help.addEventListener('close', () => button.focus());
    window.addEventListener('appinstalled', () => {
        installed = true;
        pendingPrompt = null;
        if (help.open) help.close();
        refreshButton();
    });
    standalone.addEventListener('change', refreshButton);
    window.addEventListener('pageshow', refreshButton);
    refreshButton();
})();
