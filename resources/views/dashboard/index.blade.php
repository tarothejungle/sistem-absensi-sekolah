@extends('layouts.app')
@section('title', 'Hari Ini')
@section('sky', '1')
@section('page', 'harian')

@section('content')
@php
    $stats = array_filter([
        'hadir' => ['Tepat waktu', $hadirHariIni],
        'terlambat' => ['Terlambat', $terlambatHariIni],
        'belum' => ['Belum absen', $belumAbsenHariIni],
        'izin' => ['Izin atau sakit', $izinHariIni],
        // Hanya muncul kalau memang ada yang lupa check-out.
        'tidak_lengkap' => $tidakLengkapHariIni ? ['Tidak absen pulang', $tidakLengkapHariIni] : null,
    ]);
@endphp
<section class="top">
    @include('partials.sky')
    <x-page-head
        :title="$wajibAbsen ? $sudahMasuk.' dari '.$wajibAbsen.' guru sudah masuk' : 'Tidak ada jadwal absen hari ini'"
        :sub="now()->translatedFormat('l, d F Y').', pukul '.now()->format('H:i').' WIB'"
    />
    @if ($wajibAbsen)
        <div class="stat" role="group" aria-label="Saring menurut status">
            @foreach ($stats as $key => [$label, $count])
                <button type="button" data-group="{{ $key }}" aria-pressed="false"><b>{{ $count }}</b><span>{{ $label }}</span></button>
            @endforeach
        </div>
    @endif
</section>

<section aria-labelledby="peopleTitle">
    @if ($daftar->isEmpty())
        <x-empty icon="calendar-x" title="Hari ini tidak ada yang perlu absen">
            <p>Daftarnya mengikuti jadwal kerja, hari piket, dan hari libur.</p>
        </x-empty>
    @else
        <div class="ph">
            <h2 id="peopleTitle" aria-live="polite">Semua guru</h2>
            <button type="button" class="link" id="clearFilter" hidden>Tampilkan semua</button>
        </div>
        <ul class="people" id="peopleList">
            @foreach ($daftar as $row)
                <li data-group="{{ $row['grup'] }}">
                    <x-person :name="$row['nama']" :sub="$row['sesi']" />
                    <span class="end">
                        @if ($row['masuk'])
                            <time>{{ $row['masuk'] }}{{ $row['pulang'] ? ' - '.$row['pulang'] : '' }}</time>
                        @endif
                        <x-status :value="$row['status']" />
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="quiet" id="emptyGroup" hidden>Tidak ada guru dengan status ini.</p>
    @endif
</section>

@if (auth()->user()->role === 'super_admin')
    <section class="section">
        <h2>Yang masuk ke aplikasi 24 jam terakhir</h2>
        @if ($loginActivities->isEmpty())
            <p class="quiet">Belum ada yang masuk.</p>
        @else
            <div class="tw" tabindex="0" role="region" aria-label="Riwayat masuk ke aplikasi">
                <table>
                    <thead><tr><th scope="col">Nama</th><th scope="col">Peran</th><th scope="col">Waktu</th></tr></thead>
                    <tbody>
                        @foreach ($loginActivities as $activity)
                            <tr>
                                <th scope="row">{{ $activity->name ?? '-' }}</th>
                                <td>{{ \App\Models\Teacher::dataGuruRoleLabel($activity->role) }}</td>
                                <td>{{ $activity->created_at->translatedFormat('d M, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif
@include('partials.pwa-exit')
@endsection

@push('scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    (function () {
        const buttons = document.querySelectorAll('.stat button');
        const rows = document.querySelectorAll('#peopleList li');
        const clear = document.getElementById('clearFilter');
        if (!rows.length) return;

        function filter(group) {
            buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.group === group)));
            rows.forEach((row) => { row.hidden = Boolean(group) && row.dataset.group !== group; });
            clear.hidden = !group;
            document.getElementById('emptyGroup').hidden = Array.from(rows).some((row) => !row.hidden);
            document.getElementById('peopleTitle').textContent = group
                ? document.querySelector('.stat [data-group="' + group + '"] span').textContent
                : 'Semua guru';
        }

        buttons.forEach((button) => button.addEventListener('click', () => {
            filter(button.getAttribute('aria-pressed') === 'true' ? '' : button.dataset.group);
        }));
        clear.addEventListener('click', () => { filter(''); buttons[0].focus(); });
    }());
</script>
@endpush
