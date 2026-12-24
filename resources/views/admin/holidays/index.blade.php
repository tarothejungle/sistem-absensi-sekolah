@extends('layouts.app')
@section('title', 'Hari libur')

@section('content')
<x-page-head title="Hari libur" sub="Di tanggal ini guru tidak perlu absen, kecuali yang piket.">
    <button type="button" class="btn pri" data-open="hari-baru">Tambah hari libur</button>
</x-page-head>
@include('admin.holidays.form', ['holiday' => null])

@if ($holidays->isEmpty())
    <x-empty icon="calendar-x" title="Belum ada hari libur"><p>Tanggal merah perlu dimasukkan ke sini, supaya guru yang libur tidak tercatat alfa.</p></x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar hari libur">
        <table>
            <thead>
                <tr><th scope="col">Tanggal</th><th scope="col">Nama</th><th scope="col">Keterangan</th><th scope="col">Aktif</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($holidays as $holiday)
                    <tr>
                        <th scope="row">{{ $holiday->tanggal->translatedFormat('l, d F Y') }}</th>
                        <td>{{ $holiday->nama_libur }}</td>
                        <td>{{ $holiday->keterangan ?: '-' }}</td>
                        <td><x-toggle :action="route('admin.holidays.toggle', $holiday)" :on="$holiday->status === 'aktif'" :label="$holiday->nama_libur.' aktif'" /></td>
                        <td>
                            <span class="acts">
                                <button type="button" class="btn sm" data-open="hari-{{ $holiday->id }}">Ubah<span class="sr"> {{ $holiday->nama_libur }}</span></button>
                                <x-delete :action="route('admin.holidays.destroy', $holiday)" :title="'Hapus '.$holiday->nama_libur.'?'" :message="$holiday->tanggal->translatedFormat('l, d F Y').' jadi hari kerja biasa lagi.'" />
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $holidays->links() }}
    @foreach ($holidays as $holiday)
        @include('admin.holidays.form')
    @endforeach
@endif
@endsection
