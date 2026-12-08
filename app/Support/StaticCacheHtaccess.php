<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Кешування CSS, JS, шрифтів і картинок у браузері.
 *
 * Статичні файли віддає сам вебсервер, повз Laravel, тож заголовки для них можна задати лише
 * в public/.htaccess. А update.php цей файл навмисно не перезаписує (там бувають рядки cPanel).
 * Тому сайт сам дописує свій блок між «# BEGIN PALERMOCRAFT» і «# END PALERMOCRAFT»,
 * решту файлу не чіпає, і одразу перевіряє себе запитом до власного CSS.
 * Якщо сайт після цього відповідає помилкою — повертає старий .htaccess і більше не пробує цю версію.
 * Якщо до себе не достукався (немає https, мережа) — повертає старий і пробує знову через 10 хвилин.
 */
final class StaticCacheHtaccess
{
    public const VERSION = 1;

    private const BEGIN = '# BEGIN PALERMOCRAFT';

    private const END = '# END PALERMOCRAFT';

    public static function block(): string
    {
        return self::BEGIN.' v'.self::VERSION." (блок веде сайт сам, не редагуй між цими рядками)\n"
            ."<IfModule mod_rewrite.c>\n"
            ."    RewriteEngine On\n"
            ."    # CSS і JS з ?v=хеш у посиланні змінюють адресу при кожному оновленні — їх можна кешувати на рік\n"
            ."    RewriteCond %{QUERY_STRING} (^|&)v=\n"
            ."    RewriteRule \\.(css|js)$ - [E=PC_IMMUTABLE:1]\n"
            ."</IfModule>\n"
            ."<IfModule mod_headers.c>\n"
            ."    Header unset X-Powered-By\n"
            ."    Header always unset X-Powered-By\n"
            ."    <FilesMatch \"\\.(css|js|woff2|svg|png|jpe?g|webp|gif|ico)$\">\n"
            ."        Header set X-Content-Type-Options \"nosniff\"\n"
            ."        Header set Cache-Control \"public, max-age=604800\"\n"
            ."        Header set Cache-Control \"public, max-age=31536000, immutable\" env=PC_IMMUTABLE\n"
            ."        Header set Cache-Control \"public, max-age=31536000, immutable\" env=REDIRECT_PC_IMMUTABLE\n"
            ."    </FilesMatch>\n"
            ."</IfModule>\n"
            .self::END."\n";
    }

    public static function path(): string
    {
        return public_path('.htaccess');
    }

    private static function stateFile(): string
    {
        return storage_path('framework/htaccess-state.json');
    }

    public static function state(): array
    {
        $data = json_decode((string) @file_get_contents(self::stateFile()), true);

        return is_array($data) ? $data : [];
    }

    private static function saveState(array $state): void
    {
        @file_put_contents(self::stateFile(), json_encode($state + ['at' => time()]), LOCK_EX);
    }

    public static function installed(?string $content = null): bool
    {
        $content ??= (string) @file_get_contents(self::path());

        return str_contains($content, self::BEGIN.' v'.self::VERSION.' ');
    }

    /** Прибирає наш блок будь-якої версії, решту файлу лишає як є. */
    public static function strip(string $content): string
    {
        return (string) preg_replace('~^# BEGIN PALERMOCRAFT\b.*?^# END PALERMOCRAFT[^\n]*(\n|$)~ms', '', $content);
    }

    /**
     * Дописує блок, якщо його ще немає. Дешево на кожному запиті: лише читає файл.
     *
     * @param  callable|null  $selfTest  для тестів; повертає true (усе добре), false (помилка) або null (не вдалося перевірити)
     */
    public static function ensure(?callable $selfTest = null): array
    {
        $path = self::path();
        $current = (string) @file_get_contents($path);
        if ($current === '' || self::installed($current)) {
            return self::state();
        }

        $state = self::state();
        if ((int) ($state['failed_version'] ?? 0) === self::VERSION) {
            return $state;
        }
        if (! empty($state['retry_at']) && time() < (int) $state['retry_at']) {
            return $state;
        }
        if (! is_writable($path)) {
            return $state;
        }

        $lock = @fopen(storage_path('framework/htaccess.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return $state;
        }

        try {
            $current = (string) @file_get_contents($path);
            if (self::installed($current)) {
                return self::state();
            }

            $new = self::block()."\n".ltrim(self::strip($current));
            if (@file_put_contents($path, $new, LOCK_EX) === false) {
                self::saveState(['ok' => false, 'note' => 'не вдалося записати public/.htaccess']);

                return self::state();
            }

            $result = ($selfTest ?? [self::class, 'selfTest'])();
            if ($result === true) {
                self::saveState(['ok' => true, 'version' => self::VERSION]);
            } else {
                @file_put_contents($path, $current, LOCK_EX);
                self::saveState($result === false
                    ? ['ok' => false, 'failed_version' => self::VERSION, 'note' => 'після запису сайт відповів помилкою — старий .htaccess повернуто']
                    : ['ok' => false, 'retry_at' => time() + 600, 'note' => 'не вдалося перевірити сайт — старий .htaccess повернуто, спробую знову через 10 хв']);
            }

            return self::state();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Запит до власного CSS без переходу за переадресаціями: 200/304 — добре, інше — помилка. */
    public static function selfTest(): ?bool
    {
        $base = rtrim((string) config('app.url'), '/');
        if (! str_starts_with($base, 'http')) {
            return null;
        }

        try {
            $response = Http::timeout(6)->withoutRedirecting()
                ->get($base.'/css/palermo.css', ['pc-selftest' => time()]);
        } catch (Throwable) {
            return null;
        }

        return in_array($response->status(), [200, 304], true);
    }
}
