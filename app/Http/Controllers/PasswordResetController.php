<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Email belum diisi.',
            'email.email' => 'Penulisan emailnya belum benar.',
        ]);

        try {
            $status = Password::sendResetLink(
                $request->only('email')
            );
        } catch (\Throwable $e) {
            // Umumnya terjadi ketika server email (SMTP) tidak bisa dihubungi.
            report($e);

            return back()
                ->withInput($request->only('email'))
                ->with('error', 'Emailnya belum bisa dikirim. Coba lagi nanti, atau minta bantuan admin sekolah.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withInput($request->only('email'))
                ->with('error', 'Tautannya baru saja diminta. Cek email Anda dulu, atau coba lagi sebentar.');
        }

        return back()->with('success', 'Kalau email itu terdaftar, tautannya akan masuk sebentar lagi. Cek juga folder spam.');
    }

    public function showResetForm(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rule()],
        ], [
            'email.required' => 'Email belum diisi.',
            'password.required' => 'Kata sandi baru belum diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Kedua kata sandi baru tidak sama.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()
                ->route('login')
                ->with('success', 'Kata sandi sudah diganti. Silakan masuk pakai yang baru.');
        }

        return back()->with('error', 'Tautan ini sudah tidak berlaku. Minta yang baru.');
    }
}
