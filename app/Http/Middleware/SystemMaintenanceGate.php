<?php

namespace App\Http\Middleware;

use App\Services\SystemMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SystemMaintenanceGate
{
    public function __construct(private readonly SystemMaintenance $maintenance) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Halaman masuk tetap terbuka supaya super admin bisa mengakhiri maintenance.
        if ($request->routeIs('login', 'login.process', 'logout', 'password.*')
            || ! ($maintenance = $this->maintenance->current())) {
            return $next($request);
        }

        $user = $request->user();
        if ($user?->role === 'super_admin' && $user->status === 'aktif') {
            return $next($request);
        }

        $response = $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => 'Aplikasi sedang maintenance. Coba lagi nanti.'], 503)
            : response()->view('errors.maintenance', compact('maintenance'), 503);

        return $response->withHeaders(['Retry-After' => '300', 'Cache-Control' => 'no-store, private']);
    }
}
