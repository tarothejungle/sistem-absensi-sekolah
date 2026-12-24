{{-- Semua galat 4xx selain 419 (sesi berakhir). --}}
@extends('layouts.guest')
@php
    [$title, $lead] = match ($exception->getStatusCode()) {
        403 => ['Halaman ini bukan untuk akun Anda', 'Kalau menurut Anda ini keliru, tanyakan ke admin sekolah.'],
        404 => ['Halaman tidak ditemukan', 'Mungkin alamatnya salah ketik, atau datanya sudah dihapus.'],
        429 => ['Tunggu sebentar', $message ?? ($exception->getMessage() ?: 'Sudah terlalu sering dicoba. Tunggu satu menit, lalu coba lagi.')],
        default => ['Belum berhasil', 'Kembali ke halaman sebelumnya, muat ulang, lalu coba lagi.'],
    };
@endphp
@section('title', $title)

@section('content')
<h1>{{ $title }}</h1>
<p class="lead">{{ $lead }}</p>
<a class="btn pri wide" href="{{ url('/') }}">Kembali ke halaman utama</a>
@endsection
