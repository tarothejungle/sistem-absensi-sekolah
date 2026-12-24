@props(['value', 'label' => null])
@php
    $labels = [
        ...\App\Models\Attendance::STATUS_LABELS, 'belum' => 'Belum absen',
        'pending' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif',
        'draft' => 'Belum dikunci', 'final' => 'Dikunci',
    ];
@endphp
<span {{ $attributes->class(['st', 'st-'.$value]) }}><b aria-hidden="true"></b>{{ $label ?? $labels[$value] ?? ucfirst(str_replace('_', ' ', (string) $value)) }}</span>
