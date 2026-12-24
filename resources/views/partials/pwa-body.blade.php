<div class="pwa-offline-banner" role="status" aria-live="polite">Internet terputus. Sambungkan dulu untuk absen atau menyimpan data.</div>
<aside class="pwa-permission-banner" data-pwa-permission-banner role="status" aria-live="polite" aria-atomic="true" hidden>
    <div>
        <strong>Notifikasi diblokir di browser</strong>
        <p>Buka lagi lewat pengaturan browser: tekan ikon gembok di samping alamat situs, pilih <b>Notifikasi</b>, ganti ke <b>Izinkan</b>, lalu muat ulang halaman ini.</p>
    </div>
    <button type="button" class="ib" data-pwa-permission-close aria-label="Tutup petunjuk notifikasi"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</aside>
@php
    $pwaClientConfig = [
        'enabled' => (bool) config('pwa.enabled', true),
        'serviceWorkerUrl' => asset('sw.js').'?v=16',
        'pushEnabled' => (bool) config('pwa.enabled', true) && (bool) config('pwa.push_enabled', false),
        'vapidPublicKey' => config('pwa.vapid_public_key'),
        // Tanpa akun yang masuk tidak ada langganan yang boleh dikirim.
        'subscribeUrl' => auth()->check() ? route('pwa.push.subscribe') : null,
        'unsubscribeUrl' => route('pwa.push.unsubscribe'),
    ];
@endphp
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    window.pwaConfig = @json($pwaClientConfig);
</script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/pwa.js') }}?v=11" defer></script>
