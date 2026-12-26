<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class UmkmMarketingAiService
{
    public const BOT_KEY_FIELDS = [
        'google_api_key',
        'openai_api_key',
        'anthropic_api_key',
        'deepseek_api_key',
        'xai_api_key',
        'openrouter_api_key',
        'dashscope_api_key',
        'zhipu_api_key',
    ];

    /**
     * Enforce strict 3-way isolation: UMKM Marketing AI key MUST differ from
     * every WhatsApp Bot AI key AND the Document Screening AI key.
     */
    public function assertIsolatedUmkmAiKey(string $candidateKey, ?AppProfile $profile = null): void
    {
        $clean = trim($candidateKey);
        if ($clean === '') {
            return;
        }

        $profile = $profile ?? AppProfile::first();
        if (! $profile) {
            return;
        }

        foreach (self::BOT_KEY_FIELDS as $field) {
            $existing = trim((string) ($profile->{$field} ?? ''));
            if ($existing !== '' && hash_equals($existing, $clean)) {
                throw new RuntimeException('API Key AI Promosi UMKM tidak boleh sama dengan API Key Bot WhatsApp. Gunakan API key terpisah.');
            }
        }

        $docKey = trim((string) ($profile->document_ai_key ?? ''));
        if ($docKey !== '' && hash_equals($docKey, $clean)) {
            throw new RuntimeException('API Key AI Promosi UMKM tidak boleh sama dengan API Key AI Pemeriksa Dokumen. Gunakan API key terpisah.');
        }
    }

    /**
     * Reverse check helper for BotSettingsController / DocumentScreeningService.
     */
    public function assertNotUmkmAiKey(string $candidateKey, ?AppProfile $profile = null): void
    {
        $clean = trim($candidateKey);
        if ($clean === '') {
            return;
        }

        $profile = $profile ?? AppProfile::first();
        $umkmKey = trim((string) ($profile?->umkm_ai_key ?? ''));
        if ($umkmKey !== '' && hash_equals($umkmKey, $clean)) {
            throw new RuntimeException('API Key ini sudah digunakan khusus untuk AI Promosi UMKM. Pisahkan API key antar modul AI.');
        }
    }

    /**
     * Generate multi-platform promotional copy + 15s TikTok video script.
     * Falls back cleanly to deterministic local anti-slop copy when AI is inactive or unavailable.
     *
     * @return array{facebook: string, instagram: string, tiktok: string, whatsapp: string, tiktok_video_script: string, ai_source: string}
     */
    public function generateCampaignCopy(Umkm $umkm, ?UmkmProduct $product, string $smartUrl): array
    {
        $profile = AppProfile::first();
        $rawRegion = trim((string) ($profile?->region_name ?: 'Besuk'));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
        $namaUsaha = $umkm->nama_usaha;
        $namaProduk = $product?->nama_produk ?: $umkm->jenis_usaha;
        $hargaNum = $product?->discount_price ?: $product?->harga;
        $hargaStr = $hargaNum ? 'Rp '.number_format((float) $hargaNum, 0, ',', '.') : 'Harga langsung via WA penjual';
        $desa = $umkm->desa ?: $region;
        $wa = $umkm->no_wa ?: '-';
        $desc = trim((string) ($product?->deskripsi ?: $umkm->deskripsi ?: "{$namaProduk} lokal dari warga Desa {$desa}, Kecamatan {$region}."));

        if ($profile && $profile->is_umkm_ai_active && ! empty($profile->umkm_ai_key)) {
            try {
                $aiResult = $this->callIsolatedAi($profile, [
                    'kecamatan' => $region,
                    'nama_usaha' => $namaUsaha,
                    'nama_produk' => $namaProduk,
                    'jenis_usaha' => $umkm->jenis_usaha,
                    'desa' => $desa,
                    'harga' => $hargaStr,
                    'wa' => $wa,
                    'deskripsi' => $desc,
                    'link' => $smartUrl,
                ]);
                if ($aiResult !== null) {
                    return $aiResult;
                }
            } catch (\Throwable $e) {
                Log::warning('[UMKM Marketing AI] Fallback to template: '.$e->getMessage());
            }
        }

        return $this->buildTemplateCopy($region, $namaUsaha, $namaProduk, $desa, $hargaStr, $wa, $desc, $smartUrl);
    }

    protected function callIsolatedAi(AppProfile $profile, array $ctx): ?array
    {
        $provider = strtolower((string) ($profile->umkm_ai_provider ?: 'gemini'));
        $apiKey = trim((string) $profile->umkm_ai_key);

        $prompt = "Anda adalah editor promosi UMKM lokal resmi Pemerintah Kecamatan {$ctx['kecamatan']}, Kabupaten Probolinggo.\n"
            ."ATURAN WAJIB:\n"
            ."- Gunakan bahasa Indonesia hangat, ringkas, jujur, tidak lebay/klise.\n"
            ."- DILARANG mengarang diskon, sertifikasi Halal/BPOM/PIRT, alamat, atau testimoni yang tidak ada pada data.\n"
            ."- Keluarkan HANYA JSON valid tanpa backtick dengan kunci: facebook, instagram, tiktok, whatsapp, tiktok_video_script.\n\n"
            ."DATA RESMI UMKM:\n"
            ."- Nama Usaha: {$ctx['nama_usaha']}\n"
            ."- Produk/Jasa: {$ctx['nama_produk']} ({$ctx['jenis_usaha']})\n"
            ."- Desa: {$ctx['desa']}\n"
            ."- Harga: {$ctx['harga']}\n"
            ."- WA Penjual: {$ctx['wa']}\n"
            ."- Deskripsi: {$ctx['deskripsi']}\n"
            ."- Tautan Pesan: {$ctx['link']}\n\n";
        $profile = AppProfile::first();
            $regionClean = preg_replace('/[^a-zA-Z0-9]/', '', $profile?->region_name ?? 'Besuk') ?: 'Besuk';
            $defaultTags = trim((string) ($profile?->social_default_hashtags ?? '')) ?: "#UMKM{$regionClean} #Kecamatan{$regionClean} #ProbolinggoSAE #BeliProdukLokal";
            $defaultMentions = trim((string) ($profile?->social_default_mentions ?? ''));
            $mentionRule = $defaultMentions !== '' ? " + sertakan mention {$defaultMentions}" : '';

            $prompt .= "FORMAT TIAP PLATFORM:\n"
            ."- facebook: 2-3 paragraf informatif + harga + lokasi desa + WA + link + 3-5 tagar ({$defaultTags}). Jangan spam @mention di Facebook.\n"
            ."- instagram: 1 hook baris pertama + poin singkat + CTA link di bio/WA + tagar ({$defaultTags}){$mentionRule}.\n"
            ."- tiktok: caption singkat maks 150 karakter + 3-5 tagar ({$defaultTags}){$mentionRule}.\n"
            ."- whatsapp: pesan ringkas siap kirim ke grup Pasar {$regionClean}.\n"
            .'- tiktok_video_script: panduan 3 shot video 15 detik sederhana untuk HP penjual.';

        $text = null;
        $client = Http::timeout(15)->withOptions(['force_ip_resolve' => 'v4']);

        if ($provider === 'gemini') {
            $baseUrl = AppProfile::first()?->getGeminiBaseUrl() ?? 'https://generativelanguage.googleapis.com';
            foreach (['gemini-2.5-flash-lite', 'gemini-2.5-flash', 'gemini-2.0-flash-lite', 'gemini-flash-lite-latest'] as $gModel) {
                $resp = $client->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("{$baseUrl}/v1beta/models/{$gModel}:generateContent", [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.5],
                    ]);
                if ($resp->successful()) {
                    $text = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                    if ($text !== '') {
                        break;
                    }
                }
                if (in_array($resp->status(), [401, 403], true)) {
                    break;
                }
            }
        } elseif ($provider === 'openai') {
            $resp = $client->withToken($apiKey)->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.5,
            ]);
            if ($resp->successful()) {
                $text = (string) ($resp->json('choices.0.message.content') ?? '');
            }
        } elseif ($provider === 'deepseek') {
            $resp = $client->withToken($apiKey)->post('https://api.deepseek.com/chat/completions', [
                'model' => 'deepseek-chat',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.5,
            ]);
            if ($resp->successful()) {
                $text = (string) ($resp->json('choices.0.message.content') ?? '');
            }
        }

        if (! $text) {
            return null;
        }

        $cleanJson = trim(preg_replace('/^```json|```$/m', '', $text));
        $parsed = json_decode($cleanJson, true);
        if (! is_array($parsed) || empty($parsed['facebook']) || empty($parsed['tiktok'])) {
            return null;
        }

        return [
            'facebook' => str_replace('*', '', (string) $parsed['facebook']),
            'instagram' => str_replace('*', '', (string) ($parsed['instagram'] ?? $parsed['facebook'])),
            'tiktok' => str_replace('*', '', (string) $parsed['tiktok']),
            'whatsapp' => (string) ($parsed['whatsapp'] ?? $parsed['facebook']),
            'tiktok_video_script' => (string) ($parsed['tiktok_video_script'] ?? ''),
            'ai_source' => "umkm_ai:{$provider}",
        ];
    }

    protected function buildTemplateCopy(
        string $region,
        string $namaUsaha,
        string $namaProduk,
        string $desa,
        string $hargaStr,
        string $wa,
        string $desc,
        string $smartUrl
    ): array {
        $profile = AppProfile::first();
        $tagKec = preg_replace('/[^a-zA-Z0-9]/', '', $region) ?: 'Kecamatan';
        $tagDesa = preg_replace('/[^a-zA-Z0-9]/', '', $desa);
        $portalHost = parse_url($profile?->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id'), PHP_URL_HOST) ?: 'kecamatanbesuk.web.id';
        $customTags = trim((string) ($profile?->social_default_hashtags ?? ''));
        $customMentions = trim((string) ($profile?->social_default_mentions ?? ''));

        $fbTags = $customTags !== '' ? "{$customTags} #Desa{$tagDesa}" : "#UMKM{$tagKec} #Desa{$tagDesa} #ProbolinggoSAE #BeliProdukLokal";
        $igTags = $customTags !== '' ? "{$customTags} #Desa{$tagDesa} #ProdukLokal" : "#UMKM{$tagKec} #Kecamatan{$tagKec} #Desa{$tagDesa} #ProbolinggoSAE #KulinerProbolinggo #ProdukLokal #EkonomiWarga #{$tagKec}SAE";
        $ttTags = $customTags !== '' ? $customTags : "#UMKM{$tagKec} #ProbolinggoSAE #ProdukLokal #Desa{$tagDesa}";
        $igMentionLine = $customMentions !== '' ? "\n{$customMentions}" : '';
        $ttMentionSuffix = $customMentions !== '' ? " {$customMentions}" : '';

        $fbUrl = preg_replace('/([?&])src=[^&]+/', '$1src=facebook', $smartUrl);
        $igUrl = preg_replace('/([?&])src=[^&]+/', '$1src=instagram', $smartUrl);
        $waUrl = preg_replace('/([?&])src=[^&]+/', '$1src=whatsapp', $smartUrl);

        $hasWa = trim($wa) !== '' && trim($wa) !== '-';
        $fbContactLine = $hasWa
            ? "Pesan langsung via WhatsApp penjual: {$wa}"
            : "Info & pemesanan melalui Portal UMKM Kecamatan {$region}";
        $igContactLine = $hasWa
            ? "• Order langsung WA: {$wa}"
            : "• Info & pemesanan via Portal UMKM Kecamatan {$region}";
        $ttContactLine = $hasWa ? "Order WA: {$wa}" : "Info: {$portalHost}";

        $facebook = "Dukung Produk Lokal Kecamatan {$region}!\n\n"
            ."Kenalkan {$namaUsaha} dari Desa {$desa}, menyediakan {$namaProduk}.\n"
            ."{$desc}\n\n"
            ."Harga: {$hargaStr}\n"
            ."{$fbContactLine}\n"
            ."Info lengkap & foto produk: {$fbUrl}\n\n"
            .$fbTags;

        $instagram = "Cari {$namaProduk} asli warga Desa {$desa}? Ini rekomendasinya.\n\n"
            ."• Usaha: {$namaUsaha}\n"
            ."• Harga: {$hargaStr}\n"
            ."• Lokasi: Desa {$desa}, Kec. {$region}\n"
            ."{$igContactLine}\n\n"
            ."Klik tautan di bio atau buka: {$igUrl}\n\n"
            ."{$igTags}{$igMentionLine}";

        $tiktok = "{$namaProduk} dari {$namaUsaha}, Desa {$desa}! {$ttContactLine} {$ttTags}{$ttMentionSuffix}";

        $whatsapp = "🛍️ *PROMO UMKM PILIHAN — KEC. {$region}*\n"
            ."*{$namaUsaha}* (Desa {$desa})\n"
            ."Produk/Jasa: {$namaProduk}\n"
            ."Harga: {$hargaStr}\n"
            ."Pesan langsung: {$waUrl}\n\n"
            ."_Dipromosikan bergiliran oleh Portal UMKM Kecamatan {$region}_";

        $script = "Panduan Video 15 Detik (Rekam pakai HP):\n"
            ."• Detik 0–4 (Hook): Sorot dekat {$namaProduk} paling menarik + teks layar \"{$namaProduk} Asli Desa {$desa}!\"\n"
            ."• Detik 5–10 (Detail): Perlihatkan proses/tampilan {$namaUsaha} & sebutkan harga ({$hargaStr}).\n"
            ."• Detik 11–15 (Ajakan): Tampilkan layar kontak WA ({$wa}) + ajak warga klik link di bio.\n"
            .'• Saran Audio: Gunakan musik akustik/lokal ceria volume 20% di bawah suara asli.';

        return [
            'facebook' => $facebook,
            'instagram' => $instagram,
            'tiktok' => $tiktok,
            'whatsapp' => $whatsapp,
            'tiktok_video_script' => $script,
            'ai_source' => 'template_fallback',
        ];
    }

    /**
     * Ekstrak data UMKM/Produk & kembangkan copywriting promosi dari input Admin Nomor Khusus
     * (mendukung Mode 1: guided_promo dan Mode 2: story_expand_promo).
     *
     * @param  array{
     *   raw_notes?: string,
     *   nama_usaha?: string,
     *   nama_pemilik?: string,
     *   desa?: string,
     *   jenis_usaha?: string,
     *   nama_produk?: string,
     *   harga?: string|int|null,
     *   no_wa_penjual?: string,
     *   keunggulan?: string,
     *   revision_note?: ?string
     * }  $input
     */
    public function composeFromAdminInput(array $input, string $mode = 'guided_promo'): array
    {
        $profile = AppProfile::first();
        $rawRegion = trim((string) ($profile?->region_name ?: 'Besuk'));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
        $baseUrl = rtrim((string) ($profile?->public_url ?: config('app.url', 'https://kecamatanbesuk.web.id')), '/');

        $fallbackExtracted = [
            'nama_usaha' => trim((string) ($input['nama_usaha'] ?? '')),
            'nama_pemilik' => trim((string) ($input['nama_pemilik'] ?? '')),
            'desa' => trim((string) ($input['desa'] ?? $region)),
            'jenis_usaha' => trim((string) ($input['jenis_usaha'] ?? 'Kuliner & Produk Lokal')),
            'nama_produk' => trim((string) ($input['nama_produk'] ?? '')),
            'harga' => $this->parsePriceNumber($input['harga'] ?? null),
            'no_wa_penjual' => $this->normalizeWaDigits((string) ($input['no_wa_penjual'] ?? '')),
            'keunggulan' => trim((string) ($input['keunggulan'] ?? ($input['raw_notes'] ?? ''))),
        ];

        if ($profile && $profile->is_umkm_ai_active && ! empty($profile->umkm_ai_key)) {
            try {
                $ai = $this->callAdminPromoAi($profile, $region, $input, $mode);
                if ($ai !== null) {
                    $ext = is_array($ai['extracted'] ?? null) ? $ai['extracted'] : [];
                    $merged = [
                        'nama_usaha' => trim((string) ($ext['nama_usaha'] ?? '')) ?: $fallbackExtracted['nama_usaha'],
                        'nama_pemilik' => trim((string) ($ext['nama_pemilik'] ?? '')) ?: $fallbackExtracted['nama_pemilik'],
                        'desa' => trim((string) ($ext['desa'] ?? '')) ?: $fallbackExtracted['desa'],
                        'jenis_usaha' => trim((string) ($ext['jenis_usaha'] ?? '')) ?: $fallbackExtracted['jenis_usaha'],
                        'nama_produk' => trim((string) ($ext['nama_produk'] ?? '')) ?: $fallbackExtracted['nama_produk'],
                        'harga' => $this->parsePriceNumber($ext['harga'] ?? $fallbackExtracted['harga']),
                        'no_wa_penjual' => $this->normalizeWaDigits((string) ($ext['no_wa_penjual'] ?? '')) ?: $fallbackExtracted['no_wa_penjual'],
                        'keunggulan' => trim((string) ($ext['keunggulan'] ?? '')) ?: $fallbackExtracted['keunggulan'],
                    ];

                    return [
                        'extracted' => $merged,
                        'facebook' => str_replace('*', '', (string) ($ai['facebook'] ?? '')),
                        'instagram' => str_replace('*', '', (string) ($ai['instagram'] ?? ($ai['facebook'] ?? ''))),
                        'tiktok' => str_replace('*', '', (string) ($ai['tiktok'] ?? '')),
                        'whatsapp' => (string) ($ai['whatsapp'] ?? ($ai['facebook'] ?? '')),
                        'tiktok_video_script' => (string) ($ai['tiktok_video_script'] ?? ''),
                        'ai_source' => (string) ($ai['ai_source'] ?? 'umkm_ai'),
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('[UMKM Admin Promo AI] Fallback ke template: '.$e->getMessage());
            }
        }

        $namaUsaha = $fallbackExtracted['nama_usaha'] ?: ($fallbackExtracted['nama_produk'] ?: 'UMKM Warga '.$region);
        $namaProduk = $fallbackExtracted['nama_produk'] ?: $namaUsaha;
        $hargaStr = $fallbackExtracted['harga']
            ? 'Rp '.number_format((float) $fallbackExtracted['harga'], 0, ',', '.')
            : 'Harga langsung via WA penjual';
        $wa = $fallbackExtracted['no_wa_penjual'] ?: '-';
        $desc = $fallbackExtracted['keunggulan'] ?: "{$namaProduk} asli produksi warga Desa {$fallbackExtracted['desa']}, Kecamatan {$region}.";
        $tpl = $this->buildTemplateCopy($region, $namaUsaha, $namaProduk, $fallbackExtracted['desa'], $hargaStr, $wa, $desc, "{$baseUrl}/ekonomi");

        return array_merge(['extracted' => $fallbackExtracted], $tpl);
    }

    protected function callAdminPromoAi(AppProfile $profile, string $region, array $input, string $mode): ?array
    {
        $provider = strtolower((string) ($profile->umkm_ai_provider ?: 'gemini'));
        $apiKey = trim((string) $profile->umkm_ai_key);
        $regionClean = preg_replace('/[^a-zA-Z0-9]/', '', $region) ?: 'Besuk';
        $defaultTags = trim((string) ($profile->social_default_hashtags ?? '')) ?: "#UMKM{$regionClean} #Kecamatan{$regionClean} #ProbolinggoSAE #BeliProdukLokal";
        $defaultMentions = trim((string) ($profile->social_default_mentions ?? ''));
        $mentionRule = $defaultMentions !== '' ? " + sertakan mention {$defaultMentions}" : '';

        $modeNote = $mode === 'story_expand_promo'
            ? "MODE CERITA BEBAS (AUTO-EXPAND): Admin bercerita santai tentang produk UMKM. Ekstrak data usaha/produk/harga/desa/WA penjual dari cerita tersebut, lalu KEMBANGKAN menjadi copywriting promosi yang hangat, menggugah minat beli, dan profesional."
            : "MODE TERPANDU: Susun copywriting promosi rapi dari data terstruktur UMKM yang diberikan admin.";

        $lines = [];
        if (! empty($input['raw_notes'])) {
            $lines[] = "Cerita/Catatan Admin:\n".trim((string) $input['raw_notes']);
        }
        foreach (['nama_usaha' => 'Nama Usaha', 'nama_pemilik' => 'Nama Pemilik', 'desa' => 'Desa', 'jenis_usaha' => 'Kategori', 'nama_produk' => 'Produk', 'harga' => 'Harga', 'no_wa_penjual' => 'WA Penjual', 'keunggulan' => 'Keunggulan/Promo'] as $k => $lbl) {
            if (! empty($input[$k])) {
                $lines[] = "- {$lbl}: ".trim((string) $input[$k]);
            }
        }
        if (! empty($input['revision_note'])) {
            $lines[] = "\nCATATAN REVISI ADMIN (terapkan tanpa melanggar aturan anti-halusinasi):\n".trim((string) $input['revision_note']);
        }

        $prompt = "Anda adalah editor promosi UMKM lokal resmi Pemerintah Kecamatan {$region}, Kabupaten Probolinggo.\n"
            ."{$modeNote}\n\n"
            ."ATURAN KERAS ANTI-HALUSINASI:\n"
            ."- DILARANG mengarang harga, diskon, nomor WhatsApp, alamat, atau klaim sertifikasi (Halal/BPOM/PIRT/organik) jika tidak disebut pada input.\n"
            ."- Jika suatu field tidak disebut di input, isi string kosong (atau null untuk harga).\n"
            ."- Bahasa Indonesia hangat, lokal, jujur, tidak klise.\n"
            ."- Keluarkan HANYA JSON valid tanpa markdown backtick dengan struktur:\n"
            .'{"extracted":{"nama_usaha":"","nama_pemilik":"","desa":"","jenis_usaha":"","nama_produk":"","harga":null,"no_wa_penjual":"","keunggulan":""},"facebook":"","instagram":"","tiktok":"","whatsapp":"","tiktok_video_script":""}'."\n\n"
            ."FORMAT CAPTION:\n"
            ."- facebook: 2-3 paragraf menarik + info harga (jika ada) + desa + WA penjual (jika ada) + 3-5 tagar ({$defaultTags}).\n"
            ."- instagram: 1 hook tajam + poin keunggulan + CTA WA/link bio + tagar ({$defaultTags}){$mentionRule}.\n"
            ."- tiktok: singkat maks 160 karakter + 3-5 tagar ({$defaultTags}){$mentionRule}.\n"
            ."- whatsapp: pesan promosi ringkas siap sebar di grup warga.\n"
            ."- tiktok_video_script: 3 shot video 15 detik sederhana.\n\n"
            ."INPUT ADMIN:\n".implode("\n", $lines);

        $text = null;
        $client = Http::timeout(20)->connectTimeout(5)->withOptions(['force_ip_resolve' => 'v4']);

        if ($provider === 'gemini') {
            $baseUrl = $profile->getGeminiBaseUrl();
            foreach (['gemini-2.5-flash-lite', 'gemini-2.5-flash', 'gemini-2.0-flash-lite', 'gemini-flash-lite-latest'] as $gModel) {
                $resp = $client->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("{$baseUrl}/v1beta/models/{$gModel}:generateContent", [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.45],
                    ]);
                if ($resp->successful()) {
                    $text = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                    if ($text !== '') {
                        break;
                    }
                }
                if (in_array($resp->status(), [401, 403], true)) {
                    break;
                }
            }
        } elseif ($provider === 'openai') {
            $resp = $client->withToken($apiKey)->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.45,
            ]);
            if ($resp->successful()) {
                $text = (string) ($resp->json('choices.0.message.content') ?? '');
            }
        } elseif ($provider === 'deepseek') {
            $resp = $client->withToken($apiKey)->post('https://api.deepseek.com/chat/completions', [
                'model' => 'deepseek-chat',
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.45,
            ]);
            if ($resp->successful()) {
                $text = (string) ($resp->json('choices.0.message.content') ?? '');
            }
        }

        if (! $text) {
            return null;
        }

        $cleanJson = trim((string) preg_replace('/^```json|```$/m', '', $text));
        $parsed = json_decode($cleanJson, true);
        if (! is_array($parsed) || empty($parsed['facebook'])) {
            return null;
        }

        $parsed['ai_source'] = "umkm_ai:{$provider}";

        return $parsed;
    }

    protected function parsePriceNumber(mixed $val): ?int
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_int($val) || is_float($val)) {
            $n = (int) round($val);

            return $n > 0 ? $n : null;
        }
        $str = strtolower(trim((string) $val));
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(rb|ribu|k)\b/i', $str, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);

            return (int) round($num * 1000);
        }
        $digits = preg_replace('/[^0-9]/', '', $str) ?? '';

        return $digits !== '' && (int) $digits > 0 ? (int) $digits : null;
    }

    protected function normalizeWaDigits(string $raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
        if ($digits === '' || strlen($digits) < 9) {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (! str_starts_with($digits, '62')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
