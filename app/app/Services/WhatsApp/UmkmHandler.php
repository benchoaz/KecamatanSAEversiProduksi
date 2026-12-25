<?php

namespace App\Services\WhatsApp;

use App\Models\Umkm;
use App\Models\UmkmLocal;

class UmkmHandler
{
    /**
     * Interactive featured listing when citizen opens Menu 2 (PRODUK UMKM) or types "umkm".
     */
    public function browseFeatured(): array
    {
        $baseUrl = $this->getPublicUrl();
        $region = appProfile()?->full_region_name ?? 'Kecamatan Besuk';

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
                'reply' => "📣 *PROMOSI UMKM {$region}*\n\nSaat ini direktori promosi usaha warga sedang diperbarui. Kunjungi halaman etalase resmi kami di:\n👉 {$baseUrl}/ekonomi?tab=produk\n\n➕ *Punya usaha/produk lokal?* Ketik *DAFTAR PROMOSI* untuk dibantu promosi gratis di FB, IG & TikTok resmi {$region}.\n\nKetik *MENU* untuk kembali.",
                'state_update' => null,
            ];
        }

        $msg = "📣 *PROMOSI USAHA & PRODUK WARGA*\n_{$region}_\n\n";
        $num = 1;

        foreach ($umkms as $u) {
            $msg .= $this->formatUmkmItem($u, $num++, $baseUrl);
        }
        foreach ($locals as $l) {
            $msg .= $this->formatLocalItem($l, $num++, $baseUrl);
        }

        $msg .= "━━━━━━━━━━━━━━━━━\n";
        $msg .= "🔎 *Cari usaha atau desa lain:*\nKetik nama produk/usaha (contoh: *madu*, *bakso*, *kerupuk*) atau nama desa (contoh: *desa bago*).\n\n";
        $msg .= "🌐 Direktori Promosi: {$baseUrl}/ekonomi?tab=produk\n";
        $msg .= "➕ _Punya usaha/produk lokal? Ketik *DAFTAR PROMOSI* untuk dibantu promosi gratis di FB, IG & TikTok resmi Kecamatan Besuk._\n";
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

        // Support village filter syntax like "desa bago"
        $desaFilter = null;
        if (preg_match('/^desa\s+(.+)$/iu', $cleanQuery, $m)) {
            $desaFilter = trim($m[1]);
        }

        $umkmsQuery = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(3)])
            ->where('status', Umkm::STATUS_AKTIF);

        if ($desaFilter !== null) {
            $umkmsQuery->where('desa', 'LIKE', "%{$desaFilter}%");
        } else {
            $umkmsQuery->where(function ($q) use ($cleanQuery) {
                $q->where('nama_usaha', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('jenis_usaha', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('desa', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('deskripsi', 'LIKE', "%{$cleanQuery}%")
                    ->orWhereHas('products', function ($pq) use ($cleanQuery) {
                        $pq->where('is_available', true)
                            ->where('nama_produk', 'LIKE', "%{$cleanQuery}%");
                    });
            });
        }

        $umkms = $umkmsQuery->limit(5)->get();
        $existingNames = $umkms->pluck('nama_usaha')->map(fn ($n) => strtolower(trim($n)))->all();

        $locals = collect();
        if ($umkms->count() < 5) {
            $term = $desaFilter ?? $cleanQuery;
            $locals = UmkmLocal::where('module', UmkmLocal::MODULE_UMKM)
                ->where('is_verified', true)
                ->where('is_active', true)
                ->where('is_flagged', false)
                ->where(function ($q) use ($term) {
                    $q->where('name', 'LIKE', "%{$term}%")
                        ->orWhere('product', 'LIKE', "%{$term}%")
                        ->orWhere('address', 'LIKE', "%{$term}%")
                        ->orWhere('description', 'LIKE', "%{$term}%");
                })
                ->limit(5 - $umkms->count())
                ->get()
                ->filter(fn ($l) => ! in_array(strtolower(trim($l->name)), $existingNames, true));
        }

        $total = $umkms->count() + $locals->count();
        if ($total === 0) {
            return [
                'success' => true,
                'intent' => 'umkm',
                'not_found' => true,
                'reply' => "😔 *Maaf*, belum ditemukan UMKM/produk dengan kata kunci \"*{$cleanQuery}*\".\n\n".
                    "Silakan coba kata kunci lain (contoh: *madu*, *bakso*, *kerupuk*, atau *desa bago*).\n".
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
        $profile = \App\Models\AppProfile::first();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }
}
