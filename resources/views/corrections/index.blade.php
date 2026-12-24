@extends('layouts.app')
@section('title', 'Koreksi alfa')

@section('content')
@php
    $tones = ['approved' => 'disetujui', 'rejected' => 'ditolak'];
    $canSubmit = ! $isAdmin && $settings['enabled'] && $quota['available'] > 0 && $eligible->isNotEmpty();
@endphp
<x-page-head title="Koreksi alfa" :sub="$isAdmin
    ? 'Guru yang tercatat alfa padahal hadir mengajukannya di sini. Yang statusnya Menunggu perlu Anda tanggapi.'
    : 'Tercatat alfa padahal Anda hadir? Ajukan di sini. Yang bisa dikoreksi hanya alfa bulan ini.'">
    @if ($isAdmin)
        <button type="button" class="btn" data-open="aturan">Atur jatah</button>
    @elseif ($canSubmit)
        <button type="button" class="btn pri" data-open="ajukan">Ajukan koreksi</button>
    @endif
</x-page-head>

@if ($isAdmin)
    <dialog id="aturan" aria-labelledby="aturan-judul" @if (old('_dialog') === 'aturan') data-reopen @endif>
        <h1 id="aturan-judul">Jatah koreksi</h1>
        <form method="POST" action="{{ route('corrections.settings') }}">
            @csrf
            <input type="hidden" name="_dialog" value="aturan">
            <x-field name="quota" type="number" label="Jatah tiap orang per bulan" min="0" max="100" inputmode="numeric" required :value="old('quota', $settings['next_quota'])" :hint="'Bulan ini '.$settings['quota'].' kali. Angka yang baru berlaku mulai bulan depan.'" />
            <input type="hidden" name="enabled" value="0">
            <label class="chk"><input type="checkbox" class="sw" role="switch" name="enabled" value="1" @checked($settings['enabled'])> Guru boleh mengajukan koreksi</label>
            <div class="acts end">
                <button type="button" class="btn" data-close>Batal</button>
                <button type="submit" class="btn pri">Simpan</button>
            </div>
        </form>
        <form method="POST" action="{{ route('corrections.reset-quota') }}" class="section" data-confirm-title="Kembalikan jatah bulan ini?" data-confirm-message="Semua orang bisa mengajukan lagi dari awal. Koreksi yang sudah disetujui tetap berlaku." data-confirm-submit="Kembalikan jatah">
            @csrf
            <button type="submit" class="btn">Kembalikan jatah bulan ini</button>
        </form>
        @if ($settingEvents->isNotEmpty())
            <section class="section" aria-labelledby="aturan-riwayat">
                <h2 id="aturan-riwayat">Perubahan terakhir</h2>
                <ul class="rows">
                    @foreach ($settingEvents as $event)
                        <li class="quiet">{{ $event->created_at->translatedFormat('d M Y H:i') }}, {{ $event->actor->name ?? 'akun yang sudah dihapus' }}. {{ $event->reason }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </dialog>
@else
    <dl class="sumr">
        <div class="net"><dt>Sisa jatah {{ now()->translatedFormat('F') }}</dt><dd>{{ $quota['available'] }}</dd></div>
        <div><dt>Jatah sebulan</dt><dd>{{ $quota['limit'] }}</dd></div>
        <div><dt>Sudah disetujui</dt><dd>{{ $quota['used'] }}</dd></div>
        <div><dt>Masih menunggu</dt><dd>{{ $quota['pending'] }}</dd></div>
    </dl>
    @if (! $settings['enabled'])
        <p class="note">Pengajuan koreksi sedang ditutup. Hubungi admin sekolah kalau ada catatan yang keliru.</p>
    @elseif ($eligible->isNotEmpty() && $quota['available'] === 0)
        <p class="note">Jatah Anda bulan ini sudah habis. Hubungi admin sekolah kalau masih ada catatan yang keliru.</p>
    @endif

    @if ($canSubmit)
        <dialog id="ajukan" aria-labelledby="ajukan-judul" @if (old('_dialog') === 'ajukan') data-reopen @endif>
            <h1 id="ajukan-judul">Ajukan koreksi alfa</h1>
            <form method="POST" action="{{ route('corrections.store') }}">
                @csrf
                <input type="hidden" name="_dialog" value="ajukan">
                <x-field name="attendance_id" label="Alfa yang mau dikoreksi">
                    <select id="attendance_id" name="attendance_id" required>
                        @foreach ($eligible as $attendance)
                            <option value="{{ $attendance->id }}" @selected((int) old('attendance_id') === $attendance->id)>{{ $attendance->tanggal->translatedFormat('l, d F Y') }}, {{ $attendance->attendanceSession->nama_sesi }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field name="reason" label="Kenapa tidak sempat absen?">
                    <textarea id="reason" name="reason" rows="3" maxlength="2000" required>{{ old('reason') }}</textarea>
                </x-field>
                <label class="chk"><input type="checkbox" name="confirmed" value="1" required> Saya benar hadir di tanggal dan sesi ini</label>
                <div class="acts end">
                    <button type="button" class="btn" data-close>Batal</button>
                    <button type="submit" class="btn pri">Kirim pengajuan</button>
                </div>
            </form>
        </dialog>
    @endif
@endif

@if ($corrections->isEmpty())
    <x-empty icon="calendar-check" title="Belum ada pengajuan">
        <p>
            @if ($isAdmin)
                Kalau ada yang mengajukan koreksi, nanti muncul di sini.
            @elseif ($eligible->isEmpty())
                Bulan ini tidak ada alfa yang perlu Anda koreksi.
            @else
                Koreksi yang Anda ajukan nanti muncul di sini.
            @endif
        </p>
    </x-empty>
@else
    <ul class="reqs">
        @foreach ($corrections as $correction)
            @php
                $label = \Carbon\Carbon::parse($correction->original['tanggal'])->translatedFormat('l, d F Y');
                $answer = $correction->events->last();
                $pending = $correction->status === 'pending';
                $key = 'koreksi-'.$correction->id;
                $revocable = $isAdmin && $correction->status === 'approved';
            @endphp
            <li>
                @if ($isAdmin)
                    <x-person :name="$correction->original['employee_name']" :sub="$correction->original['session_name']" />
                @else
                    <span class="quiet">{{ $correction->original['session_name'] }}</span>
                @endif
                <div class="what">
                    <strong>{{ $label }}</strong>
                    <p>{{ $correction->reason }}</p>
                    @unless ($pending)
                        <p class="quiet">
                            {{ $answer->actor->name ?? 'Sistem' }}, {{ $answer->created_at->translatedFormat('d M Y H:i') }}.
                            {{ $answer->reason ? 'Catatan: '.$answer->reason : '' }}
                        </p>
                    @endunless
                </div>
                <div class="acts">
                    <x-status :value="$tones[$correction->status] ?? $correction->status" :label="\App\Models\AttendanceCorrection::STATUS_LABELS[$correction->status]" />
                    @if ($isAdmin && $pending)
                        <button type="button" class="btn sm pri" data-open="{{ $key }}">Tanggapi</button>
                    @elseif ($revocable)
                        <button type="button" class="btn sm" data-open="{{ $key }}">Cabut</button>
                    @elseif ($pending)
                        <form method="POST" action="{{ route('corrections.decide', $correction) }}" data-confirm-title="Batalkan pengajuan ini?" data-confirm-message="{{ $label }}. Jatahnya kembali." data-confirm-submit="Batalkan" data-confirm-tone="danger">
                            @csrf
                            <button type="submit" class="btn sm del" name="action" value="cancelled">Batalkan</button>
                        </form>
                    @endif
                </div>
                @if ($isAdmin && ($pending || $revocable))
                    <dialog id="{{ $key }}" aria-labelledby="{{ $key }}-judul">
                        <h1 id="{{ $key }}-judul">{{ $pending ? 'Koreksi alfa '.$correction->original['employee_name'] : 'Cabut persetujuan?' }}</h1>
                        <p>{{ $label }}, {{ $correction->original['session_name'] }}. {{ $pending ? $correction->reason : 'Catatannya kembali jadi alfa.' }}</p>
                        <form method="POST" action="{{ route('corrections.decide', $correction) }}">
                            @csrf
                            <x-field name="reason" :id="$key.'-alasan'" :label="$pending ? 'Alasan (wajib diisi kalau menolak)' : 'Alasan'">
                                <textarea id="{{ $key }}-alasan" name="reason" rows="2" maxlength="2000" required></textarea>
                            </x-field>
                            <div class="acts end">
                                <button type="button" class="btn" data-close autofocus>Batal</button>
                                @if ($pending)
                                    <button type="submit" class="btn del" name="action" value="rejected">Tolak</button>
                                    <button type="submit" class="btn pri" name="action" value="approved" formnovalidate>Setujui</button>
                                @else
                                    <button type="submit" class="btn del" name="action" value="revoked">Cabut persetujuan</button>
                                @endif
                            </div>
                        </form>
                    </dialog>
                @endif
            </li>
        @endforeach
    </ul>
    {{ $corrections->links() }}
@endif
@endsection
