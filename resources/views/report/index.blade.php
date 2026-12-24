@extends('layouts.app')
@section('title', 'Rekap absensi')

@section('content')
@php
    $statuses = \App\Models\Attendance::STATUS_LABELS;
    $largest = max(1, (int) $statusCounts->max());
@endphp
<x-page-head title="Rekap absensi">
    <x-export :pdf="route('reports.export.pdf', request()->query())" :excel="route('reports.export.excel', request()->query())" />
</x-page-head>

<form class="filters" action="{{ route('reports.index') }}" method="GET">
    <x-field name="start_date" type="date" label="Dari tanggal" :value="request('start_date')" />
    <x-field name="end_date" type="date" label="Sampai tanggal" :value="request('end_date')" />
    <x-field name="status" label="Status">
        <select id="status" name="status">
            <option value="">Semua</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </x-field>
    <button type="submit" class="btn pri">Tampilkan</button>
    @if (request()->hasAny(['start_date', 'end_date', 'status']))
        <a class="btn" href="{{ route('reports.index') }}">Tampilkan semua</a>
    @endif
</form>

@if ($attendances->isEmpty())
    <x-empty icon="bar-chart" title="Belum ada catatan absen">
        <p>Coba ganti tanggal atau statusnya.</p>
    </x-empty>
@else
    <ul class="bars" aria-label="Jumlah catatan per status">
        @foreach ($statuses as $value => $label)
            @if ($statusCounts[$value] ?? 0)
                <li><span>{{ $label }}</span><i style="width: {{ round($statusCounts[$value] / $largest * 100, 1) }}%"></i><b>{{ $statusCounts[$value] }}</b></li>
            @endif
        @endforeach
    </ul>

    <div class="tw" tabindex="0" role="region" aria-label="Rekap absensi">
        <table>
            <thead>
                <tr><th scope="col">Nama</th><th scope="col">Tanggal</th><th scope="col">Masuk</th><th scope="col">Pulang</th><th scope="col">Status</th></tr>
            </thead>
            <tbody>
                @foreach ($attendances as $attendance)
                    @php($name = $attendance->teacher->nama_lengkap ?? 'Guru')
                    <tr>
                        <th scope="row">{{ $name }}</th>
                        <td>{{ $attendance->tanggal->translatedFormat('D, d M Y') }}</td>
                        @foreach (['check-in' => ['check_in_time', 'check_in_face_photo'], 'check-out' => ['check_out_time', 'check_out_face_photo']] as $type => [$time, $photo])
                            <td>
                                <span class="end">
                                    {{ $attendance->{$time}?->timezone('Asia/Jakarta')->format('H:i') ?? '-' }}
                                    @if ($attendance->{$photo})
                                        <button type="button" class="link" data-open="photoDialog" data-photo="{{ route('attendance.photo.show', [$attendance, $type]) }}" data-title="Foto absen {{ $type === 'check-in' ? 'masuk' : 'pulang' }} {{ $name }}, {{ $attendance->tanggal->format('d/m/Y') }}">Foto<span class="sr"> absen {{ $type === 'check-in' ? 'masuk' : 'pulang' }} {{ $name }}</span></button>
                                    @endif
                                </span>
                            </td>
                        @endforeach
                        <td>
                            <span>
                                <x-status :value="$attendance->status_kehadiran" :label="$attendance->keterlambatan_menit ? ($statuses[$attendance->status_kehadiran] ?? 'Terlambat').' '.$attendance->keterlambatan_menit.' menit' : null" />
                                @if ($note = $attendance->originNote())
                                    <small>{{ ucfirst($note) }}</small>
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $attendances->links() }}

    <dialog id="photoDialog" aria-labelledby="photoTitle">
        <h1 id="photoTitle">Foto absen</h1>
        <img alt="" width="640" height="480">
        <div class="acts end"><button type="button" class="btn" data-close autofocus>Tutup</button></div>
    </dialog>
@endif
@endsection
