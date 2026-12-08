<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * www.palermocraft.com → palermocraft.com (301), щоб у сайту була одна адреса
 * і Google не бачив дві копії сторінок.
 */
class RedirectWww
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        if (str_starts_with(strtolower($host), 'www.') && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return redirect()->away('https://'.substr($host, 4).$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
