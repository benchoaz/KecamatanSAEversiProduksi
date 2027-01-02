<?php

namespace App\Http\Controllers;

use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastClick;
use App\Models\UmkmProduct;
use Illuminate\Http\Request;

class UmkmSmartLinkController extends Controller
{
    protected const ALLOWED_SOURCES = ['facebook', 'instagram', 'tiktok', 'whatsapp', 'wa_bot', 'direct'];

    public function show(Request $request, string $slug)
    {
        $umkm = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)])
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug)->orWhere('id', $slug);
            })
            ->firstOrFail();

        $campaignId = $request->integer('c') ?: null;
        $campaign = $campaignId ? UmkmBlastCampaign::with('product')->where('umkm_id', $umkm->id)->find($campaignId) : null;
        $source = $this->normalizeSource((string) $request->query('src', 'direct'));

        $region = appProfile()->full_region_name ?: 'Kecamatan';
        $product = $campaign?->product ?? $umkm->products->first();
        $isWithdrawn = $this->isPromotionUnavailable($umkm, $campaign, $product);

        if (! $isWithdrawn) {
            UmkmBlastClick::create([
                'campaign_id' => $campaign?->id,
                'umkm_id' => $umkm->id,
                'source_platform' => $source,
                'event_type' => 'view_product',
                'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 180),
                'created_at' => now(),
            ]);
        }

        $ogImage = $isWithdrawn
            ? null
            : ($campaign?->poster_square_path
                ? asset('storage/'.$campaign->poster_square_path)
                : ($umkm->foto_usaha ? asset('storage/'.$umkm->foto_usaha) : null));

        $waRedirectUrl = $isWithdrawn
            ? null
            : route('umkm.smart_link.wa', array_filter([
                'slug' => $umkm->slug ?: $umkm->id,
                'c' => $campaign?->id,
                'src' => $source,
            ]));

        return view('public.umkm.smart_landing', compact(
            'umkm',
            'campaign',
            'product',
            'region',
            'ogImage',
            'source',
            'waRedirectUrl',
            'isWithdrawn'
        ));
    }

    public function redirectWhatsapp(Request $request, string $slug)
    {
        $umkm = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(1)])
            ->where(function ($q) use ($slug) {
                $q->where('slug', $slug)->orWhere('id', $slug);
            })
            ->firstOrFail();

        $campaignId = $request->integer('c') ?: null;
        $campaign = $campaignId ? UmkmBlastCampaign::with('product')->where('umkm_id', $umkm->id)->find($campaignId) : null;
        $source = $this->normalizeSource((string) $request->query('src', 'direct'));

        if ($this->isPromotionUnavailable($umkm, $campaign, $campaign?->product)) {
            return redirect()->route('umkm.smart_link', array_filter([
                'slug' => $umkm->slug ?: $umkm->id,
                'c' => $campaign?->id,
                'src' => $source,
            ]));
        }

        UmkmBlastClick::create([
            'campaign_id' => $campaign?->id,
            'umkm_id' => $umkm->id,
            'source_platform' => $source,
            'event_type' => 'click_whatsapp',
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 180),
            'created_at' => now(),
        ]);

        $digits = preg_replace('/[^0-9]/', '', (string) $umkm->no_wa);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif ($digits !== '' && ! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        if ($digits === '') {
            return redirect()->route('umkm.smart_link', $umkm->slug ?: $umkm->id)
                ->with('error', 'Nomor WhatsApp penjual belum tersedia.');
        }

        $region = appProfile()->full_region_name ?: 'Kecamatan';
        $itemLabel = $campaign?->product?->nama_produk ?? $umkm->jenis_usaha;
        $msg = "Halo {$umkm->nama_usaha}, saya melihat promosi *{$itemLabel}* dari {$region}. Apakah masih tersedia?";

        return redirect()->away('https://wa.me/'.$digits.'?text='.urlencode($msg));
    }

    protected function isPromotionUnavailable(Umkm $umkm, ?UmkmBlastCampaign $campaign, ?UmkmProduct $product): bool
    {
        if (! in_array($umkm->status, [Umkm::STATUS_AKTIF, Umkm::STATUS_PENDING], true)) {
            return true;
        }

        if ($campaign && in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return true;
        }

        if ($campaign?->product && ! (bool) $campaign->product->is_available) {
            return true;
        }

        if ($product && ! (bool) $product->is_available) {
            return true;
        }

        return false;
    }

    protected function normalizeSource(string $src): string
    {
        $src = strtolower(trim($src));

        return in_array($src, self::ALLOWED_SOURCES, true) ? $src : 'direct';
    }
}
