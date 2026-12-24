<?php

namespace App\Http\Controllers;

use App\Models\LoginActivity;
use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-store, private, max-age=0, must-revalidate');
    }

    public function login(Request $request)
    {
        $rules = [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];

        if (config('services.turnstile.enabled')) {
            $rules['cf-turnstile-response'] = ['required', 'string'];
        }

        $validated = $request->validate($rules, [
            'username.required' => 'Username belum diisi.',
            'password.required' => 'Kata sandi belum diisi.',
            'cf-turnstile-response.required' => 'Selesaikan dulu pemeriksaan keamanannya.',
        ]);

        if (config('services.turnstile.enabled')) {
            $this->validateTurnstile($request);
        }

        /*
        |--------------------------------------------------------------------------
        | Proses autentikasi
        |--------------------------------------------------------------------------
        */

        $loginSuccess = Auth::attempt([
            'username' => $validated['username'],
            'password' => $validated['password'],
            'status' => 'aktif',
        ], $request->boolean('remember'));

        if (! $loginSuccess) {
            if ($request->expectsJson()) {
                throw ValidationException::withMessages([
                    'credentials' => 'Username atau kata sandinya salah. Coba cek lagi.',
                ]);
            }

            return back()
                ->withErrors([
                    'credentials' => 'Username atau kata sandinya salah. Coba cek lagi.',
                ])
                ->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('auth.last_activity_at', time());

        $user = Auth::user();

        $user->update([
            'last_login' => now(),
        ]);

        LoginActivity::create([
            'user_id' => $user->id,
            'name' => $user->name ?? $user->username,
            'role' => $user->role,
            'activity' => 'login ke dalam aplikasi',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $redirectUrl = $this->intendedUrl($request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)->with('success', 'Anda sudah masuk.');
    }

    private function intendedUrl(Request $request): string
    {
        $dashboardUrl = route('dashboard');
        $intendedUrl = $request->session()->pull('url.intended');

        if (! is_string($intendedUrl) || $intendedUrl === '') {
            return $dashboardUrl;
        }

        $candidate = parse_url($intendedUrl);
        $application = parse_url($dashboardUrl);
        $isRelative = str_starts_with($intendedUrl, '/') && ! str_starts_with($intendedUrl, '//');
        $isSameOrigin = isset($candidate['host'], $application['host'])
            && strcasecmp($candidate['host'], $application['host']) === 0
            && ($candidate['scheme'] ?? null) === ($application['scheme'] ?? null)
            && (int) ($candidate['port'] ?? 0) === (int) ($application['port'] ?? 0);

        return $isRelative || $isSameOrigin ? $intendedUrl : $dashboardUrl;
    }

    private function validateTurnstile(Request $request): void
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(10)
                ->post(
                    'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                    [
                        'secret' => config('services.turnstile.secret_key'),
                        'response' => $request->input('cf-turnstile-response'),
                        'remoteip' => $request->ip(),
                    ]
                );

            $result = $response->successful()
                ? $response->json()
                : [];
        } catch (\Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Pemeriksaan keamanan sedang bermasalah. Coba lagi sebentar.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validasi hasil Turnstile
        |--------------------------------------------------------------------------
        */

        $turnstileValid = ($result['success'] ?? false) === true;

        if (app()->environment('production')) {
            $turnstileValid =
                $turnstileValid
                && ($result['hostname'] ?? null)
                    === config('services.turnstile.hostname')
                && ($result['action'] ?? null) === 'login';
        }

        if (! $turnstileValid) {
            logger()->warning('Turnstile validation failed', [
                'hostname' => $result['hostname'] ?? null,
                'action' => $result['action'] ?? null,
                'error_codes' => $result['error-codes'] ?? [],
                'ip_address' => $request->ip(),
            ]);

            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Pemeriksaan keamanan belum berhasil. Ulangi sekali lagi.',
            ]);
        }
    }

    public function heartbeat()
    {
        return response()->noContent();
    }

    public function logout(Request $request)
    {
        $expired = $request->input('reason') === 'idle';

        if (! $expired) {
            $data = $request->validate([
                'push_endpoint' => ['nullable', 'string', 'max:4096'],
            ]);
            $endpointHash = filled($data['push_endpoint'] ?? null)
                ? PushSubscription::endpointHash($data['push_endpoint'])
                : $request->session()->get('push.endpoint_hash');

            if (is_string($endpointHash)) {
                $request->user()->pushSubscriptions()
                    ->where('endpoint_hash', $endpointHash)
                    ->delete();
            }
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('login', $expired ? ['expired' => 1] : []);
    }
}
