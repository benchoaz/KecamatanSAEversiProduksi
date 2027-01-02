<?php

namespace App\Services\WhatsApp;

use App\Models\UmkmLocal;
use App\Models\WorkDirectory;
use App\Services\Wilayah\DesaMatcherService;
use Illuminate\Support\Facades\Cache;

class JasaHandler
{
    private const MAX_SEARCHES_PER_HOUR = 15;

    protected function disclaimerText(): string
    {
        $region = appProfile()->full_region_name ?: 'Kecamatan';

        return "⚠️ _Direktori informasi {$region}. Pastikan kesepakatan harga, identitas & keamanan langsung dengan penyedia jasa._";
    }

    /**
     * Interactive menu shown when citizen selects Menu 3 or types "jasa" without keyword.
     */
    public function browseMenu(): array
    {
        $baseUrl = $this->getPublicUrl();

        return [
            'success' => true,
            'intent' => 'jasa',
            'reply' => "🔧 *CARI JASA & TENAGA AHLI*\n\n".
                "Kategori populer:\n".
                "• Tukang Bangunan / Kayu / Las\n".
                "• Ojek / Sopir / Pickup\n".
                "• Servis Elektronik / AC / Montir\n".
                "• Tukang Pijat / Salon / Laundry\n".
                "• ART / Buruh Tani / Harian / Keliling\n\n".
                "🔎 *Cara mencari:*\n".
                "Ketik jenis jasa + desa (opsional):\n".
                '• *jasa tukang desa '.mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju')."*\n".
                "• *jasa ojek*\n".
                "• *service ac*\n\n".
                "🌐 Direktori web: {$baseUrl}/ekonomi?tab=jasa\n".
                "➕ _Punya keahlian/jasa? Ketik *DAFTAR JASA* langsung di WA ini._\n".
                '_Ketik MENU atau 0 untuk kembali._',
            'state_update' => 'MENU_JASA',
        ];
    }

    /**
     * Unified JASA search across WorkDirectory (primary source) and verified UmkmLocal (module = 'jasa').
     * Includes anti-scraping rate limit, village filter, operational ranking, direct wa.me links, and legal disclaimer.
     */
    public function search(string $query, ?string $phone = null): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return $this->browseMenu();
        }

        // Anti-scraping rate limit per WhatsApp number
        if ($phone !== null && $phone !== '') {
            $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
            if ($cleanPhone !== '') {
                $rateKey = 'jasa_search_rate_'.$cleanPhone;
                $count = (int) Cache::get($rateKey, 0);
                if ($count >= self::MAX_SEARCHES_PER_HOUR) {
                    return [
                        'success' => true,
                        'intent' => 'jasa_rate_limited',
                        'reply' => 'Demi menjaga privasi nomor kontak warga, batas pencarian jasa adalah *'.self::MAX_SEARCHES_PER_HOUR."× per jam*.\n\n".
                            "Silakan lihat direktori web di {$this->getPublicUrl()}/ekonomi?tab=jasa atau coba lagi nanti.",
                        'state_update' => null,
                    ];
                }
                if ($count === 0) {
                    Cache::put($rateKey, 1, 3600);
                } else {
                    Cache::increment($rateKey);
                }
            }
        }

        // Parse optional village filter anywhere in query (mendukung bentuk tanpa spasi & deteksi desa luar wilayah)
        $matcher = app(DesaMatcherService::class);
        $parsed = $matcher->extractFromQuery($cleanQuery);
        $desaFilter = $parsed['known_desa']?->nama_desa ?? $parsed['outside_desa'];
        $keyword = $parsed['keyword'];

        // 1. Primary source matching /ekonomi?tab=jasa (Open -> Verified -> Most recently updated)
        $workQuery = WorkDirectory::public();
        if ($desaFilter !== null && $desaFilter !== '') {
            $workQuery->where('service_area', 'LIKE', "%{$desaFilter}%");
        }
        if ($keyword !== '') {
            $workQuery->where(function ($q) use ($keyword) {
                $q->where('display_name', 'LIKE', "%{$keyword}%")
                    ->orWhere('job_title', 'LIKE', "%{$keyword}%")
                    ->orWhere('job_category', 'LIKE', "%{$keyword}%")
                    ->orWhere('short_description', 'LIKE', "%{$keyword}%")
                    ->orWhere('service_area', 'LIKE', "%{$keyword}%");
            });
        }

        $workItems = $workQuery
            ->orderBy('is_on_holiday', 'asc')
            ->orderByDesc('is_verified')
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $existingNames = $workItems->pluck('display_name')->map(fn ($n) => strtolower(trim((string) $n)))->all();

        // 2. Fallback verified UmkmLocal (module = 'jasa') without duplicates
        $localItems = collect();
        if ($workItems->count() < 5) {
            $localQuery = UmkmLocal::where('module', UmkmLocal::MODULE_JASA)
                ->where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false);

            if ($desaFilter !== null && $desaFilter !== '') {
                $localQuery->where('address', 'LIKE', "%{$desaFilter}%");
            }
            if ($keyword !== '') {
                $localQuery->where(function ($q) use ($keyword) {
                    $q->where('name', 'LIKE', "%{$keyword}%")
                        ->orWhere('product', 'LIKE', "%{$keyword}%")
                        ->orWhere('description', 'LIKE', "%{$keyword}%")
                        ->orWhere('address', 'LIKE', "%{$keyword}%");
                });
            }

            $localItems = $localQuery
                ->orderBy('is_on_holiday', 'asc')
                ->limit(5 - $workItems->count())
                ->get()
                ->filter(fn ($l) => ! in_array(strtolower(trim((string) $l->name)), $existingNames, true));
        }

        $total = $workItems->count() + $localItems->count();
        if ($total === 0) {
            $baseUrl = $this->getPublicUrl();

            if ($parsed['outside_desa'] !== null && $matcher->hasKnownDesas()) {
                return [
                    'success' => true,
                    'intent' => 'jasa_outside_village',
                    'not_found' => true,
                    'reply' => $matcher->buildOutsideVillageSearchReply(
                        $parsed['outside_desa'],
                        'Jasa & Tenaga Ahli',
                        $baseUrl.'/ekonomi?tab=jasa',
                        'tukang, ojek desa '.mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju').', atau service ac'
                    ),
                    'state_update' => 'MENU_JASA',
                ];
            }

            return [
                'success' => true,
                'intent' => 'jasa',
                'not_found' => true,
                'reply' => "😔 *Maaf*, belum ditemukan penyedia jasa untuk \"*{$cleanQuery}*\".\n\n".
                    '• Coba kata kunci lain (contoh: *tukang*, *ojek desa '.mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju')."*, *service ac*)\n".
                    "• Direktori web: {$baseUrl}/ekonomi?tab=jasa\n".
                    "• Mau mendaftarkan jasa Anda? Ketik *DAFTAR JASA*\n\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => 'MENU_JASA',
            ];
        }

        return [
            'success' => true,
            'intent' => 'jasa',
            'reply' => $this->formatResults($workItems, $localItems, $cleanQuery),
            'state_update' => 'MENU_JASA',
        ];
    }

    protected function formatResults($workItems, $localItems, string $query): string
    {
        $total = $workItems->count() + $localItems->count();
        $message = "🔧 *HASIL PENCARIAN JASA*\n";
        $message .= "Kata kunci: \"*{$query}*\" ({$total} ditemukan)\n\n";

        $num = 1;
        foreach ($workItems as $w) {
            $isOpen = ! ($w->is_on_holiday ?? false);
            $dot = $isOpen ? '🟢' : '🔴';
            $statusText = $isOpen ? 'Buka' : 'Libur';
            $verifiedBadge = ! empty($w->is_verified) ? ' ✅ Terverifikasi' : '';

            $message .= "{$num}. {$dot} *{$w->display_name}* [{$statusText}]{$verifiedBadge}\n";
            $detail = $w->job_title ?: $w->job_category;
            if (! empty($w->price) && (float) $w->price > 0) {
                $detail .= ' · Mulai Rp '.number_format((float) $w->price, 0, ',', '.');
            }
            if ($detail) {
                $message .= "   🔧 {$detail}\n";
            }
            if ($w->service_area) {
                $areaClean = trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $w->service_area)));
                $message .= "   📍 Area: Desa {$areaClean}\n";
            }
            if ($w->contact_phone) {
                $message .= '   💬 Hubungi: '.$this->toWaLink($w->contact_phone)."\n";
            }
            $message .= "\n";
            $num++;
        }

        foreach ($localItems as $jasa) {
            $isOpen = ! ($jasa->is_on_holiday ?? false);
            $dot = $isOpen ? '🟢' : '🔴';
            $statusText = $isOpen ? 'Buka' : 'Libur';

            $message .= "{$num}. {$dot} *{$jasa->name}* [{$statusText}]\n";
            if ($jasa->product) {
                $message .= "   🔧 {$jasa->product}\n";
            }
            if ($jasa->address) {
                $message .= "   📍 {$jasa->address}\n";
            }
            if ($jasa->contact_wa) {
                $message .= '   💬 Hubungi: '.$this->toWaLink($jasa->contact_wa)."\n";
            }
            $message .= "\n";
            $num++;
        }

        $baseUrl = $this->getPublicUrl();
        $message .= $this->disclaimerText()."\n\n";
        $message .= "🌐 Direktori lengkap: {$baseUrl}/ekonomi?tab=jasa\n";
        $message .= '_Ketik kata kunci lain, DAFTAR JASA, atau MENU untuk kembali._';

        return $message;
    }

    protected function toWaLink(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        return "https://wa.me/{$digits}";
    }

    protected function getPublicUrl(): string
    {
        $profile = appProfile();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }
}
