@extends('layouts.app')
@section('title', $session ? 'Ubah sesi' : 'Tambah sesi')

@section('content')
@php($time = fn ($field) => old($field, $session ? substr((string) $session->{$field}, 0, 5) : ''))
<x-page-head :title="$session ? $session->nama_sesi : 'Tambah sesi'" :back="route('admin.attendance-sessions.index')" />
<form class="narrow" action="{{ $session ? route('admin.attendance-sessions.update', $session) : route('admin.attendance-sessions.store') }}" method="POST">
    @csrf
    @if ($session)
        @method('PUT')
    @endif
    <x-field name="nama_sesi" label="Nama sesi" :value="old('nama_sesi', $session?->nama_sesi)" placeholder="Contoh: Sesi Pagi" required />
    <div class="grid2">
        <x-field name="jam_masuk" type="time" label="Jam masuk" :value="$time('jam_masuk')" required />
        <x-field name="jam_pulang" type="time" label="Jam pulang" :value="$time('jam_pulang')" required />
    </div>
    <x-field name="toleransi_terlambat" type="number" label="Toleransi (menit)" :value="old('toleransi_terlambat', $session->toleransi_terlambat ?? 15)" min="0" hint="Misalnya masuk 07.00 dengan toleransi 15 menit, absen sampai 07.15 masih tepat waktu." required />
    <fieldset>
        <legend>Absen masuk dibuka</legend>
        <div class="grid2">
            <x-field name="batas_check_in_mulai" type="time" label="Mulai" :value="$time('batas_check_in_mulai')" required />
            <x-field name="batas_check_in_selesai" type="time" label="Sampai" :value="$time('batas_check_in_selesai')" required />
        </div>
    </fieldset>
    <fieldset>
        <legend>Absen pulang dibuka</legend>
        <div class="grid2">
            <x-field name="batas_check_out_mulai" type="time" label="Mulai" :value="$time('batas_check_out_mulai')" required />
            <x-field name="batas_check_out_selesai" type="time" label="Sampai" :value="$time('batas_check_out_selesai')" required />
        </div>
    </fieldset>
    <x-active-switch :on="old('status', $session->status ?? 'aktif') === 'aktif'" />
    <button type="submit" class="btn pri">Simpan sesi</button>
</form>
@endsection
