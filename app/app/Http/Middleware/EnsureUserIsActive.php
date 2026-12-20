<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Immediately terminate active sessions of deactivated users on their next request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && strtolower((string) ($user->status ?? 'aktif')) !== 'aktif') {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Akun Anda telah dinonaktifkan oleh administrator.'], 403);
                }

                return redirect()->route('login')
                    ->withErrors(['username' => 'Akun Anda telah dinonaktifkan oleh administrator.']);
            }
        }

        return $next($request);
    }
}
