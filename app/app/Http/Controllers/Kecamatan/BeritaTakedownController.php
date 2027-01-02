<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\SocialMedia\WithdrawSocialContentAction;
use App\Http\Controllers\Controller;
use App\Models\Berita;
use App\Models\NewsDistributionLog;
use Illuminate\Http\Request;

/**
 * Controller tipis untuk Takedown / Penarikan postingan medsos Berita.
 */
class BeritaTakedownController extends Controller
{
    public function withdraw(Request $request, int $id, WithdrawSocialContentAction $action)
    {
        $berita = Berita::findOrFail($id);
        $this->authorize('update', $berita);

        $validated = $request->validate([
            'reason' => 'nullable|string|max:250',
            'unpublish_web' => 'nullable|boolean',
        ]);

        $actor = (string) ($request->user()?->nama_lengkap ?: $request->user()?->username ?: 'Admin');
        $res = $action->withdrawBerita(
            $berita,
            $actor,
            (string) ($validated['reason'] ?? ''),
            $request->user()?->id,
            $request->boolean('unpublish_web')
        );

        $parts = [];
        if (! empty($res['auto_deleted'])) {
            $parts[] = 'Dihapus otomatis: '.implode(', ', $res['auto_deleted']);
        }
        if (! empty($res['manual_required'])) {
            $parts[] = 'Perlu hapus manual: '.implode(', ', array_column($res['manual_required'], 'platform'));
        }
        if (! empty($res['cancelled'])) {
            $parts[] = 'Dibatalkan dari antrean: '.count($res['cancelled']);
        }

        $summary = empty($parts) ? 'Tidak ada postingan medsos aktif yang perlu ditarik.' : implode(' · ', $parts);

        return back()->with('success', "Penarikan medsos diproses. {$summary}");
    }

    public function confirmManual(Request $request, int $logId, WithdrawSocialContentAction $action)
    {
        $log = NewsDistributionLog::with('berita')->findOrFail($logId);
        if ($log->berita) {
            $this->authorize('update', $log->berita);
        }

        $actor = (string) ($request->user()?->nama_lengkap ?: $request->user()?->username ?: 'Admin');
        $action->confirmManualBeritaLog($log, $actor, $request->user()?->id);

        return back()->with('success', "Status hapus manual untuk {$log->target_name_snapshot} telah dikonfirmasi.");
    }
}
