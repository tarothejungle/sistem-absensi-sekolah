@extends('layouts.guest')
@section('title', 'Masuk')

@section('content')
@php($turnstileEnabled = (bool) config('services.turnstile.enabled'))
<h1>Selamat <span data-sky-name>{{ \App\Support\Sky::period() }}</span></h1>
<p class="lead">Masuk pakai akun dari sekolah.</p>

@if (session('success'))
    <p class="note ok" role="status">{{ session('success') }}</p>
@endif
@if (request()->boolean('expired'))
    <p class="note warn" role="alert">Anda keluar otomatis karena aplikasi lama tidak dipakai. Silakan masuk lagi.</p>
@endif
<p class="note bad" id="credentialsError" role="alert" @unless (session('error') || $errors->has('credentials')) hidden @endunless>
    <span id="credentialsErrorMessage">{{ session('error') ?: $errors->first('credentials') }}</span>
</p>

<form action="{{ route('login.process') }}" method="POST" id="loginForm" data-no-loading>
    @csrf
    <x-field name="username" label="Username" :value="old('username')" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus />
    <x-field name="password" id="passwordInput" type="password" label="Kata sandi" autocomplete="current-password" required />
    <div class="row">
        <label class="chk"><input type="checkbox" name="remember" @checked(old('remember'))> Ingat saya</label>
        <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
    </div>

    @if ($turnstileEnabled)
        <div class="f">
            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="auto" data-size="flexible" data-action="login" data-callback="turnstileSuccess" data-expired-callback="turnstileExpired" data-error-callback="turnstileError"></div>
            <p class="err" id="turnstileStatus" role="alert" @unless ($errors->has('cf-turnstile-response')) hidden @endunless>{{ $errors->first('cf-turnstile-response') }}</p>
        </div>
    @endif

    <button type="submit" id="loginButton" class="btn pri wide" @if ($turnstileEnabled) aria-describedby="submitHint" disabled @endif><span>Masuk</span></button>
    @if ($turnstileEnabled)
        <p class="quiet" id="submitHint">Tombol Masuk bisa ditekan setelah pemeriksaan keamanan di atas selesai.</p>
    @endif
</form>
@endsection

@push('scripts')
@php($turnstileEnabled = (bool) config('services.turnstile.enabled'))
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    const loginForm = document.getElementById('loginForm');
    const loginButton = document.getElementById('loginButton');
    const credentialsError = document.getElementById('credentialsError');
    const credentialsErrorMessage = document.getElementById('credentialsErrorMessage');
    const dashboardUrl = @json(route('dashboard'));

    @if ($turnstileEnabled)
        const submitHint = document.getElementById('submitHint');
        const turnstileStatus = document.getElementById('turnstileStatus');
        document.querySelector('.cf-turnstile').dataset.theme = document.documentElement.dataset.theme || 'auto';

        function setTurnstileState(ready, message) {
            loginButton.disabled = !ready;
            submitHint.hidden = ready;
            turnstileStatus.textContent = message;
            turnstileStatus.hidden = !message;
        }
        function turnstileSuccess() { setTurnstileState(true, ''); }
        function turnstileExpired() { setTurnstileState(false, 'Pemeriksaan keamanan sudah lewat waktunya. Ulangi sekali lagi.'); }
        function turnstileError() { setTurnstileState(false, 'Pemeriksaan keamanan gagal dimuat. Cek koneksi internet, lalu muat ulang halaman ini.'); }
    @endif

    function setLoginLoading(loading) {
        loginForm.setAttribute('aria-busy', String(loading));
        loginButton.disabled = loading;
        loginButton.firstElementChild.textContent = loading ? 'Sedang masuk...' : 'Masuk';
    }

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        credentialsError.hidden = true;
        setLoginLoading(true);

        try {
            const response = await fetch(loginForm.action, {
                method: 'POST',
                body: new FormData(loginForm),
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok || payload.ok !== true) {
                const errors = payload.errors || {};
                throw new Error(errors.credentials?.[0] || Object.values(errors).flat()[0] || payload.message || 'Belum bisa masuk. Coba lagi.');
            }

            window.location.replace(payload.redirect || dashboardUrl);
        } catch (error) {
            credentialsErrorMessage.textContent = window.errorText(error, 'Belum bisa masuk. Coba lagi.');
            credentialsError.hidden = false;
            setLoginLoading(false);
            @if ($turnstileEnabled)
                if (window.turnstile) window.turnstile.reset();
                setTurnstileState(false, '');
            @endif
        }
    });
</script>
@if ($turnstileEnabled)
    <script nonce='{{ request()->attributes->get('csp_nonce') }}' src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
@endif
@endpush
