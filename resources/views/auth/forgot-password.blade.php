@extends('layouts.guest')
@section('title', 'Lupa kata sandi')

@section('content')
<h1>Lupa kata sandi</h1>
<p class="lead">Tulis email akun Anda. Nanti kami kirim tautan untuk membuat kata sandi baru.</p>

@if (session('success'))
    <p class="note ok" role="status">{{ session('success') }}</p>
@endif
@if (session('error'))
    <p class="note bad" role="alert">{{ session('error') }}</p>
@endif

<form action="{{ route('password.email') }}" method="POST">
    @csrf
    <x-field name="email" type="email" label="Email" :value="old('email')" autocomplete="email" required />
    <button type="submit" class="btn pri wide">Kirim tautan</button>
</form>
<a class="link" href="{{ route('login') }}">Kembali ke halaman masuk</a>
@endsection
