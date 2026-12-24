@extends('layouts.app')
@section('title', 'Absen')
@section('sky', '1')
@section('page', 'absen')

@section('content')
@php
    $session = $activeSession;
    $today = $session?->todayAttendance;
    $checkedIn = (bool) $today?->check_in_time;
    $checkedOut = (bool) $today?->check_out_time;
    $grace = $session->temporaryLeaveGrace ?? [];
    $hour = fn ($time) => substr((string) $time, 0, 5);
    $faceCheck = config('biometrics.verification_enabled');
    $onTime = $session
        ? app(\App\Services\AttendanceWindowService::class)->resolve($session, $session->attendanceDate)['batas_tepat_waktu']->format('H:i')
        : null;
    $title = match (true) {
        ! $session => 'Tidak ada absen hari ini',
        $checkedOut => 'Absen hari ini selesai',
        $checkedIn => 'Anda sudah absen masuk',
        $session->canCheckIn => 'Saatnya absen masuk',
        default => 'Anda belum absen masuk',
    };
@endphp
<div class="top">
    @include('partials.sky')
    <x-page-head
        :title="$title"
        :sub="$session
            ? $session->attendanceDate->translatedFormat('l, d F Y').'. '.$session->nama_sesi.', '.$hour($session->jam_masuk).' - '.$hour($session->jam_pulang).'.'
            : now()->translatedFormat('l, d F Y').'.'"
    />
</div>

<div class="abs">
    <section class="cam card" aria-label="Absen">
        @if ($scheduleMessage)
            <x-empty icon="calendar-x" title="Tidak ada jadwal absen"><p>{{ $scheduleMessage }}</p></x-empty>
        @elseif ($faceCheck && ! $faceEnrollment)
            <x-empty icon="person-bounding-box" title="Wajah belum terdaftar">
                <p>Cukup daftar sekali. Setelah itu Anda tinggal absen pakai kamera.</p>
                <a class="btn pri" href="{{ route('profile.edit') }}#wajah">Daftarkan wajah</a>
            </x-empty>
        @elseif ($faceCheck && ! $faceEnrollmentCompatible)
            <x-empty icon="person-bounding-box" title="Data wajah perlu diperbarui">
                <p>Data wajah Anda dari versi lama dan tidak bisa dipakai lagi. Minta admin sekolah menghapusnya, lalu daftar ulang.</p>
                <a class="btn" href="{{ route('profile.edit') }}#wajah">Lihat data wajah</a>
            </x-empty>
        @elseif (! $session)
            <x-empty icon="calendar-x" title="Belum ada sesi absen"><p>Akun Anda belum punya sesi absen. Hubungi admin sekolah.</p></x-empty>
        @else
            @php
                [$action, $canAct, $verb] = $checkedIn
                    ? ['check_out', $session->canCheckOut, 'Absen pulang']
                    : ['check_in', $session->canCheckIn, 'Absen masuk'];
            @endphp
            <div class="view">
                @if ($canAct)
                    <video id="video-{{ $session->id }}" class="attendance-video" autoplay playsinline muted aria-label="Kamera depan"></video>
                    <div id="overlay-{{ $session->id }}" class="face-scan-overlay" style="display: none"><p class="scan-status-label" role="status"></p></div>
                @endif
                <svg class="face" viewBox="0 0 200 200" aria-hidden="true"><circle cx="100" cy="82" r="36"/><path d="M28 200c4-48 34-70 72-70s68 22 72 70z"/></svg>
            </div>
            @if ($canAct)
                <canvas id="canvas-{{ $session->id }}" hidden></canvas>
                <ol class="steps" aria-label="Tahap absen">
                    <li data-biometric-step="gps">Lokasi</li>
                    <li data-biometric-step="verify">{{ $faceCheck ? 'Wajah' : 'Foto' }}</li>
                    <li data-biometric-step="save">Tersimpan</li>
                </ol>
            @endif
            <div class="camx">
                @if ($grace['is_grace_active'] ?? false)
                    <p class="note ok" role="status"><span><strong>Izin sementara disetujui.</strong> Anda masih bisa absen masuk sampai pukul {{ $grace['grace_deadline']->format('H:i') }}.</span></p>
                @endif
                @if ($checkedOut)
                    <p>Masuk {{ $today->check_in_time->format('H:i') }}, pulang {{ $today->check_out_time->format('H:i') }}. Sampai jumpa di jadwal berikutnya.</p>
                @else
                    <p>
                        @if ($checkedIn)
                            Masuk pukul {{ $today->check_in_time->format('H:i') }}. {{ $session->checkOutMessage }}
                        @else
                            {{ $session->checkInMessage }} Batas tepat waktu pukul {{ $onTime }}.
                        @endif
                    </p>
                    @if ($canAct && $faceCheck)
                        <div id="biometric-readiness" class="note" data-status-url="{{ route('biometric.status') }}" role="status">
                            <span><strong id="biometric-service-badge">Menyiapkan pengenal wajah</strong><br><span id="biometric-readiness-message">Tunggu sebentar.</span></span>
                        </div>
                        <button type="button" id="biometric-status-retry" class="btn" hidden>Coba lagi</button>
                    @endif
                    <form method="POST" action="{{ route($checkedIn ? 'attendance.checkout' : 'attendance.checkin') }}" class="absensi-form" data-no-loading data-action="{{ $action }}" data-action-enabled="{{ $canAct ? '1' : '0' }}">
                        @csrf
                        <input type="hidden" name="attendance_session_id" value="{{ $session->id }}">
                        <input type="hidden" name="latitude">
                        <input type="hidden" name="longitude">
                        <input type="hidden" name="accuracy">
                        <button type="submit" class="btn pri" @if ($canAct) data-pwa-online-required @endif disabled>{{ $verb }} {{ $session->nama_sesi }}</button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    <section class="hist" aria-labelledby="historyTitle">
        <div class="ph"><h2 id="historyTitle">Riwayat saya</h2></div>
        @if ($attendances->isEmpty())
            <x-empty icon="clock-history" title="Belum ada riwayat"><p>Catatan absen masuk dan pulang Anda nanti muncul di sini.</p></x-empty>
        @else
            <ul>
                @foreach ($attendances as $attendance)
                    <li>
                        <span class="tgl"><b>{{ $attendance->tanggal->format('d') }}</b><small>{{ $attendance->tanggal->translatedFormat('M') }}</small></span>
                        <span class="io">
                            <span>Masuk <time>{{ $attendance->check_in_time?->format('H:i') ?? '-' }}</time></span>
                            <span>Pulang <time>{{ $attendance->check_out_time?->format('H:i') ?? '-' }}</time></span>
                            <small>
                                {{ $attendance->tanggal->translatedFormat('l') }}, {{ $attendance->attendanceSession->nama_sesi ?? 'sesi dihapus' }}@if ($attendance->verification_method === 'face_match_fastapi'), dicek dengan wajah @elseif ($attendance->verification_method === 'face_liveness_fastapi'), dicek dengan wajah dan gerakan @endif
                            </small>
                            @if ($note = $attendance->originNote())
                                <small>{{ ucfirst($note) }}</small>
                            @endif
                        </span>
                        <x-status :value="$attendance->status_kehadiran" :label="$attendance->status_kehadiran === 'terlambat' ? 'Terlambat '.$attendance->keterlambatan_menit.' menit' : null" />
                    </li>
                @endforeach
            </ul>
            {{ $attendances->links() }}
        @endif
    </section>
</div>
@if (auth()->user()->role !== 'kepala_sekolah')
    @include('partials.pwa-exit')
@endif
@endsection

@push('scripts')
@php
    $needsFace = $faceCheck && $faceEnrollmentCompatible && ($session?->canCheckIn || $session?->canCheckOut);
@endphp
@includeWhen($needsFace, 'partials.liveness-scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    window.attendanceFaceOptions = {
        releaseVersion: @json((string) config('biometrics.release_version', 'dev')),
        assetRevision: 'attendance-v14',
        maxAttempts: 3,
        statusUrl: @json($needsFace ? route('biometric.status') : null),
    };
</script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/attendance.js') }}?v=14.0.0"></script>
@endpush
