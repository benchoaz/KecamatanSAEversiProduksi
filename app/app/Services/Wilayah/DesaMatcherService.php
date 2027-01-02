<?php

namespace App\Services\Wilayah;

use App\Models\Desa;
use App\Support\ModelCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan pencocokan nama desa wilayah secara terpusat (white-label & multi-kecamatan).
 * Menangani normalisasi awalan ("Desa", "Ds.", "Kel."), beda spasi ("Sindetlami" vs "Sindet Lami"),
 * pencocokan dalam kalimat, toleransi typo ringan (levenshtein), serta pesan respons standar WA/Web.
 */
class DesaMatcherService
{
    public const CACHE_KEY = 'wilayah_desas_matcher_v2';

    private const CACHE_TTL_SECONDS = 300;

    /**
     * @var array<int, string>
     */
    private const TRAILING_QUERY_STOPWORDS = [
        'terdekat', 'mana', 'ada', 'yang', 'yg', 'dong', 'ya', 'sini', 'sekitar', 'aja', 'saja', 'kah', 'nih',
    ];

    /**
     * @return Collection<int, Desa>
     */
    public function getActiveDesas(): Collection
    {
        if (app()->runningUnitTests()) {
            return $this->loadDesasFromDb();
        }

        return ModelCache::rememberCollection(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            Desa::class,
            fn () => $this->loadDesasFromDb()
        );
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function hasKnownDesas(): bool
    {
        return $this->getActiveDesas()->isNotEmpty();
    }

    /**
     * Normalisasi dengan mempertahankan spasi antar kata (hapus awalan desa/kelurahan & tanda baca).
     */
    public function normalizeSpaced(string $raw): string
    {
        $text = mb_strtolower(trim($raw));
        $text = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', trim($text));
        $text = (string) preg_replace('/^(?:desa|ds|kelurahan|kel)\s+/u', '', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Normalisasi tanpa spasi untuk mencocokkan bentuk seperti "Sindetlami" -> "Sindet Lami".
     */
    public function normalizeCompact(string $raw): string
    {
        return str_replace(' ', '', $this->normalizeSpaced($raw));
    }

    /**
     * Cocokkan input nama desa dari warga terhadap daftar desa resmi kecamatan.
     *
     * @return array{
     *     matched: bool,
     *     desa: ?Desa,
     *     match_type: 'exact'|'compact'|'contains'|'fuzzy'|'none',
     *     cleaned_input: string,
     *     suggested_names: array<int, string>
     * }
     */
    public function match(string $rawInput): array
    {
        $spaced = $this->normalizeSpaced($rawInput);
        $compact = str_replace(' ', '', $spaced);
        $cleanedDisplay = trim((string) preg_replace('/^(?:desa|ds\.?|kelurahan|kel\.?)\s+/iu', '', trim($rawInput)));
        $cleanedDisplay = trim($cleanedDisplay, " -–—,/.\t\n\r");

        if ($spaced === '' || $compact === '') {
            return [
                'matched' => false,
                'desa' => null,
                'match_type' => 'none',
                'cleaned_input' => $cleanedDisplay,
                'suggested_names' => [],
            ];
        }

        $desas = $this->getActiveDesas();
        if ($desas->isEmpty()) {
            return [
                'matched' => false,
                'desa' => null,
                'match_type' => 'none',
                'cleaned_input' => $cleanedDisplay,
                'suggested_names' => [],
            ];
        }

        $entries = $desas->map(function (Desa $desa) {
            $dSpaced = $this->normalizeSpaced((string) $desa->nama_desa);

            return [
                'desa' => $desa,
                'spaced' => $dSpaced,
                'compact' => str_replace(' ', '', $dSpaced),
            ];
        })->filter(fn (array $e) => $e['compact'] !== '')->values();

        // 1. Exact spaced match
        foreach ($entries as $entry) {
            if ($spaced === $entry['spaced']) {
                return [
                    'matched' => true,
                    'desa' => $entry['desa'],
                    'match_type' => 'exact',
                    'cleaned_input' => $cleanedDisplay,
                    'suggested_names' => [],
                ];
            }
        }

        // 2. Compact match (tanpa spasi: "Besukagung" == "Besuk Agung", "Sindetlami" == "Sindet Lami")
        foreach ($entries as $entry) {
            if ($compact === $entry['compact']) {
                return [
                    'matched' => true,
                    'desa' => $entry['desa'],
                    'match_type' => 'compact',
                    'cleaned_input' => $cleanedDisplay,
                    'suggested_names' => [],
                ];
            }
        }

        // 3. Contains match (nama desa terpanjang lebih dulu agar tidak salah potong substring)
        $sortedByLen = $entries->sortByDesc(fn (array $e) => mb_strlen($e['spaced']))->values();
        foreach ($sortedByLen as $entry) {
            $spacedPattern = '/\b'.preg_quote($entry['spaced'], '/').'\b/u';
            $compactPattern = '/\b'.preg_quote($entry['compact'], '/').'\b/u';
            if (preg_match($spacedPattern, $spaced) || ($entry['compact'] !== $entry['spaced'] && preg_match($compactPattern, $spaced))) {
                return [
                    'matched' => true,
                    'desa' => $entry['desa'],
                    'match_type' => 'contains',
                    'cleaned_input' => $cleanedDisplay,
                    'suggested_names' => [],
                ];
            }
        }

        // 4. Fuzzy typo tolerance (levenshtein) hanya untuk input singkat (<= 3 kata, >= 4 karakter)
        $wordCount = count(preg_split('/\s+/u', $spaced) ?: []);
        $suggested = [];
        if ($wordCount <= 3 && strlen($compact) >= 4) {
            $distOneMatches = [];
            $distTwoCandidates = [];

            foreach ($entries as $entry) {
                $dist = levenshtein($compact, $entry['compact']);
                if ($dist === 1) {
                    $distOneMatches[] = $entry['desa'];
                    $distTwoCandidates[] = ['dist' => $dist, 'name' => (string) $entry['desa']->nama_desa];
                } elseif ($dist === 2) {
                    $distTwoCandidates[] = ['dist' => $dist, 'name' => (string) $entry['desa']->nama_desa];
                }
            }

            if (count($distOneMatches) === 1 && strlen($compact) >= 5) {
                return [
                    'matched' => true,
                    'desa' => $distOneMatches[0],
                    'match_type' => 'fuzzy',
                    'cleaned_input' => $cleanedDisplay,
                    'suggested_names' => [],
                ];
            }

            usort($distTwoCandidates, fn (array $a, array $b) => $a['dist'] <=> $b['dist']);
            $suggested = array_values(array_unique(array_slice(array_column($distTwoCandidates, 'name'), 0, 3)));
        }

        return [
            'matched' => false,
            'desa' => null,
            'match_type' => 'none',
            'cleaned_input' => $cleanedDisplay,
            'suggested_names' => $suggested,
        ];
    }

    /**
     * Ekstrak filter desa (dikenali maupun luar wilayah) dari query pencarian UMKM/Jasa atau teks bebas.
     *
     * @return array{known_desa: ?Desa, outside_desa: ?string, keyword: string}
     */
    public function extractFromQuery(string $query): array
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return [
                'known_desa' => null,
                'outside_desa' => null,
                'keyword' => '',
            ];
        }

        $desas = $this->getActiveDesas();
        $entries = $desas->map(function (Desa $desa) {
            $dSpaced = $this->normalizeSpaced((string) $desa->nama_desa);

            return [
                'desa' => $desa,
                'name' => (string) $desa->nama_desa,
                'spaced' => $dSpaced,
                'compact' => str_replace(' ', '', $dSpaced),
            ];
        })->filter(fn (array $e) => $e['compact'] !== '')
            ->sortByDesc(fn (array $e) => mb_strlen($e['name']))
            ->values();

        // 1. Cari nama desa resmi di dalam query (mendukung bentuk berspasi maupun tanpa spasi)
        foreach ($entries as $entry) {
            $variants = array_values(array_unique(array_filter([$entry['name'], $entry['compact']])));
            foreach ($variants as $variant) {
                // Izinkan spasi fleksibel di antara kata nama desa (contoh: "besuk agung" atau "besukagung")
                $pattern = '/\b(?:desa\s+|ds\.?\s+|kelurahan\s+|kel\.?\s+)?'.preg_quote($variant, '/').'\b/iu';
                if (preg_match($pattern, $cleanQuery)) {
                    $keyword = trim((string) preg_replace($pattern, '', $cleanQuery));
                    $keyword = trim((string) preg_replace('/\s+/u', ' ', $keyword), ' -–—,/');

                    return [
                        'known_desa' => $entry['desa'],
                        'outside_desa' => null,
                        'keyword' => $keyword,
                    ];
                }
            }
        }

        // 2. Cek pola eksplisit "desa <nama>" atau "kelurahan <nama>"
        if (preg_match('/\b(?:desa|ds\.?|kelurahan|kel\.?)\s+([a-zA-Z]+(?:\s+[a-zA-Z]+)?)\b/iu', $cleanQuery, $m)) {
            $rawCaptured = trim($m[1]);
            $capturedWords = preg_split('/\s+/u', $rawCaptured) ?: [];
            while (count($capturedWords) > 1 && in_array(mb_strtolower(end($capturedWords)), self::TRAILING_QUERY_STOPWORDS, true)) {
                array_pop($capturedWords);
            }
            $captured = trim(implode(' ', $capturedWords));

            // Jangan anggap satu kata umum ("desa mana", "desa terdekat") sebagai nama desa luar
            if ($captured !== '' && ! in_array(mb_strtolower($captured), self::TRAILING_QUERY_STOPWORDS, true)) {
                $matchedPhrase = $m[0];
                $rebuiltPattern = '/\b(?:desa|ds\.?|kelurahan|kel\.?)\s+'.preg_quote($captured, '/').'\b/iu';
                $keyword = trim((string) preg_replace(
                    preg_match($rebuiltPattern, $cleanQuery) ? $rebuiltPattern : '/'.preg_quote($matchedPhrase, '/').'/iu',
                    '',
                    $cleanQuery
                ));
                $keyword = trim((string) preg_replace('/\s+/u', ' ', $keyword), ' -–—,/');

                // Cek typo ringan 1 huruf terhadap desa resmi
                $candidateMatch = $this->match($captured);
                if ($candidateMatch['matched'] && $candidateMatch['desa'] !== null) {
                    return [
                        'known_desa' => $candidateMatch['desa'],
                        'outside_desa' => null,
                        'keyword' => $keyword,
                    ];
                }

                // Cek juga hanya kata pertama bila pola 2 kata menangkap kata tambahan (mis. "desa kraksaan murah")
                if (count($capturedWords) === 2) {
                    $firstMatch = $this->match($capturedWords[0]);
                    if ($firstMatch['matched'] && $firstMatch['desa'] !== null) {
                        $firstPattern = '/\b(?:desa|ds\.?|kelurahan|kel\.?)\s+'.preg_quote($capturedWords[0], '/').'\b/iu';
                        $kwFirst = trim((string) preg_replace($firstPattern, '', $cleanQuery));
                        $kwFirst = trim((string) preg_replace('/\s+/u', ' ', $kwFirst), ' -–—,/');

                        return [
                            'known_desa' => $firstMatch['desa'],
                            'outside_desa' => null,
                            'keyword' => $kwFirst,
                        ];
                    }
                }

                return [
                    'known_desa' => null,
                    'outside_desa' => ucwords(mb_strtolower($captured)),
                    'keyword' => $keyword,
                ];
            }
        }

        return [
            'known_desa' => null,
            'outside_desa' => null,
            'keyword' => $cleanQuery,
        ];
    }

    public function getRegionName(): string
    {
        return trim((string) (appProfile()?->full_region_name ?: 'Kecamatan'));
    }

    public function getVillageNamesList(): string
    {
        return $this->getActiveDesas()
            ->pluck('nama_desa')
            ->filter()
            ->implode(', ');
    }

    /**
     * Balasan ramah saat pendaftar UMKM/Jasa menyebut desa yang tidak ada di wilayah kecamatan.
     *
     * @param  array<int, string>  $suggested
     */
    public function buildOutsideVillageRegistrationReply(
        string $rawDesa,
        string $programLabel,
        string $exampleFormat,
        array $suggested = []
    ): string {
        $region = $this->getRegionName();
        $desas = $this->getActiveDesas();
        $count = $desas->count();
        $list = $this->getVillageNamesList();
        $desaDisplay = trim($rawDesa) !== '' ? trim($rawDesa) : 'tersebut';

        $lines = [
            '*DESA BELUM TERDAFTAR DI WILAYAH '.strtoupper($region).'*',
            '',
            "Mohon maaf Bapak/Ibu, *{$desaDisplay}* belum tercatat dalam daftar {$count} desa resmi wilayah *{$region}*. Program *{$programLabel}* ini khusus untuk warga/pelaku usaha di wilayah *{$region}*.",
        ];

        if (! empty($suggested)) {
            $lines[] = '';
            $lines[] = 'Apakah maksud Bapak/Ibu: *'.implode('*, *', $suggested).'*?';
        }

        $lines[] = '';
        $lines[] = "Jika Anda warga *{$region}* (mis. tadi mengetik nama dusun atau salah ketik), silakan balas dengan *nama desa yang benar* (contoh format: `{$exampleFormat}`).";

        if ($list !== '') {
            $lines[] = '';
            $lines[] = "Daftar {$count} desa resmi *{$region}*:\n{$list}";
        }

        $lines[] = '';
        $lines[] = "Jika memang berdomisili di luar wilayah *{$region}*, silakan ketik *BATAL* atau hubungi kantor kecamatan domisili Anda.";

        return implode("\n", $lines);
    }

    /**
     * Balasan konfirmasi 1 langkah saat pelapor pengaduan menyebut lokasi di luar daftar desa kecamatan.
     *
     * @param  array<int, string>  $suggested
     */
    public function buildOutsideVillageComplaintConfirmReply(
        string $rawDesa,
        bool $isWebChat = false,
        array $suggested = []
    ): string {
        $region = $this->getRegionName();
        $count = $this->getActiveDesas()->count();
        $list = $this->getVillageNamesList();
        $desaDisplay = trim($rawDesa) !== '' ? trim($rawDesa) : 'tersebut';

        $lines = [
            '*KONFIRMASI LOKASI PENGADUAN*',
            '',
            "Lokasi *{$desaDisplay}* belum tercatat dalam daftar {$count} desa resmi wilayah *{$region}*.",
        ];

        if (! empty($suggested)) {
            $lines[] = 'Apakah maksud Bapak/Ibu: *'.implode('*, *', $suggested).'*?';
        }

        $lines[] = '';
        $lines[] = 'Mohon pilih salah satu:';
        $lines[] = "• Jika lokasi berada di *{$region}* (mis. nama dusun atau salah ketik), silakan ketik *nama desa resminya*.";
        $lines[] = "• Jika kejadian berada di *luar wilayah {$region}*, silakan lapor ke *HALO SAE Kabupaten Probolinggo* (0821-3100-1001 / https://wa.me/6282131001001) atau *SP4N-LAPOR!* (https://www.lapor.go.id), lalu ketik *BATAL*.";
        $lines[] = "• Jika kejadian bersifat umum atau di perbatasan wilayah *{$region}*, ketik *LANJUT UMUM* atau *LEWATI*.";

        if ($list !== '') {
            $lines[] = '';
            $lines[] = "Daftar {$count} desa resmi *{$region}*:\n{$list}";
        }

        if ($isWebChat) {
            $lines[] = '';
            $lines[] = '_Ketik BATAL kapan saja untuk membatalkan pengisian di chat web._';
        }

        return implode("\n", $lines);
    }

    /**
     * Balasan edukatif saat warga mencari UMKM/Jasa di desa luar wilayah kecamatan.
     */
    public function buildOutsideVillageSearchReply(
        string $outsideDesa,
        string $categoryLabel,
        string $webUrl,
        string $retryExample
    ): string {
        $region = $this->getRegionName();
        $count = $this->getActiveDesas()->count();

        return "Mohon maaf Bapak/Ibu, *Desa {$outsideDesa}* berada di luar cakupan direktori *{$categoryLabel}* wilayah *{$region}* ({$count} desa resmi).\n\n".
            "• Untuk melihat seluruh direktori wilayah *{$region}*: {$webUrl}\n".
            "• Atau coba cari berdasarkan produk/layanan di wilayah *{$region}* (contoh: *{$retryExample}*).\n\n".
            'Ketik *MENU* atau *0* untuk kembali.';
    }

    /**
     * @return EloquentCollection<int, Desa>
     */
    private function loadDesasFromDb(): EloquentCollection
    {
        if (! Schema::hasTable('desa')) {
            return new EloquentCollection;
        }

        return Desa::orderBy('nama_desa')->get(['id', 'nama_desa']);
    }
}
