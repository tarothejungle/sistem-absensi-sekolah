@extends('layouts.app')
@section('title', 'Pemulihan absensi')

@section('content')
<x-page-head title="Pemulihan absensi" sub="Untuk mengisi absen yang hilang karena aplikasi sempat mati. Jam aslinya diambil dari catatan sekolah, misalnya buku hadir.">
    <a class="btn" href="{{ route('admin.recovery.template') }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Unduh templat Excel</a>
</x-page-head>

<form method="POST" action="{{ route('admin.recovery.preview') }}" enctype="multipart/form-data" class="panel narrow">
    @csrf
    <h2>Unggah berkas yang sudah diisi</h2>
    <x-field name="file" type="file" label="Berkas Excel" accept=".xlsx" hint="Pakai templat dari halaman ini. Paling besar 2 MB." required />
    <div class="grid2">
        <x-field name="start_date" type="date" label="Dari tanggal" :value="old('start_date')" :max="now()->toDateString()" required />
        <x-field name="end_date" type="date" label="Sampai tanggal" :value="old('end_date')" :max="now()->toDateString()" hint="Paling lama 31 hari." required />
    </div>
    <x-field name="reason" label="Kenapa perlu diisi manual?">
        <textarea id="reason" name="reason" rows="2" minlength="10" maxlength="2000" required>{{ old('reason') }}</textarea>
    </x-field>
    <p class="quiet">Berkasnya diperiksa dulu, belum langsung disimpan. Setelah itu Anda pilih baris yang mau disimpan.</p>
    <button type="submit" class="btn pri">Periksa berkas</button>
</form>

<section class="section" aria-labelledby="riwayat">
    <h2 id="riwayat">Riwayat pemulihan</h2>
    @if ($batches->isEmpty())
        <x-empty icon="clock-history" title="Belum pernah ada pemulihan"><p>Berkas yang sudah Anda simpan nanti tercatat di sini.</p></x-empty>
    @else
        <ul class="reqs">
            @foreach ($batches as $batch)
                @php
                    $day = fn ($date) => \Carbon\Carbon::parse($date)->translatedFormat('d M Y');
                    $range = $day($batch->start_date).($batch->start_date === $batch->end_date ? '' : ' sampai '.$day($batch->end_date));
                    $committed = $batch->status === 'committed';
                @endphp
                <li>
                    <div><strong>{{ $range }}</strong><p class="quiet">{{ $batch->total }} absen</p></div>
                    <div class="what">
                        <p>{{ $batch->reason }}</p>
                        <p class="quiet">{{ $batch->filename }}, oleh {{ $batch->actor ?? 'akun yang sudah dihapus' }}.</p>
                        @unless ($committed)
                            <p class="quiet">Dibatalkan {{ $batch->canceller ?? 'akun yang sudah dihapus' }}. Alasan: {{ $batch->cancel_reason }}</p>
                        @endunless
                    </div>
                    <div class="acts">
                        <x-status :value="$committed ? 'final' : 'cancelled'" :label="$committed ? 'Tersimpan' : 'Dibatalkan'" />
                        @if ($committed)
                            <button type="button" class="btn sm del" data-open="batal-{{ $batch->id }}">Batalkan</button>
                        @endif
                    </div>
                    @if ($committed)
                        <dialog id="batal-{{ $batch->id }}" aria-labelledby="batal-{{ $batch->id }}-judul">
                            <h1 id="batal-{{ $batch->id }}-judul">Batalkan pemulihan ini?</h1>
                            <p>{{ $range }}. {{ $batch->total }} absen kembali seperti sebelum berkasnya disimpan.</p>
                            <form method="POST" action="{{ route('admin.recovery.cancel', $batch->id) }}">
                                @csrf
                                <x-field name="reason" :id="'batal-'.$batch->id.'-alasan'" label="Alasan" hint="Minimal 10 karakter.">
                                    <textarea id="batal-{{ $batch->id }}-alasan" name="reason" rows="2" minlength="10" maxlength="2000" required></textarea>
                                </x-field>
                                <div class="acts end">
                                    <button type="button" class="btn" data-close autofocus>Tutup</button>
                                    <button type="submit" class="btn del">Batalkan pemulihan</button>
                                </div>
                            </form>
                        </dialog>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $batches->links() }}
    @endif
</section>
@endsection
