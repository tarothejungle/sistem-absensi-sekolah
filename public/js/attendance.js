const ATTENDANCE_ASSET_REVISION = 'attendance-v14';

document.addEventListener('DOMContentLoaded', async function () {
    const videos = document.querySelectorAll('.attendance-video');
    const forms = document.querySelectorAll('.absensi-form');
    const options = window.attendanceFaceOptions || {};
    // Tanpa statusUrl berarti pengenal wajah dimatikan: cukup lokasi dan foto muka.
    const faceCheck = Boolean(options.statusUrl);
    const maxAttempts = Number(options.maxAttempts || 3);
    const attempts = new Map();
    const countableFailures = new Set([
        'face_mismatch', 'face_not_found', 'multiple_faces', 'face_too_small',
        'face_partial', 'face_pose_invalid', 'face_blurry', 'face_too_dark',
        'face_overexposed', 'face_low_quality', 'face_occluded',
        'face_visibility_low', 'invalid_image', 'invalid_embedding', 'model_mismatch',
    ]);
    const SPINNER = '<span class="spin" aria-hidden="true"></span> ';
    const readiness = document.getElementById('biometric-readiness');
    const serviceBadge = document.getElementById('biometric-service-badge');
    const readinessMessage = document.getElementById('biometric-readiness-message');
    const retryButton = document.getElementById('biometric-status-retry');
    let biometricReady = !faceCheck;
    let cameraReady = videos.length === 0;
    let cameraStream = null;
    let policyMismatch = false;

    function syncPolicy(payload) {
        const serverRelease = payload?.release_version;
        policyMismatch = window.attendanceFaceOptions?.assetRevision !== ATTENDANCE_ASSET_REVISION
            || (typeof serverRelease === 'string' && serverRelease !== '' && options.releaseVersion
                && serverRelease !== options.releaseVersion);
        if (policyMismatch && readinessMessage) {
            readinessMessage.textContent = 'Aplikasinya baru diperbarui. Muat ulang halaman dulu sebelum absen.';
        }
    }

    function notify(message, type) {
        window.showAppToast(type || 'danger', message);
    }

    function setReadinessState(payload) {
        syncPolicy(payload);
        if (!readiness) return;
        const service = payload?.service || {};
        biometricReady = !policyMismatch && payload?.ready === true && service.ready === true;
        readiness.classList.toggle('is-ready', biometricReady);
        readiness.classList.toggle('is-error', !biometricReady && service.state !== 'starting');

        const starting = service.state === 'starting';
        if (serviceBadge) serviceBadge.textContent = starting ? 'Pengenal wajah sedang disiapkan' : 'Pengenal wajah belum siap';
        if (readinessMessage && !policyMismatch) {
            readinessMessage.textContent = starting
                ? 'Biasanya tidak sampai satu menit. Coba lagi sebentar.'
                : 'Anda belum bisa absen. Coba lagi, atau hubungi admin sekolah kalau tetap tidak bisa.';
        }
        if (retryButton) retryButton.hidden = biometricReady;
        syncButtons();
    }

    function syncButtons() {
        forms.forEach(function (form) {
            const button = form.querySelector('button[type="submit"]');
            if (!button || button.dataset.processing === 'true') return;
            button.disabled = form.dataset.actionEnabled !== '1' || !biometricReady || !cameraReady || !navigator.onLine;
        });
    }

    async function checkBiometricStatus() {
        if (!options.statusUrl) return;
        if (retryButton) { retryButton.disabled = true; retryButton.setAttribute('aria-busy', 'true'); }
        try {
            const response = await fetch(options.statusUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            setReadinessState(await response.json());
        } catch (error) {
            setReadinessState({ ready: false, message: 'Pengenal wajah belum bisa dicek.', service: { ready: false, state: 'unavailable', message: error.message }, enrollment: { compatible: false } });
        } finally {
            if (retryButton) { retryButton.disabled = false; retryButton.removeAttribute('aria-busy'); }
        }
    }

    async function startCamera() {
        if (videos.length === 0) { syncButtons(); return; }
        try {
            if (!navigator.mediaDevices?.getUserMedia) throw new Error('Browser ini tidak bisa membuka kamera. Coba pakai browser lain.');
            cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }, audio: false });
            videos[0].srcObject = cameraStream;
            videos[0].muted = true;
            videos[0].playsInline = true;
            await videos[0].play();
            videos.forEach(function (video) {
                video.srcObject = cameraStream;
                video.muted = true;
                video.playsInline = true;
                video.play().catch(function () {});
            });
            cameraReady = true;
            syncButtons();
        } catch (error) {
            notify(window.errorText(error, 'Kamera belum bisa dibuka. Muat ulang halaman, lalu coba lagi.'));
        }
    }

    function isPermissionDenied(error) { return !!error && (error.code === 1 || error.name === 'PermissionDeniedError' || error.name === 'NotAllowedError'); }
    function requestPosition(options) { return new Promise(function (resolve, reject) { navigator.geolocation.getCurrentPosition(function (position) { resolve({ lat: position.coords.latitude, lng: position.coords.longitude, accuracy: position.coords.accuracy }); }, reject, options); }); }
    function withWatchdog(promise, milliseconds) { let timer = null; const watchdog = new Promise(function (_, reject) { timer = window.setTimeout(function () { const error = new Error('watchdog-timeout'); error.code = 3; reject(error); }, milliseconds); }); return Promise.race([promise, watchdog]).finally(function () { window.clearTimeout(timer); }); }

    async function getLocation() {
        if (!navigator.geolocation) throw new Error('Browser ini tidak bisa membaca lokasi. Coba pakai browser lain.');
        try { return await withWatchdog(requestPosition({ enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }), 18000); } catch (error) {
            if (isPermissionDenied(error)) throw new Error('Lokasi belum diizinkan. Izinkan lokasi untuk situs ini, lalu coba lagi.');
            try { return await withWatchdog(requestPosition({ enableHighAccuracy: false, timeout: 12000, maximumAge: 30000 }), 15000); } catch (fallbackError) {
                if (isPermissionDenied(fallbackError)) throw new Error('Lokasi belum diizinkan. Izinkan lokasi untuk situs ini, lalu coba lagi.');
                throw new Error('Lokasi Anda belum terbaca. Nyalakan GPS, pindah ke tempat terbuka, lalu coba lagi.');
            }
        }
    }

    function showOverlay(sessionId, className) { const overlay = document.getElementById('overlay-' + sessionId); if (overlay) { overlay.style.display = 'grid'; overlay.className = 'face-scan-overlay ' + (className || ''); } }
    function hideOverlay(sessionId) { const overlay = document.getElementById('overlay-' + sessionId); if (overlay) { overlay.style.display = 'none'; overlay.className = 'face-scan-overlay'; } }
    function setOverlayStatus(sessionId, text) { const label = document.getElementById('overlay-' + sessionId)?.querySelector('.scan-status-label'); if (label) label.textContent = text; }
    function setStep(sessionId, step, state) {
        const card = document.getElementById('video-' + sessionId)?.closest('.card');
        const items = Array.from(card?.querySelectorAll('[data-biometric-step]') || []);
        const current = items.findIndex(function (item) { return item.dataset.biometricStep === step; });
        items.forEach(function (item, index) {
            if (index < current) return;
            item.className = index === current ? 'is-' + state : '';
            item.toggleAttribute('aria-current', index === current && state === 'active');
        });
    }
    function captureFrame(video, canvas) {
        if (!video.videoWidth || !video.videoHeight) throw new Error('Kamera belum siap. Tunggu sampai gambarnya muncul.');
        const scale = Math.min(1, 640 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d', { alpha: false }).drawImage(video, 0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/jpeg', 0.78);
    }

    async function captureFace(form, sessionId) {
        const video = document.getElementById('video-' + sessionId);
        const canvas = document.getElementById('canvas-' + sessionId);
        if (!faceCheck) return { face_image: captureFrame(video, canvas) };
        const liveness = await window.BiometricLiveness.run({
            purpose: form.dataset.action, sessionId: sessionId, video: video, canvas: canvas,
            onStatus: function (message) { setOverlayStatus(sessionId, message); },
        });
        const fields = { liveness_challenge_id: liveness.challengeId };
        liveness.frames.forEach(function (frame, index) { fields['liveness_frames[' + index + ']'] = frame; });
        return fields;
    }

    async function submitAttendance(form, sessionId, location, face) {
        const data = new FormData(form);
        data.set('latitude', location.lat); data.set('longitude', location.lng); data.set('accuracy', location.accuracy ?? '');
        Object.entries(face).forEach(function (field) { data.set(field[0], field[1]); });
        const response = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const payload = await response.json().catch(function () { return {}; });
        if (!response.ok || payload.ok !== true) { const error = new Error(payload.message || 'Absen belum tersimpan. Coba lagi.'); error.code = payload.code || 'attendance_failed'; error.stage = payload.stage || 'verify'; error.retryable = payload.retryable === true; throw error; }
        setStep(sessionId, 'verify', 'complete'); setStep(sessionId, 'save', 'complete');
        return payload;
    }

    forms.forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const sessionId = form.querySelector('[name="attendance_session_id"]')?.value;
            const attemptKey = form.action + ':' + sessionId;
            const currentAttempts = attempts.get(attemptKey) || 0;
            if (!sessionId || button?.dataset.processing === 'true' || currentAttempts >= maxAttempts) return;
            if (policyMismatch) {
                notify('Aplikasinya baru diperbarui. Muat ulang halaman dulu sebelum absen.');
                return;
            }
            if (!biometricReady) { await checkBiometricStatus(); if (!biometricReady) { notify('Pengenal wajah belum siap. Coba lagi sebentar.'); return; } }
            const originalText = button.innerHTML;
            button.dataset.processing = 'true'; button.disabled = true; button.setAttribute('aria-busy', 'true');
            try {
                setStep(sessionId, 'gps', 'active'); button.innerHTML = SPINNER + 'Mengecek lokasi...'; showOverlay(sessionId); setOverlayStatus(sessionId, 'Mengecek lokasi...');
                const location = await getLocation(); setStep(sessionId, 'gps', 'complete');
                setStep(sessionId, 'verify', 'active');
                if (faceCheck) { button.innerHTML = SPINNER + 'Ikuti arahan di kamera'; setOverlayStatus(sessionId, 'Menyiapkan arahan...'); }
                const face = await captureFace(form, sessionId);
                const progress = faceCheck ? 'Mencocokkan wajah...' : 'Menyimpan absen...';
                button.innerHTML = SPINNER + progress; setOverlayStatus(sessionId, progress);
                const payload = await submitAttendance(form, sessionId, location, face); showOverlay(sessionId, 'success'); setOverlayStatus(sessionId, 'Absen tersimpan'); notify(payload.message || 'Absen Anda tersimpan.', 'success'); window.setTimeout(function () { window.location.reload(); }, 900);
            } catch (error) {
                const countAttempt = faceCheck && countableFailures.has(error.code); const failedAttempts = countAttempt ? currentAttempts + 1 : currentAttempts; if (countAttempt) attempts.set(attemptKey, failedAttempts);
                setStep(sessionId, error.stage === 'gps' ? 'gps' : 'verify', 'error'); showOverlay(sessionId, 'error'); setOverlayStatus(sessionId, 'Belum berhasil'); notify(window.errorText(error, 'Absen belum tersimpan. Coba lagi.'));
                if (failedAttempts >= maxAttempts) { button.disabled = true; notify('Wajah belum cocok setelah beberapa kali dicoba. Hubungi admin sekolah.'); } else { button.disabled = false; }
            } finally { delete button.dataset.processing; button.removeAttribute('aria-busy'); if (!button.disabled) button.innerHTML = originalText; window.setTimeout(function () { hideOverlay(sessionId); }, 1800); }
        });
    });

    if (retryButton) retryButton.addEventListener('click', checkBiometricStatus);
    window.addEventListener('online', syncButtons);
    window.addEventListener('offline', syncButtons);
    if (faceCheck) window.BiometricLiveness.loadModels().catch(function () {});
    await Promise.all([checkBiometricStatus(), startCamera()]);
    syncButtons();
    window.addEventListener('beforeunload', function () { cameraStream?.getTracks?.().forEach(function (track) { track.stop(); }); });
});
