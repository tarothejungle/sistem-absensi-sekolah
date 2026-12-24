(function () {
    'use strict';

    function init() {
        const form = document.getElementById('face-enrollment-form');
        if (!form) return;

        const video = document.getElementById('face-enrollment-video');
        const canvas = document.getElementById('face-enrollment-canvas');
        const captureButton = document.getElementById('face-enrollment-capture');
        const status = document.getElementById('face-enrollment-status');
        const overlay = document.getElementById('face-enrollment-overlay');
        const overlayStatus = document.getElementById('face-enrollment-overlay-status');
        const challengeInput = document.getElementById('liveness-challenge-id');
        const statusUrl = form.dataset.statusUrl;
        const spinner = '<span class="spin" aria-hidden="true"></span>';
        let serviceReady = false;
        let processing = false;
        let stream = null;

        function setStatus(message, type) {
            status.textContent = message;
            status.className = 'note ' + ({ success: 'ok', danger: 'bad' }[type] || '');
        }

        function showOverlay(message, state) {
            overlay.className = 'face-enrollment-overlay is-visible' + (state ? ' is-' + state : '');
            overlayStatus.textContent = message;
        }

        function hideOverlay() {
            overlay.className = 'face-enrollment-overlay';
        }

        function updateButton() {
            captureButton.disabled = processing || !serviceReady || !stream;
        }

        async function checkService() {
            setStatus('Menyiapkan pengenal wajah.', 'secondary');
            try {
                const response = await fetch(statusUrl, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const payload = await response.json().catch(function () { return {}; });
                const service = payload.service || {};
                serviceReady = response.ok
                    && service.ready === true
                    && service.liveness_ready === true
                    && service.liveness_method === 'active_head_pose_v1';
                if (!serviceReady) {
                    setStatus('Pengenal wajah belum siap. Tunggu sebentar, lalu muat ulang halaman. Kalau tetap tidak bisa, hubungi admin sekolah.', 'danger');
                    updateButton();
                    return false;
                }
                setStatus('Siap. Tekan tombol di bawah, lalu ikuti arahannya.', 'success');
                updateButton();
                return true;
            } catch (error) {
                serviceReady = false;
                setStatus('Pengenal wajah belum bisa dihubungi. Cek koneksi internet, lalu muat ulang halaman.', 'danger');
                updateButton();
                return false;
            }
        }

        async function startCamera() {
            try {
                stream = await window.BiometricLiveness.startCamera(video);
                updateButton();
            } catch (error) {
                setStatus(window.errorText(error, 'Kamera belum bisa dibuka. Muat ulang halaman, lalu coba lagi.'), 'danger');
            }
        }

        async function submitEnrollment(liveness) {
            const data = new FormData(form);
            data.set('liveness_challenge_id', liveness.challengeId);
            liveness.frames.forEach(function (frame, index) {
                data.append('liveness_frames[' + index + ']', frame);
            });
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json().catch(function () { return {}; });
            if (!response.ok || payload.ok !== true) {
                throw new Error(payload.message || 'Wajah belum tersimpan. Coba lagi.');
            }
            return payload;
        }

        async function runEnrollment() {
            if (processing) return;
            if (!serviceReady && !await checkService()) return;
            if (!stream) {
                await startCamera();
                if (!stream) return;
            }

            processing = true;
            updateButton();
            captureButton.setAttribute('aria-busy', 'true');
            challengeInput.value = '';
            try {
                captureButton.innerHTML = spinner + ' Ikuti arahan di layar';
                showOverlay('Menyiapkan arahan...', 'scanning');
                const liveness = await window.BiometricLiveness.run({
                    purpose: 'enrollment',
                    video: video,
                    canvas: canvas,
                    onStatus: function (message) {
                        showOverlay(message, 'scanning');
                    },
                });
                challengeInput.value = liveness.challengeId;
                captureButton.innerHTML = spinner + ' Menyimpan';
                showOverlay('Menyimpan wajah...', 'scanning');
                const payload = await submitEnrollment(liveness);
                liveness.frames.length = 0;
                showOverlay('Wajah tersimpan.', 'success');
                setStatus(payload.message || 'Wajah Anda sudah terdaftar. Sekarang Anda bisa absen.', 'success');
                window.setTimeout(function () { window.location.reload(); }, 900);
            } catch (error) {
                showOverlay(window.errorText(error, 'Belum berhasil.'), 'error');
                setStatus(window.errorText(error, 'Belum berhasil. Coba lagi.'), 'danger');
                challengeInput.value = '';
                processing = false;
                captureButton.removeAttribute('aria-busy');
                captureButton.textContent = 'Mulai daftarkan wajah';
                updateButton();
                window.setTimeout(hideOverlay, 1800);
            }
        }

        captureButton.addEventListener('click', runEnrollment);
        form.addEventListener('submit', function (event) { event.preventDefault(); runEnrollment(); });
        window.addEventListener('beforeunload', function () { window.BiometricLiveness.stopCamera(stream); });

        Promise.all([checkService(), startCamera()]).then(updateButton);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
