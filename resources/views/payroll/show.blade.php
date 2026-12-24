@extends('layouts.app')
@section('title', 'Gaji '.$period->nama_periode)

@section('content')
@php($rp = fn ($value) => 'Rp '.number_format($value, 0, ',', '.'))
<x-page-head :title="$period->nama_periode" :back="route('payroll.index')" :sub="$period->finalized_at ? 'Dikunci '.$period->finalized_at->translatedFormat('d M Y H:i').' oleh '.($period->finalizer->name ?? '-').'.' : 'Cek dulu angkanya, lalu kunci kalau sudah benar.'">
    <x-status :value="$period->status" />
    <a class="btn" href="{{ route('payroll.print', $period) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>Cetak PDF</a>
    @if ($period->status === 'draft')
        <form method="POST" action="{{ route('payroll.finalize', $period) }}" data-confirm-title="Kunci gaji {{ $period->nama_periode }}?" data-confirm-message="Setelah dikunci, gajinya tidak bisa dihitung ulang kecuali super admin membuka kuncinya." data-confirm-submit="Kunci gaji">
            @csrf
            <button type="submit" class="btn pri">Kunci gaji</button>
        </form>
    @elseif (auth()->user()->role === 'super_admin')
        <button type="button" class="btn" data-open="reopenDialog">Buka kunci</button>
    @endif
</x-page-head>

@if ($items->isEmpty())
    <x-empty icon="cash-coin" title="Belum ada data gaji"><p>Isi dulu gaji pokok guru, lalu hitung lagi bulan ini.</p></x-empty>
@else
    <div class="tw" tabindex="0" role="region" aria-label="Rincian gaji {{ $period->nama_periode }}">
        <table>
            <thead>
                <tr><th scope="col">Guru</th><th scope="col" class="num">Gaji pokok</th><th scope="col" class="num">Potongan</th><th scope="col" class="num">Tambahan pengganti</th><th scope="col" class="num">Dibayarkan</th><th scope="col"><span class="sr">Tindakan</span></th></tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <th scope="row"><x-person :name="$item->teacher->nama_lengkap ?? '-'" :sub="$item->teacher->jabatan ?? null" /></th>
                        <td class="num">{{ $rp($item->gaji_pokok) }}</td>
                        <td class="num"><span>{{ $rp($item->potongan_absen) }}<small>{{ $item->jumlah_absen_diganti }}x tidak hadir</small></span></td>
                        <td class="num"><span>{{ $rp($item->tambahan_infal) }}<small>{{ $item->jumlah_mengganti }}x mengganti</small></span></td>
                        <td class="num"><strong>{{ $rp($item->gaji_bersih) }}</strong></td>
                        <td>
                            <span class="acts">
                                @if ($item->details->isNotEmpty())
                                    <button type="button" class="btn sm" data-open="rincian-{{ $item->id }}">Rincian</button>
                                @endif
                                <a class="btn sm" href="{{ route('payroll.slip', [$period, $item]) }}" target="_blank" rel="noopener">Slip</a>
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $items->links() }}

    @foreach ($items->filter(fn ($item) => $item->details->isNotEmpty()) as $item)
        <dialog id="rincian-{{ $item->id }}" aria-labelledby="rincian-{{ $item->id }}-judul">
            <h1 id="rincian-{{ $item->id }}-judul">Rincian {{ $item->teacher->nama_lengkap ?? '' }}</h1>
            <ul class="stack">
                @foreach ($item->details as $detail)
                    <li>
                        <strong>{{ $detail->tipe === 'potongan_absen' ? 'Potongan' : 'Tambahan' }} {{ $rp($detail->nominal) }}</strong>
                        <p class="quiet">{{ $detail->tanggal_event?->translatedFormat('d M Y') ?? '-' }}. {{ $detail->keterangan }}</p>
                    </li>
                @endforeach
            </ul>
            <div class="acts end"><button type="button" class="btn" data-close autofocus>Tutup</button></div>
        </dialog>
    @endforeach
@endif

@if ($period->audits->isNotEmpty())
    <section class="section">
        <h2>Riwayat perubahan</h2>
        <div class="tw" tabindex="0" role="region" aria-label="Riwayat perubahan gaji">
            <table>
                <thead><tr><th scope="col">Waktu</th><th scope="col">Tindakan</th><th scope="col">Oleh</th><th scope="col">Alasan</th></tr></thead>
                <tbody>
                    @foreach ($period->audits as $audit)
                        <tr>
                            <th scope="row">{{ $audit->created_at->translatedFormat('d M Y H:i') }}</th>
                            <td>{{ ['generated' => 'Dihitung', 'finalized' => 'Dikunci', 'reopened' => 'Dibuka lagi'][$audit->action] ?? ucfirst($audit->action) }}</td>
                            <td>{{ $audit->actor->name ?? '-' }}</td>
                            <td>{{ $audit->reason ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if ($period->status === 'final' && auth()->user()->role === 'super_admin')
    <dialog id="reopenDialog" aria-labelledby="reopenTitle">
        <h1 id="reopenTitle">Buka kunci {{ $period->nama_periode }}?</h1>
        <form method="POST" action="{{ route('payroll.reopen', $period) }}">
            @csrf
            <x-field name="reason" label="Alasan" hint="Alasan ini ikut tercatat di riwayat perubahan." minlength="5" maxlength="1000" required autofocus />
            <div class="acts end">
                <button type="button" class="btn" data-close>Batal</button>
                <button type="submit" class="btn pri">Buka kunci</button>
            </div>
        </form>
    </dialog>
@endif
@endsection
