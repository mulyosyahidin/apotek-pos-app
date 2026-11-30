<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out a user whose account was deactivated by an admin while they
 * still had an active session (or a "remember me" cookie).
 */
class EnsureUserIsActive
{
    public const INACTIVE_MESSAGE = 'Akun Anda telah dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, self::INACTIVE_MESSAGE);
            }

            return redirect()->route('login')->withErrors([
                'email' => self::INACTIVE_MESSAGE,
            ]);
        }

        return $next($request);
    }
}
