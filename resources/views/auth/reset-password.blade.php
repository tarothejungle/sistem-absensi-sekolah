@extends('layouts.guest')
@section('title', 'Kata sandi baru')

@section('content')
<h1>Buat kata sandi baru</h1>
<p class="lead">Setelah ini, masuk lagi pakai kata sandi yang baru.</p>

@if (session('error'))
    <p class="note bad" role="alert">{{ session('error') }}</p>
@endif

<form action="{{ route('password.update') }}" method="POST">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-field name="email" type="email" label="Email" :value="old('email', $email)" autocomplete="username" required />
    <x-field name="password" type="password" label="Kata sandi baru" strong required />
    <x-field name="password_confirmation" type="password" label="Ulangi kata sandi baru" autocomplete="new-password" required />
    <button type="submit" class="btn pri wide">Simpan kata sandi</button>
</form>
@endsection
