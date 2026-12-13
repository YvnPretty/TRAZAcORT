<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceLatestSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = $request->user()?->active_login_hash;
        $login = $request->session()->get('active_login');

        if ($hash === null || (is_string($login) && hash_equals($hash, hash('sha256', $login)))) {
            return $next($request);
        }

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Tu sesión se cerró porque iniciaste en otro dispositivo.',
            'code' => 'SESSION_REPLACED',
            'csrf' => $request->session()->token(),
        ], 401)->header('Cache-Control', 'no-store');
    }
}
