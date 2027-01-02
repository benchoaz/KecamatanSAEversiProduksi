<?php

namespace App\Services\WhatsApp;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Services\Wilayah\DesaMatcherService;

class UmkmHandler
{
    /**
     * Interactive featured listing when citizen opens Menu 2 (PRODUK UMKM) or types "umkm".
     */
    public function browseFeatured(): array
    {
        $baseUrl = $this->getPublicUrl();
        $region = appProfile()?->full_region_name ?: 'Kecamatan';

        $umkms = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(3)])
            ->where('status', Umkm::STATUS_AKTIF)
            ->orderByDesc('last_blasted_at')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $locals = collect();
        if ($umkms->count() < 5) {
            $existingNames = $umkms->pluck('nama_usaha')->map(fn ($n) => strtolower(trim($n)))->all();
            $locals = UmkmLocal::where('module', UmkmLocal::MODULE_UMKM)
                ->where('is_verified', true)
                ->where('is_active', true)
                ->where('is_flagged', false)
                ->limit(5 - $umkms->count())
                ->get()
                ->filter(fn ($l) => ! in_array(strtolower(trim($l->name)), $existingNames, true));
        }

        if ($umkms->isEmpty() && $locals->isEmpty()) {
            return [
                'success' => true,
                'intent' => 'umkm_featured',
                'reply' => "🛍️ *ETALASE PRODUK UMKM {$region}*\n\nBelum ada produk UMKM yang tampil di etalase saat ini. Anda tetap dapat membuka portal ekonomi di:\n{$baseUrl}/ekonomi?tab=produk\n\nPunya usaha atau produk lokal yang ingin dipromosikan gratis?\nKetik *DAFTAR PROMOSI* (atau ketik *MENU* lalu pilih *5*).\n\nKetik *MENU* untuk kembali.",
                'state_update' => null,
            ];
        }

        $msg = "🛍️ *ETALASE PRODUK UMKM*\n_{$region}_\n\n";
        $num = 1;

        foreach ($umkms as $u) {
            $msg .= $this->formatUmkmItem($u, $num++, $baseUrl);
        }
        foreach ($locals as $l) {
            $msg .= $this->formatLocalItem($l, $num++, $baseUrl);
        }

        $msg .= "━━━━━━━━━━━━━━━━━\n";
        $sampleDesa = mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju');
        $msg .= "🔎 *Cari usaha atau desa lain:*\nKetik nama produk/usaha (contoh: *madu*, *bakso*, *kerupuk*) atau nama desa (contoh: *desa {$sampleDesa}*).\n\n";
        $msg .= "🌐 Direktori Promosi: {$baseUrl}/ekonomi?tab=produk\n";
        $msg .= "➕ _Punya usaha/produk lokal? Ketik *DAFTAR PROMOSI* (atau *MENU* → *5*) untuk dibantu promosi gratis di FB, IG & TikTok resmi {$region}._\n";
        $msg .= '_Ketik MENU atau 0 untuk kembali._';

        return [
            'success' => true,
            'intent' => 'umkm_featured',
            'reply' => $msg,
            'state_update' => 'WAITING_UMKM_SEARCH',
        ];
    }

    /**
     * Unified search across Umkm (+ UmkmProduct) and verified UmkmLocal without duplicates.
     */
    public function search(string $query): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return $this->browseFeatured();
        }

        // Support village filter syntax like "desa bago", "desa besukagung", or "kerupuk sindetlami"
        $matcher = app(DesaMatcherService::class);
        $parsed = $matcher->extractFromQuery($cleanQuery);
        $desaFilter = $parsed['known_desa']?->nama_desa ?? $parsed['outside_desa'];
        $keyword = $parsed['keyword'];

        $umkmsQuery = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(3)])
            ->where('status', Umkm::STATUS_AKTIF);

        if ($desaFilter !== null && $desaFilter !== '') {
            $umkmsQuery->where('desa', 'LIKE', "%{$desaFilter}%");
        }
        if ($keyword !== '') {
            $umkmsQuery->where(function ($q) use ($keyword) {
                $q->where('nama_usaha', 'LIKE', "%{$keyword}%")
                    ->orWhere('jenis_usaha', 'LIKE', "%{$keyword}%")
                    ->orWhere('desa', 'LIKE', "%{$keyword}%")
                    ->orWhere('deskripsi', 'LIKE', "%{$keyword}%")
                    ->orWhereHas('products', function ($pq) use ($keyword) {
                        $pq->where('is_available', true)
                            ->where('nama_produk', 'LIKE', "%{$keyword}%");
                    });
            });
        }

        $umkms = $umkmsQuery->limit(5)->get();
        $existingNames = $umkms->pluck('nama_usaha')->map(fn ($n) => strtolower(trim($n)))->all();

        $locals = collect();
        if ($umkms->count() < 5) {
            $localQuery = UmkmLocal::where('module', UmkmLocal::MODULE_UMKM)
                ->where('is_verified', true)
                ->where('is_active', true)
                ->where('is_flagged', false);

            if ($desaFilter !== null && $desaFilter !== '') {
                $localQuery->where('address', 'LIKE', "%{$desaFilter}%");
            }
            if ($keyword !== '') {
                $localQuery->where(function ($q) use ($keyword) {
                    $q->where('name', 'LIKE', "%{$keyword}%")
                        ->orWhere('product', 'LIKE', "%{$keyword}%")
                        ->orWhere('address', 'LIKE', "%{$keyword}%")
                        ->orWhere('description', 'LIKE', "%{$keyword}%");
                });
            }

            $locals = $localQuery
                ->limit(5 - $umkms->count())
                ->get()
                ->filter(fn ($l) => ! in_array(strtolower(trim($l->name)), $existingNames, true));
        }

        $total = $umkms->count() + $locals->count();
        if ($total === 0) {
            if ($parsed['outside_desa'] !== null && $matcher->hasKnownDesas()) {
                return [
                    'success' => true,
                    'intent' => 'umkm_outside_village',
                    'not_found' => true,
                    'reply' => $matcher->buildOutsideVillageSearchReply(
                        $parsed['outside_desa'],
                        'UMKM',
                        $this->getPublicUrl().'/ekonomi?tab=produk',
                        'madu, bakso, kerupuk, atau desa '.mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju')
                    ),
                    'state_update' => 'WAITING_UMKM_SEARCH',
                ];
            }

            return [
                'success' => true,
                'intent' => 'umkm',
                'not_found' => true,
                'reply' => "😔 *Maaf*, belum ditemukan UMKM/produk dengan kata kunci \"*{$cleanQuery}*\".\n\n".
                    'Silakan coba kata kunci lain (contoh: *madu*, *bakso*, *kerupuk*, atau *desa '.mb_strtolower(appProfile()->sampleDesaNames(1)[0] ?? 'sukamaju')."*).\n".
                    'Ketik *MENU* atau *0* untuk kembali.',
                'state_update' => 'WAITING_UMKM_SEARCH',
            ];
        }

        $baseUrl = $this->getPublicUrl();
        $message = "🏛️ *HASIL PENCARIAN UMKM*\n";
        $message .= "Kata kunci: \"*{$cleanQuery}*\" ({$total} ditemukan)\n\n";

        $num = 1;
        foreach ($umkms as $u) {
            $message .= $this->formatUmkmItem($u, $num++, $baseUrl);
        }
        foreach ($locals as $l) {
            $message .= $this->formatLocalItem($l, $num++, $baseUrl);
        }

        $message .= "━━━━━━━━━━━━━━━━━\n";
        $message .= "💡 Klik tautan *Profil & Info Usaha* di atas untuk mengenal lebih dekat dan menghubungi pemilik usaha secara langsung.\n";
        $message .= '_Ketik kata kunci lain untuk mencari lagi, atau ketik MENU / 0 untuk kembali._';

        return [
            'success' => true,
            'intent' => 'umkm',
            'reply' => $message,
            'state_update' => 'WAITING_UMKM_SEARCH',
        ];
    }

    protected function formatUmkmItem(Umkm $umkm, int $num, string $baseUrl): string
    {
        $statusDot = $umkm->is_on_holiday ? '🔴 Sedang Libur' : '🟢 Buka';
        $desa = $umkm->desa ? " — Desa {$umkm->desa}" : '';
        $text = "{$num}. *{$umkm->nama_usaha}*{$desa}\n";
        $text .= "   {$statusDot} · {$umkm->jenis_usaha}\n";

        if ($umkm->products && $umkm->products->isNotEmpty()) {
            $prodLines = $umkm->products->map(function ($p) {
                $price = $p->discount_price ?: $p->harga;
                $rp = $price ? ' (Rp '.number_format((float) $price, 0, ',', '.').')' : '';

                return $p->nama_produk.$rp;
            })->implode(', ');
            $text .= "   🛍️ Produk: {$prodLines}\n";
        }

        if (! empty($umkm->no_wa)) {
            $text .= "   📱 WA: {$umkm->no_wa}\n";
        }

        $smartUrl = ! empty($umkm->slug)
            ? "{$baseUrl}/go/umkm/{$umkm->slug}?src=wa_bot"
            : "{$baseUrl}/ekonomi?tab=produk&q=".urlencode($umkm->nama_usaha);

        $text .= "   🔗 *Profil & Info Usaha:* {$smartUrl}\n\n";

        return $text;
    }

    protected function formatLocalItem(UmkmLocal $local, int $num, string $baseUrl): string
    {
        $statusDot = $local->is_on_holiday ? '🔴 Sedang Libur' : '🟢 Buka';
        $text = "{$num}. *{$local->name}*\n";
        $text .= "   {$statusDot}\n";

        if ($local->product) {
            $rp = $local->price ? ' (Rp '.number_format((float) $local->price, 0, ',', '.').')' : '';
            $text .= "   🛍️ Produk: {$local->product}{$rp}\n";
        }
        if ($local->contact_wa) {
            $text .= "   📱 WA: {$local->contact_wa}\n";
        }

        $storeUrl = $baseUrl.'/ekonomi?tab=produk&q='.urlencode($local->name);
        $text .= "   🔗 *Profil & Info Usaha:* {$storeUrl}\n\n";

        return $text;
    }

    protected function getPublicUrl(): string
    {
        $profile = AppProfile::first();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }
}
