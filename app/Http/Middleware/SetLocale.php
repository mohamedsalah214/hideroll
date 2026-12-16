<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the interface language: the visitor's choice (session or cookie),
 * otherwise APP_LOCALE. Runs on every web request, Livewire updates included.
 */
class SetLocale
{
    public const COOKIE = 'hideroll_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('hideroll.locales'));
        $locale = $request->hasSession() ? $request->session()->get('locale') : null;
        $locale ??= $request->cookie(self::COOKIE);

        if (! in_array($locale, $supported, true)) {
            $locale = in_array(config('app.locale'), $supported, true) ? config('app.locale') : 'en';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
