{{-- Halaman tanpa menu: masuk, lupa kata sandi, kata sandi baru, dan sesi berakhir. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head')
    <title>@yield('title') - Absensi MI Lantaburo</title>
</head>
<body data-sky="{{ \App\Support\Sky::period() }}" data-sky-hours='@json(\App\Support\Sky::HOURS)' data-sky-seconds="{{ \App\Support\Sky::secondsToday() }}">
<main class="login">
    @include('partials.sky')
    <div class="card">
        <div class="bl">
            <img src="{{ asset('images/logo-MI.png') }}" alt="" width="52" height="52">
            <span><strong>MI Lantaburo</strong><small>Absensi guru</small></span>
        </div>
        @yield('content')
    </div>
</main>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/app.js') }}?v=1.2.0"></script>
@stack('scripts')
@include('partials.pwa-body')
</body>
</html>
