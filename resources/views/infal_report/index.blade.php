@extends('layouts.app')
@section('title', 'Rekap guru pengganti')

@section('content')
<x-page-head title="Rekap guru pengganti" sub="Hanya izin yang sudah disetujui dan penggantinya bersedia.">
    <x-export :pdf="route('infal.report.pdf', request()->query())" :excel="route('infal.report.excel', request()->query())" />
</x-page-head>

<form class="filters" method="GET" action="{{ route('infal.report.index') }}">
    <x-field name="tanggal_mulai" type="date" label="Dari tanggal" :value="request('tanggal_mulai')" />
    <x-field name="tanggal_selesai" type="date" label="Sampai tanggal" :value="request('tanggal_selesai')" />
    <button type="submit" class="btn pri">Tampilkan</button>
    @if (request()->hasAny(['tanggal_mulai', 'tanggal_selesai']))
        <a class="btn" href="{{ route('infal.report.index') }}">Tampilkan semua</a>
    @endif
</form>

@if ($items->isEmpty())
    <x-empty icon="person-check" title="Belum ada guru yang digantikan">
        <p>Coba ganti tanggalnya kalau mencari yang lama.</p>
    </x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Rekap guru pengganti">
        <table>
            <thead>
                <tr><th scope="col">Tanggal</th><th scope="col">Guru</th><th scope="col">Digantikan oleh</th><th scope="col">Jenis</th><th scope="col">Alasan</th></tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <th scope="row">{{ $item->tanggal_label }}</th>
                        <td>{{ $item->guru_utama ?? '-' }}</td>
                        <td>{{ $item->guru_infal ?? '-' }}</td>
                        <td>{{ ucfirst(str_replace('_', ' ', $item->jenis_pengajuan)) }}</td>
                        <td>{{ $item->alasan }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
@endif
@endsection
