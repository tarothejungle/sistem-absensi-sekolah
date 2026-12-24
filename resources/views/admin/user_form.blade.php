@extends('layouts.app')
@section('title', $user ? 'Ubah admin' : 'Tambah admin')

@section('content')
<x-page-head :title="$user ? $user->name : 'Tambah admin'" :back="route('admin.users')" />
<form class="narrow" action="{{ $user ? route('admin.users.update', $user) : route('admin.users.store') }}" method="POST">
    @csrf
    @if ($user)
        @method('PUT')
    @endif
    <div class="grid2">
        <x-field name="name" label="Nama lengkap" :value="old('name', $user?->name)" autocomplete="off" required />
        <x-field name="username" label="Username" :value="old('username', $user?->username)" autocomplete="off" autocapitalize="none" required />
        <x-field name="email" type="email" label="Email" :value="old('email', $user?->email)" autocomplete="off" required />
        <x-field name="password" type="password" :label="$user ? 'Kata sandi baru (kosongkan kalau tidak diganti)' : 'Kata sandi'" strong :required="! $user" />
    </div>
    <button type="submit" class="btn pri">Simpan</button>
</form>
@endsection
