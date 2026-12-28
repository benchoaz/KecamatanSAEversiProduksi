<?php

namespace App\Services\WhatsApp;

use App\Models\AppProfile;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Services\FaqSearchService;

class SyaratHandler
{
    protected FaqSearchService $faqSearchService;

    public function __construct(FaqSearchService $faqSearchService)
    {
        $this->faqSearchService = $faqSearchService;
    }

    /**
     * Search for requirements/syarat based on query
     */
    public function search(string $query): array
    {
        $query = trim(strtolower($query));
        \Log::info('SyaratHandler searching for: '.$query);

        // If empty query, show available categories
        if (empty($query)) {
            return [
                'success' => true,
                'intent' => 'syarat_list',
                'reply' => $this->getCategoriesList(),
                'state_update' => null,
            ];
        }

        // Search using unified FaqSearchService
        $data = $this->faqSearchService->search($query);

        if ($data['found']) {
            if (isset($data['multiple']) && $data['multiple']) {
                return [
                    'success' => true,
                    'intent' => 'syarat_suggestions',
                    'reply' => $this->formatSuggestions($data['results']),
                    'state_update' => null,
                ];
            }

            // Single match
            $top = $data['results'][0];

            return [
                'success' => true,
                'intent' => 'syarat',
                'reply' => $this->formatResultAnswer($top),
                'state_update' => null,
            ];
        }

        // No match found - show suggestions
        return [
            'success' => true,
            'intent' => 'syarat_not_found',
            'reply' => $this->getNotFoundMessage($query),
            'state_update' => null,
        ];
    }

    /**
     * Format multiple suggestions into a numbered list for WhatsApp
     */
    protected function formatSuggestions(array $results): string
    {
        $reply = "Ditemukan beberapa topik yang relevan:\n\n";
        foreach ($results as $i => $res) {
            $num = $i + 1;
            $reply .= "{$num}. SYARAT ".strtoupper($res['question'])."\n";
        }
        $reply .= "\nSilakan ketik kata kunci yang lebih spesifik dari pilihan di atas.\n";
        $reply .= 'Ketik *MENU* atau *0* untuk kembali.';

        return $reply;
    }

    /**
     * Format single FAQ result for WhatsApp
     */
    protected function formatResultAnswer(array $result): string
    {
        $title = $result['question'];
        $answer = $result['answer'];
        $baseUrl = $this->getPublicUrl();

        $reply = "*{$title}*\n\n";
        $reply .= $answer;
        $reply .= "\n\nCatatan: Permohonan baru dapat diproses apabila seluruh foto/scan dokumen asli persyaratan sudah siap dilampirkan (maks. 2 MB per file). Jika ada dokumen yang belum Anda miliki, balas sebutkan nama dokumen tersebut agar kami bantu arahkan cara mengurusnya.";

        $link = $this->detectServiceLink($title);
        if ($link) {
            $fullUrl = str_starts_with($link, 'http') ? $link : "{$baseUrl}/{$link}";
            $reply .= "\n\nJika seluruh berkas sudah siap, ajukan melalui:\n{$fullUrl}";
        }

        $reply .= "\n\nKetik *SYARAT* untuk layanan lain, atau *MENU* / *0* untuk kembali.";

        return WhatsAppManager::formatForWhatsApp($reply);
    }

    /**
     * Format FAQ answer for WhatsApp with link
     */
    protected function formatFaqAnswer(PelayananFaq $faq): string
    {
        $serviceLink = $this->detectServiceLink($faq->keywords);
        $baseUrl = $this->getPublicUrl();

        $reply = "*{$faq->question}*\n\n";
        $reply .= $faq->answer;
        $reply .= "\n\nCatatan: Permohonan baru dapat diproses apabila seluruh foto/scan dokumen asli persyaratan sudah siap dilampirkan (maks. 2 MB per file).";

        if ($serviceLink) {
            $fullUrl = str_starts_with($serviceLink, 'http') ? $serviceLink : "{$baseUrl}/{$serviceLink}";
            $reply .= "\n\nJika seluruh berkas sudah siap, ajukan melalui:\n{$fullUrl}";
        }

        $reply .= "\n\nKetik *SYARAT* untuk layanan lain, atau *MENU* / *0* untuk kembali.";

        return WhatsAppManager::formatForWhatsApp($reply);
    }

    /**
     * Detect canonical /layanan/{slug} route from keywords, verifying MasterLayanan is active to prevent 404 links.
     */
    protected function detectServiceLink(string $keywords): ?string
    {
        // Ordered from most specific to general so 'akta kematian' matches before 'akta'
        $slugMap = [
            'akta kematian' => 'akta-kematian',
            'kematian' => 'akta-kematian',
            'meninggal' => 'akta-kematian',
            'kartu identitas anak' => 'kia',
            'ktp anak' => 'kia',
            'kia' => 'kia',
            'skpwni' => 'pindah',
            'pindah keluar' => 'pindah',
            'surat pindah' => 'pindah',
            'pindah' => 'pindah',
            'skdwni' => 'kedatangan',
            'kedatangan' => 'kedatangan',
            'pindah datang' => 'kedatangan',
            'kartu tanda penduduk' => 'ktp',
            'ktp' => 'ktp',
            'kartu keluarga' => 'kk',
            'kk' => 'kk',
            'akta lahir' => 'akta',
            'kelahiran' => 'akta',
            'akta' => 'akta',
            'akte' => 'akta',
            'tidak mampu' => 'sktm',
            'sktm' => 'sktm',
            'domisili' => 'domisili',
            'nikah' => 'nikah',
            'bpjs' => 'bpjs',
        ];

        $keywordsLower = strtolower($keywords);
        foreach ($slugMap as $keyword => $slug) {
            if (str_contains($keywordsLower, $keyword)) {
                $isActive = MasterLayanan::where('slug', $slug)
                    ->where('is_active', true)
                    ->exists();

                if ($isActive) {
                    return "layanan/{$slug}";
                }

                // Fallback when local MasterLayanan form is deactivated (never return a 404 URL)
                if ($slug === 'ktp') {
                    return 'https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp';
                }

                return '#layanan';
            }
        }

        return null;
    }

    /**
     * Get list of available categories
     */
    protected function getCategoriesList(): string
    {
        $baseUrl = $this->getPublicUrl();

        $reply = "🏛️ *SYARAT LAYANAN KECAMATAN*\n\n";
        $reply .= "Silakan ketik layanan yang Anda butuhkan:\n\n";

        $faqs = PelayananFaq::where('is_active', true)
            ->where('category', '!=', 'Darurat')
            ->orderBy('category')
            ->orderBy('priority', 'desc')
            ->get();

        if ($faqs->isEmpty()) {
            $reply .= "Belum ada layanan tersedia.\n";
        } else {
            $grouped = $faqs->groupBy('category');

            foreach ($grouped as $category => $items) {
                $reply .= "*{$category}:*\n";
                foreach ($items as $faq) {
                    $keywords = explode(',', $faq->keywords);
                    $mainKeyword = trim($keywords[0] ?? '');
                    $reply .= "- SYARAT {$mainKeyword}\n";
                }
                $reply .= "\n";
            }
        }

        $reply .= "Contoh: *syarat kk*, *syarat ktp*\n\n";
        $reply .= "Ajukan Secara Online:\n";
        $reply .= "{$baseUrl}/#layanan\n\n";
        $reply .= 'Ketik *MENU* atau *0* untuk kembali.';

        return $reply;
    }

    /**
     * Get not found message with suggestions
     */
    protected function getNotFoundMessage(string $query): string
    {
        $baseUrl = $this->getPublicUrl();

        $reply = "Maaf, tidak ditemukan informasi syarat untuk \"{$query}\".\n\n";
        $reply .= "Silakan coba kata kunci lain seperti:\n";
        $reply .= "- SYARAT KTP\n";
        $reply .= "- SYARAT KK\n";
        $reply .= "- SYARAT AKTA\n\n";
        $reply .= "Lihat Semua Layanan:\n";
        $reply .= "{$baseUrl}/#layanan\n\n";
        $reply .= "Ketik *SYARAT* untuk daftar lengkap.\n";
        $reply .= 'Ketik *MENU* atau *0* untuk kembali.';

        return $reply;
    }

    protected function getPublicUrl(): string
    {
        $profile = AppProfile::first();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) (config('services.app_defaults.public_base_url') ?: config('app.url')), '/');
    }
}
