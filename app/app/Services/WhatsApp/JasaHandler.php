<?php

namespace App\Services\WhatsApp;

use App\Models\UmkmLocal;
use App\Models\WorkDirectory;

class JasaHandler
{
    /**
     * Unified JASA search across WorkDirectory (web primary source) and verified UmkmLocal (module = 'jasa').
     */
    public function search(string $query): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return [
                'success' => true,
                'intent' => 'jasa',
                'reply' => "🔧 *Cari Jasa & Tenaga Ahli*\nSilakan ketik jenis jasa yang Anda cari.\nContoh: *jasa tukang*, *jasa ojek*, *service ac*\n\nKetik *MENU* untuk kembali.",
                'state_update' => 'MENU_JASA',
            ];
        }

        // 1. Primary source matching /ekonomi?tab=jasa
        $workItems = WorkDirectory::public()
            ->where(function ($q) use ($cleanQuery) {
                $q->where('display_name', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('job_title', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('job_category', 'LIKE', "%{$cleanQuery}%")
                    ->orWhere('service_area', 'LIKE', "%{$cleanQuery}%");
            })
            ->limit(5)
            ->get();

        $existingNames = $workItems->pluck('display_name')->map(fn ($n) => strtolower(trim((string) $n)))->all();

        // 2. Fallback verified UmkmLocal (module = 'jasa') without duplicates
        $localItems = collect();
        if ($workItems->count() < 5) {
            $localItems = UmkmLocal::where('module', UmkmLocal::MODULE_JASA)
                ->where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->where(function ($q) use ($cleanQuery) {
                    $q->where('name', 'LIKE', "%{$cleanQuery}%")
                        ->orWhere('product', 'LIKE', "%{$cleanQuery}%")
                        ->orWhere('description', 'LIKE', "%{$cleanQuery}%")
                        ->orWhere('address', 'LIKE', "%{$cleanQuery}%");
                })
                ->limit(5 - $workItems->count())
                ->get()
                ->filter(fn ($l) => ! in_array(strtolower(trim((string) $l->name)), $existingNames, true));
        }

        $total = $workItems->count() + $localItems->count();
        if ($total === 0) {
            $baseUrl = $this->getPublicUrl();

            return [
                'success' => true,
                'intent' => 'jasa',
                'reply' => "😔 *Maaf*, belum ditemukan penyedia jasa dengan kata kunci \"*{$cleanQuery}*\".\n\n".
                    "• Coba kata kunci lain (contoh: *tukang*, *ojek*, *service ac*)\n".
                    "• Lihat direktori web: {$baseUrl}/ekonomi?tab=jasa\n".
                    "• Mau mendaftarkan jasa Anda? {$baseUrl}/ekonomi/daftar\n\n".
                    'Ketik *MENU* untuk kembali.',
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
            $opStatus = method_exists($w, 'getOperationalStatusAttribute') ? $w->operational_status : ['is_open' => ! ($w->is_on_holiday ?? false), 'label' => ($w->is_on_holiday ?? false) ? 'Libur' : 'Buka'];
            $dot = ($opStatus['is_open'] ?? true) ? '🟢' : '🔴';

            $message .= "{$num}. {$dot} *{$w->display_name}* [{$opStatus['label']}]\n";
            if ($w->job_title) {
                $message .= "   🔧 {$w->job_title}\n";
            }
            if ($w->service_area) {
                $message .= "   📍 Area: {$w->service_area}\n";
            }
            if ($w->contact_phone) {
                $message .= "   📱 WA: {$w->contact_phone}\n";
            }
            $message .= "\n";
            $num++;
        }

        foreach ($localItems as $jasa) {
            $opStatus = $jasa->operational_status;
            $dot = $opStatus['is_open'] ? '🟢' : '🔴';

            $message .= "{$num}. {$dot} *{$jasa->name}* [{$opStatus['label']}]\n";
            if ($jasa->address) {
                $message .= "   📍 {$jasa->address}\n";
            }
            if ($jasa->operating_hours) {
                $message .= "   🕒 Jam: {$jasa->operating_hours}\n";
            }
            if ($jasa->contact_wa) {
                $message .= "   📱 WA: {$jasa->contact_wa}\n";
            }
            if ($jasa->product) {
                $message .= "   🔧 {$jasa->product}\n";
            }
            $message .= "\n";
            $num++;
        }

        $baseUrl = $this->getPublicUrl();
        $message .= "🌐 Direktori lengkap: {$baseUrl}/ekonomi?tab=jasa\n";
        $message .= '_Ketik kata kunci lain untuk mencari lagi, atau ketik MENU untuk kembali._';

        return $message;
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
