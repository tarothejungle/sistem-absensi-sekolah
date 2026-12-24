@extends('layouts.guest')
@section('title', 'Keluar otomatis')
@php($loginUrl = $loginUrl ?? route('login', ['expired' => 1]))

@section('content')
<h1>Anda keluar otomatis</h1>
<p class="lead">Aplikasi lama tidak dipakai, jadi akun Anda dikeluarkan supaya aman. Masuk lagi untuk melanjutkan.</p>
<a class="btn pri wide" href="{{ $loginUrl }}">Masuk lagi</a>
<p class="quiet">Halaman masuk terbuka sendiri dalam <strong id="redirectCountdown">5</strong> detik.</p>
@endsection

@push('scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    (function () {
        const redirectUrl = @json($loginUrl);
        const countdown = document.getElementById('redirectCountdown');
        let remaining = 5;
        window.setInterval(() => {
            remaining -= 1;
            countdown.textContent = Math.max(remaining, 0);
            if (remaining <= 0) window.location.replace(redirectUrl);
        }, 1000);
    }());
</script>
@endpush
