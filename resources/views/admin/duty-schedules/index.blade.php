@extends('layouts.app')
@section('title', 'Hari piket')

@section('content')
<x-page-head title="Hari piket" sub="Yang piket tetap harus absen di tanggalnya, walaupun hari libur.">
    <button type="button" class="btn pri" data-open="piket-baru">Tambah piket</button>
</x-page-head>
@include('admin.duty-schedules.form', ['duty' => null])

@if ($dutySchedules->isEmpty())
    <x-empty icon="calendar-check" title="Belum ada piket"><p>Tambahkan kalau ada guru yang harus masuk di luar jadwal biasanya.</p></x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar hari piket">
        <table>
            <thead>
                <tr><th scope="col">Tanggal</th><th scope="col">Petugas</th><th scope="col">Sesi</th><th scope="col">Keterangan</th><th scope="col">Aktif</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($dutySchedules as $duty)
                    @php($dutyName = $duty->nama_piket ?: 'Piket')
                    <tr>
                        <th scope="row">{{ $duty->tanggal->translatedFormat('l, d F Y') }}<br><span class="quiet">{{ $dutyName }}</span></th>
                        <td>{{ $duty->teachers->pluck('nama_lengkap')->implode(', ') ?: 'Belum ada petugas' }}</td>
                        <td>{{ $duty->attendanceSessions->pluck('nama_sesi')->implode(', ') ?: 'Belum diatur' }}</td>
                        <td>{{ $duty->keterangan ?: '-' }}</td>
                        <td><x-toggle :action="route('admin.duty-schedules.toggle', $duty)" :on="$duty->status === 'aktif'" :label="$dutyName.' '.$duty->tanggal->format('d/m/Y').' aktif'" /></td>
                        <td>
                            <span class="acts">
                                <button type="button" class="btn sm" data-open="piket-{{ $duty->id }}">Ubah<span class="sr"> {{ $dutyName }} {{ $duty->tanggal->format('d/m/Y') }}</span></button>
                                <x-delete :action="route('admin.duty-schedules.destroy', $duty)" :title="'Hapus '.$dutyName.'?'" :message="$duty->tanggal->translatedFormat('l, d F Y').'. Petugasnya jadi tidak perlu absen piket di tanggal itu.'" />
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $dutySchedules->links() }}
    @foreach ($dutySchedules as $duty)
        @include('admin.duty-schedules.form')
    @endforeach
@endif
@endsection
