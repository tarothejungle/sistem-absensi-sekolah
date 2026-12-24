<script nonce='{{ request()->attributes->get('csp_nonce') }}'>
    window.livenessOptions = {
        challengeUrl: @json(route('biometric.liveness.challenges.store')),
        modelUrl: @json(asset('models')),
    };
</script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/face-api.min.js') }}?v=0.20.0-full1"></script>
<script nonce='{{ request()->attributes->get('csp_nonce') }}' src="{{ asset('js/liveness.js') }}?v=1.6.0"></script>
