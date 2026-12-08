<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Заголовки безпеки для всіх сторінок і відповідей API.
 *
 * - HSTS: браузер рік ходить на сайт лише по https (по http браузери цей заголовок ігнорують).
 * - Сторінки не вбудовуються в чужі iframe (захист від clickjacking).
 * - Браузер не вгадує тип файлу (nosniff), чужим сайтам іде лише домен у Referer.
 * - Камера, мікрофон, геолокація й оплата сайту не потрібні — вимкнені.
 * - Версію PHP (X-Powered-By) не показуємо.
 *
 * Статичні файли й update.php отримують ті самі заголовки з public/.htaccess та самого update.php.
 */
class SecurityHeaders
{
    public const HEADERS = [
        'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // PHP додає X-Powered-By сам, поза Laravel; прибираємо його до відправки заголовків
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
