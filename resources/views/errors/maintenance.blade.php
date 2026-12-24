@extends('layouts.guest')
@section('title', 'Sedang maintenance')

@section('content')
<h1>Aplikasi sedang maintenance</h1>
<p class="lead prose">{{ $maintenance->reason }}</p>
@if ($maintenance->estimated_end && now()->lt($maintenance->estimated_end))
    <p class="note"><span>Perkiraan selesai <strong>{{ \Carbon\Carbon::parse($maintenance->estimated_end)->translatedFormat('l, d F Y H:i') }}</strong></span></p>
@endif
<a class="btn pri wide" href="{{ url('/') }}">Coba buka lagi</a>
@auth
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="link">Keluar dari akun ini</button>
    </form>
@else
    <a class="link" href="{{ route('login') }}">Masuk sebagai super admin</a>
@endauth
@endsection
