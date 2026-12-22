(() => {
    const status = document.querySelector('.account-install__status');
    const title = document.getElementById('pwa-status-title');
    const copy = document.getElementById('pwa-status-copy');
    const action = document.getElementById('pwa-install-action');
    const fallback = document.getElementById('pwa-fallback-note');
    let promptEvent;

    function hideAction() {
        const restoreFocus = document.activeElement === action;
        action.hidden = true;
        if (restoreFocus) title.focus({preventScroll: true});
    }

    function render(state, heading, message) {
        status.dataset.pwaState = state;
        title.textContent = heading;
        copy.textContent = message;
        if (state === 'available') action.hidden = false;
        else hideAction();
        fallback.hidden = state !== 'manual';
    }

    function installed() {
        promptEvent = null;
        render('installed', 'App is installed', status.dataset.appName + ' is installed on this device.');
    }

    if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) {
        installed();
        return;
    }

    window.addEventListener('appinstalled', installed);
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        promptEvent = event;
        render('available', 'Ready to install', 'Select Install App and confirm in your browser.');
    });

    function manual() {
        render('manual', 'Install from your browser', 'Use the steps below if your browser offers installation.');
    }

    action.addEventListener('click', async () => {
        if (!promptEvent) return;
        const pending = promptEvent;
        promptEvent = null;
        hideAction();
        try {
            await pending.prompt();
            const choice = await pending.userChoice;
            if (status.dataset.pwaState === 'installed' || promptEvent) return;
            if (choice.outcome === 'accepted') {
                render('installing', 'Installation started', 'Follow the browser instructions to finish installation.');
            } else {
                manual();
            }
        } catch {
            if (status.dataset.pwaState !== 'installed' && !promptEvent) manual();
        }
    });

    if (!window.isSecureContext) {
        render('insecure', 'Secure connection required', 'Open this page over HTTPS to install the app.');
    } else if (/iphone|ipad|ipod/i.test(navigator.userAgent)) {
        render('ios', 'Install from Safari', 'Tap Share, then Add to Home Screen to install ' + status.dataset.appName + '.');
    } else {
        manual();
    }
})();
