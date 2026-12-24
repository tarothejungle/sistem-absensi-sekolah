@extends('layouts.app')
@section('title', 'Lokasi sekolah')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
@endpush

@section('content')
<x-page-head title="Lokasi sekolah" sub="Guru hanya bisa absen di dalam lingkaran. Untuk memindahkan titiknya, tekan peta atau geser pinnya." />

<form class="filters" id="searchForm" data-no-loading role="search">
    <x-field name="alamat" type="search" label="Cari alamat" autocomplete="off" required />
    <button type="submit" class="btn">Cari di peta</button>
</form>
<div id="map" class="map" role="application" aria-label="Peta lokasi sekolah"></div>

<form class="narrow" action="{{ route('admin.location.update') }}" method="POST">
    @csrf
    <x-field name="nama_lokasi" label="Nama lokasi" :value="old('nama_lokasi', $location->nama_lokasi ?? 'Sekolah Utama')" required />
    <div class="grid2">
        <x-field name="radius_meter" type="number" label="Jarak absen dari titik sekolah (meter)" :value="old('radius_meter', $location->radius_meter ?? 150)" min="20" required />
        <x-field name="max_gps_accuracy" type="number" label="Batas meleset GPS (meter)" :value="old('max_gps_accuracy', $location->max_gps_accuracy ?? 100)" min="20" max="1000" hint="Untuk HP cukup 20 sampai 100. Laptop biasanya butuh 100 sampai 300." required />
        <x-field name="latitude" label="Latitude" inputmode="decimal" :value="old('latitude', $location->latitude ?? '-6.2000000')" required />
        <x-field name="longitude" label="Longitude" inputmode="decimal" :value="old('longitude', $location->longitude ?? '106.8166660')" required />
    </div>
    <button type="submit" class="btn pri">Simpan lokasi</button>
</form>
@endsection

@push('scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    (function () {
        const latitude = document.getElementById('latitude');
        const longitude = document.getElementById('longitude');
        const radius = document.getElementById('radius_meter');
        const position = () => [parseFloat(latitude.value) || -6.2, parseFloat(longitude.value) || 106.816666];
        const map = L.map('map').setView(position(), 17);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(map);
        const marker = L.marker(position(), { draggable: true, alt: 'Titik sekolah' }).addTo(map);
        const circle = L.circle(position(), { radius: parseInt(radius.value, 10) || 150, color: '#1b53bd' }).addTo(map);

        function draw() {
            marker.setLatLng(position());
            circle.setLatLng(position());
            circle.setRadius(parseInt(radius.value, 10) || 150);
        }
        function moveTo(point) {
            latitude.value = point.lat.toFixed(7);
            longitude.value = point.lng.toFixed(7);
            draw();
        }

        marker.on('dragend', () => moveTo(marker.getLatLng()));
        map.on('click', (event) => moveTo(event.latlng));
        radius.addEventListener('input', draw);
        [latitude, longitude].forEach((input) => input.addEventListener('change', () => { draw(); map.panTo(position()); }));

        document.getElementById('searchForm').addEventListener('submit', async (event) => {
            event.preventDefault();
            try {
                const query = encodeURIComponent(document.getElementById('alamat').value);
                const response = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + query);
                const [place] = await response.json();
                if (!place) {
                    window.showAppToast('warning', 'Alamat tidak ditemukan. Coba nama jalan atau kelurahannya.');
                    return;
                }
                moveTo({ lat: parseFloat(place.lat), lng: parseFloat(place.lon) });
                map.setView(position(), 18);
            } catch (error) {
                window.showAppToast('danger', 'Alamat belum bisa dicari. Cek koneksi internet, lalu coba lagi.');
            }
        });
    }());
</script>
@endpush
