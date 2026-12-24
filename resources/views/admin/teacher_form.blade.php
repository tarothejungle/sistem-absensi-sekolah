@extends('layouts.app')
@section('title', $teacher ? 'Ubah guru' : 'Tambah guru')

@section('content')
@php
    $selectedJob = old('jabatan', $teacher?->jabatan);
    $enrollment = $teacher?->faceEnrollment;
@endphp
<x-page-head :title="$teacher ? $teacher->nama_lengkap : 'Tambah guru'" :back="route('admin.teachers', request()->query())" :sub="$teacher ? null : 'Setelah disimpan, lanjut atur harinya di bagian Jadwal kerja.'" />

<form class="narrow" method="POST" action="{{ $teacher ? route('admin.teachers.update', array_merge(['teacher' => $teacher], request()->query())) : route('admin.teachers.store', request()->query()) }}">
    @csrf
    @if ($teacher)
        @method('PUT')
    @endif
    <div class="grid2">
        <x-field name="nama_lengkap" label="Nama lengkap" :value="old('nama_lengkap', $teacher?->nama_lengkap)" required />
        <x-field name="username" label="Username" :value="old('username', $teacher?->user?->username)" autocomplete="off" autocapitalize="none" required />
        <x-field name="email" type="email" label="Email" :value="old('email', $teacher?->user?->email)" autocomplete="off" required />
        @unless ($teacher)
            <x-field name="password" type="password" label="Kata sandi awal" strong required />
        @endunless
        <x-field name="role" label="Peran">
            <select id="role" name="role" required>
                <option value="">Pilih peran</option>
                @foreach (\App\Models\Teacher::DATA_GURU_ROLE_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(old('role', $teacher?->user?->role) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field name="jabatan" label="Jabatan">
            <select id="jabatan" name="jabatan" required>
                <option value="">Pilih jabatan</option>
                @foreach (['Kepala Sekolah', 'Bendahara', 'Operator', 'Tenaga Kependidikan', 'Guru Kelas', 'Guru Bidang'] as $job)
                    <option @selected($selectedJob === $job)>{{ $job }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field name="mata_pelajaran" label="Mata pelajaran" :value="old('mata_pelajaran', $teacher?->mata_pelajaran)" hint="Kosongkan kalau bukan guru mapel." />
        <x-field name="jenis_kelamin" label="Jenis kelamin">
            <select id="jenis_kelamin" name="jenis_kelamin" required>
                <option value="">Pilih</option>
                @foreach (['L' => 'Laki-laki', 'P' => 'Perempuan'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('jenis_kelamin', $teacher?->jenis_kelamin) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field name="no_hp" type="tel" label="Nomor HP" :value="old('no_hp', $teacher?->no_hp)" />
    </div>
    <button type="submit" class="btn pri">Simpan</button>
</form>

@if ($teacher && config('biometrics.verification_enabled'))
    <section class="section panel narrow">
        <h2>Wajah untuk absen</h2>
        @if (! $enrollment)
            <p>{{ $teacher->nama_lengkap }} belum mendaftarkan wajah, jadi belum bisa absen. Minta yang bersangkutan mendaftar sendiri dari halaman Akun.</p>
        @else
            <p>
                @if ($enrollment->isCompatible())
                    Wajah sudah terdaftar sejak {{ $enrollment->enrolled_at?->translatedFormat('d M Y H:i') }}.
                @else
                    Data wajahnya dari versi lama dan tidak bisa dipakai lagi. Hapus dulu supaya yang bersangkutan bisa daftar ulang.
                @endif
            </p>
            <div class="acts end">
                <x-delete :action="route('admin.teachers.face-enrollment.delete', array_merge(['teacher' => $teacher], request()->query()))" title="Hapus data wajah?" :message="$teacher->nama_lengkap.' baru bisa absen lagi setelah daftar ulang.'" button="Hapus data wajah" />
            </div>
        @endif
    </section>
@endif
@endsection
