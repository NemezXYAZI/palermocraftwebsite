<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'staff' => \App\Http\Middleware\EnsureStaff::class,
            'game.token' => \App\Http\Middleware\GameApiToken::class,
        ]);
        $middleware->web(
            append: [\App\Http\Middleware\LogoutBanned::class],
            // Гостям на публічних сторінках — без сесії, щоб NGINX міг кешувати (App\Support\PublicPageCache)
            replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSessionUnlessPublic::class],
        );

        // www → без www; кеш-заголовки гостьових сторінок (йдуть останніми, після мови й CSRF)
        $middleware->prepend([
            \App\Http\Middleware\RedirectWww::class,
            \App\Http\Middleware\PublicPageCacheHeaders::class,
        ]);
        // HSTS, захист від iframe, nosniff, без версії PHP
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Мова сайту: для всіх запитів (і для сторінок помилок); cookie з кодом мови не шифруємо
        $middleware->append(\App\Http\Middleware\SetLocale::class);
        $middleware->encryptCookies(except: [\App\Support\Locale::COOKIE]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
