<meta name="theme-color" content="#1b53bd">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
@if (config('pwa.enabled', true))
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
@endif
<link rel="icon" href="{{ asset('icons/icon-192.png') }}" type="image/png" sizes="192x192">
<link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
<link rel="stylesheet" href="{{ asset('css/pwa.css') }}?v=8">
