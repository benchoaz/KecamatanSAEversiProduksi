<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastClick;
use App\Models\UmkmProduct;
use App\Services\UmkmBlastingService;
use App\Services\UmkmMarketingAiService;
use Illuminate\Http\Request;

class UmkmBlastingController extends Controller
{
    public function index(UmkmBlastingService $blastingService)
    {
        $profile = AppProfile::first();
        $candidates = $blastingService->getFairRotationCandidates(10);
        $allUmkms = Umkm::where('status', Umkm::STATUS_AKTIF)->orderBy('nama_usaha')->get();
        $campaigns = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])
            ->withCount([
                'clicks as view_clicks_count' => fn ($q) => $q->where('event_type', 'view_product'),
                'clicks as wa_clicks_count' => fn ($q) => $q->where('event_type', 'click_whatsapp'),
            ])
            ->latest()
            ->paginate(12);

        $stats = [
            'ready_queue' => $candidates->count(),
            'published_month' => UmkmBlastCampaign::where('status', 'published')->whereMonth('updated_at', now()->month)->count(),
            'total_views' => UmkmBlastClick::where('event_type', 'view_product')->count(),
            'total_wa_clicks' => UmkmBlastClick::where('event_type', 'click_whatsapp')->count(),
        ];

        $platformClicks = UmkmBlastClick::selectRaw('source_platform, event_type, COUNT(*) as total')
            ->groupBy('source_platform', 'event_type')
            ->get();

        return view('kecamatan.layanan.umkm.blasting', compact(
            'profile',
            'candidates',
            'allUmkms',
            'campaigns',
            'stats',
            'platformClicks'
        ));
    }

    public function generate(Request $request, UmkmBlastingService $blastingService)
    {
        $validated = $request->validate([
            'umkm_id' => 'nullable|string|exists:umkm,id',
            'platforms' => 'nullable|array',
            'platforms.*' => 'in:facebook,instagram,tiktok,whatsapp_group',
        ]);

        if (! empty($validated['umkm_id'])) {
            $umkm = Umkm::findOrFail($validated['umkm_id']);
        } else {
            $umkm = $blastingService->getFairRotationCandidates(1)->first()
                ?? Umkm::where('status', Umkm::STATUS_AKTIF)->orderBy('last_blasted_at')->first();
        }

        if (! $umkm) {
            return redirect()->back()->with('error', 'Tidak ada UMKM aktif yang siap dibuatkan kampanye.');
        }

        $platforms = ! empty($validated['platforms']) ? $validated['platforms'] : ['facebook', 'instagram', 'tiktok'];
        $campaign = $blastingService->createDraftCampaign($umkm, null, $platforms);

        return redirect()->route('kecamatan.umkm.blasting.index')
            ->with('success', "Draf kampanye & poster 1:1 / 9:16 untuk \"{$campaign->title}\" berhasil dibuat (sumber copy: {$campaign->ai_source}).");
    }

    public function update(Request $request, int $id)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $validated = $request->validate([
            'caption_facebook' => 'nullable|string|max:3000',
            'caption_instagram' => 'nullable|string|max:2200',
            'caption_tiktok' => 'nullable|string|max:1000',
            'caption_whatsapp' => 'nullable|string|max:2000',
            'tiktok_video_script' => 'nullable|string|max:2000',
            'scheduled_at' => 'nullable|date',
        ]);

        $campaign->update([
            'captions' => [
                'facebook' => $validated['caption_facebook'] ?? '',
                'instagram' => $validated['caption_instagram'] ?? '',
                'tiktok' => $validated['caption_tiktok'] ?? '',
                'whatsapp' => $validated['caption_whatsapp'] ?? '',
            ],
            'tiktok_video_script' => $validated['tiktok_video_script'] ?? '',
            'scheduled_at' => $validated['scheduled_at'] ?: null,
            'status' => $validated['scheduled_at'] ? 'scheduled' : $campaign->status,
        ]);

        return redirect()->back()->with('success', "Perubahan caption & jadwal untuk \"{$campaign->title}\" disimpan.");
    }

    public function regenerate(int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $blastingService->regenerateCampaign($campaign);

        return redirect()->back()->with('success', "Poster & caption AI untuk \"{$campaign->title}\" berhasil dibuat ulang.");
    }

    public function sendWaPack(Request $request, int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $res = $blastingService->sendManualPackToAdminWa($campaign, $request->input('phone'));

        return redirect()->back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function markPublished(Request $request, int $id, UmkmBlastingService $blastingService)
    {
        $request->validate(['permalink_url' => 'nullable|url|max:500']);
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $blastingService->markPublished($campaign, $request->input('permalink_url'));

        return redirect()->back()->with('success', "Kampanye \"{$campaign->title}\" ditandai sudah tayang.");
    }

    public function updateSettings(Request $request, UmkmMarketingAiService $aiService)
    {
        $validated = $request->validate([
            'umkm_ai_provider' => 'required|in:gemini,openai,deepseek',
            'umkm_ai_key' => 'nullable|string|max:255',
            'umkm_blast_cooldown_days' => 'required|integer|min:1|max:60',
            'umkm_blast_admin_wa' => 'nullable|string|max:25',
        ]);

        $profile = AppProfile::first();
        if (! $profile) {
            return redirect()->back()->with('error', 'Profil aplikasi belum tersedia.');
        }

        if ($request->filled('umkm_ai_key')) {
            try {
                $aiService->assertIsolatedUmkmAiKey((string) $request->input('umkm_ai_key'), $profile);
            } catch (\RuntimeException $e) {
                return redirect()->back()->withErrors(['umkm_ai_key' => $e->getMessage()]);
            }
        }

        $data = [
            'umkm_ai_provider' => $validated['umkm_ai_provider'],
            'is_umkm_ai_active' => $request->has('is_umkm_ai_active'),
            'umkm_blast_cooldown_days' => $validated['umkm_blast_cooldown_days'],
            'umkm_blast_admin_wa' => $validated['umkm_blast_admin_wa'] ?: null,
        ];
        if ($request->filled('umkm_ai_key')) {
            $data['umkm_ai_key'] = trim((string) $request->input('umkm_ai_key'));
        }

        $profile->update($data);
        app(\App\Services\ApplicationProfileService::class)->clearCache();

        return redirect()->back()->with('success', 'Pengaturan AI Promosi UMKM khusus & rotasi berhasil disimpan.');
    }

    public function destroy(int $id, UmkmBlastingService $blastingService)
    {
        $campaign = UmkmBlastCampaign::findOrFail($id);
        $title = $campaign->title;
        $blastingService->deleteCampaign($campaign);

        return redirect()->back()->with('success', "Kampanye \"{$title}\" beserta file posternya dihapus.");
    }
}
