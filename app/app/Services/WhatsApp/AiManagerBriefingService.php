<?php

namespace App\Services\WhatsApp;

use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\NewsBanner;
use App\Models\PublicService;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Services\ApplicationProfileService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Generates plain WhatsApp briefings (morning digest, closing digest, and #ringkasan)
 * with zero web-Markdown or backticks.
 */
class AiManagerBriefingService
{
    public function buildMorningDigest(AiTrustedNumber $recipient, Collection $silentItems): string
    {
        $today = Carbon::now('Asia/Jakarta')->translatedFormat('l, d F Y');
        $isLeader = $recipient->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $recipient->hasScope(AiTrustedNumber::SCOPE_CAMAT);

        $waitingSvc = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('status', PublicService::STATUS_MENUNGGU)
            ->count();
        $processingSvc = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('status', PublicService::STATUS_DIPROSES)
            ->count();
        $pendingOld = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('desa_confirmation_status', PublicService::DESA_CONFIRM_MENUNGGU)
            ->count();

        $complaintQuery = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
            ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES]);
        if (! $isLeader) {
            $complaintQuery->where('is_sensitive', false);
        }
        $openComplaints = $complaintQuery->count();

        $lines = [
            '*RINGKASAN PAGI AI ASISTEN MANAGER*',
            "Tanggal: {$today}",
            '──────────────────',
            "• Layanan menunggu verifikasi: *{$waitingSvc}*",
            "• Layanan sedang diproses: *{$processingSvc}*",
            "• Menunggu konfirmasi OLD Desa: *{$pendingOld}*",
            "• Pengaduan terbuka: *{$openComplaints}*",
        ];

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI)) {
            $umkmPending = Schema::hasTable('umkm') ? Umkm::where('status', Umkm::STATUS_PENDING)->count() : 0;
            $blastDraft = Schema::hasTable('umkm_blast_campaigns') ? UmkmBlastCampaign::where('status', 'draft')->count() : 0;
            $lines[] = "• UMKM pending: *{$umkmPending}* | Draf blasting: *{$blastDraft}*";
        }

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)) {
            $draftNews = Schema::hasTable('berita') ? Berita::where('status', 'draft')->count() : 0;
            $activeBanners = Schema::hasTable('news_banners') ? NewsBanner::where('is_active', true)->count() : 0;
            $lines[] = "• Berita draf: *{$draftNews}* | Banner aktif: *{$activeBanners}*";
        }

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)) {
            $openKjd = Schema::hasTable('trantibum_kejadians')
                ? TrantibumKejadian::whereNotIn('status', ['selesai', 'Selesai'])->count()
                : 0;
            $lines[] = "• Kejadian Trantibum belum selesai: *{$openKjd}*";
        }

        if ($silentItems->isNotEmpty()) {
            $lines[] = '';
            $lines[] = "*Masuk Saat Jam Tenang ({$silentItems->count()}):*";
            foreach ($silentItems->take(8) as $idx => $item) {
                $n = $idx + 1;
                $lines[] = "{$n}. {$item->title} — {$item->summary}";
            }
            if ($silentItems->count() > 8) {
                $more = $silentItems->count() - 8;
                $lines[] = "• Dan {$more} item lainnya.";
            }
        }

        $baseUrl = rtrim((string) app(ApplicationProfileService::class)->getPublicUrl(), '/');
        $lines[] = '';
        $lines[] = "Dashboard: {$baseUrl}/kecamatan/pelayanan/inbox";
        $lines[] = 'Ketik *#antrean* untuk daftar berkas terbuka atau *#ringkasan* kapan saja.';

        return implode("\n", $lines);
    }

    public function buildClosingDigest(AiTrustedNumber $recipient): string
    {
        $todayStart = Carbon::now('Asia/Jakarta')->startOfDay();
        $todayLabel = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y');
        $isLeader = $recipient->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $recipient->hasScope(AiTrustedNumber::SCOPE_CAMAT);

        $enteredToday = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('created_at', '>=', $todayStart)
            ->count();
        $walkInToday = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('source', 'loket_kecamatan')
            ->where('created_at', '>=', $todayStart)
            ->count();
        $completedToday = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('status', PublicService::STATUS_SELESAI)
            ->where('updated_at', '>=', $todayStart)
            ->count();
        $remaining = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
            ->count();

        $avgRating = PublicService::whereNotNull('rating')
            ->where('feedback_at', '>=', $todayStart)
            ->avg('rating');
        $ratingText = $avgRating !== null ? number_format((float) $avgRating, 1).'/5' : 'Belum ada';

        $lines = [
            '*REKAP SORE LAYANAN KECAMATAN*',
            "Tanggal: {$todayLabel}",
            '──────────────────',
            "• Berkas masuk hari ini: *{$enteredToday}* (tatap muka: *{$walkInToday}*)",
            "• Selesai hari ini: *{$completedToday}*",
            "• Sisa antrean aktif: *{$remaining}*",
            "• Rata-rata rating hari ini: *{$ratingText}*",
        ];

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI)) {
            $publishedBlast = Schema::hasTable('umkm_blast_campaigns')
                ? UmkmBlastCampaign::where('status', 'published')->where('approved_at', '>=', $todayStart)->count()
                : 0;
            $lines[] = "• Blasting UMKM tayang hari ini: *{$publishedBlast}*";
        }

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)) {
            $pubNews = Schema::hasTable('berita')
                ? Berita::where('status', 'published')->where('published_at', '>=', $todayStart)->count()
                : 0;
            $lines[] = "• Berita terbit hari ini: *{$pubNews}*";
        }

        $lines[] = '──────────────────';
        $lines[] = 'Terima kasih atas pelayanan hari ini.';

        return implode("\n", $lines);
    }

    public function buildOnDemandSummary(AiTrustedNumber $recipient): string
    {
        $isLeader = $recipient->role === AiTrustedNumber::ROLE_SUPER_ADMIN || $recipient->hasScope(AiTrustedNumber::SCOPE_CAMAT);
        $waitingSvc = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('status', PublicService::STATUS_MENUNGGU)
            ->count();
        $processingSvc = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('status', PublicService::STATUS_DIPROSES)
            ->count();
        $openComplaints = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
            ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
            ->when(! $isLeader, fn ($q) => $q->where('is_sensitive', false))
            ->count();
        $walkInToday = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
            ->where('source', 'loket_kecamatan')
            ->where('created_at', '>=', Carbon::now('Asia/Jakarta')->startOfDay())
            ->count();

        $lines = [
            '*RINGKASAN CEPAT SAAT INI*',
            '──────────────────',
            "• Layanan menunggu: *{$waitingSvc}*",
            "• Layanan diproses: *{$processingSvc}*",
            "• Walk-in loket hari ini: *{$walkInToday}*",
            "• Pengaduan terbuka: *{$openComplaints}*",
        ];

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_UMKM_EKONOMI)) {
            $umkmPending = Schema::hasTable('umkm') ? Umkm::where('status', Umkm::STATUS_PENDING)->count() : 0;
            $lines[] = "• UMKM menunggu verifikasi: *{$umkmPending}*";
        }

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_HUMAS_BERITA)) {
            $draftNews = Schema::hasTable('berita') ? Berita::where('status', 'draft')->count() : 0;
            $lines[] = "• Berita draf: *{$draftNews}*";
        }

        if ($isLeader || $recipient->hasScope(AiTrustedNumber::SCOPE_TRANTIBUM)) {
            $openKjd = Schema::hasTable('trantibum_kejadians')
                ? TrantibumKejadian::whereNotIn('status', ['selesai', 'Selesai'])->count()
                : 0;
            $lines[] = "• Trantibum terbuka: *{$openKjd}*";
        }

        $lines[] = '──────────────────';
        $lines[] = 'Ketik *#antrean* untuk rincian, atau *#cek KODE* untuk lacak satu berkas.';

        return implode("\n", $lines);
    }
}
