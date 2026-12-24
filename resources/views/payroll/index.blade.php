@extends('layouts.app')
@section('title', 'Gaji')

@section('content')
@php
    $rp = fn ($value) => 'Rp '.number_format($value, 0, ',', '.');
    $summary = $summaryPeriod?->items;
@endphp
<x-page-head title="Gaji" sub="Gaji dipotong kalau alfa, atau kalau izin, sakit, dan cuti digantikan guru lain. Tugas luar tidak dipotong." />

<form class="filters" method="POST" action="{{ route('payroll.generate') }}" data-confirm-title="Hitung gaji bulan yang dipilih?" data-confirm-message="Kalau sudah pernah dihitung, hasil lamanya diganti dengan hitungan yang baru." data-confirm-submit="Hitung gaji">
    @csrf
    <x-field name="bulan" label="Bulan">
        <select id="bulan" name="bulan" required>
            @foreach ($monthNames as $num => $name)
                <option value="{{ $num }}" @selected((int) $selectedMonth === (int) $num)>{{ $name }}</option>
            @endforeach
        </select>
    </x-field>
    <x-field name="tahun" type="number" label="Tahun" :value="$selectedYear" min="2020" max="2100" required />
    <button type="submit" class="btn pri">Hitung gaji</button>
</form>

@if ($summary)
    <dl class="sumr">
        <div class="net"><dt>Total dibayarkan, {{ $summaryPeriod->nama_periode }}</dt><dd>{{ $rp($summary->sum('gaji_bersih')) }}</dd></div>
        <div><dt>Gaji pokok</dt><dd>{{ $rp($summary->sum('gaji_pokok')) }}</dd></div>
        <div><dt>Potongan</dt><dd>{{ $rp($summary->sum('potongan_absen')) }}</dd></div>
        <div><dt>Tambahan pengganti</dt><dd>{{ $rp($summary->sum('tambahan_infal')) }}</dd></div>
    </dl>
@endif

<section>
    <h2 class="ph">Bulan yang sudah dihitung</h2>
    @if ($periods->isEmpty())
        <x-empty icon="cash-coin" title="Belum ada gaji yang dihitung"><p>Pilih bulan dan tahun, lalu tekan Hitung gaji.</p></x-empty>
    @else
        <div class="tw" tabindex="0" role="region" aria-label="Periode gaji">
            <table>
                <thead>
                    <tr><th scope="col">Bulan</th><th scope="col">Guru</th><th scope="col">Dihitung oleh</th><th scope="col">Status</th><th scope="col" class="num">Dibayarkan</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($periods as $period)
                        <tr>
                            <th scope="row">{{ $period->nama_periode }}</th>
                            <td>{{ $period->items()->count() }}</td>
                            <td>{{ $period->generator->name ?? '-' }}</td>
                            <td><x-status :value="$period->status" /></td>
                            <td class="num">{{ $rp($period->items()->sum('gaji_bersih')) }}</td>
                            <td><span class="acts"><a class="btn sm" href="{{ route('payroll.show', $period) }}">Buka<span class="sr"> {{ $period->nama_periode }}</span></a></span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $periods->links() }}
    @endif
</section>
@endsection
