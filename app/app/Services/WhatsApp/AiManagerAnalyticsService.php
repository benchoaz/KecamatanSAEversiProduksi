<?php

namespace App\Services\WhatsApp;

use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\NewsBanner;
use App\Models\PublicService;
use App\Models\SecurityControl;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\WaDecisionMessageLink;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for Fase 4 executive analytics, #laporan WA commands,
 * Camat executive closing digest, and the observability/legal audit dashboard.
 */
class AiManagerAnalyticsService
{
    public const ALLOWED_DAYS = [7, 30, 90, 365];

    public const SCOPE_LABELS = [
        AiTrustedNumber::SCOPE_CAMAT => 'Camat / Pimpinan',
        AiTrustedNumber::SCOPE_PELAYANAN_CAPIL => 'Pelayanan & Capil',
        AiTrustedNumber::SCOPE_PEMERINTAHAN => 'Pemerintahan',
        AiTrustedNumber::SCOPE_KESRA => 'Kesra',
        AiTrustedNumber::SCOPE_PENGADUAN => 'Pengaduan Warga',
        AiTrustedNumber::SCOPE_UMKM_EKONOMI => 'UMKM & Ekonomi',
        AiTrustedNumber::SCOPE_HUMAS_BERITA => 'Humas & Berita',
        AiTrustedNumber::SCOPE_TRANTIBUM => 'Trantibum & Linmas',
        AiTrustedNumber::SCOPE_SISTEM_KEAMANAN => 'Sistem & Keamanan',
    ];

    /**
     * Zero-PII phone masking (e.g. 6281234567890 -> 6281xxxx890).
     */
    public function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return '-';
        }

        if (strlen($digits) <= 7) {
            return substr($digits, 0, 2).'xxxx'.substr($digits, -1);
        }

        return substr($digits, 0, 4).'xxxx'.substr($digits, -3);
    }

    public function scopeLabel(string $scope): string
    {
        return self::SCOPE_LABELS[$scope] ?? ucwords(str_replace('_', ' ', $scope));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getExecutiveMetrics(Carbon $from, Carbon $to): array
    {
        $pelayanan = [
            'total' => 0,
            'walk_in' => 0,
            'selesai' => 0,
            'ditolak' => 0,
            'terbuka' => 0,
            'camat_acc' => 0,
            'avg_rating' => null,
            'low_rating' => 0,
        ];

        $pengaduan = [
            'total' => 0,
            'selesai' => 0,
            'sla_breached' => 0,
            'terbuka' => 0,
        ];

        if (Schema::hasTable('public_services')) {
            $pelayanan['total'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                ->whereBetween('created_at', [$from, $to])
                ->count();

            if (Schema::hasColumn('public_services', 'source')) {
                $pelayanan['walk_in'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                    ->where('source', 'loket_kecamatan')
                    ->whereBetween('created_at', [$from, $to])
                    ->count();
            }

            $pelayanan['selesai'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                ->where('status', PublicService::STATUS_SELESAI)
                ->whereBetween('updated_at', [$from, $to])
                ->count();

            $pelayanan['ditolak'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                ->where('status', PublicService::STATUS_DITOLAK)
                ->whereBetween('updated_at', [$from, $to])
                ->count();

            $pelayanan['terbuka'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->count();

            if (Schema::hasColumn('public_services', 'camat_approved_at')) {
                $pelayanan['camat_acc'] = PublicService::where('category', PublicService::CATEGORY_PELAYANAN)
                    ->whereNotNull('camat_approved_at')
                    ->whereBetween('camat_approved_at', [$from, $to])
                    ->count();
            }

            if (Schema::hasColumn('public_services', 'rating') && Schema::hasColumn('public_services', 'feedback_at')) {
                $avgRating = PublicService::whereNotNull('rating')
                    ->whereBetween('feedback_at', [$from, $to])
                    ->avg('rating');
                $pelayanan['avg_rating'] = $avgRating !== null ? round((float) $avgRating, 1) : null;

                $pelayanan['low_rating'] = PublicService::whereNotNull('rating')
                    ->where('rating', '<=', 2)
                    ->whereBetween('feedback_at', [$from, $to])
                    ->count();
            }

            $pengaduan['total'] = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->whereBetween('created_at', [$from, $to])
                ->count();

            $pengaduan['selesai'] = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->where('status', PublicService::STATUS_SELESAI)
                ->whereBetween('updated_at', [$from, $to])
                ->count();

            if (Schema::hasColumn('public_services', 'sla_breached_at')) {
                $pengaduan['sla_breached'] = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                    ->whereNotNull('sla_breached_at')
                    ->whereBetween('sla_breached_at', [$from, $to])
                    ->count();
            }

            $pengaduan['terbuka'] = PublicService::where('category', PublicService::CATEGORY_PENGADUAN)
                ->whereIn('status', [PublicService::STATUS_MENUNGGU, PublicService::STATUS_DIPROSES])
                ->count();
        }

        $umkm = [
            'verified' => 0,
            'pending' => 0,
            'blast_published' => 0,
            'blast_withdrawn' => 0,
        ];

        if (Schema::hasTable('umkm')) {
            $umkm['verified'] = Umkm::where('status', Umkm::STATUS_AKTIF)
                ->whereBetween('updated_at', [$from, $to])
                ->count();
            $umkm['pending'] = Umkm::where('status', Umkm::STATUS_PENDING)->count();
        }

        if (Schema::hasTable('umkm_blast_campaigns')) {
            $hasApprovedAt = Schema::hasColumn('umkm_blast_campaigns', 'approved_at');
            $umkm['blast_published'] = UmkmBlastCampaign::where('status', 'published')
                ->where(function (Builder $q) use ($from, $to, $hasApprovedAt) {
                    if ($hasApprovedAt) {
                        $q->whereBetween('approved_at', [$from, $to])
                            ->orWhere(function (Builder $sub) use ($from, $to) {
                                $sub->whereNull('approved_at')
                                    ->whereBetween('created_at', [$from, $to]);
                            });
                    } else {
                        $q->whereBetween('created_at', [$from, $to]);
                    }
                })
                ->count();

            $umkm['blast_withdrawn'] = UmkmBlastCampaign::where('status', 'withdrawn')
                ->whereBetween('updated_at', [$from, $to])
                ->count();
        }

        $humas = [
            'berita_published' => 0,
            'berita_draft' => 0,
            'banners_active' => 0,
        ];

        if (Schema::hasTable('berita')) {
            $dateCol = Schema::hasColumn('berita', 'published_at') ? 'published_at' : 'updated_at';
            $humas['berita_published'] = Berita::where('status', 'published')
                ->where(function (Builder $q) use ($from, $to, $dateCol) {
                    $q->whereBetween($dateCol, [$from, $to]);
                    if ($dateCol !== 'updated_at') {
                        $q->orWhere(function (Builder $sub) use ($from, $to) {
                            $sub->whereNull('published_at')
                                ->whereBetween('updated_at', [$from, $to]);
                        });
                    }
                })
                ->count();
            $humas['berita_draft'] = Berita::where('status', 'draft')->count();
        }

        if (Schema::hasTable('news_banners')) {
            $humas['banners_active'] = NewsBanner::where('is_active', true)->count();
        }

        $trantibum = [
            'kejadian_total' => 0,
            'kejadian_selesai' => 0,
            'kejadian_terbuka' => 0,
        ];

        if (Schema::hasTable('trantibum_kejadians')) {
            $trantibum['kejadian_total'] = TrantibumKejadian::whereBetween('created_at', [$from, $to])->count();
            $trantibum['kejadian_selesai'] = TrantibumKejadian::whereIn('status', ['selesai', 'Selesai'])
                ->whereBetween('updated_at', [$from, $to])
                ->count();
            $trantibum['kejadian_terbuka'] = TrantibumKejadian::whereNotIn('status', ['selesai', 'Selesai'])->count();
        }

        $decisions = [
            'total_cards' => 0,
            'resolved_cards' => 0,
            'pending_cards' => 0,
            'avg_response_minutes' => null,
        ];

        if (Schema::hasTable('wa_decision_message_links')) {
            $links = WaDecisionMessageLink::whereBetween('created_at', [$from, $to])
                ->get(['id', 'created_at', 'resolved_at']);
            $decisions['total_cards'] = $links->count();
            $resolvedLinks = $links->filter(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            $decisions['resolved_cards'] = $resolvedLinks->count();
            $decisions['pending_cards'] = $decisions['total_cards'] - $decisions['resolved_cards'];

            if ($resolvedLinks->isNotEmpty()) {
                $totalMinutes = $resolvedLinks->sum(function (WaDecisionMessageLink $link) {
                    return $this->diffMinutesSafe($link->created_at, $link->resolved_at);
                });
                $decisions['avg_response_minutes'] = (int) round($totalMinutes / $resolvedLinks->count());
            }
        }

        $security = [
            'active_controls' => 0,
            'commands_total' => 0,
            'commands_failed' => 0,
        ];

        if (Schema::hasTable('security_controls')) {
            $security['active_controls'] = SecurityControl::activeNow()->count();
        }

        if (Schema::hasTable('ai_command_logs')) {
            $security['commands_total'] = AiCommandLog::whereBetween('created_at', [$from, $to])->count();
            $security['commands_failed'] = AiCommandLog::whereBetween('created_at', [$from, $to])
                ->whereIn('execution_status', ['failed', 'denied'])
                ->count();
        }

        return [
            'pelayanan' => $pelayanan,
            'pengaduan' => $pengaduan,
            'umkm' => $umkm,
            'humas' => $humas,
            'trantibum' => $trantibum,
            'decisions' => $decisions,
            'security' => $security,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getScopePerformance(Carbon $from, Carbon $to): array
    {
        $grouped = collect();
        if (Schema::hasTable('wa_decision_message_links')) {
            $grouped = WaDecisionMessageLink::whereBetween('created_at', [$from, $to])
                ->get(['scope', 'created_at', 'resolved_at'])
                ->groupBy('scope');
        }

        $rows = [];
        foreach (AiTrustedNumber::ALL_SCOPES as $scope) {
            /** @var Collection<int, WaDecisionMessageLink> $items */
            $items = $grouped->get($scope, collect());
            $total = $items->count();
            $resolvedItems = $items->filter(fn (WaDecisionMessageLink $l) => $l->resolved_at !== null);
            $resolved = $resolvedItems->count();
            $pending = $total - $resolved;
            $completionRate = $total > 0 ? (int) round(($resolved / $total) * 100) : 0;

            $avgMinutes = null;
            if ($resolved > 0) {
                $totalMinutes = $resolvedItems->sum(function (WaDecisionMessageLink $link) {
                    return $this->diffMinutesSafe($link->created_at, $link->resolved_at);
                });
                $avgMinutes = (int) round($totalMinutes / $resolved);
            }

            $rows[] = [
                'scope' => $scope,
                'label' => $this->scopeLabel($scope),
                'total' => $total,
                'resolved' => $resolved,
                'pending' => $pending,
                'completion_rate' => $completionRate,
                'avg_minutes' => $avgMinutes,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateDecisionAudit(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        if (! Schema::hasTable('wa_decision_message_links')) {
            return new ConcretePaginator([], 0, $perPage);
        }

        return $this->buildAuditQuery($filters)
            ->latest('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function exportDecisionAuditRows(array $filters): array
    {
        if (! Schema::hasTable('wa_decision_message_links')) {
            return [];
        }

        $links = $this->buildAuditQuery($filters)
            ->latest('created_at')
            ->limit(5000)
            ->get();

        $rows = [];
        foreach ($links as $link) {
            $trusted = $link->resolvedByTrusted;
            $linkedUser = $trusted?->user;
            $subjectRef = $link->subject_uuid !== null && $link->subject_uuid !== ''
                ? (string) $link->subject_uuid
                : (string) ($link->subject_id ?? '-');

            $durationMinutes = ($link->created_at && $link->resolved_at)
                ? $this->diffMinutesSafe($link->created_at, $link->resolved_at)
                : '';

            $rawExecutorPhone = $trusted?->phone_number ?: $link->phone;

            $rows[] = [
                'waktu_kirim' => $link->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                'waktu_putus' => $link->resolved_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                'durasi_menit' => $durationMinutes,
                'bidang' => $this->scopeLabel((string) $link->scope),
                'subjek_tipe' => (string) ($link->subject_type ?? '-'),
                'subjek_ref' => $subjectRef,
                'status' => $link->isResolved() ? 'diputus' : 'menunggu',
                'aksi' => (string) ($link->resolution_action ?? '-'),
                'petugas_nama' => (string) ($trusted?->name ?? '-'),
                'petugas_akun' => $linkedUser?->username ? '@'.$linkedUser->username : '-',
                'no_wa_tersamar' => $this->maskPhone($rawExecutorPhone),
                'wa_message_id' => (string) ($link->wa_message_id ?? '-'),
            ];
        }

        return $rows;
    }

    public function getActiveSecurityControls(): Collection
    {
        if (! Schema::hasTable('security_controls')) {
            return collect();
        }

        return SecurityControl::with('createdByTrusted')
            ->activeNow()
            ->latest()
            ->limit(20)
            ->get();
    }

    public function getRecentCommandLogs(int $limit = 15): Collection
    {
        if (! Schema::hasTable('ai_command_logs')) {
            return collect();
        }

        return AiCommandLog::with('trustedNumber')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function buildExecutiveReportText(string $period = 'minggu'): string
    {
        $isMonthly = str_starts_with(strtolower(trim($period)), 'bulan');
        $days = $isMonthly ? 30 : 7;
        $label = $isMonthly ? '30 HARI TERAKHIR (BULANAN)' : '7 HARI TERAKHIR (MINGGUAN)';

        $to = Carbon::now('Asia/Jakarta');
        $from = $to->copy()->subDays($days);

        $metrics = $this->getExecutiveMetrics($from, $to);
        $scopeStats = $this->getScopePerformance($from, $to);

        $p = $metrics['pelayanan'];
        $g = $metrics['pengaduan'];
        $u = $metrics['umkm'];
        $h = $metrics['humas'];
        $t = $metrics['trantibum'];
        $d = $metrics['decisions'];
        $s = $metrics['security'];

        $ratingText = $p['avg_rating'] !== null ? number_format((float) $p['avg_rating'], 1).'/5' : 'Belum ada';
        $avgCardText = $d['avg_response_minutes'] !== null ? $d['avg_response_minutes'].' menit' : 'Belum ada';

        $lines = [
            "*LAPORAN EKSEKUTIF — {$label}*",
            'Periode: '.$from->translatedFormat('d M Y').' s.d. '.$to->translatedFormat('d M Y'),
            '──────────────────',
            '*Pelayanan & Walk-In:*',
            "• Berkas masuk: *{$p['total']}* (tatap muka: *{$p['walk_in']}*)",
            "• Selesai: *{$p['selesai']}* | Ditolak: *{$p['ditolak']}* | ACC Camat: *{$p['camat_acc']}*",
            "• Antrean terbuka saat ini: *{$p['terbuka']}*",
            "• Rata-rata rating: *{$ratingText}* (rating rendah <=2: *{$p['low_rating']}*)",
            '',
            '*Pengaduan Warga & SLA:*',
            "• Aduan masuk: *{$g['total']}* | Selesai: *{$g['selesai']}*",
            "• Lewat SLA: *{$g['sla_breached']}* | Terbuka saat ini: *{$g['terbuka']}*",
            '',
            '*Ekonomi UMKM & Blasting:*',
            "• UMKM terverifikasi/aktif: *{$u['verified']}* (pending: *{$u['pending']}*)",
            "• Blasting tayang: *{$u['blast_published']}* | Takedown: *{$u['blast_withdrawn']}*",
            '',
            '*Humas & Trantibum:*',
            "• Berita terbit: *{$h['berita_published']}* (draf: *{$h['berita_draft']}*) | Banner aktif: *{$h['banners_active']}*",
            "• Kejadian Trantibum: *{$t['kejadian_total']}* (selesai: *{$t['kejadian_selesai']}*, terbuka: *{$t['kejadian_terbuka']}*)",
            '',
            '*Kecepatan Respon Kartu Keputusan WA:*',
            "• Total kartu: *{$d['total_cards']}* | Diputus: *{$d['resolved_cards']}* | Menunggu: *{$d['pending_cards']}*",
            "• Rata-rata waktu putus: *{$avgCardText}*",
        ];

        $activeScopes = collect($scopeStats)
            ->filter(fn (array $row) => $row['total'] > 0)
            ->sortByDesc('total')
            ->take(5);

        if ($activeScopes->isNotEmpty()) {
            foreach ($activeScopes as $row) {
                $avg = $row['avg_minutes'] !== null ? $row['avg_minutes'].' mnt' : '-';
                $lines[] = "• {$row['label']}: {$row['resolved']}/{$row['total']} diputus (rata-rata {$avg})";
            }
        }

        $lines[] = '';
        $lines[] = '*Keamanan Sistem:*';
        $lines[] = "• Kontrol keamanan aktif: *{$s['active_controls']}*";
        $lines[] = "• Perintah AI: *{$s['commands_total']}* (gagal/ditolak: *{$s['commands_failed']}*)";

        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');
        $lines[] = '';
        $lines[] = "Audit lengkap: {$baseUrl}/kecamatan/settings/bot/ai-manager-audit";

        return implode("\n", $lines);
    }

    public function buildCamatExecutiveDigest(): string
    {
        $now = Carbon::now('Asia/Jakarta');
        $from = $now->copy()->startOfDay();
        $metrics = $this->getExecutiveMetrics($from, $now);

        $p = $metrics['pelayanan'];
        $g = $metrics['pengaduan'];
        $u = $metrics['umkm'];
        $h = $metrics['humas'];
        $t = $metrics['trantibum'];
        $d = $metrics['decisions'];
        $s = $metrics['security'];

        $ratingText = $p['avg_rating'] !== null ? number_format((float) $p['avg_rating'], 1).'/5' : 'Belum ada';
        $avgCardText = $d['avg_response_minutes'] !== null ? $d['avg_response_minutes'].' menit' : '-';

        $baseUrl = rtrim((string) (appProfile()->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');

        return implode("\n", [
            '*RINGKASAN EKSEKUTIF HARIAN CAMAT*',
            'Tanggal: '.$now->translatedFormat('l, d F Y'),
            '──────────────────',
            "• Pelayanan masuk: *{$p['total']}* (tatap muka: *{$p['walk_in']}*)",
            "• Selesai: *{$p['selesai']}* | ACC Camat: *{$p['camat_acc']}* | Sisa antrean: *{$p['terbuka']}*",
            "• Rating hari ini: *{$ratingText}* (<=2: *{$p['low_rating']}*)",
            "• Pengaduan: masuk *{$g['total']}*, selesai *{$g['selesai']}*, lewat SLA *{$g['sla_breached']}*, terbuka *{$g['terbuka']}*",
            "• UMKM aktif baru: *{$u['verified']}* | Blasting tayang: *{$u['blast_published']}* | Takedown: *{$u['blast_withdrawn']}*",
            "• Berita terbit: *{$h['berita_published']}* | Banner aktif: *{$h['banners_active']}*",
            "• Trantibum hari ini: *{$t['kejadian_total']}* (terbuka: *{$t['kejadian_terbuka']}*)",
            "• Respon kartu WA: *{$d['resolved_cards']}/{$d['total_cards']}* diputus (rata-rata {$avgCardText})",
            "• Kontrol keamanan aktif: *{$s['active_controls']}*",
            '──────────────────',
            'Ketik *#laporan minggu* atau *#laporan bulan* untuk rekap periodik.',
            "Dashboard audit: {$baseUrl}/kecamatan/settings/bot/ai-manager-audit",
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function buildAuditQuery(array $filters): Builder
    {
        $days = (int) ($filters['days'] ?? 30);
        if (! in_array($days, self::ALLOWED_DAYS, true)) {
            $days = 30;
        }

        $to = Carbon::now('Asia/Jakarta');
        $from = $to->copy()->subDays($days);

        $query = WaDecisionMessageLink::with(['resolvedByTrusted.user'])
            ->whereBetween('created_at', [$from, $to]);

        $scope = trim((string) ($filters['scope'] ?? ''));
        if ($scope !== '' && in_array($scope, AiTrustedNumber::ALL_SCOPES, true)) {
            $query->where('scope', $scope);
        }

        $status = strtolower(trim((string) ($filters['status'] ?? 'all')));
        if ($status === 'resolved') {
            $query->whereNotNull('resolved_at');
        } elseif ($status === 'pending') {
            $query->whereNull('resolved_at');
        }

        return $query;
    }

    protected function diffMinutesSafe(?Carbon $start, ?Carbon $end): int
    {
        if (! $start || ! $end) {
            return 0;
        }

        return (int) round(abs($start->diffInMinutes($end, true)));
    }
}
