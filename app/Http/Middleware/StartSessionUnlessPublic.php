<?php

namespace App\Http\Middleware;

use App\Support\PublicPageCache;
use Closure;
use Illuminate\Session\Middleware\StartSession;

/**
 * Стандартний StartSession, але для гостей на публічних сторінках сесію не відкриваємо:
 * нічого не читаємо й не пишемо в базу і не ставимо кукі. Сторінка отримує порожнє
 * сховище сесії, тож auth() показує гостя, а $errors — порожній список.
 */
class StartSessionUnlessPublic extends StartSession
{
    public function handle($request, Closure $next)
    {
        if ($this->sessionConfigured() && PublicPageCache::eligible($request)) {
            $request->setLaravelSession($this->manager->driver());
            $request->attributes->set(PublicPageCache::ATTRIBUTE, true);

            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
