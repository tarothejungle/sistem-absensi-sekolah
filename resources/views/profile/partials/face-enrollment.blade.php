@php($enrollment = $user->teacher->faceEnrollment)
<section class="panel" id="wajah">
    <h2>Wajah untuk absen</h2>
    @if ($enrollment)
        <p>
            @if ($enrollment->isCompatible())
                Terdaftar sejak {{ $enrollment->enrolled_at?->translatedFormat('d M Y') }}. Kalau mau diganti, minta admin sekolah menghapus data wajah Anda dulu.
            @else
                Data wajah Anda dari versi lama dan tidak bisa dipakai lagi. Minta admin sekolah menghapusnya, lalu daftar ulang di sini.
            @endif
        </p>
    @else
        <p class="quiet">Ikuti empat arahan: lihat lurus, menoleh ke satu sisi, ke sisi lainnya, lalu lurus lagi. Gambar dari kamera tidak disimpan. Kalau suatu saat perlu diganti, minta tolong admin sekolah.</p>
        <form method="POST" action="{{ route('profile.face-enrollment.store') }}" id="face-enrollment-form" data-status-url="{{ route('biometric.status') }}" data-no-loading>
            @csrf
            <input type="hidden" name="liveness_challenge_id" id="liveness-challenge-id">
            <div class="view">
                <video id="face-enrollment-video" autoplay playsinline muted aria-label="Kamera depan"></video>
                <div id="face-enrollment-overlay" class="face-enrollment-overlay"><p id="face-enrollment-overlay-status" class="scan-status-label" role="status"></p></div>
            </div>
            <canvas id="face-enrollment-canvas" hidden></canvas>
            <p id="face-enrollment-status" class="note" role="status">Menyiapkan pengenal wajah.</p>
            <button type="button" id="face-enrollment-capture" class="btn pri" disabled>Mulai daftarkan wajah</button>
        </form>
    @endif
</section>
@if (! $enrollment)
@push('scripts')
@include('partials.liveness-scripts')
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/face-enrollment.js') }}?v=6.2.0"></script>
@endpush
@endif
