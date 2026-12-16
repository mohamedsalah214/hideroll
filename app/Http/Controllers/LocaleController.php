<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('hideroll.locales')), 404);

        $request->session()->put('locale', $locale);

        return redirect()->back(fallback: route('photos'))
            ->withCookie(cookie()->forever(SetLocale::COOKIE, $locale));
    }
}
