(function () {
    'use strict';

    const standalone = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
    const dialog = document.getElementById('pwaExitDialog');
    if (!standalone || !dialog) return;

    const logoutForm = dialog.querySelector('form.logout-form');
    const dashboardUrl = window.location.href;

    function handleBackNavigation() {
        history.pushState(null, null, dashboardUrl);
        if (!dialog.open) dialog.showModal();
    }

    history.pushState(null, null, location.href);
    window.addEventListener('popstate', handleBackNavigation);

    dialog.querySelector('[data-pwa-exit-cancel]').addEventListener('click', function () { dialog.close(); });
    dialog.querySelector('[data-pwa-exit-confirm]').addEventListener('click', function () {
        dialog.close();
        logoutForm.dataset.logoutConfirmed = 'true';
        Promise.resolve(typeof window.pwaBeforeLogout === 'function' ? window.pwaBeforeLogout() : null)
            .then(function (endpoint) {
                if (typeof endpoint === 'string' && endpoint.length > 0) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'push_endpoint';
                    input.value = endpoint;
                    logoutForm.appendChild(input);
                }
            })
            .finally(function () { logoutForm.submit(); });
    });
}());
