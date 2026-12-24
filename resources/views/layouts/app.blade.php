@php
    $user = auth()->user();
    $role = $user->role;
    $displayName = $user->name ?? $user->username;
    $supervises = in_array($role, ['super_admin', 'kepala_sekolah'], true);

    // Satu-satunya daftar menu. Isi: [label, ikon, tampil, bagian => [label, route, pola route]].
    // Menu dengan lebih dari satu bagian otomatis mendapat tab di atas judul halaman.
    $menu = array_filter([
        ['Hari Ini', 'broadcast', $supervises, [['Hari Ini', 'dashboard', 'dashboard']]],
        ['Absen', 'person-bounding-box', $user->hasAttendanceAccess(), [['Absen', 'attendance.index', 'attendance.*']]],
        [$supervises ? 'Izin' : 'Izin Saya', 'envelope-paper', true, [
            ['Izin', 'leave.index', 'leave.*'],
            ['Koreksi alfa'.($pendingCorrections ? ' ('.$pendingCorrections.')' : ''), 'corrections.index', 'corrections.*'],
        ]],
        ['Rekap', 'bar-chart', $supervises || $role === 'bendahara', array_filter([
            $supervises ? ['Absensi', 'reports.index', 'reports.*'] : null,
            ['Guru pengganti', 'infal.report.index', 'infal.report.*'],
            $role === 'super_admin' ? ['Pemulihan', 'admin.recovery.index', 'admin.recovery.*'] : null,
        ])],
        ['Gaji', 'cash-coin', in_array($role, ['super_admin', 'bendahara'], true), [
            ['Hitung gaji', 'payroll.index', ['payroll.index', 'payroll.show']],
            ['Gaji pokok', 'payroll.settings', 'payroll.settings*'],
        ]],
        ['Guru', 'people', $role === 'super_admin', [
            ['Data guru', 'admin.teachers', 'admin.teachers*'],
            ['Jadwal kerja', 'admin.work-schedules.index', 'admin.work-schedules*'],
        ]],
        ['Pengaturan', 'sliders', $role === 'super_admin', [
            ['Sesi dan jam', 'admin.attendance-sessions.index', 'admin.attendance-sessions*'],
            ['Lokasi', 'admin.location', 'admin.location*'],
            ['Hari piket', 'admin.duty-schedules.index', 'admin.duty-schedules*'],
            ['Hari libur', 'admin.holidays.index', 'admin.holidays*'],
            ['Pengumuman', 'admin.announcements.index', 'admin.announcements.*'],
            ['Maintenance', 'admin.maintenance.index', 'admin.maintenance.*'],
            ['Admin', 'admin.users', 'admin.users*'],
        ]],
    ], fn ($item) => $item[2]);
    $isActive = fn ($sections) => collect($sections)->contains(fn ($section) => request()->routeIs($section[2]));
    $activeSections = collect($menu)->pluck(3)->first($isActive) ?? [];
    $unread = $appUnreadNotificationCount ?? 0;
    // Yang belum dibaca saja; kalau semua sudah, dialognya hanya dibuka dari panel notifikasi.
    $unreadAnnouncements = $announcements->reject->is_read;
    $mustRead = $unreadAnnouncements->isNotEmpty();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head')
    <title>@yield('title', 'Absensi') - MI Lantaburo</title>
    @stack('styles')
</head>
<body @hasSection('sky') data-sky="{{ \App\Support\Sky::period() }}" data-sky-hours='@json(\App\Support\Sky::HOURS)' data-sky-seconds="{{ \App\Support\Sky::secondsToday() }}" @endif>
<a href="#mainContent" class="skip">Langsung ke isi</a>
<div class="app">
    <header class="bar">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ asset('images/logo-MI.png') }}" alt="" width="40" height="40">
            <span>MI Lantaburo</span>
        </a>
        <nav class="nav" aria-label="Menu utama">
            <ul>
                @foreach ($menu as [$label, $icon, , $sections])
                    <li>
                        <a href="{{ route(head($sections)[1]) }}" @if ($isActive($sections)) aria-current="page" @endif>
                            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
        <div class="tools">
            <button type="button" class="ib" popovertarget="notificationPanel" aria-label="Notifikasi{{ $unread > 0 ? ', '.$unread.' belum dibaca' : '' }}">
                <i class="bi bi-bell" aria-hidden="true"></i>
                @if ($unread > 0)
                    <b>{{ $unread > 99 ? '99+' : $unread }}</b>
                @endif
            </button>
            <a class="acc" href="{{ route('profile.edit') }}" aria-label="Akun {{ $displayName }}" @if (request()->routeIs('profile.*')) aria-current="page" @endif>
                @if ($user->profile_photo)
                    <img class="ava" src="{{ route('profile.photo.show', $user) }}" alt="" width="40" height="40">
                @else
                    <span class="ava" aria-hidden="true">{{ mb_strtoupper(mb_substr($displayName, 0, 1)) }}</span>
                @endif
            </a>
        </div>
    </header>

    <main id="mainContent" tabindex="-1" class="@yield('page')">
        @if (count($activeSections) > 1)
            <nav class="tabs" aria-label="Bagian halaman">
                @foreach ($activeSections as [$label, $route, $pattern])
                    <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        @yield('content')
    </main>
</div>

<section id="notificationPanel" popover class="pop" aria-labelledby="notificationTitle">
    <div class="ph">
        <h2 id="notificationTitle">Notifikasi</h2>
        @if ($unread > 0)
            <form action="{{ route('notifications.readAll') }}" method="POST">
                @csrf
                <button type="submit" class="link">Tandai semua dibaca</button>
            </form>
        @endif
    </div>
    @if ($announcements->isNotEmpty())
        <button type="button" class="btn sm" data-open="announcementDialog"><i class="bi bi-megaphone" aria-hidden="true"></i>Lihat pengumuman</button>
    @endif
    <ul class="notif">
        @forelse ($appNotifications ?? [] as $notification)
            <li @class(['new' => ! $notification->read_at])>
                @if ($notification->id)
                    <form action="{{ route('notifications.read', $notification->id) }}" method="POST">
                        @csrf
                        <button type="submit">
                            <strong>{{ $notification->title }}</strong>
                            <span>{{ $notification->message }}</span>
                            <small>{{ $notification->created_at?->diffForHumans() }}</small>
                        </button>
                    </form>
                @else
                    <a href="{{ $notification->url ?: route('dashboard') }}">
                        <strong>{{ $notification->title }}</strong>
                        <span>{{ $notification->message }}</span>
                        <small>{{ $notification->created_at?->diffForHumans() }}</small>
                    </a>
                @endif
            </li>
        @empty
            <li class="quiet">Belum ada notifikasi. Kabar soal izin dan absen nanti muncul di sini.</li>
        @endforelse
    </ul>
</section>

@if ($announcements->isNotEmpty())
    <dialog id="announcementDialog" aria-labelledby="announcementTitle" @if ($mustRead) data-reopen closedby="none" @endif>
        <h1 id="announcementTitle">Pengumuman</h1>
        @foreach ($mustRead ? $unreadAnnouncements : $announcements as $announcement)
            <article class="ann">
                <h2>{{ $announcement->title }}</h2>
                <p class="prose">{{ $announcement->body }}</p>
                @if ($announcement->link_url)
                    <a class="link" href="{{ $announcement->link_url }}" target="_blank" rel="noopener">{{ $announcement->link_label ?: 'Buka tautan' }}</a>
                @endif
            </article>
        @endforeach
        @if ($mustRead)
            <form method="POST" action="{{ route('announcements.accept') }}">
                @csrf
                @foreach ($unreadAnnouncements as $announcement)
                    <input type="hidden" name="versions[{{ $announcement->id }}]" value="{{ $announcement->version }}">
                @endforeach
                <label class="chk"><input type="checkbox" name="accepted" value="1" required> Saya sudah membacanya</label>
                <div class="acts end"><button type="submit" class="btn pri">Tutup pengumuman</button></div>
            </form>
        @else
            <div class="acts end"><button type="button" class="btn" data-close autofocus>Tutup</button></div>
        @endif
    </dialog>
@endif

<div id="appToastStack" class="toasts" aria-live="polite">
    @foreach (array_filter([
        'ok' => session('success'),
        'bad' => session('error') ?? ($errors->any() ? $errors->first() : null),
    ]) as $tone => $message)
        <div class="toast {{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}">
            <i class="bi bi-{{ $tone === 'ok' ? 'check-circle-fill' : 'exclamation-triangle-fill' }}" aria-hidden="true"></i>
            <span>{{ $message }}</span>
            <button type="button" class="ib" data-toast-close aria-label="Tutup pesan"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
    @endforeach
</div>

<dialog id="confirmDialog" aria-labelledby="confirmTitle" aria-describedby="confirmMessage">
    <h1 id="confirmTitle"></h1>
    <p id="confirmMessage"></p>
    <form method="dialog" class="acts end">
        <button class="btn" value="" autofocus>Batal</button>
        <button class="btn pri" value="ok" id="confirmSubmit">Lanjutkan</button>
    </form>
</dialog>

<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    window.appSession = {{ Js::from([
        'idleMinutes' => max(1, (int) config('session.idle_timeout', 10)),
        'heartbeatUrl' => route('session.heartbeat'),
        'logoutUrl' => route('logout'),
        'loginUrl' => route('login', ['expired' => 1]),
    ]) }};
</script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/app.js') }}?v=1.2.0"></script>
@stack('scripts')
@include('partials.pwa-body')
</body>
</html>
