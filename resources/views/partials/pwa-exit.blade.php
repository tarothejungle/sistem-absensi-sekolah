{{-- Hanya dipakai dashboard-navigation.js: tombol kembali di aplikasi terpasang menanyakan ini, bukan melempar pengguna keluar. --}}
<dialog id="pwaExitDialog" aria-labelledby="pwaExitTitle">
    <h1 id="pwaExitTitle">Keluar dari aplikasi?</h1>
    <p>Kalau mau memakainya lagi nanti, Anda perlu masuk ulang.</p>
    <form action="{{ route('logout') }}" method="POST" class="logout-form acts end" data-no-loading>
        @csrf
        <button type="button" class="btn" data-pwa-exit-cancel autofocus>Tetap di sini</button>
        <button type="button" class="btn pri" data-pwa-exit-confirm>Keluar</button>
    </form>
</dialog>
@push('scripts')
    <script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/dashboard-navigation.js') }}?v=2.0.0"></script>
@endpush
