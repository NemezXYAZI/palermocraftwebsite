<?php

namespace App\Http\Middleware;

use App\Support\PublicPageCache;
use App\Support\StaticCacheHtaccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Глобальний middleware, що працює вже після групи web:
 *  - гостьовим публічним сторінкам прибирає XSRF-кукі й ставить заголовки кешу для NGINX;
 *  - після відповіді один раз дописує в public/.htaccess кешування статики (див. StaticCacheHtaccess).
 */
class PublicPageCacheHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Страховка: залогіненому користувачу кешованої сторінки не віддаємо ніколи
        if (! $request->attributes->get(PublicPageCache::ATTRIBUTE) || auth()->check()) {
            return $response;
        }

        // CSRF-мідлвар ставить XSRF-TOKEN на кожну відповідь; гостьовій сторінці без форм він не потрібен
        $response->headers->removeCookie('XSRF-TOKEN');
        $response->headers->removeCookie((string) config('session.cookie'));

        // Будь-яке інше кукі (наприклад, вибір мови через ?lang=) — і сторінка вже особиста, не кешуємо
        if ($response->getStatusCode() === 200 && $response->headers->getCookies() === []) {
            $response->headers->set('Cache-Control', 'public, max-age=0, s-maxage='.PublicPageCache::SECONDS.', must-revalidate');
            $response->headers->set('X-Accel-Expires', (string) PublicPageCache::SECONDS);
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        // .htaccess читає лише Apache; локальний `php artisan serve` (cli-server) його не чіпає
        if (app()->runningUnitTests() || app()->runningInConsole() || PHP_SAPI === 'cli-server') {
            return;
        }
        StaticCacheHtaccess::ensure();
    }
}
