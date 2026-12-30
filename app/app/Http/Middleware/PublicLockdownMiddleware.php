<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityControlService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicLockdownMiddleware
{
    /**
     * Explicit allowlist of anonymous public POST routes frozen during MODE DARURAT PUBLIK.
     * Vital routes (tracking, webhooks, berita, admin/kecamatan/desa, /s/*, /go/umkm/*) stay alive 100%.
     */
    public const LOCKED_ROUTE_NAMES = [
        'apply.store',
        'apply.node.store',
        'public.service.submit',
        'public.visitor.store',
        'economy.store',
        'umkm_rakyat.store',
        'api.web-chat.ask',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) ($request->route()?->getName() ?? '');

        if (
            $request->isMethod('POST')
            && in_array($routeName, self::LOCKED_ROUTE_NAMES, true)
            && app(SecurityControlService::class)->isPublicLockdownActive()
        ) {
            $message = 'Formulir pengajuan publik sedang ditutup sementara untuk pengamanan sistem. Layanan informasi dan pelacakan berkas tetap dapat diakses.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 503);
            }

            return response($message, 503);
        }

        return $next($request);
    }
}
