@extends('layouts.app')
@section('title', 'Pengumuman')

@section('content')
@php
    $roleLabels = ['super_admin' => 'Super admin'] + \App\Models\Teacher::DATA_GURU_ROLE_LABELS;
@endphp
<x-page-head title="Pengumuman" sub="Muncul begitu orangnya membuka aplikasi, dan harus ditandai sudah dibaca.">
    <button type="button" class="btn pri" data-open="umum-baru">Tambah pengumuman</button>
</x-page-head>
@include('admin.announcements.form', ['announcement' => null])

@if ($announcements->isEmpty())
    <x-empty icon="megaphone" title="Belum ada pengumuman"><p>Tulis kabar yang perlu diketahui semua guru, misalnya perubahan jam rapat.</p></x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar pengumuman">
        <table>
            <thead>
                <tr><th scope="col">Judul</th><th scope="col">Untuk</th><th scope="col">Waktu tayang</th><th scope="col">Dibaca</th><th scope="col">Tayang</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($announcements as $announcement)
                    @php
                        $time = fn ($date) => $date->translatedFormat('d M Y H:i');
                        $period = trim(($announcement->starts_at ? 'Mulai '.$time($announcement->starts_at) : '').($announcement->ends_at ? ' sampai '.$time($announcement->ends_at) : ''));
                        $readers = $announcement->readers->where('pivot.version', $announcement->version)->sortByDesc('pivot.accepted_at');
                    @endphp
                    <tr>
                        <th scope="row">{{ $announcement->title }}</th>
                        <td>{{ $announcement->roles ? collect($announcement->roles)->map(fn ($role) => $roleLabels[$role] ?? $role)->implode(', ') : 'Semua' }}</td>
                        <td>{{ ucfirst($period) ?: 'Tidak dibatasi' }}</td>
                        <td>
                            @if ($readers->isEmpty())
                                Belum ada
                            @else
                                <button type="button" class="link" data-open="pembaca-{{ $announcement->id }}">{{ $readers->count() }} orang<span class="sr"> sudah membaca {{ $announcement->title }}</span></button>
                            @endif
                        </td>
                        <td><x-toggle :action="route('admin.announcements.toggle', $announcement)" :on="$announcement->status === 'aktif'" :label="$announcement->title.' tayang'" /></td>
                        <td>
                            <span class="acts">
                                <button type="button" class="btn sm" data-open="umum-{{ $announcement->id }}">Ubah<span class="sr"> {{ $announcement->title }}</span></button>
                                <x-delete :action="route('admin.announcements.destroy', $announcement)" title="Hapus pengumuman ini?" :message="$announcement->title.'. Daftar pembacanya ikut terhapus.'" />
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $announcements->links() }}
    @foreach ($announcements as $announcement)
        @include('admin.announcements.form')
        <dialog id="pembaca-{{ $announcement->id }}" aria-labelledby="pembaca-{{ $announcement->id }}-judul">
            <h1 id="pembaca-{{ $announcement->id }}-judul">Sudah membaca {{ $announcement->title }}</h1>
            <ul class="rows">
                @foreach ($announcement->readers->where('pivot.version', $announcement->version)->sortByDesc('pivot.accepted_at') as $reader)
                    <li>{{ $reader->name }} <small class="quiet">{{ \Carbon\Carbon::parse($reader->pivot->accepted_at)->translatedFormat('d M Y H:i') }}</small></li>
                @endforeach
            </ul>
            <div class="acts end"><button type="button" class="btn" data-close autofocus>Tutup</button></div>
        </dialog>
    @endforeach
@endif
@endsection
