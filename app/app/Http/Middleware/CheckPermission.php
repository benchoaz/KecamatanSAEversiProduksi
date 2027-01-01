<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Legacy coarse section permissions mapped to their granular navigation menu permissions.
     *
     * @var array<string, array<int, string>>
     */
    public const SECTION_PERMISSION_MAP = [
        'view_seksi_pelayanan' => [
            'view_inbox',
            'view_inbox_pelayanan',
            'view_inbox_ekonomi',
            'view_pengaduan',
            'view_layanan',
            'view_faq',
            'view_visitor',
            'view_statistics',
            'view_feedback',
            'view_pelayanan_settings',
        ],
        'view_seksi_pemerintahan' => [
            'view_pemerintahan',
            'view_pemerintahan_index',
            'view_master_desa',
        ],
        'view_seksi_ekbang' => [
            'view_pembangunan',
            'view_pembangunan_index',
            'view_ssh',
            'view_sbu',
            'view_pencairan_dd',
            'view_umkm',
        ],
        'view_seksi_kesra' => [
            'view_kesra',
        ],
        'view_seksi_trantibum' => [
            'view_trantibum',
            'view_trantibum_index',
            'view_trantibum_kejadian',
            'view_trantibum_relawan',
        ],
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        $userRole = $user && $user->role ? $user->role->name : 'NULL';

        // NUCLEAR BYPASS: Always allow the core 'admin' user or anyone with the super_admin_kabupaten role
        if ($user && ($user->username === 'admin' || $userRole === 'super_admin_kabupaten' || $userRole === 'Super Admin')) {
            return $next($request);
        }

        if (auth()->guest()) {
            return $this->deny($request);
        }

        $candidates = $this->expandPermissions($permission);
        foreach ($candidates as $candidate) {
            if ($user->can($candidate)) {
                return $next($request);
            }
        }

        return $this->deny($request);
    }

    /**
     * Split pipe-delimited permissions and expand standalone legacy section permissions.
     *
     * When a route explicitly lists pipe-delimited granular alternatives (e.g.
     * `view_pengaduan|view_seksi_pelayanan`), do NOT expand the legacy section token
     * into sibling permissions, otherwise holding `view_inbox` would grant `view_pengaduan`.
     *
     * @return array<int, string>
     */
    private function expandPermissions(string $permission): array
    {
        $tokens = array_values(array_filter(array_map('trim', explode('|', $permission))));

        if (count($tokens) === 1 && isset(self::SECTION_PERMISSION_MAP[$tokens[0]])) {
            return array_values(array_unique(array_merge(
                [$tokens[0]],
                self::SECTION_PERMISSION_MAP[$tokens[0]]
            )));
        }

        return array_values(array_unique($tokens));
    }

    private function deny(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthorized access.'], 403);
        }

        abort(403, 'Anda tidak memiliki hak akses untuk halaman ini.');
    }
}
