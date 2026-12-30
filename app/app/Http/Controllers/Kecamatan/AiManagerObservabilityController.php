<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\AiTrustedNumber;
use App\Services\WhatsApp\AiManagerAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiManagerObservabilityController extends Controller
{
    public function index(Request $request, AiManagerAnalyticsService $analytics)
    {
        $filters = $this->resolveFilters($request);

        $to = Carbon::now('Asia/Jakarta');
        $from = $to->copy()->subDays($filters['days']);

        $metrics = $analytics->getExecutiveMetrics($from, $to);
        $scopeStats = $analytics->getScopePerformance($from, $to);
        $auditLinks = $analytics->paginateDecisionAudit($filters, 25);
        $activeControls = $analytics->getActiveSecurityControls();
        $commandLogs = $analytics->getRecentCommandLogs(15);
        $allScopes = AiTrustedNumber::ALL_SCOPES;
        $scopeLabels = AiManagerAnalyticsService::SCOPE_LABELS;

        return view('kecamatan.settings.ai-manager-audit', compact(
            'filters',
            'from',
            'to',
            'metrics',
            'scopeStats',
            'auditLinks',
            'activeControls',
            'commandLogs',
            'allScopes',
            'scopeLabels',
            'analytics'
        ));
    }

    public function exportCsv(Request $request, AiManagerAnalyticsService $analytics): StreamedResponse
    {
        $filters = $this->resolveFilters($request);
        $rows = $analytics->exportDecisionAuditRows($filters);
        $filename = 'audit-ai-manager-'.Carbon::now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for clean Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Waktu Kirim (WIB)',
                'Waktu Putus (WIB)',
                'Durasi (Menit)',
                'Bidang',
                'Tipe Subjek',
                'Referensi Subjek',
                'Status',
                'Aksi Keputusan',
                'Nama Petugas',
                'Akun Web Tertaut',
                'No WA (Tersamar)',
                'WA Message ID',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['waktu_kirim'],
                    $row['waktu_putus'],
                    $row['durasi_menit'],
                    $row['bidang'],
                    $row['subjek_tipe'],
                    $row['subjek_ref'],
                    $row['status'],
                    $row['aksi'],
                    $row['petugas_nama'],
                    $row['petugas_akun'],
                    $row['no_wa_tersamar'],
                    $row['wa_message_id'],
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{days: int, scope: string, status: string}
     */
    protected function resolveFilters(Request $request): array
    {
        $days = (int) $request->query('days', 30);
        if (! in_array($days, AiManagerAnalyticsService::ALLOWED_DAYS, true)) {
            $days = 30;
        }

        $scope = trim((string) $request->query('scope', ''));
        if ($scope !== '' && ! in_array($scope, AiTrustedNumber::ALL_SCOPES, true)) {
            $scope = '';
        }

        $status = strtolower(trim((string) $request->query('status', 'all')));
        if (! in_array($status, ['all', 'resolved', 'pending'], true)) {
            $status = 'all';
        }

        return [
            'days' => $days,
            'scope' => $scope,
            'status' => $status,
        ];
    }
}
