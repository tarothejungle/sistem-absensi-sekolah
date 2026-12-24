<?php

namespace Tests\Unit;

use Tests\TestCase;

class PwaAssetTest extends TestCase
{
    public function test_manifest_declares_installable_app_metadata(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('/login', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#1b53bd', $manifest['theme_color']);
        $this->assertContains([
            'src' => '/icons/icon-192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ], $manifest['icons']);
        $this->assertStringContainsString(
            "asset('manifest.webmanifest')",
            (string) file_get_contents(resource_path('views/partials/pwa-head.blade.php'))
        );
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/badge-96.png'));
        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));

        foreach (['partials/head.blade.php', 'report/preview_pdf.blade.php'] as $view) {
            $this->assertStringContainsString("@include('partials.pwa-head')", (string) file_get_contents(resource_path('views/'.$view)));
        }
        foreach (['auth/login', 'auth/forgot-password', 'auth/reset-password', 'errors/419'] as $view) {
            $this->assertStringContainsString("@extends('layouts.guest')", (string) file_get_contents(resource_path('views/'.$view.'.blade.php')));
        }
    }

    public function test_service_worker_does_not_cache_mutating_requests(): void
    {
        $serviceWorker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("request.method !== 'GET'", $serviceWorker);
        $this->assertStringContainsString("request.mode === 'navigate'", $serviceWorker);
        $this->assertStringContainsString("self.addEventListener('push'", $serviceWorker);
        $this->assertStringContainsString("self.addEventListener('notificationclick'", $serviceWorker);
        $this->assertStringContainsString('candidate.origin === self.location.origin', $serviceWorker);
        $this->assertStringContainsString('clients.openWindow(target.href)', $serviceWorker);
        $this->assertStringContainsString("const VERSION = 'pwa-v16'", $serviceWorker);
        $this->assertStringContainsString('isCriticalBiometricRequest', $serviceWorker);
        $this->assertStringContainsString('networkFirst', $serviceWorker);
        $this->assertStringContainsString("'/manifest.webmanifest'", $serviceWorker);

        $pwaScript = (string) file_get_contents(public_path('js/pwa.js'));
        $this->assertStringContainsString('syncSubscription', $pwaScript);
        $this->assertStringContainsString('Notification.requestPermission()', $pwaScript);
        $this->assertStringContainsString('registration.pushManager.subscribe', $pwaScript);
        $this->assertStringContainsString('return endpoint', $pwaScript);
        $this->assertStringContainsString("Notification.permission === 'denied'", $pwaScript);
        $this->assertStringContainsString('syncPermissionBanner(true)', $pwaScript);
        $this->assertStringContainsString('data-pwa-permission-banner', (string) file_get_contents(resource_path('views/partials/pwa-body.blade.php')));
        $this->assertStringContainsString('pengaturan browser', (string) file_get_contents(resource_path('views/partials/pwa-body.blade.php')));
        $pwaBody = (string) file_get_contents(resource_path('views/partials/pwa-body.blade.php'));
        $this->assertStringContainsString("asset('sw.js').'?v=16'", $pwaBody);
        $this->assertStringContainsString("asset('js/pwa.js') }}?v=11", $pwaBody);
        $this->assertStringContainsString("method: 'POST'", $pwaScript);
        $this->assertStringContainsString("'X-CSRF-TOKEN': csrfToken", $pwaScript);
        $this->assertStringContainsString("window.addEventListener('pageshow'", $pwaScript);
        $this->assertStringContainsString('navigator.serviceWorker.getRegistrations()', $pwaScript);
        $this->assertStringContainsString('registration.unregister()', $pwaScript);
        $this->assertStringContainsString('display-mode: standalone', $pwaScript);
        $this->assertStringContainsString('Pasang aplikasi', $pwaScript);
        $this->assertStringContainsString('if (!buttons.length) return;', $pwaScript);
        $this->assertStringNotContainsString('Cara memasang aplikasi', $pwaScript);
        $this->assertStringNotContainsString('Buka menu browser lalu pilih Instal aplikasi', $pwaScript);
        $this->assertStringContainsString('button.hidden = !config.enabled || installed || !deferredInstallPrompt', $pwaScript);
        $this->assertStringContainsString('deferredInstallPrompt.prompt()', $pwaScript);
        $this->assertStringContainsString("window.addEventListener('appinstalled'", $pwaScript);
        $this->assertStringContainsString("window.localStorage.setItem(installedStorageKey, 'true')", $pwaScript);

        $dashboardNavigation = (string) file_get_contents(public_path('js/dashboard-navigation.js'));
        $this->assertStringContainsString('history.pushState(null, null, location.href)', $dashboardNavigation);
        $this->assertStringContainsString('history.pushState(null, null, dashboardUrl)', $dashboardNavigation);
        $this->assertStringContainsString("window.addEventListener('popstate'", $dashboardNavigation);
        $this->assertStringContainsString("matchMedia('(display-mode: standalone)')", $dashboardNavigation);
        $this->assertStringContainsString("logoutForm.dataset.logoutConfirmed = 'true'", $dashboardNavigation);
        $this->assertStringContainsString('logoutForm.submit()', $dashboardNavigation);
        $this->assertStringContainsString('id="pwaExitDialog"', (string) file_get_contents(resource_path('views/partials/pwa-exit.blade.php')));
        foreach (['dashboard/index', 'attendance/index'] as $view) {
            $this->assertStringContainsString("@include('partials.pwa-exit')", (string) file_get_contents(resource_path('views/'.$view.'.blade.php')));
        }
        $this->assertStringContainsString('[hidden] { display: none !important; }', (string) file_get_contents(public_path('css/app.css')));
    }
}
