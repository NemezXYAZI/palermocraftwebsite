<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Публічні сторінки для гостей — без сесії, тож їх може кешувати NGINX хостингу.
 *
 * Раніше кожен відвідувач головної отримував сесію (рядок у таблиці sessions) і XSRF-кукі,
 * а сторінка йшла з Cache-Control: private — і NGINX нічого не кешував.
 * Тепер гість без кукі сесії отримує ту саму сторінку без сесії й без кукі,
 * а NGINX тримає її 60 секунд (X-Accel-Expires). Браузер щоразу перепитує (max-age=0),
 * тому після входу людина одразу бачить свою шапку.
 * Щойно у людини є кукі сесії або «запам'ятати мене» — усе працює як раніше.
 */
final class PublicPageCache
{
    /** Сторінки, однакові для всіх гостей. Логін, реєстрація, профіль і адмінка сюди не входять. */
    public const ROUTES = [
        'home', 'world', 'guide', 'rules', 'support', 'mods',
        'news.index', 'news.show', 'sitemap',
    ];

    public const ATTRIBUTE = 'palermo.public_cache';

    /** Скільки секунд NGINX тримає сторінку для гостей. */
    public const SECONDS = 60;

    public static function eligible(Request $request): bool
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return false;
        }
        $name = $request->route()?->getName();
        if ($name === null || ! in_array($name, self::ROUTES, true)) {
            return false;
        }
        if ($request->cookies->has((string) config('session.cookie'))) {
            return false;
        }
        foreach (array_keys($request->cookies->all()) as $cookie) {
            if (str_starts_with((string) $cookie, 'remember_')) {
                return false;
            }
        }

        return true;
    }
}
