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

            if ($user && $user->force_logout_at !== null) {
                $loginAt = $request->hasSession() ? (int) $request->session()->get('login_at', 0) : 0;
                if ($loginAt < $user->force_logout_at->timestamp) {
                    Auth::logout();
                    if ($request->hasSession()) {
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();
                    }

                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'Sesi Anda telah diputus oleh administrator keamanan. Silakan login kembali.'], 401);
                    }

                    return redirect()->route('login')
                        ->withErrors(['username' => 'Sesi Anda telah diputus oleh administrator keamanan. Silakan login kembali.']);
                }
            }

            if ($user && (bool) ($user->must_change_password ?? false)) {
                $allowedRoutes = [
                    'password.force-change.show',
                    'password.force-change.update',
                    'logout',
                    'hub.logout',
                    'filament.admin.auth.logout',
                    'filament.desa.auth.logout',
                ];

                if (! $request->routeIs($allowedRoutes)) {
                    if ($request->expectsJson()) {
                        return response()->json([
                            'message' => 'Anda wajib mengganti password sementara sebelum melanjutkan.',
                            'redirect' => route('password.force-change.show'),
                        ], 403);
                    }

                    return redirect()->route('password.force-change.show')
                        ->with('warning', 'Demi keamanan akun, silakan buat password baru sebelum melanjutkan.');
                }
            }
        }

        return $next($request);
    }
}
