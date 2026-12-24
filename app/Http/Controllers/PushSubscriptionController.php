<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Support\PushEndpointValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PushSubscriptionController extends Controller
{
    public function publicKey(): JsonResponse
    {
        abort_unless(config('pwa.push_enabled'), 404);
        abort_unless(filled(config('pwa.vapid_public_key')), 503, 'Sekolah belum mengaktifkan notifikasi.');

        return response()->json([
            'public_key' => config('pwa.vapid_public_key'),
        ]);
    }

    public function store(Request $request, PushEndpointValidator $endpointValidator): JsonResponse
    {
        abort_unless(config('pwa.push_enabled'), 503, 'Sekolah belum mengaktifkan notifikasi.');

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:4096', 'url', 'starts_with:https://'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:512'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
            'user_agent' => ['nullable', 'string', 'max:500'],
        ]);

        $endpoint = $endpointValidator->validate($data['endpoint']);
        $this->validateSubscriptionKeys($data['keys']['p256dh'], $data['keys']['auth']);
        $existing = PushSubscription::where('endpoint_hash', PushSubscription::endpointHash($endpoint))->first();
        if ($existing && ! $request->user()->ownsPushSubscription($existing)) {
            return response()->json([
                'message' => 'Notifikasi di perangkat ini masih terhubung ke akun lain. Matikan dulu dari akun itu.',
            ], 409);
        }

        $subscription = $request->user()->updatePushSubscription(
            $endpoint,
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['content_encoding'] ?? 'aes128gcm',
        );
        $subscription->forceFill([
            'user_agent' => $data['user_agent'] ?? $request->userAgent(),
            'last_used_at' => now(),
        ])->save();
        $request->session()->put('push.endpoint_hash', PushSubscription::endpointHash($endpoint));

        return response()->json([
            'ok' => true,
            'subscription_id' => $subscription->id,
        ], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:4096'],
        ]);

        $request->user()->pushSubscriptions()
            ->where('endpoint_hash', PushSubscription::endpointHash($data['endpoint']))
            ->delete();
        $request->session()->forget('push.endpoint_hash');

        return response()->json(['ok' => true]);
    }

    private function validateSubscriptionKeys(string $publicKey, string $authToken): void
    {
        $decodedPublicKey = $this->decodeBase64Url($publicKey);
        $decodedAuthToken = $this->decodeBase64Url($authToken);

        if ($decodedPublicKey === false
            || strlen($decodedPublicKey) !== 65
            || ord($decodedPublicKey[0]) !== 4
            || $decodedAuthToken === false
            || strlen($decodedAuthToken) !== 16) {
            throw ValidationException::withMessages([
                'keys' => 'Notifikasi belum bisa dinyalakan di browser ini. Muat ulang halaman, lalu coba lagi.',
            ]);
        }
    }

    private function decodeBase64Url(string $value): string|false
    {
        $value = strtr($value, '-_', '+/');
        $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);

        return base64_decode($value, true);
    }
}
