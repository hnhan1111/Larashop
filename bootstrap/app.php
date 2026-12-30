<?php

use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::post('/payments/sepay/webhook', [\App\Http\Controllers\BankController::class, 'receive'])
                ->middleware('throttle:300,1')->name('sepay.webhook');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => ActiveAccount::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        // Khi chạy sau reverse proxy (Docker/nginx/Cloudflare) đặt TRUSTED_PROXIES, ví dụ "*" hoặc dải IP, cách nhau bằng dấu phẩy.
        $proxies = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))));
        $middleware->trustProxies(
            at: $proxies === ['*'] ? '*' : $proxies,
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['gemini_key']);
    })
    ->create();