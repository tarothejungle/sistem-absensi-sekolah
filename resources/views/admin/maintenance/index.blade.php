@extends('layouts.app')
@section('title', 'Maintenance')

@section('content')
<x-page-head title="Maintenance" sub="Selama maintenance, hanya super admin yang bisa memakai aplikasi. Yang lain melihat pesan yang Anda tulis di sini.">
    @if ($current)
        <form method="POST" action="{{ route('admin.maintenance.end') }}" data-confirm-title="Akhiri maintenance?" data-confirm-message="Semua orang langsung bisa masuk dan absen lagi." data-confirm-submit="Akhiri maintenance">
            @csrf
            <button type="submit" class="btn pri">Akhiri maintenance</button>
        </form>
    @endif
</x-page-head>

@if ($current)
    <p class="note warn" role="status"><span><strong>Maintenance sedang berjalan</strong> sejak {{ \Carbon\Carbon::parse($current->started_at)->translatedFormat('l, d F Y H:i') }}. Tidak berhenti sendiri walau perkiraan selesainya sudah lewat.</span></p>
@endif

<form method="POST" action="{{ route('admin.maintenance.start') }}" class="panel narrow" @unless ($current) data-confirm-title="Mulai maintenance sekarang?" data-confirm-message="Guru dan staf tidak bisa absen sampai Anda mengakhirinya." data-confirm-submit="Mulai maintenance" @endunless>
    @csrf
    <x-field name="reason" label="Pesan untuk guru dan staf">
        <textarea id="reason" name="reason" rows="3" maxlength="2000" required>{{ old('reason', $current?->reason) }}</textarea>
    </x-field>
    <x-field name="estimated_end" type="datetime-local" label="Perkiraan selesai (boleh kosong)" :value="old('estimated_end', $current?->estimated_end ? \Carbon\Carbon::parse($current->estimated_end)->format('Y-m-d\TH:i') : null)" />
    <button type="submit" class="btn {{ $current ? '' : 'pri' }}">{{ $current ? 'Simpan pesan' : 'Mulai maintenance' }}</button>
</form>

@if ($reviews->isNotEmpty())
    <section class="section" aria-labelledby="cek">
        <h2 id="cek">Perlu dicek</h2>
        <p class="quiet">Batas absennya lewat saat maintenance, jadi tidak otomatis jadi alfa. Kalau orangnya hadir, isi jamnya di menu Rekap, bagian Pemulihan. Kalau tidak, catat hasilnya di sini.</p>
        <ul class="reqs">
            @foreach ($reviews as $review)
                <li>
                    <x-person :name="$review->nama_lengkap" :sub="$review->nama_sesi ?? 'Sesi sudah dihapus'" />
                    <div class="what">
                        <strong>{{ \Carbon\Carbon::parse($review->date)->translatedFormat('l, d F Y') }}</strong>
                        <p>{{ $review->kind === 'check_in' ? 'Belum absen masuk' : 'Belum absen pulang' }}, batasnya pukul {{ \Carbon\Carbon::parse($review->cutoff)->format('H:i') }}.</p>
                    </div>
                    <div class="acts"><button type="button" class="btn sm" data-open="cek-{{ $review->id }}">Catat hasil</button></div>
                    <dialog id="cek-{{ $review->id }}" aria-labelledby="cek-{{ $review->id }}-judul">
                        <h1 id="cek-{{ $review->id }}-judul">Hasil pengecekan {{ $review->nama_lengkap }}</h1>
                        <form method="POST" action="{{ route('admin.maintenance.resolve', $review->id) }}">
                            @csrf
                            <x-field name="resolution" :id="'cek-'.$review->id.'-hasil'" label="Hasilnya" hint="Hanya jadi catatan, absennya tidak berubah.">
                                <textarea id="cek-{{ $review->id }}-hasil" name="resolution" rows="2" maxlength="2000" required></textarea>
                            </x-field>
                            <div class="acts end">
                                <button type="button" class="btn" data-close>Batal</button>
                                <button type="submit" class="btn pri">Simpan</button>
                            </div>
                        </form>
                    </dialog>
                </li>
            @endforeach
        </ul>
        {{ $reviews->links() }}
    </section>
@endif

@if ($history->isNotEmpty())
    <section class="section" aria-labelledby="riwayat">
        <h2 id="riwayat">Riwayat maintenance</h2>
        <div class="tw" tabindex="0" role="region" aria-label="Riwayat maintenance">
            <table>
                <thead><tr><th scope="col">Mulai</th><th scope="col">Selesai</th><th scope="col">Pesan</th><th scope="col">Dimulai oleh</th></tr></thead>
                <tbody>
                    @foreach ($history as $period)
                        <tr>
                            <th scope="row">{{ \Carbon\Carbon::parse($period->started_at)->translatedFormat('d M Y H:i') }}</th>
                            <td>{{ \Carbon\Carbon::parse($period->ended_at)->translatedFormat('d M Y H:i') }}</td>
                            <td>{{ $period->reason }}</td>
                            <td>{{ $period->starter ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
