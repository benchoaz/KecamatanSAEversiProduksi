<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastTarget;
use App\Models\UmkmProduct;
use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class UmkmBlastingService
{
    public function __construct(
        protected UmkmMarketingAiService $aiService,
        protected UmkmPosterService $posterService
    ) {}

    /**
     * Fair-rotation queue across all active UMKM from the 17 villages.
     */
    public function getFairRotationCandidates(int $limit = 10): Collection
    {
        $cooldownDays = max(1, (int) (AppProfile::first()?->umkm_blast_cooldown_days ?: 7));
        $cutoff = now()->subDays($cooldownDays);

        return Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(1)])
            ->where('status', Umkm::STATUS_AKTIF)
            ->where('allow_social_promo', true)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_blasted_at')
                    ->orWhere('last_blasted_at', '<=', $cutoff);
            })
            ->orderByRaw('last_blasted_at IS NULL DESC')
            ->orderBy('last_blasted_at')
            ->orderBy('blast_count')
            ->limit($limit)
            ->get();
    }

    public function buildSmartUrl(Umkm $umkm, int $campaignId, string $platform = 'facebook'): string
    {
        $profile = AppProfile::first();
        $base = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');
        $slug = $umkm->slug ?: $umkm->id;

        return "{$base}/go/umkm/{$slug}?c={$campaignId}&src={$platform}";
    }

    public function createDraftCampaign(
        Umkm $umkm,
        ?UmkmProduct $product = null,
        array $platforms = ['facebook', 'instagram', 'tiktok'],
        string $posterStyle = UmkmPhotoStudioService::PRESET_AUTO
    ): UmkmBlastCampaign {
        if (! $product) {
            $product = $umkm->products()->where('is_available', true)->first();
        }

        $productName = trim((string) ($product?->nama_produk ?? ''));
        $businessName = trim((string) $umkm->nama_usaha);
        $title = ($productName !== '' && mb_strtolower($productName) !== mb_strtolower($businessName))
            ? "{$productName} — {$businessName}"
            : ($businessName ?: $productName);

        $campaign = UmkmBlastCampaign::create([
            'umkm_id' => $umkm->id,
            'umkm_product_id' => $product?->id,
            'title' => mb_substr($title, 0, 180),
            'status' => 'draft',
            'approved_by' => auth()->id(),
        ]);

        $smartUrl = $this->buildSmartUrl($umkm, $campaign->id, 'facebook');
        $copy = $this->aiService->generateCampaignCopy($umkm, $product, $smartUrl);
        $posters = $this->posterService->generatePosters($umkm, $product, $campaign->id, $posterStyle);
        $carouselSlides = [];
        try {
            $carouselSlides = $this->posterService->generateCarouselSlides($umkm, $product, $campaign->id, $smartUrl);
        } catch (\Throwable $e) {
            Log::warning("[UMKM Carousel] Gagal buat 3 slide kampanye #{$campaign->id}: ".$e->getMessage());
        }

        $campaign->update([
            'poster_square_path' => $posters['square'],
            'poster_vertical_path' => $posters['vertical'],
            'captions' => [
                'facebook' => $copy['facebook'],
                'instagram' => $copy['instagram'],
                'tiktok' => $copy['tiktok'],
                'whatsapp' => $copy['whatsapp'],
                '_poster_style' => $posters['preset'],
                '_image_engine' => $posters['image_engine'],
                '_carousel_slides' => $carouselSlides,
            ],
            'tiktok_video_script' => $copy['tiktok_video_script'],
            'ai_source' => $copy['ai_source'],
        ]);

        foreach (array_unique($platforms) as $platform) {
            UmkmBlastTarget::create([
                'campaign_id' => $campaign->id,
                'platform' => $platform,
                'mode' => 'manual_pack',
                'status' => 'pending',
            ]);
        }

        return $campaign->fresh(['umkm', 'product', 'targets']);
    }

    public function regenerateCampaign(
        UmkmBlastCampaign $campaign,
        ?string $posterStyle = null
    ): UmkmBlastCampaign {
        $campaign->load(['umkm', 'product']);
        $caps = is_array($campaign->captions) ? $campaign->captions : [];

        // Pertahankan format Kompilasi Mingguan (3 desa) bila diregenerasi
        if (($caps['_campaign_type'] ?? '') === 'weekly_compilation') {
            $ids = is_array($caps['_compilation_umkm_ids'] ?? null) ? $caps['_compilation_umkm_ids'] : [];
            $umkms = ! empty($ids)
                ? Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(1)])->whereIn('id', $ids)->get()
                : collect([$campaign->umkm])->filter();

            if ($umkms->isNotEmpty()) {
                $profile = AppProfile::first();
                $rawRegion = trim((string) ($profile?->region_name ?: 'Besuk'));
                $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
                $items = [];
                foreach ($umkms as $u) {
                    $items[] = [
                        'umkm' => $u,
                        'product' => $u->products->first(),
                        'smart_url' => $this->buildSmartUrl($u, $campaign->id, 'instagram'),
                    ];
                }
                $compiled = $this->posterService->generateCompilationSlides($items, $campaign->id, $region);
                $caps['_carousel_slides'] = $compiled['slides'];
                $campaign->update([
                    'poster_square_path' => $compiled['square'],
                    'poster_vertical_path' => $compiled['vertical'],
                    'captions' => $caps,
                ]);
            }

            return $campaign->fresh(['umkm', 'product', 'targets']);
        }

        if (! $campaign->umkm) {
            throw new \RuntimeException('Data UMKM untuk kampanye ini tidak ditemukan atau sudah dihapus.');
        }

        $style = $posterStyle ?: (string) ($caps['_poster_style'] ?? UmkmPhotoStudioService::PRESET_AUTO);
        $smartUrl = $this->buildSmartUrl($campaign->umkm, $campaign->id, 'facebook');
        $copy = $this->aiService->generateCampaignCopy($campaign->umkm, $campaign->product, $smartUrl);
        $posters = $this->posterService->generatePosters($campaign->umkm, $campaign->product, $campaign->id, $style);
        $carouselSlides = [];
        try {
            $carouselSlides = $this->posterService->generateCarouselSlides($campaign->umkm, $campaign->product, $campaign->id, $smartUrl);
        } catch (\Throwable $e) {
            Log::warning("[UMKM Carousel] Gagal regenerasi 3 slide kampanye #{$campaign->id}: ".$e->getMessage());
        }

        // Pertahankan metadata internal lain (mis. _media_prompts dari Prompt Studio, _ai_media)
        $preservedMeta = array_filter(
            $campaign->captions ?? [],
            fn ($v, $k) => is_string($k) && str_starts_with($k, '_'),
            ARRAY_FILTER_USE_BOTH
        );

        $campaign->update([
            'poster_square_path' => $posters['square'],
            'poster_vertical_path' => $posters['vertical'],
            'captions' => array_merge($preservedMeta, [
                'facebook' => $copy['facebook'],
                'instagram' => $copy['instagram'],
                'tiktok' => $copy['tiktok'],
                'whatsapp' => $copy['whatsapp'],
                '_poster_style' => $posters['preset'],
                '_image_engine' => $posters['image_engine'],
                '_carousel_slides' => $carouselSlides,
            ]),
            'tiktok_video_script' => $copy['tiktok_video_script'],
            'ai_source' => $copy['ai_source'],
        ]);

        return $campaign->fresh(['umkm', 'product', 'targets']);
    }

    /**
     * Send 1-click posting package (captions + TikTok 15s script + poster links) to Admin Humas WhatsApp.
     */
    public function sendManualPackToAdminWa(UmkmBlastCampaign $campaign, ?string $targetPhone = null): array
    {
        $campaign->load(['umkm', 'product', 'targets']);
        $profile = AppProfile::first();
        $phone = trim((string) ($targetPhone ?: ($profile?->umkm_blast_admin_wa ?: WahaN8nSetting::getSettings()?->operator_number)));

        if ($phone === '') {
            return ['success' => false, 'message' => 'Nomor WhatsApp Admin Humas belum diatur pada panel pengaturan Blasting UMKM.'];
        }

        $base = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');
        $sqUrl = $campaign->poster_square_path ? $base.'/storage/'.$campaign->poster_square_path : '-';
        $vtUrl = $campaign->poster_vertical_path ? $base.'/storage/'.$campaign->poster_vertical_path : '-';
        $caps = $campaign->captions ?? [];

        $msg = "📣 *PAKET SIAP POSTING UMKM (1-KLIK)*\n"
            ."Kampanye: *{$campaign->title}*\n"
            ."Desa: {$campaign->umkm?->desa}\n\n"
            ."🖼️ *Poster FB/IG (1:1):* {$sqUrl}\n"
            ."📱 *Poster TikTok/Story (9:16):* {$vtUrl}\n\n"
            ."━━━ *CAPTION TIKTOK* ━━━\n".($caps['tiktok'] ?? '')."\n\n"
            ."━━━ *CAPTION INSTAGRAM* ━━━\n".($caps['instagram'] ?? '')."\n\n"
            ."━━━ *CAPTION FACEBOOK* ━━━\n".($caps['facebook'] ?? '')."\n\n"
            ."🎬 *SKRIP VIDEO 15 DETIK*\n".($campaign->tiktok_video_script ?? '')."\n\n"
            .'_Setelah diunggah, klik "Tandai Tayang" di /kecamatan/umkm/blasting agar rotasi 17 desa berlanjut adil._';

        $res = WhatsAppManager::send($phone, $msg);
        $ok = (bool) ($res['success'] ?? false);

        if ($ok) {
            $campaign->update(['status' => 'ready_manual']);
            $campaign->targets()->where('status', 'pending')->update(['status' => 'ready_manual']);
            $campaign->umkm?->update([
                'last_blasted_at' => now(),
                'blast_count' => (int) ($campaign->umkm->blast_count ?? 0) + 1,
            ]);
        }

        return [
            'success' => $ok,
            'message' => $ok
                ? "Paket siap posting berhasil dikirim ke WA Admin ({$phone})."
                : ('Gagal mengirim ke WA Admin: '.($res['message'] ?? 'Provider error')),
        ];
    }

    public function markPublished(UmkmBlastCampaign $campaign, ?string $permalink = null): void
    {
        $campaign->update([
            'status' => 'published',
            'approved_by' => $campaign->approved_by ?: auth()->id(),
            'approved_at' => $campaign->approved_at ?: now(),
        ]);

        if ($permalink) {
            $campaign->targets()->update([
                'status' => 'published',
                'permalink_url' => $permalink,
                'published_at' => now(),
            ]);
        } else {
            $campaign->targets()
                ->where('status', '!=', 'published')
                ->update([
                    'status' => 'published',
                    'published_at' => now(),
                ]);
        }

        if ($campaign->umkm) {
            $umkmUpdates = [];
            if ($campaign->umkm->status === Umkm::STATUS_PENDING) {
                $umkmUpdates['status'] = Umkm::STATUS_AKTIF;
                $umkmUpdates['is_verified'] = true;
            }
            if (! $campaign->umkm->last_blasted_at?->isToday()) {
                $umkmUpdates['last_blasted_at'] = now();
                $umkmUpdates['blast_count'] = (int) ($campaign->umkm->blast_count ?? 0) + 1;
            }
            if (! empty($umkmUpdates)) {
                $campaign->umkm->update($umkmUpdates);
            }
        }

        $this->notifyOwnerPublished($campaign);
    }

    /**
     * Kirim notifikasi WhatsApp otomatis ke pemilik UMKM saat produknya tayang di media sosial (idempoten).
     */
    public function notifyOwnerPublished(UmkmBlastCampaign $campaign): array
    {
        try {
            $campaign->loadMissing(['umkm', 'product', 'targets']);
            $caps = is_array($campaign->captions) ? $campaign->captions : [];
            if (! empty($caps['_owner_notified_at'])) {
                return ['success' => true, 'skipped' => true, 'message' => 'Pemilik sudah pernah diberitahu.'];
            }

            $umkm = $campaign->umkm;
            $phone = trim((string) ($umkm?->no_wa ?? ''));
            if (! $umkm || $phone === '' || $phone === '-') {
                return ['success' => false, 'skipped' => true, 'message' => 'Nomor WA pemilik UMKM tidak tersedia.'];
            }

            $profile = AppProfile::first();
            $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', (string) ($profile?->region_name ?: 'Besuk'))) ?: 'Besuk';
            $smartUrl = $this->buildSmartUrl($umkm, $campaign->id, 'whatsapp');

            $links = [];
            foreach ($campaign->targets as $t) {
                if (! empty($t->permalink_url)) {
                    $label = match ($t->platform) {
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                        'tiktok' => 'TikTok',
                        default => ucfirst((string) $t->platform),
                    };
                    $links[] = "• {$label}: {$t->permalink_url}";
                }
            }

            $msg = "🎉 *KABAR BAIK — PRODUK ANDA SUDAH TAYANG!*\n\n"
                ."Promosi *{$campaign->title}* (Desa {$umkm->desa}) sudah ditayangkan di media sosial resmi *Kecamatan {$region}*.\n\n";
            if (! empty($links)) {
                $msg .= "🔗 *Tautan Postingan:*\n".implode("\n", $links)."\n\n";
            }
            $msg .= "🛒 *Link Etalase & Pesan WA:*\n{$smartUrl}\n\n"
                .'Yuk bantu bagikan link di atas ke status WA dan keluarga agar semakin banyak pembeli!';

            $res = WhatsAppManager::send($phone, $msg);
            if ($res['success'] ?? false) {
                $caps['_owner_notified_at'] = now()->toIso8601String();
                $campaign->update(['captions' => $caps]);

                return ['success' => true, 'message' => 'Notifikasi tayang terkirim ke pemilik UMKM.'];
            }

            return ['success' => false, 'message' => (string) ($res['message'] ?? 'Gagal kirim WA pemilik.')];
        } catch (\Throwable $e) {
            Log::warning("[UMKM Owner Notify] Gagal kirim notifikasi tayang untuk kampanye #{$campaign->id}: ".$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * F4: Buat 1 kampanye Kompilasi Mingguan (gabungkan hingga 3 UMKM dari 3 desa berbeda menjadi 4-slide Carousel).
     */
    public function createWeeklyCompilationCampaign(int $count = 3): ?UmkmBlastCampaign
    {
        $pool = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(1)])
            ->where('status', Umkm::STATUS_AKTIF)
            ->where('allow_social_promo', true)
            ->orderByRaw('last_blasted_at IS NULL DESC')
            ->orderBy('last_blasted_at')
            ->orderBy('blast_count')
            ->limit(25)
            ->get();

        if ($pool->count() < 2) {
            return null;
        }

        // Prioritaskan desa berbeda agar jangkauan menyentuh 3 komunitas desa sekaligus
        $picked = collect();
        $seenDesa = [];
        foreach ($pool as $u) {
            $dKey = strtolower((string) preg_replace('/\s+/', '', trim((string) $u->desa)));
            if (! isset($seenDesa[$dKey])) {
                $seenDesa[$dKey] = true;
                $picked->push($u);
                if ($picked->count() >= $count) {
                    break;
                }
            }
        }
        if ($picked->count() < $count) {
            foreach ($pool as $u) {
                if (! $picked->contains('id', $u->id)) {
                    $picked->push($u);
                    if ($picked->count() >= $count) {
                        break;
                    }
                }
            }
        }

        $primary = $picked->first();
        $profile = AppProfile::first();
        $rawRegion = trim((string) ($profile?->region_name ?: 'Besuk'));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
        $n = $picked->count();

        $campaign = UmkmBlastCampaign::create([
            'umkm_id' => $primary->id,
            'umkm_product_id' => $primary->products->first()?->id,
            'title' => "Kompilasi Mingguan: {$n} UMKM Pilihan Kecamatan {$region}",
            'status' => 'draft',
            'approved_by' => auth()->id(),
        ]);

        $items = [];
        $listLinesFb = [];
        $listLinesIg = [];
        $desaTags = [];
        $mentions = [];
        $hashtagSvc = app(UmkmHashtagService::class);

        foreach ($picked->values() as $idx => $u) {
            $num = $idx + 1;
            $prod = $u->products->first();
            $pName = $prod?->nama_produk ?: $u->nama_usaha;
            $priceNum = $prod?->discount_price ?: $prod?->harga;
            $priceStr = $priceNum ? 'Rp '.number_format((float) $priceNum, 0, ',', '.') : 'Harga via WA';
            $smartUrl = $this->buildSmartUrl($u, $campaign->id, 'instagram');
            $desaClean = trim((string) ($u->desa ?: $region));
            $items[] = ['umkm' => $u, 'product' => $prod, 'smart_url' => $smartUrl];

            $listLinesFb[] = "{$num}. {$pName} ({$u->nama_usaha} · Desa {$desaClean}) — {$priceStr}\n   WA: ".($u->no_wa ?: '-');
            $listLinesIg[] = "{$num}. {$pName} · Desa {$desaClean} ({$priceStr})";

            $desaToken = preg_replace('/[^a-zA-Z0-9]/', '', ucwords(strtolower($desaClean)));
            if ($desaToken !== '') {
                $desaTags[] = "#Desa{$desaToken}";
            }
            if ($igH = UmkmHashtagService::normalizeHandle($u->instagram_handle ?? null)) {
                $mentions[] = '@'.$igH;
            }
        }

        $compiled = $this->posterService->generateCompilationSlides($items, $campaign->id, $region);
        $baseTag = '#UMKM'.preg_replace('/[^a-zA-Z0-9]/', '', $region);
        $fbTagStr = implode(' ', array_slice(array_values(array_unique(array_merge([$baseTag, '#ProbolinggoSAE'], $desaTags))), 0, 4));
        $igTagStr = implode(' ', array_slice(array_values(array_unique(array_merge([$baseTag, '#ProbolinggoSAE', '#BeliProdukLokal'], $desaTags))), 0, 7));
        $ttTagStr = implode(' ', array_slice(array_values(array_unique(array_merge([$baseTag, '#ProbolinggoSAE'], $desaTags))), 0, 5));
        $defaultMentions = trim((string) ($profile?->social_default_mentions ?? ''));
        $allMentions = trim($defaultMentions.' '.implode(' ', array_unique($mentions)));

        $fbCap = "Rekomendasi {$n} Produk UMKM Pilihan Kecamatan {$region}, Kabupaten Probolinggo Minggu Ini!\n\n"
            .implode("\n\n", $listLinesFb)."\n\n"
            ."Simpan postingan ini untuk referensi belanja akhir pekan, atau bagikan ke keluarga & tetangga!\n\n"
            .$fbTagStr;

        $igCap = "{$n} UMKM asli Kecamatan {$region} wajib coba minggu ini — geser slide untuk lihat foto & kontak WA penjual!\n\n"
            .implode("\n", $listLinesIg)."\n\n"
            ."Simpan postingan ini biar nggak lupa saat cari produk lokal warga.\n\n"
            .$igTagStr.($allMentions !== '' ? "\n{$allMentions}" : '');

        $ttCap = "{$n} UMKM pilihan Kecamatan {$region} minggu ini! Geser foto untuk cek harga & WA penjual. {$ttTagStr}";

        $waCap = "📣 *KOMPILASI {$n} UMKM PILIHAN KECAMATAN {$region}*\n\n"
            .implode("\n\n", $listLinesFb)."\n\n"
            .'Yuk dukung & lariskan produk lokal warga sekitar!';

        $campaign->update([
            'poster_square_path' => $compiled['square'],
            'poster_vertical_path' => $compiled['vertical'],
            'captions' => [
                'facebook' => $fbCap,
                'instagram' => $igCap,
                'tiktok' => $ttCap,
                'whatsapp' => $waCap,
                '_poster_style' => 'compilation',
                '_image_engine' => 'local_enhanced',
                '_campaign_type' => 'weekly_compilation',
                '_carousel_slides' => $compiled['slides'],
                '_compilation_umkm_ids' => $picked->pluck('id')->values()->all(),
            ],
            'tiktok_video_script' => "Gunakan mode TikTok Photo Mode (4 slide) yang sudah siap di Draf Inbox TikTok, tambahkan musik ceria dari Commercial Music Library.",
            'ai_source' => 'compilation_local',
        ]);

        foreach (['facebook', 'instagram', 'tiktok'] as $platform) {
            UmkmBlastTarget::create([
                'campaign_id' => $campaign->id,
                'platform' => $platform,
                'mode' => 'manual_pack',
                'status' => 'pending',
            ]);
        }

        return $campaign->fresh(['umkm', 'product', 'targets']);
    }

    public function deleteCampaign(UmkmBlastCampaign $campaign): void
    {
        Storage::disk('public')->deleteDirectory("umkm_blasts/{$campaign->id}");
        $campaign->delete();
    }
}
