@extends('layouts.app')
@section('title', 'Sesi dan jam')

@section('content')
@php($hour = fn ($time) => substr((string) $time, 0, 5))
<x-page-head title="Sesi dan jam">
    <x-bulk-delete :action="route('admin.attendance-sessions.bulk-destroy')" title="Hapus sesi yang dicentang?" message="Kalau salah satunya masih dipakai, semuanya batal dihapus." />
    <a class="btn pri" href="{{ route('admin.attendance-sessions.create') }}">Tambah sesi</a>
</x-page-head>

@if ($sessions->isEmpty())
    <x-empty icon="clock" title="Belum ada sesi"><p>Sesi mengatur jam masuk, jam pulang, dan kapan guru bisa absen.</p></x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar sesi absen">
        <table>
            <thead>
                <tr><th scope="col"><label class="chk"><input type="checkbox" data-check-all aria-label="Centang semua sesi"></label></th><th scope="col">Sesi</th><th scope="col">Jam kerja</th><th scope="col">Toleransi</th><th scope="col">Absen masuk dibuka</th><th scope="col">Absen pulang dibuka</th><th scope="col">Aktif</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($sessions as $session)
                    <tr>
                        <td><label class="chk"><input type="checkbox" name="session_ids[]" value="{{ $session->id }}" form="bulkDelete" data-row-check aria-label="Centang {{ $session->nama_sesi }}"></label></td>
                        <th scope="row">{{ $session->nama_sesi }}</th>
                        <td>{{ $hour($session->jam_masuk) }} - {{ $hour($session->jam_pulang) }}</td>
                        <td>{{ $session->toleransi_terlambat }} menit</td>
                        <td>{{ $hour($session->batas_check_in_mulai) }} - {{ $hour($session->batas_check_in_selesai) }}</td>
                        <td>{{ $hour($session->batas_check_out_mulai) }} - {{ $hour($session->batas_check_out_selesai) }}</td>
                        <td><x-toggle :action="route('admin.attendance-sessions.toggle', $session)" :on="$session->status === 'aktif'" :label="$session->nama_sesi.' aktif'" /></td>
                        <td>
                            <span class="acts">
                                <a class="btn sm" href="{{ route('admin.attendance-sessions.edit', $session) }}">Ubah<span class="sr"> {{ $session->nama_sesi }}</span></a>
                                <x-delete :action="route('admin.attendance-sessions.destroy', $session)" :title="'Hapus '.$session->nama_sesi.'?'" message="Sesi yang masih dipakai tidak bisa dihapus, hanya bisa dinonaktifkan." />
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
