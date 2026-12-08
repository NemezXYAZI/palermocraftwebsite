<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\StaticCacheHtaccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Заголовки безпеки, переадресація www, кеш гостьових сторінок, Schema.org і кеш статики в .htaccess.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tmp = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.mcsrvstat.us/*' => Http::response(['online' => false])]);
    }

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            foreach (['public/.htaccess', 'storage/framework/htaccess-state.json', 'storage/framework/htaccess.lock'] as $file) {
                @unlink($this->tmp.'/'.$file);
            }
            @rmdir($this->tmp.'/storage/framework');
            @rmdir($this->tmp.'/storage');
            @rmdir($this->tmp.'/public');
            @rmdir($this->tmp);
        }
        parent::tearDown();
    }

    public function test_pages_send_security_headers_and_hide_php(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->assertHeaderMissing('X-Powered-By');

        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_www_redirects_to_bare_domain(): void
    {
        $this->get('http://www.palermocraft.com/world?lang=en')
            ->assertStatus(301)
            ->assertRedirect('https://palermocraft.com/world?lang=en');
    }

    public function test_guest_public_page_has_no_cookies_and_is_cacheable(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies(), 'гість не отримує ні сесії, ні XSRF-кукі');
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('s-maxage=60', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('X-Accel-Expires', '60');

        foreach (['/world', '/guide', '/rules', '/support', '/mods', '/news'] as $page) {
            $this->get($page)->assertOk()->assertHeader('X-Accel-Expires', '60');
        }
    }

    public function test_visitor_with_session_is_not_cached(): void
    {
        $response = $this->withCookie(config('session.cookie'), 'something')->get('/');

        $response->assertOk()->assertHeaderMissing('X-Accel-Expires');
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function test_logged_in_user_is_never_cached(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertOk()->assertHeaderMissing('X-Accel-Expires');
    }

    public function test_login_page_still_uses_session_and_csrf(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertCookie('XSRF-TOKEN')
            ->assertCookie(config('session.cookie'))
            ->assertHeaderMissing('X-Accel-Expires');
    }

    public function test_language_choice_sets_cookie_and_skips_cache(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk()->assertCookie('palermo_lang')->assertHeaderMissing('X-Accel-Expires');
    }

    public function test_home_has_schema_org_markup(): void
    {
        config(['palermo.community.telegram' => 'https://t.me/palermocraft', 'palermo.community.discord' => null]);

        $home = $this->get('/')->assertOk();
        $home->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertSee('"sameAs":["https://t.me/palermocraft"]', false);

        $this->get('/world')->assertOk()->assertDontSee('application/ld+json', false);
    }

    private function fakeSite(string $htaccess): string
    {
        $this->tmp = sys_get_temp_dir().'/pc-htaccess-'.bin2hex(random_bytes(4));
        mkdir($this->tmp.'/public', 0777, true);
        mkdir($this->tmp.'/storage/framework', 0777, true);
        file_put_contents($this->tmp.'/public/.htaccess', $htaccess);
        $this->app->usePublicPath($this->tmp.'/public');
        $this->app->useStoragePath($this->tmp.'/storage');

        return $this->tmp.'/public/.htaccess';
    }

    public function test_static_cache_block_is_added_once_and_keeps_existing_lines(): void
    {
        $cpanel = "# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler application/x-httpd-ea-php84 .php\n# php -- END cPanel-generated handler, do not edit\n";
        $path = $this->fakeSite("<IfModule mod_rewrite.c>\n    RewriteEngine On\n</IfModule>\n".$cpanel);

        $state = StaticCacheHtaccess::ensure(fn () => true);
        $content = file_get_contents($path);

        $this->assertTrue($state['ok']);
        $this->assertTrue(StaticCacheHtaccess::installed($content));
        $this->assertStringStartsWith('# BEGIN PALERMOCRAFT v'.StaticCacheHtaccess::VERSION, $content);
        $this->assertStringContainsString($cpanel, $content, 'рядки cPanel лишаються');
        $this->assertStringContainsString('max-age=31536000, immutable', $content);

        StaticCacheHtaccess::ensure(fn () => $this->fail('повторно файл не перевіряється й не переписується'));
        $this->assertSame($content, file_get_contents($path));
    }

    public function test_static_cache_block_is_rolled_back_when_site_breaks(): void
    {
        $original = "<IfModule mod_rewrite.c>\n    RewriteEngine On\n</IfModule>\n";
        $path = $this->fakeSite($original);

        $state = StaticCacheHtaccess::ensure(fn () => false);

        $this->assertSame($original, file_get_contents($path));
        $this->assertFalse($state['ok']);
        $this->assertSame(StaticCacheHtaccess::VERSION, $state['failed_version']);

        // Цю версію більше не пробуємо
        StaticCacheHtaccess::ensure(fn () => $this->fail('після помилки повторної спроби немає'));
        $this->assertSame($original, file_get_contents($path));
    }

    public function test_static_cache_block_waits_when_self_check_is_impossible(): void
    {
        $original = "RewriteEngine On\n";
        $path = $this->fakeSite($original);

        $state = StaticCacheHtaccess::ensure(fn () => null);

        $this->assertSame($original, file_get_contents($path));
        $this->assertGreaterThan(time(), $state['retry_at']);
        $this->assertArrayNotHasKey('failed_version', $state);
    }
}
