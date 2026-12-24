{{-- Dipakai untuk pengajuan baru, ubah pengajuan, dan ganti guru pengganti ($modeGantiInfal). --}}
@extends('layouts.app')
@php
    $leave ??= null;
    $locked = $modeGantiInfal ?? false;
    $temporary = (bool) old('is_sementara', $leave?->is_sementara);
    $type = old('jenis_pengajuan', $leave?->jenis_pengajuan ?? 'sakit');
    $currentInfals = $leave?->infalTeachers->keyBy('id') ?? collect();
    $selectedInfalIds = array_map('intval', old('infal_teacher_ids', $currentInfals
        ->when($locked, fn ($infals) => $infals->where('pivot.status_infal', 'disetujui'))
        ->keys()->all()));
    $title = $locked ? 'Ganti guru pengganti' : ($leave ? 'Ubah pengajuan' : 'Ajukan izin');
@endphp
@section('title', $title)

@section('content')
<x-page-head :title="$title" :back="route('leave.index')" :sub="$locked ? 'Yang sudah bersedia tetap jadi pengganti. Tinggal pilih orang lain untuk yang menolak.' : null" />

<form class="narrow" action="{{ $leave ? route('leave.update', $leave) : route('leave.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if ($leave)
        @method('PUT')
    @endif
    <input type="hidden" name="is_sementara" value="0">

    <fieldset @disabled($locked)>
        <label class="chk">
            <input type="checkbox" class="sw" role="switch" id="is_sementara" name="is_sementara" value="1" aria-describedby="sementara-hint" @checked($temporary)>
            Izin sementara
        </label>
        <p class="quiet" id="sementara-hint">Nyalakan kalau Anda hanya datang terlambat hari itu. Tidak perlu guru pengganti.</p>
        @error('is_sementara')
            <p class="err">{{ $message }}</p>
        @enderror
    </fieldset>

    <fieldset class="grid2" @disabled($locked)>
        <x-field name="tanggal_mulai" type="date" label="Tanggal mulai" :value="old('tanggal_mulai', $leave?->tanggal_mulai->format('Y-m-d'))" required />
        <fieldset data-full-day @disabled($temporary) @if ($temporary) hidden @endif>
            <x-field name="tanggal_selesai" type="date" label="Tanggal selesai" :value="old('tanggal_selesai', $leave?->tanggal_selesai->format('Y-m-d'))" required />
            <x-field name="jenis_pengajuan" label="Jenis">
                <select id="jenis_pengajuan" name="jenis_pengajuan" required>
                    @foreach (['sakit' => 'Sakit', 'izin' => 'Izin', 'cuti' => 'Cuti', 'tugas_luar' => 'Tugas luar'] as $value => $label)
                        <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
        </fieldset>
        <fieldset data-temporary @disabled(! $temporary) @if (! $temporary) hidden @endif>
            <x-field name="jam_mulai" type="time" label="Dari jam" :value="old('jam_mulai', substr((string) $leave?->jam_mulai, 0, 5))" required />
            <x-field name="jam_selesai" type="time" label="Sampai jam" :value="old('jam_selesai', substr((string) $leave?->jam_selesai, 0, 5))" required />
        </fieldset>
    </fieldset>

    <fieldset data-full-day @disabled($temporary) @if ($temporary) hidden @endif>
        <legend>Guru pengganti</legend>
        <p class="quiet">Boleh lebih dari satu, atau kosongkan kalau tidak perlu.</p>
        @if ($teachers->isEmpty())
            <p class="note">Belum ada guru aktif yang bisa dipilih.</p>
        @else
            <x-field name="cari_pengganti" type="search" label="Cari nama" data-filter-list="infalList" autocomplete="off" />
            <div class="options" id="infalList">
                @foreach ($teachers as $teacher)
                    @php($agreed = $locked && $currentInfals->get($teacher->id)?->pivot->status_infal === 'disetujui')
                    <label class="chk">
                        <input type="checkbox" name="infal_teacher_ids[]" value="{{ $teacher->id }}" @checked(in_array($teacher->id, $selectedInfalIds, true)) @disabled($agreed)>
                        <span>{{ $teacher->nama_lengkap }}{{ $agreed ? ', sudah bersedia' : ($teacher->mata_pelajaran ? ', '.$teacher->mata_pelajaran : '') }}</span>
                    </label>
                @endforeach
            </div>
        @endif
        @foreach (['infal_teacher_ids', 'infal_teacher_ids.*'] as $key)
            @error($key)
                <p class="err">{{ $message }}</p>
            @enderror
        @endforeach
    </fieldset>

    <fieldset @disabled($locked)>
        <x-field name="alasan" label="Alasan">
            <textarea id="alasan" name="alasan" rows="4" required>{{ old('alasan', $leave?->alasan) }}</textarea>
        </x-field>
        <x-field name="lampiran" type="file" label="Lampiran (boleh kosong)" hint="JPG, PNG, atau PDF, paling besar 2 MB." accept=".jpg,.jpeg,.png,.pdf" />
        @if ($leave?->lampiran)
            <a href="{{ route('leave.attachment.show', $leave) }}" target="_blank" rel="noopener">Lihat lampiran yang sudah ada</a>
        @endif
    </fieldset>

    <button type="submit" class="btn pri">{{ $locked ? 'Simpan pengganti' : ($leave ? 'Simpan perubahan' : 'Kirim pengajuan') }}</button>
</form>
@endsection

@push('scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    // Isian di fieldset yang disabled tidak divalidasi browser dan tidak ikut terkirim.
    document.getElementById('is_sementara').addEventListener('change', (event) => {
        const temporary = event.target.checked;
        document.querySelectorAll('[data-full-day]').forEach((group) => { group.hidden = group.disabled = temporary; });
        document.querySelectorAll('[data-temporary]').forEach((group) => { group.hidden = group.disabled = !temporary; });
    });
</script>
@endpush
