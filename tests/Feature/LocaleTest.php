<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_switching_to_arabic_flips_the_layout(): void
    {
        $this->get('/locale/ar')->assertRedirect()->assertCookie(SetLocale::COOKIE, 'ar');

        $this->withCookie(SetLocale::COOKIE, 'ar')->get('/login')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('Sign in', [], 'ar'))
            ->assertSee('English');
    }

    public function test_every_page_renders_in_both_languages(): void
    {
        $user = User::factory()->admin()->create();

        foreach (['en', 'ar'] as $locale) {
            foreach (['/', '/albums', '/favorites', '/trash', '/map', '/codes', '/settings', '/admin/users'] as $page) {
                $this->withCookie(SetLocale::COOKIE, $locale)->actingAs($user)->get($page)->assertOk();
            }
        }
    }

    public function test_the_arabic_file_has_every_string_the_app_uses(): void
    {
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true);
        $missing = [];

        foreach ([...glob(resource_path('views/**/*.blade.php')), ...glob(resource_path('views/*/*/*.blade.php')), ...glob(app_path('*/*/*.php'))] as $file) {
            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($file), $matches);
            foreach ($matches[1] as $key) {
                $key = stripslashes($key);
                if (! isset($ar[$key])) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }
}
