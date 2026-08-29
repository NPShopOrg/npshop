let deferredPrompt = null;
let hasDispatchedAvailability = false;

function notify(type, message) {
    if (window.toastr && typeof window.toastr[type] === 'function') {
        window.toastr[type](message);
        return;
    }
    if (type === 'error') {
        console.error(message);
    } else {
        console.log(message);
    }
}

// O service worker (sem cache, apenas para push) é registrado em pwa-runtime.js.

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    if (!hasDispatchedAvailability) {
        hasDispatchedAvailability = true;
        window.dispatchEvent(new CustomEvent('nps:pwa-install-available'));
    }
});

// Exemplo: botão "Instalar App"
window.showPwaInstall = async function () {
    if (!deferredPrompt) {
        notify('info', 'Instalação já disponível ou app já instalado.');
        return false;
    }

    deferredPrompt.prompt();

    const {outcome} = await deferredPrompt.userChoice;
    deferredPrompt = null;
    hasDispatchedAvailability = false;
    window.dispatchEvent(new CustomEvent('nps:pwa-install-dismissed', {detail: {outcome}}));

    if (outcome === 'accepted') {
        notify('success', 'App instalado com sucesso!');
        return true;
    }
    return false;
};

window.canInstallPwa = function () {
    return Boolean(deferredPrompt);
};

window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    hasDispatchedAvailability = false;
    window.dispatchEvent(new CustomEvent('nps:pwa-installed'));
    try {
        notify('success', 'NPShop instalado no dispositivo.');
    } catch (_) {
        // noop
    }
});
