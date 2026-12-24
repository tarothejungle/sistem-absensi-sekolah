@extends('layouts.app')
@section('title', 'Periksa berkas')

@section('content')
@php
    $counts = $rows->countBy('state');
    $valid = $counts['valid'] ?? 0;
    $states = ['valid' => ['hadir', 'Bisa disimpan'], 'invalid' => ['alfa', 'Bermasalah'], 'identik' => ['identik', 'Sudah ada']];
@endphp
<x-page-head title="Periksa berkas" :sub="$batch->filename.'. Yang bermasalah tidak ikut disimpan. Perbaiki di Excel, lalu unggah lagi.'" :back="route('admin.recovery.index')" />

<dl class="sumr">
    <div class="net"><dt>Bisa disimpan</dt><dd>{{ $valid }}</dd></div>
    <div><dt>Bermasalah</dt><dd>{{ $counts['invalid'] ?? 0 }}</dd></div>
    <div><dt>Sudah ada</dt><dd>{{ $counts['identik'] ?? 0 }}</dd></div>
</dl>

<form method="POST" action="{{ route('admin.recovery.commit', $batch->id) }}">
    @csrf
    <div class="tw" tabindex="0" role="region" aria-label="Isi berkas">
        <table>
            <thead>
                <tr>
                    <th scope="col"><label class="chk"><input type="checkbox" data-check-all aria-label="Centang semua yang bisa disimpan"></label></th>
                    <th scope="col">Nama</th><th scope="col">Tanggal</th><th scope="col">Sesi</th><th scope="col">Masuk</th><th scope="col">Pulang</th><th scope="col">Hasil</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $index => $row)
                    @php([, $name, $date, , $session, $in, $out] = $row['cells'])
                    <tr>
                        <td>
                            @if ($row['state'] === 'valid')
                                <label class="chk"><input type="checkbox" name="selected[]" value="{{ $index }}" data-row-check checked aria-label="Simpan baris {{ $row['line'] }}, {{ $name }}"></label>
                            @endif
                        </td>
                        <th scope="row">{{ $name ?: '-' }}</th>
                        <td>{{ $date ?: '-' }}</td>
                        <td>{{ $session ?: '-' }}</td>
                        <td>{{ $in ?: '-' }}</td>
                        <td>{{ $out ?: '-' }}</td>
                        <td><span><x-status :value="$states[$row['state']][0]" :label="$states[$row['state']][1]" /><small>Baris {{ $row['line'] }}. {{ $row['message'] }}</small></span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($valid)
        <div class="section">
            <label class="chk"><input type="checkbox" name="verified" value="1" required> Jamnya sudah saya cocokkan dengan catatan sekolah</label>
            <div class="acts end"><button type="submit" class="btn pri">Simpan yang dicentang</button></div>
        </div>
    @endif
</form>
@endsection
