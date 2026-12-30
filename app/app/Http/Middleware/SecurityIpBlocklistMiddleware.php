<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityControlService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityIpBlocklistMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Vital webhook & health endpoints are ALWAYS bypassed so emergency channels stay reachable
        if ($request->is(
            'api/whatsapp/gowa-webhook',
            'api/telegram/security-webhook',
            'api/health',
            'api/whatsapp/health'
        )) {
            return $next($request);
        }

        $ip = (string) ($request->ip() ?? '');
        if ($ip !== '' && app(SecurityControlService::class)->isIpBlocked($ip)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses IP Anda diblokir sementara oleh sistem keamanan.',
                ], 403);
            }

            return response('Akses IP Anda diblokir sementara oleh sistem keamanan.', 403);
        }

        return $next($request);
    }
}
