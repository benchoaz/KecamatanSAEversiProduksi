<?php

namespace App\Http\Middleware;

use App\Models\Umkm;
use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bind UMKM Seller Centre routes (`/{token}/manage/*`) to an authenticated Portal Warga
 * session (or authorized Kecamatan staff) and attach strict anti-leak HTTP headers.
 */
class EnsureUmkmSellerAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->route('token', '');
        $umkm = $token !== '' ? Umkm::where('manage_token', $token)->first() : null;

        if (! $umkm) {
            abort(404);
        }

        $user = auth()->user();
        $isStaff = $user && (
            $user->isCoreSuperAdmin()
            || $user->isOperatorKecamatan()
            || $user->hasRole('umkm_admin')
        );

        $sessionPhone = PhoneNormalizer::toIndonesian((string) session('warga_phone', ''));
        $ownerPhone = PhoneNormalizer::toIndonesian((string) ($umkm->no_wa ?? ''));
        $isOwner = $sessionPhone !== ''
            && strlen($sessionPhone) >= 9
            && $ownerPhone !== ''
            && hash_equals($ownerPhone, $sessionPhone);

        if (! $isStaff && ! $isOwner) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi Portal Warga berakhir atau tidak cocok. Silakan masuk ulang melalui Portal Warga.',
                ], 403);
            }

            return redirect()->route('portal_warga.login')->with(
                'error',
                'Untuk keamanan, silakan masuk terlebih dahulu melalui Portal Warga menggunakan nomor WhatsApp pemilik UMKM.'
            );
        }

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
