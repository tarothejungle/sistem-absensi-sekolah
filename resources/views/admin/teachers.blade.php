@extends('layouts.app')
@section('title', 'Guru')

@section('content')
<x-page-head title="Guru dan staf">
    <x-export :pdf="route('admin.teachers.export.pdf', request()->query())" :excel="route('admin.teachers.export.excel', request()->query())" />
    <a class="btn" href="{{ route('admin.teachers.export.qr-code') }}"><i class="bi bi-qr-code" aria-hidden="true"></i>Unduh kode QR</a>
    <a class="btn pri" href="{{ route('admin.teachers.create', request()->query()) }}">Tambah guru</a>
</x-page-head>

<div class="filters">
    <form action="{{ route('admin.teachers') }}" method="GET" id="searchForm" class="f grow" data-no-loading role="search">
        <label for="keyword">Cari guru</label>
        <input type="search" id="keyword" name="keyword" value="{{ request('keyword') }}" autocomplete="off">
    </form>
    <x-bulk-delete :action="route('admin.teachers.bulk-delete')" title="Hapus guru yang dicentang?" message="Yang sudah punya riwayat absen, izin, atau gaji hanya dinonaktifkan supaya datanya tidak hilang. Yang belum punya riwayat dihapus permanen." />
</div>

@if ($teachers->isEmpty())
    <x-empty icon="people" :title="request('keyword') ? 'Tidak ada yang cocok' : 'Belum ada guru'">
        <p>{{ request('keyword') ? 'Coba cari nama, username, atau jabatan lain.' : 'Tambahkan guru dan staf dulu supaya mereka bisa masuk dan absen.' }}</p>
    </x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Daftar guru dan staf">
        <table>
            <thead>
                <tr>
                    <th scope="col"><label class="chk"><input type="checkbox" data-check-all aria-label="Centang semua di halaman ini"></label></th>
                    <th scope="col">Nama</th><th scope="col">Peran</th><th scope="col">Jabatan</th><th scope="col">Jadwal</th><th scope="col"><span class="sr">Tindakan</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($teachers as $teacher)
                    @php
                        $inactive = $teacher->user?->status === 'nonaktif';
                        $days = $teacher->schedules->where('status', 'aktif')->pluck('hari')->unique()->map(fn ($day) => ucfirst(substr($day, 0, 3)))->implode(', ');
                    @endphp
                    <tr>
                        <td><label class="chk"><input type="checkbox" name="teacher_ids[]" value="{{ $teacher->id }}" form="bulkDelete" data-row-check aria-label="Centang {{ $teacher->nama_lengkap }}"></label></td>
                        <th scope="row"><x-person :name="$teacher->nama_lengkap" :sub="$teacher->user->username ?? null" /></th>
                        <td>
                            <span>
                                {{ \App\Models\Teacher::dataGuruRoleLabel($teacher->user->role ?? null) }}
                                @if ($inactive)
                                    <br><x-status value="nonaktif" />
                                @endif
                            </span>
                        </td>
                        <td><span>{{ $teacher->jabatan ?? '-' }}@if ($teacher->mata_pelajaran)<small>{{ $teacher->mata_pelajaran }}</small>@endif</span></td>
                        <td>
                            @if ($days)
                                <span>{{ $teacher->attendanceSessions->pluck('nama_sesi')->implode(', ') ?: 'Sesi belum diatur' }}<small>{{ $days }}</small></span>
                            @else
                                <span class="bad">Belum diatur</span>
                            @endif
                        </td>
                        <td>
                            <span class="acts">
                                <a class="btn sm" href="{{ route('admin.teachers.edit', array_merge(['teacher' => $teacher], request()->query())) }}">Ubah<span class="sr"> {{ $teacher->nama_lengkap }}</span></a>
                                @if ($inactive)
                                    <form action="{{ route('admin.users.toggle-status', $teacher->user) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn sm">Aktifkan</button>
                                    </form>
                                @else
                                    <x-delete :action="route('admin.teachers.delete', $teacher)" :title="'Nonaktifkan '.$teacher->nama_lengkap.'?'" message="Kalau sudah punya riwayat, akunnya bisa diaktifkan lagi nanti. Kalau belum punya, akunnya langsung dihapus permanen." button="Nonaktifkan" />
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $teachers->links() }}
@endif
@endsection

@push('scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    (function () {
        const input = document.getElementById('keyword');
        let timer = null;
        if (input.value) {
            input.focus();
            input.setSelectionRange(input.value.length, input.value.length);
        }
        input.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => document.getElementById('searchForm').requestSubmit(), 500);
        });
    }());
</script>
@endpush
