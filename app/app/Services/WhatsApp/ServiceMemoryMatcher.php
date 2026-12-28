<?php

namespace App\Services\WhatsApp;

use App\Models\AiGlobalMemory;
use App\Models\MasterLayanan;

/**
 * Semantic & synonym-aware matcher linking active Pimpinan/Admin memories (AiGlobalMemory)
 * to Pelayanan services (both Dukcapil Adminduk & Kecamatan services) across WhatsApp Bot,
 * Web Chatbot, and /layanan/{slug} web pages.
 */
class ServiceMemoryMatcher
{
    /**
     * Canonical service groups and all natural Indonesian / local / technical synonyms.
     *
     * @var array<string, array<int, string>>
     */
    public const SERVICE_SYNONYMS = [
        'ktp' => [
            'ktp', 'e-ktp', 'ektp', 'ktp-el', 'ketep', 'kartu tanda penduduk',
            'rekam ktp', 'perekaman', 'cetak ktp', 'ikd', 'identitas digital',
            'identitas kependudukan digital',
        ],
        'kk' => [
            'kk', 'kartu keluarga', 'pecah kk', 'tambah anak', 'ubah kk', 'perubahan kk',
        ],
        'kia' => [
            'kia', 'ktp anak', 'kartu anak', 'kartu identitas anak',
        ],
        'akta' => [
            'akta', 'akte', 'akta lahir', 'akte lahir', 'akta kelahiran', 'akte kelahiran',
            'surat lahir', 'kelahiran',
        ],
        'akta-kematian' => [
            'akta kematian', 'akte kematian', 'akta mati', 'akte mati',
            'surat kematian', 'surat meninggal', 'kematian', 'meninggal',
        ],
        'pindah' => [
            'pindah', 'surat pindah', 'skpwni', 'pindah keluar', 'cabut berkas',
        ],
        'kedatangan' => [
            'kedatangan', 'surat kedatangan', 'skdwni', 'pindah datang',
        ],
        'legalisir' => [
            'legalisir', 'legalisasi',
        ],
        'sktm' => [
            'sktm', 'tidak mampu', 'surat keterangan tidak mampu',
        ],
        'domisili' => [
            'domisili', 'surat domisili', 'keterangan domisili',
        ],
        'nikah' => [
            'nikah', 'dispensasi nikah', 'rekomendasi nikah', 'numpang nikah', 'pengantar nikah',
        ],
        'bpjs' => [
            'bpjs', 'kis', 'jaminan kesehatan',
        ],
    ];

    /**
     * Canonical keys that belong to Disdukcapil / Adminduk umbrella.
     */
    public const DUKCAPIL_GROUP = [
        'ktp', 'kk', 'kia', 'akta', 'akta-kematian', 'pindah', 'kedatangan', 'legalisir',
    ];

    /**
     * Check whether any active global memory overrides/affects the service mentioned in $text.
     */
    public function hasActiveOverrideForText(string $text): bool
    {
        $memories = $this->fetchActiveServiceMemories();
        if ($memories->isEmpty()) {
            return false;
        }

        $lower = mb_strtolower(trim($text));
        $userGroups = $this->detectCanonicalGroups($lower);
        $userAsksDukcapil = ! empty(array_intersect($userGroups, self::DUKCAPIL_GROUP))
            || (bool) preg_match('/\b(dukcapil|disdukcapil|capil|adminduk)\b/u', $lower);

        foreach ($memories as $mem) {
            $haystack = mb_strtolower(($mem->topic_key ?? '').' '.($mem->title ?? '').' '.($mem->content ?? ''));

            // Global all-service closures
            if (preg_match('/\b(semua\s+layanan\s+kecamatan|seluruh\s+layanan\s+kecamatan|kantor\s+kecamatan\s+tutup|loket\s+kecamatan\s+tutup|pelayanan\s+libur)\b/u', $haystack)) {
                return true;
            }

            // Dukcapil-wide notice ("semua layanan dukcapil", "maintenance dukcapil", etc.)
            $memMentionsDukcapil = (bool) preg_match('/\b(dukcapil|disdukcapil|capil|adminduk)\b/u', $haystack);
            if ($userAsksDukcapil && $memMentionsDukcapil) {
                return true;
            }

            // Group-level synonym intersection (e.g. user asks "kia" while memory says "ktp anak")
            $memGroups = $this->detectCanonicalGroups($haystack);
            if (! empty(array_intersect($userGroups, $memGroups))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get human-readable active notices affecting a specific MasterLayanan (for /layanan/{slug} web banners).
     *
     * @return array<int, string>
     */
    public function getActiveNoticesForService(MasterLayanan $layanan): array
    {
        $memories = $this->fetchActiveServiceMemories();
        if ($memories->isEmpty()) {
            return [];
        }

        $probeText = mb_strtolower(($layanan->slug ?? '').' '.($layanan->nama_layanan ?? ''));
        $serviceGroups = $this->detectCanonicalGroups($probeText);
        if (isset(self::SERVICE_SYNONYMS[$layanan->slug ?? ''])) {
            $serviceGroups[] = (string) $layanan->slug;
            $serviceGroups = array_values(array_unique($serviceGroups));
        }
        $isDukcapilService = ! empty(array_intersect($serviceGroups, self::DUKCAPIL_GROUP));

        $notices = [];
        foreach ($memories as $mem) {
            $haystack = mb_strtolower(($mem->topic_key ?? '').' '.($mem->title ?? '').' '.($mem->content ?? ''));

            // Only surface on web form if the memory announces an operational constraint / closure / maintenance / delay / requirement change
            $isOperationalAlert = (bool) preg_match(
                '/\b(belum\s+bisa|tidak\s+bisa|maintenance|gangguan|kendala|tutup|kosong|habis|dialihkan|ditunda|libur|sementara)\b/u',
                $haystack
            );
            if (! $isOperationalAlert) {
                continue;
            }

            $globalClosure = (bool) preg_match('/\b(semua\s+layanan\s+kecamatan|seluruh\s+layanan\s+kecamatan|kantor\s+kecamatan\s+tutup|pelayanan\s+libur)\b/u', $haystack);
            $dukcapilMatch = $isDukcapilService && (bool) preg_match('/\b(dukcapil|disdukcapil|capil|adminduk)\b/u', $haystack);
            $memGroups = $this->detectCanonicalGroups($haystack);
            $groupMatch = ! empty(array_intersect($serviceGroups, $memGroups));

            if ($globalClosure || $dukcapilMatch || $groupMatch) {
                $cleaned = $this->cleanNoticeForPublicWeb((string) $mem->content);
                if ($cleaned !== '' && ! in_array($cleaned, $notices, true)) {
                    $notices[] = $cleaned;
                }
            }
        }

        return $notices;
    }

    /**
     * Detect canonical service keys mentioned in a lowercase text.
     *
     * @return array<int, string>
     */
    public function detectCanonicalGroups(string $lowerText): array
    {
        $matched = [];
        foreach (self::SERVICE_SYNONYMS as $canonical => $terms) {
            foreach ($terms as $term) {
                if (preg_match('/\b'.preg_quote($term, '/').'\b/u', $lowerText)) {
                    $matched[] = $canonical;
                    break;
                }
            }
        }

        // Prevent generic "akta" from matching "akta-kematian" alone when "kematian/mati/meninggal" is explicitly the subject
        if (in_array('akta-kematian', $matched, true) && in_array('akta', $matched, true)) {
            if (! preg_match('/\b(kelahiran|lahir)\b/u', $lowerText)) {
                $matched = array_values(array_diff($matched, ['akta']));
            }
        }

        return array_values(array_unique($matched));
    }

    protected function fetchActiveServiceMemories()
    {
        try {
            return AiGlobalMemory::activeNow()
                ->whereIn('category', ['layanan', 'instruksi_ai', 'pengumuman', 'jadwal', 'kebijakan'])
                ->orderByDesc('priority')
                ->orderByDesc('updated_at')
                ->get(['id', 'content', 'topic_key', 'title', 'category']);
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Strip conversational bot addressing ("bot ya ...", "tolong sampaikan ...") so the notice
     * reads cleanly as a public announcement banner on the website.
     */
    protected function cleanNoticeForPublicWeb(string $raw): string
    {
        $text = trim($raw);
        $text = (string) preg_replace('/^(?:halo\s+)?(?:bot|min|admin|tolong|mohon)[\s,]+(?:ya[\s,]+|catat[\s,]+|infokan[\s,]+|sampaikan[\s,]+)*/iu', '', $text);
        $text = (string) preg_replace('/^(?:ya|bahwa)[\s,]+/iu', '', $text);
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
