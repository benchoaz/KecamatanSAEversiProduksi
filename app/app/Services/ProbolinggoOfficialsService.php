<?php

namespace App\Services;

use App\Models\AppProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class ProbolinggoOfficialsService
{
    public const SOURCE_PAGE = 'https://probolinggokab.go.id/download/pejabat-pemerintah-kabupaten-probolinggo/';

    public const WPDM_API = 'https://probolinggokab.go.id/wp-json/wp/v2/wpdmpro?slug=pejabat-pemerintah-kabupaten-probolinggo&_fields=id,modified,title,link';

    public const POSTS_API = 'https://probolinggokab.go.id/wp-json/wp/v2/posts?search=rotasi+pejabat&per_page=3&_fields=id,date,title,link';

    public const STORAGE_FILE = 'pejabat_probolinggokab.json';

    /**
     * Sync latest Kabupaten Probolinggo officials from https://probolinggokab.go.id
     */
    public function sync(bool $force = false): array
    {
        $client = Http::timeout(20)
            ->connectTimeout(8)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withUserAgent('Mozilla/5.0 (compatible; BesukSAE-OfficialSync/1.0)');

        // 1. Discover latest PDF URL & Last Updated timestamp from probolinggokab.go.id
        $pageResp = $client->get(self::SOURCE_PAGE);
        if (! $pageResp->successful()) {
            throw new \RuntimeException('Gagal mengakses halaman pejabat probolinggokab.go.id (HTTP '.$pageResp->status().')');
        }

        $html = $pageResp->body();
        $pdfUrl = null;
        if (preg_match('#https?://probolinggokab\.go\.id/wp-content/uploads/[^"\'\s>]+\.pdf#i', $html, $m)) {
            $pdfUrl = $m[0];
        }

        if (! $pdfUrl) {
            throw new \RuntimeException('URL dokumen PDF pejabat tidak ditemukan pada halaman probolinggokab.go.id.');
        }

        $lastUpdatedLabel = null;
        if (preg_match('/Last Updated\s*([0-9]{2}\/[0-9]{2}\/[0-9]{4})/i', strip_tags($html), $um)) {
            $lastUpdatedLabel = $um[1];
        }

        // Optional WP REST metadata timestamp
        $wpModified = null;
        try {
            $wpdm = $client->get(self::WPDM_API);
            if ($wpdm->successful() && ! empty($wpdm->json()[0]['modified'])) {
                $wpModified = $wpdm->json()[0]['modified'];
            }
        } catch (\Throwable $e) {
            // non-fatal
        }

        // 2. Download official PDF & verify hash
        $pdfResp = $client->get($pdfUrl);
        if (! $pdfResp->successful() || strlen($pdfResp->body()) < 1000) {
            throw new \RuntimeException('Gagal mengunduh PDF daftar pejabat dari '.$pdfUrl);
        }

        $pdfBytes = $pdfResp->body();
        $sha256 = hash('sha256', $pdfBytes);
        $existing = $this->getData();

        if (! $force && ! empty($existing['pdf_sha256']) && $existing['pdf_sha256'] === $sha256 && ! empty($existing['officials'])) {
            $existing['checked_at'] = now('Asia/Jakarta')->toIso8601String();
            Storage::disk('local')->put(self::STORAGE_FILE, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return [
                'updated' => false,
                'count' => count($existing['officials']),
                'last_updated' => $existing['source_last_updated'] ?? $lastUpdatedLabel,
                'camat_besuk' => $existing['camat_besuk'] ?? null,
                'pdf_url' => $pdfUrl,
            ];
        }

        // 3. Extract structured officials from PDF (pdftotext first, Gemini multimodal PDF fallback)
        $rawText = $this->extractTextViaPoppler($pdfBytes);
        $officials = $rawText ? $this->parseOfficialsTable($rawText) : [];

        if (count($officials) < 10) {
            $officials = $this->extractOfficialsViaGemini($pdfBytes);
        }

        if (empty($officials)) {
            throw new \RuntimeException('Gagal mengekstrak daftar pejabat dari dokumen PDF.');
        }

        // 4. Fetch latest mutasi/rotasi news headlines from probolinggokab.go.id
        $recentNews = [];
        try {
            $newsResp = $client->get(self::POSTS_API);
            if ($newsResp->successful()) {
                foreach (($newsResp->json() ?? []) as $p) {
                    if (! is_array($p)) {
                        continue;
                    }
                    $recentNews[] = [
                        'date' => substr((string) ($p['date'] ?? ''), 0, 10),
                        'title' => html_entity_decode(strip_tags($p['title']['rendered'] ?? '')),
                        'link' => $p['link'] ?? '',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // non-fatal
        }

        $bupati = 'dr. Mohammad Haris';
        $wakilBupati = 'Fahmi AHZ';
        $sekda = null;
        $camatBesuk = null;

        foreach ($officials as $row) {
            $jab = strtoupper($row['jabatan']);
            if ($jab === 'BUPATI PROBOLINGGO') {
                $bupati = $row['nama'];
            } elseif ($jab === 'WAKIL BUPATI PROBOLINGGO') {
                $wakilBupati = $row['nama'];
            } elseif (str_contains($jab, 'SEKRETARIS DAERAH')) {
                $sekda = $row['nama'];
            } elseif ($jab === 'CAMAT BESUK') {
                $camatBesuk = $row['nama'];
            }
        }

        $payload = [
            'source_url' => self::SOURCE_PAGE,
            'pdf_url' => $pdfUrl,
            'pdf_sha256' => $sha256,
            'source_last_updated' => $lastUpdatedLabel ?: ($wpModified ? substr($wpModified, 0, 10) : now('Asia/Jakarta')->format('d/m/Y')),
            'synced_at' => now('Asia/Jakarta')->toIso8601String(),
            'checked_at' => now('Asia/Jakarta')->toIso8601String(),
            'bupati' => $bupati,
            'wakil_bupati' => $wakilBupati,
            'sekda' => $sekda,
            'camat_besuk' => $camatBesuk,
            'officials' => $officials,
            'recent_mutasi_news' => $recentNews,
        ];

        Storage::disk('local')->put(self::STORAGE_FILE, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
        Cache::forget('whatsapp_ai_knowledge');

        Log::info('[ProbolinggoOfficials] Synced '.count($officials).' officials from probolinggokab.go.id', [
            'camat_besuk' => $camatBesuk,
            'last_updated' => $payload['source_last_updated'],
        ]);

        return [
            'updated' => true,
            'count' => count($officials),
            'last_updated' => $payload['source_last_updated'],
            'camat_besuk' => $camatBesuk,
            'pdf_url' => $pdfUrl,
        ];
    }

    /**
     * Get cached/stored Kabupaten Probolinggo officials data.
     */
    public function getData(): array
    {
        if (! Storage::disk('local')->exists(self::STORAGE_FILE)) {
            return [];
        }

        $decoded = json_decode(Storage::disk('local')->get(self::STORAGE_FILE), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Format clean text block for AiHandler knowledge base.
     */
    public function getKnowledgeBlock(): string
    {
        $data = $this->getData();
        if (empty($data['officials'])) {
            return '';
        }

        $updated = $data['source_last_updated'] ?? '-';
        $text = "\n🏛️ DAFTAR RESMI PEJABAT PEMERINTAH KABUPATEN PROBOLINGGO (Sumber Resmi: https://probolinggokab.go.id — Update: {$updated}):\n";
        $text .= '- BUPATI PROBOLINGGO: '.($data['bupati'] ?? 'dr. Mohammad Haris')."\n";
        $text .= '- WAKIL BUPATI PROBOLINGGO: '.($data['wakil_bupati'] ?? 'Fahmi AHZ')."\n";

        foreach ($data['officials'] as $item) {
            $jab = $item['jabatan'] ?? '';
            $nama = $item['nama'] ?? '-';
            if (in_array(strtoupper($jab), ['BUPATI PROBOLINGGO', 'WAKIL BUPATI PROBOLINGGO'], true)) {
                continue;
            }
            $namaLabel = ($nama === '-' || $nama === '') ? '(Kosong / Plt.)' : $nama;
            $text .= "- {$jab}: {$namaLabel}\n";
        }

        return $text;
    }

    public function getCamatBesuk(): string
    {
        $data = $this->getData();

        return ! empty($data['camat_besuk']) && $data['camat_besuk'] !== '-'
            ? $data['camat_besuk']
            : 'Andi Wiroso, S.Sos.';
    }

    /**
     * Cari nama Camat secara dinamis untuk kecamatan mana pun di Kab. Probolinggo.
     */
    public function getCamatByRegion(string $regionName): string
    {
        $short = trim(preg_replace('/^kecamatan\s+/i', '', $regionName));
        if ($short === '' || strcasecmp($short, 'Besuk') === 0) {
            return $this->getCamatBesuk();
        }

        $data = $this->getData();
        $needle = 'camat '.mb_strtolower($short);
        foreach (($data['officials'] ?? []) as $item) {
            $jab = mb_strtolower((string) ($item['jabatan'] ?? ''));
            $nama = trim((string) ($item['nama'] ?? ''));
            if (str_contains($jab, $needle) && $nama !== '' && $nama !== '-') {
                return $nama;
            }
        }

        return 'Camat '.$short.' (lihat daftar resmi probolinggokab.go.id)';
    }

    /**
     * Extract text safely via Symfony Process (argument array, zero shell injection).
     */
    protected function extractTextViaPoppler(string $pdfBytes): ?string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'pejabat_prob_');
        if (! $tmpFile) {
            return null;
        }

        try {
            file_put_contents($tmpFile, $pdfBytes);
            $process = new Process(['pdftotext', '-layout', $tmpFile, '-']);
            $process->setTimeout(15);
            $process->run();

            if ($process->isSuccessful()) {
                return $process->getOutput();
            }
        } catch (\Throwable $e) {
            // fall back to Gemini PDF parser
        } finally {
            @unlink($tmpFile);
        }

        return null;
    }

    /**
     * Parse two-column `pdftotext -layout` table from Pemkab Probolinggo PDF.
     */
    protected function parseOfficialsTable(string $rawText): array
    {
        $lines = preg_split('/\R/', str_replace("\f", "\n", $rawText));
        $officials = [
            ['jabatan' => 'BUPATI PROBOLINGGO', 'nama' => 'dr. MOHAMMAD HARIS'],
            ['jabatan' => 'WAKIL BUPATI PROBOLINGGO', 'nama' => 'FAHMI AHZ'],
        ];

        $inTable = false;
        $current = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            // Detect Bupati / Wakil Bupati header dynamically if changed
            if (! $inTable && preg_match('/^(.+?)\s{5,}(.+)$/', $trimmed, $hm)) {
                $left = trim($hm[1]);
                $right = trim($hm[2]);
                if (
                    ! str_contains(strtoupper($left), 'BUPATI')
                    && ! str_contains(strtoupper($left), 'NAMA')
                    && ! str_contains(strtoupper($left), 'PEMERINTAH')
                ) {
                    $officials[0]['nama'] = $left;
                    $officials[1]['nama'] = $right;
                }
            }

            if (preg_match('/^NAMA\s+JABATAN$/i', $trimmed)) {
                $inTable = true;

                continue;
            }

            if (! $inTable) {
                continue;
            }

            $leadingSpaces = strlen($line) - strlen(ltrim($line, ' '));

            // Continuation line of multi-line JABATAN column (indented far right)
            if ($leadingSpaces >= 25 && $current !== null) {
                $current['jabatan'] = trim($current['jabatan'].' '.$trimmed);

                continue;
            }

            // Standard two-column row: NAMA (left) + >=2 spaces + JABATAN (right)
            if (preg_match('/^(\S.*?)\s{2,}(\S.*)$/', $trimmed, $rm)) {
                if ($current !== null) {
                    $officials[] = $this->cleanOfficialRow($current);
                }
                $current = [
                    'nama' => trim($rm[1]),
                    'jabatan' => trim($rm[2]),
                ];
            }
        }

        if ($current !== null) {
            $officials[] = $this->cleanOfficialRow($current);
        }

        return $officials;
    }

    protected function cleanOfficialRow(array $row): array
    {
        $jab = preg_replace('/\bKEPALABAGIAN\b/i', 'KEPALA BAGIAN', $row['jabatan']);
        $jab = preg_replace('/\bLURAH([A-Z])/i', 'LURAH $1', $jab);
        $jab = preg_replace('/\s+/', ' ', trim($jab));

        return [
            'jabatan' => $jab,
            'nama' => preg_replace('/\s+/', ' ', trim($row['nama'])),
        ];
    }

    /**
     * Fallback extractor using Gemini multimodal PDF support when pdftotext is unavailable.
     */
    protected function extractOfficialsViaGemini(string $pdfBytes): array
    {
        $profile = AppProfile::first();
        $apiKey = trim((string) ($profile?->google_api_key ?? ''));
        if ($apiKey === '') {
            return [];
        }

        $baseUrl = $profile ? $profile->getGeminiBaseUrl() : 'https://generativelanguage.googleapis.com';
        $resp = Http::timeout(30)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->post("{$baseUrl}/v1beta/models/gemini-flash-lite-latest:generateContent", [
                'contents' => [[
                    'role' => 'user',
                    'parts' => [
                        ['inline_data' => ['mime_type' => 'application/pdf', 'data' => base64_encode($pdfBytes)]],
                        ['text' => 'Ekstrak seluruh daftar pejabat dari PDF ini menjadi JSON array murni berformat [{"jabatan":"...","nama":"..."}] termasuk Bupati dan Wakil Bupati. Balas HANYA JSON valid tanpa markdown.'],
                    ],
                ]],
                'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 4096],
            ]);

        if (! $resp->successful()) {
            return [];
        }

        $raw = trim((string) ($resp->json('candidates.0.content.parts.0.text') ?? ''));
        $raw = preg_replace('/^```(?:json)?|```$/m', '', $raw);
        $parsed = json_decode(trim($raw), true);

        return is_array($parsed) ? $parsed : [];
    }
}
