(function () {
    'use strict';

    const config = window.pwaConfig || {};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const onlineClass = 'pwa-is-offline';
    const permissionBanner = document.querySelector('[data-pwa-permission-banner]');
    const permissionBannerStorageKey = 'pwa_permission_help_dismissed';
    let deferredInstallPrompt = null;
    let permissionBannerDismissed = false;
    let lastSubscriptionSyncAt = 0;

    try {
        permissionBannerDismissed = window.sessionStorage.getItem(permissionBannerStorageKey) === 'true';
    } catch (_) {
        // Banner remains dismissible when browser storage is unavailable.
    }

    function setOfflineState() {
        document.documentElement.classList.toggle(onlineClass, !navigator.onLine);
        document.querySelectorAll('[data-pwa-online-required]').forEach((element) => {
            element.setAttribute('aria-disabled', navigator.onLine ? 'false' : 'true');
            if ('disabled' in element) element.disabled = !navigator.onLine;
        });
    }

    function notify(message, type) {
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(type || 'info', message);
            return;
        }
        if (message) window.setTimeout(() => window.alert(message), 0);
    }

    function syncPermissionBanner(forceOpen = false) {
        if (!permissionBanner || !config.pushEnabled || !config.subscribeUrl || !('Notification' in window)) return;

        if (forceOpen) {
            permissionBannerDismissed = false;
            try {
                window.sessionStorage.removeItem(permissionBannerStorageKey);
            } catch (_) {
                // In-memory state still opens banner.
            }
        }
        permissionBanner.hidden = Notification.permission !== 'denied' || permissionBannerDismissed;
    }

    permissionBanner?.querySelector('[data-pwa-permission-close]')?.addEventListener('click', () => {
        permissionBannerDismissed = true;
        permissionBanner.hidden = true;
        try {
            window.sessionStorage.setItem(permissionBannerStorageKey, 'true');
        } catch (_) {
            // In-memory state still dismisses banner.
        }
    });

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        if (!config.enabled) {
            navigator.serviceWorker.getRegistrations()
                .then((registrations) => Promise.all(registrations.map((registration) => registration.unregister())))
                .then(() => window.caches?.keys())
                .then((keys) => Promise.all((keys || []).filter((key) => key.startsWith('pwa-')).map((key) => caches.delete(key))))
                .catch((error) => console.warn('PWA lama gagal dinonaktifkan.', error));
            return;
        }
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(config.serviceWorkerUrl || '/sw.js', { scope: '/', updateViaCache: 'none' })
                .then((registration) => {
                    registration.update().catch(() => {});
                    registration.addEventListener('updatefound', () => {
                        const worker = registration.installing;
                        if (!worker) return;
                        worker.addEventListener('statechange', () => {
                            if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                                notify('Ada versi baru. Muat ulang halaman untuk memakainya.', 'info');
                            }
                        });
                    });
                })
                .catch((error) => console.warn('PWA service worker gagal didaftarkan.', error));
        });
    }

    function installPrompt() {
        const buttons = document.querySelectorAll('[data-pwa-install]');
        if (!buttons.length) return;

        const installedStorageKey = 'pwa_app_installed';

        function isStandalone() {
            return window.matchMedia?.('(display-mode: standalone)').matches === true
                || window.navigator.standalone === true;
        }

        function isInstalled() {
            if (isStandalone()) return true;
            try {
                return window.localStorage.getItem(installedStorageKey) === 'true';
            } catch (_) {
                return false;
            }
        }

        function syncInstallButtons() {
            const installed = isInstalled();
            buttons.forEach((button) => {
                button.hidden = !config.enabled || installed || !deferredInstallPrompt;
                button.dataset.installReady = deferredInstallPrompt ? 'true' : 'false';
                button.innerHTML = '<i class="bi bi-download" aria-hidden="true"></i>Pasang aplikasi';
                button.title = 'Pasang aplikasi';
            });
        }

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            deferredInstallPrompt = event;
            try {
                window.localStorage.removeItem(installedStorageKey);
            } catch (_) {
                // Prompt browser remains authoritative without local storage.
            }
            syncInstallButtons();
        });

        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-pwa-install]');
            if (!button || isInstalled()) return;
            if (!deferredInstallPrompt) return;

            deferredInstallPrompt.prompt();
            const choice = await deferredInstallPrompt.userChoice;
            deferredInstallPrompt = null;
            if (choice.outcome === 'accepted') {
                try {
                    window.localStorage.setItem(installedStorageKey, 'true');
                } catch (_) {
                    // appinstalled or standalone mode still hides installed app menu.
                }
            }
            syncInstallButtons();
        });

        window.addEventListener('appinstalled', () => {
            deferredInstallPrompt = null;
            try {
                window.localStorage.setItem(installedStorageKey, 'true');
            } catch (_) {
                // Standalone detection still hides menu inside installed app.
            }
            syncInstallButtons();
        });

        window.matchMedia?.('(display-mode: standalone)').addEventListener?.('change', syncInstallButtons);
        syncInstallButtons();
    }

    function base64ToUint8Array(value) {
        const padding = '='.repeat((4 - (value.length % 4)) % 4);
        const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
    }

    async function currentSubscription() {
        const registration = await withTimeout(navigator.serviceWorker.ready, 10000, 'Notifikasi belum siap. Muat ulang halaman, lalu coba lagi.');
        return registration.pushManager.getSubscription();
    }

    function withTimeout(promise, milliseconds, message) {
        return Promise.race([
            promise,
            new Promise((_, reject) => window.setTimeout(() => reject(new Error(message)), milliseconds)),
        ]);
    }

    async function pushRequest(url, options) {
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 10000);
        const response = await fetch(url, {
            credentials: 'same-origin',
            signal: controller.signal,
            ...options,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                ...options.headers,
            },
        }).finally(() => window.clearTimeout(timeout));

        if (response.status === 401 || response.status === 419) {
            throw new Error('Anda sudah keluar. Muat ulang halaman, lalu masuk lagi.');
        }
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            const message = response.status >= 500
                ? 'Pengaturan notifikasi belum tersimpan. Coba lagi nanti.'
                : body.message;
            throw new Error(message || 'Pengaturan notifikasi belum tersimpan. Coba lagi.');
        }

        return response;
    }

    async function syncSubscription(subscription) {
        if (!subscription || !config.subscribeUrl) return false;

        const json = subscription.toJSON();
        if (!json.endpoint || !json.keys?.p256dh || !json.keys?.auth) return false;

        await pushRequest(config.subscribeUrl, {
            method: 'POST',
            body: JSON.stringify({
                endpoint: json.endpoint,
                keys: json.keys,
                content_encoding: 'aes128gcm',
                user_agent: navigator.userAgent,
            }),
        });

        return true;
    }

    async function subscribePush() {
        if (!config.pushEnabled || !('PushManager' in window) || !('Notification' in window)) {
            throw new Error('Browser ini belum bisa menerima notifikasi. Coba pakai browser lain.');
        }
        if (!config.vapidPublicKey) throw new Error('Sekolah belum mengaktifkan notifikasi.');
        if (Notification.permission === 'denied') {
            syncPermissionBanner(true);
            throw new Error('Notifikasi diblokir di browser ini. Ikuti petunjuknya untuk membuka lagi.');
        }
        const permission = await Notification.requestPermission();
        if (permission === 'denied') {
            syncPermissionBanner(true);
            throw new Error('Notifikasi diblokir di browser ini. Ikuti petunjuknya untuk membuka lagi.');
        }
        if (permission !== 'granted') throw new Error('Notifikasi belum diizinkan. Coba lagi, lalu pilih Izinkan.');

        const registration = await withTimeout(navigator.serviceWorker.ready, 10000, 'Notifikasi belum siap. Muat ulang halaman, lalu coba lagi.');
        const existingSubscription = await registration.pushManager.getSubscription();
        const subscription = existingSubscription || await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: base64ToUint8Array(config.vapidPublicKey),
        });
        try {
            await syncSubscription(subscription);
        } catch (error) {
            if (!existingSubscription) await subscription.unsubscribe().catch(() => {});
            throw error;
        }
        return subscription;
    }

    async function unsubscribePush() {
        const subscription = await currentSubscription();
        if (!subscription) return;
        if (!config.unsubscribeUrl) throw new Error('Notifikasi belum bisa dimatikan. Muat ulang halaman, lalu coba lagi.');
        await pushRequest(config.unsubscribeUrl, {
            method: 'DELETE',
            body: JSON.stringify({ endpoint: subscription.endpoint }),
        });
        await subscription.unsubscribe();
    }

    window.pwaBeforeLogout = async function () {
        if (!config.pushEnabled) return null;
        try {
            const subscription = await currentSubscription();
            if (!subscription) return null;

            const endpoint = subscription.endpoint;
            await subscription.unsubscribe();
            return endpoint;
        } catch (error) {
            console.warn('Subscription push browser tidak dapat dicabut saat logout.', error);
            return null;
        }
    };

    function setupPushControls() {
        const buttons = document.querySelectorAll('[data-pwa-push-toggle]');
        // Tanpa tombol pun langganan tetap disinkronkan di setiap halaman, tombolnya hanya ada di Akun.
        if (!config.pushEnabled || !config.subscribeUrl) return;
        const sync = async () => {
            const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
            const subscription = supported ? await currentSubscription().catch(() => null) : null;
            if (subscription && Date.now() - lastSubscriptionSyncAt >= 60000) {
                await syncSubscription(subscription).catch((error) => console.warn('Subscription push gagal disinkronkan.', error));
                lastSubscriptionSyncAt = Date.now();
            }
            syncPermissionBanner();
            buttons.forEach((button) => {
                button.hidden = !supported;
                button.dataset.pushSubscribed = subscription ? 'true' : 'false';
                const denied = supported && Notification.permission === 'denied';
                button.innerHTML = subscription
                    ? '<i class="bi bi-bell-slash" aria-hidden="true"></i>Matikan notifikasi di perangkat ini'
                    : denied
                        ? '<i class="bi bi-shield-exclamation" aria-hidden="true"></i>Notifikasi diblokir'
                        : '<i class="bi bi-bell" aria-hidden="true"></i>Nyalakan notifikasi di perangkat ini';
                button.title = subscription ? 'Matikan notifikasi di perangkat ini' : denied ? 'Lihat cara membuka blokir notifikasi' : 'Nyalakan notifikasi di perangkat ini';
            });
        };
        buttons.forEach((button) => button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                if (button.dataset.pushSubscribed === 'true') await unsubscribePush();
                else await subscribePush();
                notify(button.dataset.pushSubscribed === 'true' ? 'Notifikasi dimatikan.' : 'Notifikasi dinyalakan.', 'success');
            } catch (error) {
                notify(window.errorText(error, 'Pengaturan notifikasi belum tersimpan. Coba lagi.'), 'danger');
            } finally {
                button.disabled = false;
                await sync();
            }
        }));
        navigator.serviceWorker?.ready.then(sync).catch(() => {});
        window.addEventListener('pageshow', () => sync().catch(() => {}));
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) sync().catch(() => {});
        });
    }

    window.addEventListener('online', setOfflineState);
    window.addEventListener('offline', setOfflineState);
    setOfflineState();
    document.addEventListener('submit', (event) => {
        if (!navigator.onLine && event.target.querySelector?.('[data-pwa-online-required]')) {
            event.preventDefault();
            notify('Internet terputus. Sambungkan dulu, lalu coba lagi.', 'warning');
        }
    });
    syncPermissionBanner();
    registerServiceWorker();
    installPrompt();
    setupPushControls();
})();
