<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out an account the admin disabled, on its next request, whether
 * it came back with its session or with a "remember me" cookie.
 */
class SignOutDisabledUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDisabled()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401, __('This account is disabled.'));
            }

            return redirect()->route('login');
        }

        return $next($request);
    }
}
