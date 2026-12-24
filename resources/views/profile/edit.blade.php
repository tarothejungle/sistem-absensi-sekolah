@extends('layouts.app')
@section('title', 'Akun')

@section('content')
@php
    $roleLabel = $user->role === 'super_admin' ? 'Super Admin' : \App\Models\Teacher::dataGuruRoleLabel($user->role);
    $missing = collect($profileCompleteness['missing'] ?? []);
    [$mine, $byAdmin] = $missing->partition(fn ($field) => $field['editable_by_user']);
@endphp
<x-page-head title="Akun" />

<div class="akun">
    <section class="panel me">
        @if ($user->profile_photo)
            <img class="ava" src="{{ route('profile.photo.show', $user) }}" alt="Foto profil {{ $user->name }}" width="64" height="64">
        @else
            <span class="ava" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name ?? $user->username, 0, 1)) }}</span>
        @endif
        <div>
            <h2>{{ $user->name ?? $user->username }}</h2>
            <p class="quiet">{{ $user->username }}, {{ $roleLabel }}</p>
        </div>
        <div class="acts">
            <form action="{{ route('logout') }}" method="POST" data-confirm-logout data-confirm-title="Keluar dari akun?" data-confirm-message="Notifikasi di perangkat ini ikut mati. Nyalakan lagi di halaman Akun setelah Anda masuk." data-confirm-submit="Keluar">
                @csrf
                <button type="submit" class="btn del"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Keluar</button>
            </form>
        </div>
    </section>

    @if (config('biometrics.verification_enabled') && $user->teacher && in_array($user->role, \App\Models\Teacher::DATA_GURU_ROLES, true))
        @include('profile.partials.face-enrollment')
    @endif

    <section class="panel">
        <h2>Profil</h2>
        @if ($missing->isNotEmpty())
            <p class="note warn"><span>
                @if ($mine->isNotEmpty())
                    Belum diisi: {{ mb_strtolower($mine->pluck('label')->implode(', ')) }}.
                @endif
                @if ($byAdmin->isNotEmpty())
                    Minta admin sekolah melengkapi: {{ mb_strtolower($byAdmin->pluck('label')->implode(', ')) }}.
                @endif
            </span></p>
        @endif
        <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <x-field name="name" label="Nama lengkap" :value="old('name', $user->name)" autocomplete="name" required />
            <x-field name="profile_photo" type="file" label="Foto profil" hint="JPG atau PNG, paling besar 2 MB." accept="image/jpeg,image/png" />
            @if ($user->profile_photo)
                <p><button type="submit" class="link" form="deletePhoto">Hapus foto</button></p>
            @endif
            <x-field name="instansi_mengajar" label="Tempat mengajar" :value="old('instansi_mengajar', $user->instansi_mengajar)" />
            <div class="grid2">
                <x-field name="tempat_lahir" label="Tempat lahir" :value="old('tempat_lahir', $user->tempat_lahir)" />
                <x-field name="tanggal_lahir" type="date" label="Tanggal lahir" :value="old('tanggal_lahir', $user->tanggal_lahir)" autocomplete="bday" />
            </div>
            <x-field name="pendidikan_terakhir" label="Pendidikan terakhir">
                <select id="pendidikan_terakhir" name="pendidikan_terakhir">
                    <option value="">Pilih</option>
                    @foreach (['SMA/SMK', 'D1', 'D2', 'D3', 'S1', 'S2', 'S3'] as $level)
                        <option @selected(old('pendidikan_terakhir', $user->pendidikan_terakhir) === $level)>{{ $level }}</option>
                    @endforeach
                </select>
            </x-field>
            <button type="submit" class="btn pri">Simpan profil</button>
        </form>
        @if ($user->profile_photo)
            <form id="deletePhoto" action="{{ route('profile.photo.delete') }}" method="POST" data-confirm-title="Hapus foto profil?" data-confirm-message="Nanti yang tampil huruf depan nama Anda." data-confirm-submit="Hapus" data-confirm-tone="danger">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </section>

    <section class="panel">
        <h2>Kata sandi</h2>
        <form action="{{ route('profile.password') }}" method="POST">
            @csrf
            <input type="text" name="username" value="{{ $user->username }}" autocomplete="username" hidden>
            <x-field name="old_password" type="password" label="Kata sandi sekarang" autocomplete="current-password" required />
            <x-field name="password" type="password" label="Kata sandi baru" strong required />
            <x-field name="password_confirmation" type="password" label="Ulangi kata sandi baru" autocomplete="new-password" required />
            <button type="submit" class="btn pri">Ganti kata sandi</button>
        </form>
    </section>

    <section class="panel">
        <h2>Perangkat ini</h2>
        <fieldset>
            <legend>Tampilan</legend>
            <div class="seg">
                @foreach (['auto' => 'Ikuti perangkat', 'light' => 'Terang', 'dark' => 'Gelap'] as $value => $label)
                    <label><input type="radio" name="app_theme" value="{{ $value }}">{{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="acts">
            @if (config('pwa.push_enabled'))
                <button type="button" class="btn" data-pwa-push-toggle hidden></button>
            @else
                <p class="quiet">Sekolah belum mengaktifkan notifikasi.</p>
            @endif
            <button type="button" class="btn" data-pwa-install hidden></button>
        </div>
    </section>
</div>
@endsection
