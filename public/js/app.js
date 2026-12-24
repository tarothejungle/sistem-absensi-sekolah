/* Perilaku bersama semua halaman. Tidak ada handler inline karena CSP hanya mengizinkan skrip ber-nonce. */
(function () {
    'use strict';

    const icon = (name) => {
        const element = document.createElement('i');
        element.className = 'bi bi-' + name;
        element.setAttribute('aria-hidden', 'true');
        return element;
    };

    /* ---------- langit: jam WIB dari server ditambah waktu yang berjalan sejak halaman dibuka ---------- */
    const sky = document.body.dataset;
    if (sky.sky) {
        const hours = Object.entries(JSON.parse(sky.skyHours));
        const startedAt = Date.now();
        const serverSeconds = Number(sky.skySeconds);
        const updateSky = () => {
            const hour = Math.floor((((serverSeconds + (Date.now() - startedAt) / 1000) % 86400) + 86400) % 86400 / 3600);
            const period = hours.reduce((current, [name, start]) => hour >= start ? name : current, 'malam');
            if (period === sky.sky) return;
            sky.sky = period;
            document.querySelectorAll('[data-sky-name]').forEach((element) => { element.textContent = period; });
        };
        window.setInterval(updateSky, 20000);
        document.addEventListener('visibilitychange', updateSky);
        window.addEventListener('pageshow', updateSky);
    }

    /* ---------- pesan singkat ---------- */
    // Galat buatan browser (jaringan putus, izin kamera) berbahasa Inggris, jadi hanya pesan buatan aplikasi yang diteruskan.
    window.errorText = function (error, fallback) {
        if (error?.name === 'NotAllowedError') return 'Kamera belum diizinkan. Izinkan kamera untuk situs ini, lalu muat ulang halaman.';
        if (error?.name === 'NotFoundError') return 'Kamera tidak ditemukan di perangkat ini.';
        if (error?.name === 'NotReadableError') return 'Kamera sedang dipakai aplikasi lain. Tutup dulu aplikasinya, lalu muat ulang halaman.';
        if (error instanceof TypeError) return 'Tidak bisa terhubung ke server. Cek koneksi internet, lalu coba lagi.';
        return (error?.constructor === Error && error.message) || fallback;
    };
    const closeToast = (toast) => toast?.remove();
    const armToast = (toast) => window.setTimeout(() => closeToast(toast), toast.classList.contains('bad') ? 9000 : 6000);
    const toastTypes = {
        success: ['ok', 'check-circle-fill'], info: ['ok', 'info-circle-fill'],
        warning: ['warn', 'exclamation-circle-fill'], danger: ['bad', 'exclamation-triangle-fill'],
    };
    window.showAppToast = function (type, message) {
        const stack = document.getElementById('appToastStack');
        if (!stack || !message) return;
        const [tone, iconName] = toastTypes[type] || toastTypes.danger;
        const toast = document.createElement('div');
        toast.className = 'toast ' + tone;
        toast.setAttribute('role', tone === 'ok' ? 'status' : 'alert');
        const text = document.createElement('span');
        text.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'ib';
        close.dataset.toastClose = '';
        close.setAttribute('aria-label', 'Tutup pesan');
        close.append(icon('x-lg'));
        toast.append(icon(iconName), text, close);
        stack.append(toast);
        armToast(toast);
    };
    document.querySelectorAll('.toast').forEach(armToast);

    /* ---------- klik yang didelegasikan ---------- */
    document.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        if ('close' in button.dataset) button.closest('dialog').close();
        if ('toastClose' in button.dataset) closeToast(button.closest('.toast'));
        if ('passwordToggle' in button.dataset) {
            const input = button.parentElement.querySelector('input');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.replaceChildren(icon(show ? 'eye-slash' : 'eye'));
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        }
        if (button.dataset.open) {
            const dialog = document.getElementById(button.dataset.open);
            if (button.dataset.photo) {
                const image = dialog.querySelector('img');
                dialog.querySelector('h1').textContent = image.alt = button.dataset.title;
                image.src = button.dataset.photo;
            }
            dialog.showModal();
        }
    });

    // Di HP deretan tab bisa digeser; tab yang sedang dibuka harus langsung kelihatan.
    document.querySelector('.tabs [aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' });

    // Formulir di dalam dialog yang ditolak server dibuka lagi supaya isian dan pesannya terlihat.
    document.querySelector('dialog[data-reopen]')?.showModal();

    /* ---------- tema ---------- */
    document.querySelectorAll('[name="app_theme"]').forEach((input) => {
        input.checked = input.value === (document.documentElement.dataset.theme || 'auto');
        input.addEventListener('change', () => {
            if (input.value === 'auto') delete document.documentElement.dataset.theme;
            else document.documentElement.dataset.theme = input.value;
            try {
                if (input.value === 'auto') window.localStorage.removeItem('app_theme');
                else window.localStorage.setItem('app_theme', input.value);
            } catch (error) {
                // Tema tetap berlaku untuk halaman ini jika penyimpanan browser dibatasi.
            }
        });
    });

    /* ---------- label kolom untuk tabel yang menjadi kartu di layar sempit ---------- */
    document.querySelectorAll('.tw:not(.keep) table').forEach((table) => {
        const labels = Array.from(table.querySelectorAll('thead th'), (cell) => cell.querySelector('.sr') ? '' : cell.textContent.trim());
        table.querySelectorAll('tbody tr').forEach((row) => Array.from(row.cells).forEach((cell, index) => {
            if (cell.tagName === 'TD' && cell.colSpan === 1) cell.dataset.l = labels[index] || '';
        }));
    });

    /* ---------- tombol sibuk dan konfirmasi ---------- */
    const setBusy = (button) => {
        if (!button || button.disabled) return;
        if (!button.querySelector('i')) button.prepend(icon('arrow-repeat'));
        button.classList.add('is-loading');
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
    };

    const confirmDialog = document.getElementById('confirmDialog');
    const confirmSubmit = document.getElementById('confirmSubmit');
    let pending = null;

    const submitLogout = (form) => {
        form.dataset.logoutConfirmed = 'true';
        Promise.resolve(typeof window.pwaBeforeLogout === 'function' ? window.pwaBeforeLogout() : null)
            .then((endpoint) => {
                if (typeof endpoint !== 'string' || endpoint.length === 0) return;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'push_endpoint';
                input.value = endpoint;
                form.append(input);
            })
            .finally(() => form.submit());
    };

    confirmDialog?.addEventListener('close', () => {
        const confirmed = confirmDialog.returnValue === 'ok';
        confirmDialog.returnValue = '';
        const { form, submitter } = pending || {};
        pending = null;
        if (!confirmed || !form) return;
        if ('confirmLogout' in form.dataset) {
            setBusy(submitter);
            submitLogout(form);
            return;
        }
        form.dataset.confirmed = 'true';
        // requestSubmit menjaga name/value tombol dan validasi browser tetap berlaku.
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        const submitter = event.submitter;
        if (form.method === 'dialog') return;
        const source = submitter?.dataset.confirmTitle ? submitter.dataset : form.dataset;
        if (source.confirmTitle && form.dataset.confirmed !== 'true' && confirmDialog) {
            event.preventDefault();
            pending = { form, submitter };
            document.getElementById('confirmTitle').textContent = source.confirmTitle;
            document.getElementById('confirmMessage').textContent = source.confirmMessage || '';
            confirmSubmit.textContent = source.confirmSubmit || 'Lanjutkan';
            confirmSubmit.className = 'btn ' + (source.confirmTone === 'danger' ? 'del' : 'pri');
            confirmDialog.showModal();
            return;
        }
        delete form.dataset.confirmed;
        if ('noLoading' in form.dataset) return;
        // Ditunda agar handler lain yang membatalkan submit (absensi, login) tetap dihormati.
        window.setTimeout(() => {
            if (!event.defaultPrevented) setBusy(submitter || form.querySelector('[type="submit"]'));
        }, 0);
    });

    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        document.querySelectorAll('.is-loading').forEach((button) => {
            button.classList.remove('is-loading');
            button.removeAttribute('aria-busy');
            button.disabled = false;
        });
    });

    /* ---------- pilih banyak baris ---------- */
    document.querySelectorAll('[data-check-all]').forEach((checkAll) => {
        const button = document.querySelector('[data-bulk-delete-button]');
        const rows = Array.from(document.querySelectorAll('[data-row-check]:not(:disabled)'));
        const sync = () => {
            const count = rows.filter((row) => row.checked).length;
            checkAll.checked = count > 0 && count === rows.length;
            checkAll.indeterminate = count > 0 && count < rows.length;
            if (!button) return;
            button.hidden = count === 0;
            button.querySelector('span').textContent = 'Hapus ' + count + ' terpilih';
        };
        checkAll.disabled = rows.length === 0;
        checkAll.addEventListener('change', () => { rows.forEach((row) => { row.checked = checkAll.checked; }); sync(); });
        rows.forEach((row) => row.addEventListener('change', sync));
        sync();
    });

    /* ---------- saring daftar di tempat ---------- */
    document.querySelectorAll('[data-filter-list]').forEach((input) => {
        const items = Array.from(document.getElementById(input.dataset.filterList).children);
        input.addEventListener('input', () => {
            const keyword = input.value.trim().toLocaleLowerCase('id');
            items.forEach((item) => { item.hidden = !item.textContent.toLocaleLowerCase('id').includes(keyword); });
        });
    });

    /* ---------- detak sesi dan keluar otomatis ---------- */
    const session = window.appSession;
    if (!session) return;

    const TIMEOUT_MS = session.idleMinutes * 60 * 1000;
    const HEARTBEAT_INTERVAL_MS = Math.max(60 * 1000, Math.min(4 * 60 * 1000, Math.floor(TIMEOUT_MS / 2)));
    const ACTIVITY_STORAGE_KEY = 'app_last_activity_at';
    const LOGOUT_STORAGE_KEY = 'app_idle_logout_at';
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    let idleTimer = null;
    let logoutStarted = false;
    let lastRecordedActivity = Date.now();
    let lastHeartbeatActivity = lastRecordedActivity;
    let heartbeatInFlight = false;

    function storeValue(key, value) {
        try {
            window.localStorage.setItem(key, String(value));
        } catch (error) {
            // Timer tetap berjalan untuk tab ini jika penyimpanan browser dibatasi.
        }
    }

    function storedActivity() {
        let value = 0;
        try {
            value = Number(window.localStorage.getItem(ACTIVITY_STORAGE_KEY));
        } catch (error) {
            return lastRecordedActivity;
        }
        return Number.isFinite(value) && value > 0 ? value : lastRecordedActivity;
    }

    function scheduleLogout() {
        clearTimeout(idleTimer);
        const remaining = TIMEOUT_MS - (Date.now() - storedActivity());
        if (remaining <= 0) {
            forceLogout();
            return;
        }
        idleTimer = setTimeout(forceLogout, remaining);
    }

    function forceLogout() {
        if (logoutStarted) return;
        logoutStarted = true;
        storeValue(LOGOUT_STORAGE_KEY, Date.now());

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = session.logoutUrl;
        Object.entries({ _token: csrfToken, reason: 'idle' }).forEach(([name, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.append(input);
        });
        document.body.append(form);
        form.submit();
        window.setTimeout(() => window.location.replace(session.loginUrl), 1500);
    }

    function recordActivity() {
        const now = Date.now();
        if (now - lastRecordedActivity < 1000) return;
        lastRecordedActivity = now;
        storeValue(ACTIVITY_STORAGE_KEY, now);
        scheduleLogout();
        if (now - lastHeartbeatActivity >= 60 * 1000) sendHeartbeat();
    }

    function sendHeartbeat() {
        if (logoutStarted || document.hidden || heartbeatInFlight || lastRecordedActivity <= lastHeartbeatActivity) return;
        if (Date.now() - storedActivity() >= TIMEOUT_MS) {
            forceLogout();
            return;
        }
        heartbeatInFlight = true;
        fetch(session.heartbeatUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
            keepalive: true,
        }).then((response) => {
            if (response.status === 401 || response.status === 419) {
                storeValue(LOGOUT_STORAGE_KEY, Date.now());
                window.location.replace(session.loginUrl);
                return;
            }
            if (response.ok) lastHeartbeatActivity = lastRecordedActivity;
        }).catch(() => {
            // Kegagalan jaringan sementara tidak dihitung sebagai aktivitas pengguna.
        }).finally(() => {
            heartbeatInFlight = false;
        });
    }

    ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach((name) => {
        document.addEventListener(name, recordActivity, { passive: true });
    });
    window.addEventListener('storage', (event) => {
        if (event.key === ACTIVITY_STORAGE_KEY) {
            lastRecordedActivity = storedActivity();
            scheduleLogout();
        }
        if (event.key === LOGOUT_STORAGE_KEY && event.newValue) window.location.replace(session.loginUrl);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        if (Date.now() - storedActivity() >= TIMEOUT_MS) {
            forceLogout();
            return;
        }
        scheduleLogout();
        sendHeartbeat();
    });
    window.addEventListener('pageshow', (event) => {
        // Hanya halaman dari riwayat browser yang membawa catatan aktivitas lama.
        if (event.persisted && Date.now() - storedActivity() >= TIMEOUT_MS) forceLogout();
    });

    // Halaman yang baru selesai dimuat adalah aktivitas sah, termasuk setelah masuk ulang.
    storeValue(ACTIVITY_STORAGE_KEY, lastRecordedActivity);
    scheduleLogout();
    window.setInterval(sendHeartbeat, HEARTBEAT_INTERVAL_MS);
}());
