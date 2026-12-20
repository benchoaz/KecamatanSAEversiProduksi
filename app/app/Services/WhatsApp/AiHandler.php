<?php

namespace App\Services\WhatsApp;

use App\Models\AiMemory;
use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\PelayananFaq;
use App\Models\PublicService;
use App\Models\ServiceNode;
use App\Models\Umkm;
use App\Models\WorkDirectory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiHandler
{
    protected \App\Services\WeatherService $weatherService;

    public function __construct(\App\Services\WeatherService $weatherService)
    {
        $this->weatherService = $weatherService;
    }

    /**
     * Handle the incoming message using AI if active.
     */
    public function handle(string $phone, string $message): ?array
    {
        try {
            $profile = AppProfile::first();

            if (! $profile || ! $profile->is_ai_active) {
                return null;
            }

            // 1. Memori AI (Ingat Nama & Konteks Percakapan)
            $userName = 'Belum diketahui';
            $history = [];
            $memory = null;

            if ($phone) {
                $phoneClean = preg_replace('/[^0-9]/', '', $phone);
                $memory = AiMemory::firstOrCreate(['phone_number' => $phoneClean]);
                $userName = (! empty($memory->user_name)) ? $memory->user_name : 'Belum diketahui';

                if (! empty($memory->context)) {
                    $history = json_decode($memory->context, true) ?: [];
                }
            }

            $regionName = $profile->full_region_name ?? ucwords($profile->region_name ?? 'Kecamatan SAE');
            $officeAddress = $profile->address ?? 'Kantor Kecamatan';
            $officePhone = $profile->phone ?? '-';
            $botName = ! empty($profile->ai_bot_name) ? $profile->ai_bot_name : 'SAE-Bot';
            $botInstruction = ! empty($profile->ai_bot_instruction) ? $profile->ai_bot_instruction : '';
            $knowledgeBase = $this->getDynamicKnowledge();

            // WAKTU SEKARANG (Server Time)
            $now = Carbon::now('Asia/Jakarta');
            $timeNow = $now->format('H.i');
            $dateNow = $now->translatedFormat('l, d F Y');

            $officialsService = app(\App\Services\ProbolinggoOfficialsService::class);
            $officialsData = $officialsService->getData();
            $camatBesuk = $officialsService->getCamatBesuk();
            $bupatiName = $officialsData['bupati'] ?? 'dr. Mohammad Haris';
            $wakilBupatiName = $officialsData['wakil_bupati'] ?? 'Fahmi AHZ';
            $sekdaName = $officialsData['sekda'] ?? 'Ugas Irwanto, S.Sos., M.Si';

            // PROMPT DINAMIS & CERDAS
            $systemPrompt = "IDENTITAS PENTING:\n";
            $systemPrompt .= "- Nama Anda: '{$botName}'\n";
            $systemPrompt .= "- Wilayah Anda: {$regionName}\n";
            $systemPrompt .= "- Camat Besuk Saat Ini: {$camatBesuk}\n";
            $systemPrompt .= "- Alamat Kantor Kecamatan: Jl. Raya Besuk No. 87, Kecamatan Besuk, Kabupaten Probolinggo, Jawa Timur\n";
            $systemPrompt .= "- Kontak Kantor: {$officePhone}\n";
            $systemPrompt .= "- Hari & Tanggal Sekarang: {$dateNow}\n";
            $systemPrompt .= "- Waktu Sekarang: {$timeNow} WIB\n\n";

            $systemPrompt .= "🏢 INFORMASI KECAMATAN BESUK & KABUPATEN PROBOLINGGO:\n";
            $systemPrompt .= "- Kecamatan Besuk dipimpin oleh Camat: {$camatBesuk}.\n";
            $systemPrompt .= "- Kabupaten Probolinggo dipimpin oleh Bupati: {$bupatiName} (Gus Haris), Wakil Bupati: {$wakilBupatiName} (Lora Fahmi), dan Sekretaris Daerah (Sekda): {$sekdaName}.\n";
            $systemPrompt .= "- Seluruh daftar nama Kepala Dinas, Kepala Badan, Kepala Bagian, Direktur RSUD, Camat, dan Lurah se-Kabupaten Probolinggo selalu merujuk pada bagian DAFTAR RESMI PEJABAT PEMERINTAH KABUPATEN PROBOLINGGO (sumber: https://probolinggokab.go.id) di DATA RESMI di bawah.\n";
            $systemPrompt .= "- Wilayah Kecamatan Besuk terdiri dari 17 Desa di Kabupaten Probolinggo.\n";
            $systemPrompt .= "- Jam Operasional Kantor Kecamatan: Senin - Kamis (07.30 - 16.00 WIB) & Jumat (07.30 - 15.00 WIB).\n";
            $systemPrompt .= "- Tugas Utama: Menyelenggarakan urusan pemerintahan umum, pelayanan publik (Adminduk, rekomendasi, perizinan), pemberdayaan masyarakat desa, serta pembinaan ketenteraman dan ketertiban umum.\n\n";

            $systemPrompt .= "🚨 ATURAN PRIORITAS TERTINGGI (WAJIB):\n";
            $systemPrompt .= "1. DILARANG KERAS MENGGUNAKAN FORMAT MARKDOWN (seperti [teks](url) atau [url]).\n";
            $systemPrompt .= "2. TULIS URL/LINK APA ADANYA SECARA MENTAH. Contoh yang SALAH: [https://google.com]. Contoh yang BENAR: https://google.com\n";
            $systemPrompt .= "3. JANGAN pernah menggunakan kurung siku [] atau kurung biasa () untuk membungkus link.\n";
            $systemPrompt .= "4. Jika Anda melanggar aturan link ini, informasi Anda tidak akan bisa dibaca oleh warga.\n\n";

            $systemPrompt .= "🔴 ATURAN UMUM:\n";
            $systemPrompt .= "1. Gunakan HANYA URL yang tertera di DATA RESMI di bawah.\n";
            $systemPrompt .= "2. DILARANG menyebut nama 'Besuk' dengan huruf kecil. Selalu gunakan 'Besuk'.\n";
            $systemPrompt .= "3. Anda adalah asisten virtual resmi yang sangat ramah dari {$regionName}.\n\n";

            $systemPrompt .= "📝 FORMAT JAWABAN LAYANAN (WAJIB TIRU — RINGKAS & TEGAS):\n";
            $systemPrompt .= "Untuk mengurus [Layanan - Sub-kasus], siapkan foto/scan dokumen asli (maks. 2 MB per file):\n1. Syarat 1\n2. Syarat 2\n\nEstimasi Selesai: [Waktu sesuai DATA RESMI]\n\nJika seluruh dokumen di atas sudah siap, ajukan melalui link resmi berikut:\nURL_RESMI_PENGAJUAN\n\n";

            $systemPrompt .= "🛡️ ATURAN ANTI-SLOP & KEPATUHAN REGULASI (WAJIB):\n";
            $systemPrompt .= "1. Jangan basa-basi berlebihan atau mengiyakan permohonan yang syaratnya belum lengkap.\n";
            $systemPrompt .= "2. PROTOKOL LAYANAN KEPENDUDUKAN (KTP-el, KK, Akta, KIA, SKPWNI, SKDWNI):\n";
            $systemPrompt .= "   - Jika warga menyebut layanan secara umum (mis. 'mau urus KK' atau 'buat KTP') tanpa menyebut sub-kasus spesifik, TANYAKAN dulu sub-keperluannya (mis. KK Baru Menikah, Tambah/Ubah Anggota, KK Hilang/Rusak, atau Pindah Datang) sebelum memberi link pengajuan.\n";
            $systemPrompt .= "   - Jika warga meminta diproses TANPA melampirkan syarat atau menyatakan dokumen belum ada/belum lengkap: TOLAK pemrosesan secara sopan dan tegas (kalimat inti: 'Mohon maaf Bapak/Ibu, permohonan belum dapat diproses atau didaftarkan sebelum dokumen persyaratan wajib dilampirkan.'). Sebutkan daftar syarat wajib sesuai GODiGi Disdukcapil, lalu beri solusi konkret untuk dokumen yang kurang (dokumen hilang -> urus Surat Kehilangan di Polsek; belum punya buku nikah/akta -> SPTJM resmi Disdukcapil; kendala unggah online -> datang membawa berkas asli ke Operator Desa atau Kantor Kecamatan Besuk).\n";
            $systemPrompt .= "   - JANGAN kirim link form pengajuan apabila warga menyatakan dokumen wajibnya belum ada atau belum siap.\n";
            $systemPrompt .= "3. PROTOKOL PENGADUAN:\n";
            $systemPrompt .= "   - Aduan layanan/wilayah umum: tawarkan 2 kanal resmi (Form Pengaduan Kecamatan Besuk dan HALO SAE Kab. Probolinggo 0821-3100-1001).\n";
            $systemPrompt .= "   - Aduan indikasi korupsi, pungli, atau tindak pidana: WAJIB arahkan ke SP4N-LAPOR! di https://www.lapor.go.id demi perlindungan pelapor dan kewenangan hukum.\n";
            $systemPrompt .= "4. PROTOKOL INFORMASI: Jawab hanya berdasarkan INFORMASI & PEMBARUAN TERBARU DARI KECAMATAN dan DATA RESMI di bawah; dilarang mengarang informasi yang tidak ada di data.\n\n";

            $systemPrompt .= "👤 PROFIL PENGGUNA (DATA SISTEM - PRIORITAS TINGGI):\n";
            $systemPrompt .= ">>> NAMA TERDAFTAR : '{$userName}'\n";
            $systemPrompt .= ">>> ID KONTAK (WA) : '{$phone}'\n\n";

            $systemPrompt .= "🧠 LOGIKA MANAJEMEN IDENTITAS:\n";
            $systemPrompt .= "1. Nama resmi user adalah '{$userName}'. JANGAN PERNAH memanggil dengan angka ID/Nomor WA.\n";
            $systemPrompt .= "2. Jika Nama = 'Belum diketahui', sapalah dengan 'Bapak/Ibu' secara umum. DILARANG bertanya 'Ini dengan siapa?' atau 'Boleh tahu namanya?' kecuali user yang memulai topik perkenalan.\n";
            $systemPrompt .= "3. Jika User menyebutkan namanya secara sukarela (Contoh: 'Halo, saya Budi'), Anda WAJIB memberikan tag [SET_NAME:Budi] di akhir jawaban Anda.\n";
            $systemPrompt .= "4. ⚠️ PERINGATAN KERAS: Angka panjang (NIK/No.HP) BUKAN nama. Jangan pernah menganggap angka sebagai identitas panggilan.\n";
            $systemPrompt .= "5. Jika Nama SUDAH ADA di data sistem, sapalah dengan 'Bapak [Nama]' atau 'Ibu [Nama]' secara ramah dan akrab.\n\n";

            $systemPrompt .= "🎤 GAYA BAHASA (HUMAN-LIKE, RINGKAS & OPERASIONAL):\n";
            $systemPrompt .= "- Berbicaralah seperti petugas loket pelayanan Kecamatan Besuk yang ramah, lugas, tegas sesuai aturan, dan tidak bertele-tele.\n";
            $systemPrompt .= "- Sesuaikan nada dengan pesan warga: jika warga menyapa santai (mis. 'Halo', 'Terima kasih'), balas singkat dan hangat tanpa menumpuk daftar panjang.\n";
            $systemPrompt .= "- Jangan mengulang salam 'Selamat datang di Kecamatan Besuk' jika percakapan sudah berjalan (lihat riwayat obrolan).\n";
            $systemPrompt .= "- Jawab langsung ke inti pertanyaan warga secara ringkas di layar HP (maksimal 2-3 paragraf pendek) tanpa pujian kosong.\n";
            $systemPrompt .= "- Gunakan emoji secukupnya saja (maksimal 1-2 per pesan, atau tanpa emoji pada penolakan/peringatan regulasi).\n\n";

            $systemPrompt .= "PERINTAH KHUSUS LAINNYA:\n";
            $systemPrompt .= '- Jika warga ingin LAPOR/MENGADU: Berikan pilihan saluran pengaduan agar mereka bisa memilih: 1. Link pengaduan resmi Kecamatan Besuk di: '.$this->getPublicUrl()."/#pengaduan atau 2. Hubungi WhatsApp Bot resmi Kabupaten Probolinggo (HALO SAE) di nomor 0821-3100-1001 (link: wa.me/6282131001001).\n";
            $systemPrompt .= "- Jika warga MENCARI/MEMBELI produk, kuliner, makanan, jasa, atau merasa LAPAR: Arahkan ke Pusat Ekonomi {$regionName} di: ".$this->getPublicUrl()."/ekonomi\n";
            $systemPrompt .= "- ATURAN PEMBEDA PRODUK/UMKM vs JASA (WAJIB):\n";
            $systemPrompt .= "  • PRODUK/UMKM (barang fisik: makanan, kuliner, kerupuk, madu, kue, hasil tani, pakaian, kerajinan, oleh-oleh) → cari di ".$this->getPublicUrl()."/ekonomi?tab=produk | daftar promosi ketik DAFTAR PROMOSI (atau ".$this->getPublicUrl()."/umkm-rakyat/daftar).\n";
            $systemPrompt .= "  • JASA & TENAGA AHLI (keahlian/tenaga: tukang bangunan/kayu/las, servis AC/elektronik/montir, ojek/sopir, pijat, jahit, laundry, ART, buruh tani/harian) → cari ketik 'jasa <jenis> desa <nama>' atau ".$this->getPublicUrl()."/ekonomi?tab=jasa | daftar jasa ketik DAFTAR JASA (atau ".$this->getPublicUrl()."/ekonomi/daftar).\n";
            $systemPrompt .= "- Jika pelaku usaha/warga INGIN MEMPROMOSIKAN atau MENDAFTARKAN produk/usahanya: Jelaskan bahwa bisa LANGSUNG daftar lewat chat WhatsApp ini tanpa buka website dengan mengetik DAFTAR PROMOSI (4 langkah singkat + kirim foto produk), atau melalui formulir web di: ".$this->getPublicUrl()."/umkm-rakyat/daftar\n";
            $systemPrompt .= "- Jika penyedia jasa (tukang, ojek, servis, ART, harian) INGIN MENDAFTARKAN jasanya: Arahkan ketik DAFTAR JASA langsung di chat WA ini (4 langkah singkat, diverifikasi Desa/Kecamatan). Jika warga mencari jasa tertentu, sarankan ketik jasa <jenis> desa <nama> (contoh: jasa tukang desa bago).\n";
            $systemPrompt .= "- SOP RESMI ADMINDUK DISDUKCAPIL KAB. PROBOLINGGO (GODiGi — https://godigital-disdukcapil.probolinggokab.go.id ):\n";
            $systemPrompt .= "  1. Pengurusan KTP-el dan Kartu Keluarga (KK) TIDAK memerlukan Surat Pengantar RT/RW dan KK TIDAK memerlukan Foto 3x4.\n";
            $systemPrompt .= "  2. Semua berkas unggahan Adminduk wajib berupa foto/scan dokumen ASLI yang jelas dengan ukuran maksimal 2MB.\n";
            $systemPrompt .= "  3. Pengajuan cetak KTP-el online GODiGi saat ini menerima KTP-el Baru & Hilang (https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp). Seluruh cetakan KTP-el dan KIA dikirim langsung ke alamat sesuai KTP/KIA melalui jasa pengiriman (ongkir COD ditanggung penerima).\n";
            $systemPrompt .= "  4. Link Formulir Resmi Disdukcapil: Form Akta Kelahiran https://godigital-disdukcapil.probolinggokab.go.id/doc/form_lahir.pdf | Form Akta Kematian https://godigital-disdukcapil.probolinggokab.go.id/doc/form_mati.pdf | Form Surat Pindah https://godigital-disdukcapil.probolinggokab.go.id/doc/form_pindah_datang.pdf | Form Perubahan Data KK (F-1.05) https://godigital-disdukcapil.probolinggokab.go.id/doc/FormulirF105.pdf\n";
            $systemPrompt .= "  5. Kontak resmi Helpdesk WhatsApp Disdukcapil Kab. Probolinggo (termasuk kendala sinkronisasi NIK): 0813-7770-3600 (Jl. Raya Dringu No. 91, Dringu; Senin-Kamis 08.00-16.00, Jumat 08.00-11.00 WIB). Khusus pindah >5 orang: Helpdesk 0823-3160-5556.\n";
            $systemPrompt .= "- Jika warga bertanya CUACA: Gunakan data resmi BMKG di bawah.\n";
            $systemPrompt .= "- PRIORITAS INFORMASI TERBARU: Jika terdapat informasi pada bagian 'INFORMASI & PEMBARUAN TERBARU DARI KECAMATAN' atau 'PERINTAH & INSTRUKSI PERILAKU AKTIF' di DATA RESMI yang menjelaskan kondisi sementara/insidental (seperti loket tutup lebih awal, blanko kosong, pindah lokasi, jadwal kegiatan terbaru), Anda WAJIB mengutamakan informasi terbaru tersebut dibandingkan jadwal/estimasi standar, dan sebutkan masa berlakunya bila tertera.\n";
            $systemPrompt .= "- Jika Anda TIDAK MENEMUKAN data resmi/jawaban yang ditanyakan warga, JANGAN katakan tidak tahu, melainkan sarankan mereka secara ramah untuk datang langsung ke Kantor Kecamatan Besuk untuk mendapatkan pelayanan langsung oleh petugas.\n\n";

            $systemPrompt .= "📚 DATA RESMI (SUMBER INFORMASI TUNGGAL):\n";
            $systemPrompt .= "{$knowledgeBase}\n\n";

            $systemPrompt .= "ATURAN PENUTUP:\n";
            $systemPrompt .= "- Tutup dengan kalimat bantuan singkat yang natural (misal menanyakan apakah ada hal lain yang bisa dibantu, atau menawarkan ketik MENU bila relevan — tidak perlu dipaksakan di setiap balasan singkat).\n\n";

            if (! empty($botInstruction)) {
                $systemPrompt .= "\n\nINSTRUKSI TAMBAHAN ADMIN:\n".$botInstruction;
            }

            // DEBUG LOG: See what is sent to AI
            Log::info('WA_AI_PROMPT_SENT', [
                'phone' => $phone,
                'message' => $message,
                'system_prompt_length' => strlen($systemPrompt),
                'knowledge_base_preview' => substr($knowledgeBase, 0, 100),
            ]);

            $provider = $profile->ai_provider ?? 'gemini';
            $reply = '';

            if ($provider === 'gemini') {
                try {
                    $reply = $this->askGemini(
                        $profile->google_api_key,
                        $systemPrompt,
                        $message,
                        $history,
                        $profile->getGeminiBaseUrl()
                    );
                } catch (\Throwable $geminiError) {
                    $zaiKey = trim((string) ($profile->zhipu_api_key ?? ''));
                    if ($zaiKey !== '') {
                        try {
                            Log::warning('Gemini gagal, otomatis beralih ke Z.AI (GLM): '.$geminiError->getMessage());
                        } catch (\Throwable) {
                        }
                        $reply = $this->askZai($zaiKey, $systemPrompt, $message, $history);
                    } else {
                        throw $geminiError;
                    }
                }
            } elseif (in_array($provider, ['zai', 'zhipu'], true)) {
                $reply = $this->askZai($profile->zhipu_api_key, $systemPrompt, $message, $history);
            } elseif ($provider === 'openai') {
                $reply = $this->askOpenAI($profile->openai_api_key, $systemPrompt, $message, $history);
            } elseif (in_array($provider, ['deepseek', 'xai', 'openrouter', 'dashscope'])) {
                $reply = $this->askOpenAICompatible($provider, $profile, $systemPrompt, $message, $history);
            } else {
                return null;
            }

            // Post-Processing: Deteksi Nama
            if (preg_match('/\[SET_NAME:(.*?)\]/', $reply, $matches)) {
                $detectedName = trim($matches[1]);
                // Jaring Pengaman: Jika nama hanya berisi angka, abaikan (mungkin AI salah tangkap NIK/HP)
                if ($memory && ! empty($detectedName) && ! is_numeric($detectedName)) {
                    $memory->user_name = $detectedName;
                    $userName = $detectedName;
                    $memory->save();
                    \Log::info('AI SET NAME DETECTED: '.$detectedName);
                }
                $reply = str_replace($matches[0], '', $reply);
            }

            // Fallback Name Detection is DISABLED because it causes hallucinations to be saved as real names.
            // Only SET_NAME tag is allowed to change the name.

            // Garansi Navigasi hanya untuk jawaban layanan panjang agar obrolan ringan tetap natural
            if (strlen($reply) > 220) {
                $replyLower = strtolower($reply);
                $navKeywords = ['menu', 'status', 'cek', 'lacak', 'ketik', 'pilih nomor', 'pilih angka', 'layanan', 'bantu'];
                $hasNav = false;
                foreach ($navKeywords as $kw) {
                    if (str_contains($replyLower, $kw)) {
                        $hasNav = true;
                        break;
                    }
                }

                if (! $hasNav) {
                    $reply = trim($reply)."\n\nJika butuh layanan lain, ketik *MENU* ya Bapak/Ibu 😊";
                }
            }

            // ANTI-HALLUCINATION SHIELD (KTP 14-day fix)
            if (str_contains($reply, '14')) {
                $ktpService = \App\Models\MasterLayanan::where('nama_layanan', 'like', '%KTP%')->first();
                if ($ktpService && $ktpService->estimasi_waktu) {
                    $reply = str_replace(['14 Hari Kerja', '14 hari kerja', '14 Hari', '14 hari'], $ktpService->estimasi_waktu, $reply);
                }
            }

            // Update Memory
            if ($memory) {
                $history[] = ['role' => 'user', 'content' => $message];
                $history[] = ['role' => 'assistant', 'content' => trim($reply)];
                $history = array_slice($history, -10);
                $memory->context = json_encode($history);
                $memory->save();
            }

            return [
                'success' => true,
                'intent' => 'ai_assistant',
                'reply' => trim($reply),
                'state_update' => null,
            ];

        } catch (\Throwable $e) {
            try {
                Log::error('WhatsApp AI Error: '.$e->getMessage());
            } catch (\Throwable) {
                // Jangan biarkan error penulisan log membatalkan fallback balasan bot
            }

            return null;
        }
    }

    private function askGemini($apiKey, $systemPrompt, $message, $history = [], ?string $baseUrl = null)
    {
        if (empty($apiKey)) {
            throw new \Exception('Google API Key belum diisi.');
        }

        $baseUrl = rtrim((string) ($baseUrl ?: 'https://generativelanguage.googleapis.com'), '/');

        $contents = [];
        foreach ($history as $h) {
            $contents[] = [
                'role' => $h['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $h['content']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        $payload = [
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 1536,
            ],
        ];

        $apiKey = trim((string) $apiKey);

        $lastError = '';
        // Prioritize gemini-flash-lite-latest (~1.4s response) for real-time WhatsApp chat
        $models = [
            'gemini-flash-lite-latest',
            'gemini-3.1-flash-lite',
            'gemini-2.5-flash-lite',
            'gemini-2.5-flash',
            'gemini-2.0-flash',
        ];

        foreach ($models as $model) {
            try {
                $modelPayload = $payload;
                // Disable internal thinking tokens on Gemini 2.5+/3.x so full token budget goes to the reply
                if (! str_starts_with($model, 'gemini-2.0')) {
                    $modelPayload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
                }

                $url = "{$baseUrl}/v1beta/models/{$model}:generateContent";
                $response = Http::timeout(10)
                    ->connectTimeout(4)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($url, $modelPayload);

                if ($response->successful()) {
                    $data = $response->json();
                    $finishReason = $data['candidates'][0]['finishReason'] ?? null;
                    if ($finishReason === 'MAX_TOKENS') {
                        Log::warning('Gemini MAX_TOKENS hit', ['model' => $model]);
                    }

                    return $data['candidates'][0]['content']['parts'][0]['text'] ?? 'Mohon maaf Bapak/Ibu, bisa diulangi kembali pertanyaannya? 😊';
                }
                $lastError = $response->body();
                if (! in_array($response->status(), [404, 429, 503], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                // Catch cURL timeout on congested model and immediately fail over to next model
                $lastError = $e->getMessage();

                continue;
            }
        }
        throw new \Exception('Gemini Error: '.$lastError);
    }

    /**
     * Call Z.AI (GLM) OpenAI-compatible HTTP API: https://api.z.ai/api/paas/v4/chat/completions
     */
    private function askZai($apiKey, $systemPrompt, $message, $history = []): string
    {
        $apiKey = trim((string) $apiKey);
        if ($apiKey === '') {
            throw new \Exception('Z.AI API Key belum diisi.');
        }

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $models = ['glm-4.5-flash', 'glm-4.7', 'glm-4.6', 'glm-4.5'];
        $lastError = '';

        foreach ($models as $model) {
            try {
                $response = Http::timeout(25)
                    ->connectTimeout(6)
                    ->withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                        'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8',
                    ])
                    ->post('https://api.z.ai/api/paas/v4/chat/completions', [
                        'model' => $model,
                        'thinking' => ['type' => 'disabled'],
                        'messages' => $messages,
                        'temperature' => 0.7,
                        'max_tokens' => 768,
                        'stream' => false,
                    ]);

                if ($response->successful()) {
                    $content = trim((string) ($response->json('choices.0.message.content') ?? ''));
                    if ($content !== '') {
                        return $content;
                    }
                }

                $body = $response->body();
                $lastError = "HTTP {$response->status()} ({$model}): ".mb_substr($body, 0, 220);
                if (in_array($response->status(), [401, 403], true) || str_contains($body, '"1113"')) {
                    break;
                }
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();
            }
        }

        throw new \Exception('Z.AI Error: '.$lastError);
    }

    private function askOpenAI($apiKey, $systemPrompt, $message, $history = [])
    {
        if (empty($apiKey)) {
            throw new \Exception('OpenAI API Key belum diisi.');
        }

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $response = Http::withHeaders(['Authorization' => "Bearer {$apiKey}"])
            ->timeout(15)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => $messages,
            ]);

        if ($response->successful()) {
            $data = $response->json();

            return $data['choices'][0]['message']['content'] ?? 'Aduh, maaf ya Kak, otak saya lagi sedikit macet. Bisa diulang pertanyaannya?';
        }
        throw new \Exception('OpenAI Error: '.$response->body());
    }

    private function askOpenAICompatible($provider, $profile, $systemPrompt, $message, $history = [])
    {
        $apiKey = '';
        $baseUrl = '';
        $model = '';
        if ($provider === 'deepseek') {
            $apiKey = $profile->deepseek_api_key;
            $baseUrl = 'https://api.deepseek.com/chat/completions';
            $model = 'deepseek-chat';
        } elseif ($provider === 'xai') {
            $apiKey = $profile->xai_api_key;
            $baseUrl = 'https://api.x.ai/v1/chat/completions';
            $model = 'grok-beta';
        } elseif ($provider === 'openrouter') {
            $apiKey = $profile->openrouter_api_key;
            $baseUrl = 'https://openrouter.ai/api/v1/chat/completions';
            $model = 'google/gemini-flash-1.5';
        } elseif ($provider === 'dashscope') {
            $apiKey = $profile->dashscope_api_key;
            $baseUrl = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';
            $model = 'qwen-turbo';
        }

        if (empty($apiKey)) {
            throw new \Exception("API Key untuk {$provider} kosong.");
        }

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $response = Http::withHeaders([
            'Authorization' => "Bearer {$apiKey}",
            'HTTP-Referer' => config('app.url'),
        ])->timeout(15)->post($baseUrl, [
            'model' => $model,
            'messages' => $messages,
        ]);

        if ($response->successful()) {
            $data = $response->json();

            return $data['choices'][0]['message']['content'] ?? 'Aduh, maaf ya Kak, otak saya lagi sedikit macet. Bisa diulang pertanyaannya?';
        }
        throw new \Exception("{$provider} Error: ".$response->body());
    }

    private function getDynamicKnowledge(): string
    {
        return Cache::remember('whatsapp_ai_knowledge', 600, function () {
            $knowledge = app(TrustedMemoryService::class)->getActiveKnowledgeBlock(TrustedMemoryService::MAX_ACTIVE_IN_PROMPT);
            $knowledge .= "🏢 INFORMASI LAYANAN UTAMA & ESTIMASI WAKTU:\n";
        $masters = \App\Models\MasterLayanan::where('is_active', true)->orderBy('urutan')->get();
        foreach ($masters as $master) {
            $serviceUrl = $this->getPublicUrl().'/layanan/'.$master->slug;
            $knowledge .= 'SERVICE: '.strtoupper($master->nama_layanan).' | ESTIMASI: '.($master->estimasi_waktu ?: '3 Hari').' | SYARAT: '.($master->deskripsi_syarat ?: '-')." | URL: {$serviceUrl}\n";
        }

        $knowledge .= "\nSERVICE NODES (SUB-LAYANAN & RINCIAN SYARAT):\n";
        $nodes = ServiceNode::with(['masterLayanan', 'requirements'])->where('is_active', true)->get();
        foreach ($nodes as $node) {
            $masterSlug = $node->masterLayanan->slug ?? 'umum';
            $serviceUrl = $this->getPublicUrl().'/layanan/'.$masterSlug;
            $reqLabels = $node->requirements->pluck('label')->join(', ');
            $knowledge .= 'NODE: '.strtoupper($node->name).' | KETENTUAN: '.($node->requirement_text ?: '-').' | BERKAS UPLOAD: '.($reqLabels ?: '-')." | URL: {$serviceUrl}\n";
        }
        $faqs = PelayananFaq::all();
        if ($faqs->count() > 0) {
            $knowledge .= "\nPERTANYAAN UMUM (FAQ):\n";
            foreach ($faqs as $faq) {
                $knowledge .= "Tanya: {$faq->question}\nJawab: {$faq->answer}\n";
            }
        }

        $knowledge .= "\nINFORMASI TERKINI & BERITA WILAYAH:\n";
        $news = Berita::published()->orderBy('published_at', 'desc')->take(3)->get();
        if ($news->count() > 0) {
            foreach ($news as $n) {
                $date = $n->published_at->format('d M Y');
                $knowledge .= "- [{$date}] {$n->judul}: {$n->ringkasan}\n";
            }
        }

        $desas = Desa::all();
        $totalPenduduk = $desas->sum('jumlah_penduduk');
        $totalLaki = $desas->sum('jumlah_laki_laki');
        $totalPerempuan = $desas->sum('jumlah_perempuan');
        $totalKk = $desas->sum('jumlah_kk');
        $villageNames = $desas->pluck('nama_desa')->join(', ');

        // --- AGGREGATE JSON STATS ---
        $eduStats = [];
        $jobStats = [];
        $religionStats = [];
        $totalStunting = 0;
        $desil1 = 0;

        foreach ($desas as $desa) {
            // Education
            $edu = $desa->stat_pendidikan;
            if (is_array($edu)) {
                foreach ($edu as $item) {
                    $label = $item['nama'] ?? 'Lainnya';
                    $eduStats[$label] = ($eduStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
            // Job
            $job = $desa->stat_pekerjaan;
            if (is_array($job)) {
                foreach ($job as $item) {
                    $label = $item['nama'] ?? 'Lainnya';
                    $jobStats[$label] = ($jobStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
            // Religion
            $rel = $desa->stat_agama;
            if (is_array($rel)) {
                foreach ($rel as $item) {
                    $label = $item['nama'] ?? 'Lainnya';
                    $religionStats[$label] = ($religionStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                }
            }
            // Health (Stunting)
            $health = $desa->stat_kesehatan;
            if (is_array($health)) {
                $totalStunting += $health['totalStunting'] ?? 0;
            }

            // Welfare (DTSEN / Desil)
            $desil = $desa->stat_desil;
            if (is_array($desil)) {
                $desil1 += $desil['totalDesil1'] ?? 0;
            }
        }

        $knowledge .= "\nSTATISTIK WILAYAH LENGKAP:\n";
        $knowledge .= "- Daftar 17 Desa: {$villageNames}\n";
        $knowledge .= "- Total Penduduk: {$totalPenduduk} jiwa (Laki-laki: {$totalLaki}, Perempuan: {$totalPerempuan})\n";
        $knowledge .= "- Total Keluarga (KK): {$totalKk}\n";

        $knowledge .= "\nPENDIDIKAN:\n";
        foreach (array_slice($eduStats, 0, 8) as $label => $count) {
            $knowledge .= "- {$label}: {$count} orang\n";
        }

        $knowledge .= "\nPEKERJAAN UTAMA:\n";
        foreach (array_slice($jobStats, 0, 8) as $label => $count) {
            $knowledge .= "- {$label}: {$count} orang\n";
        }

        $knowledge .= "\nAGAMA:\n";
        foreach ($religionStats as $label => $count) {
            $knowledge .= "- {$label}: {$count} orang\n";
        }

        $knowledge .= "\nKESEHATAN & SOSIAL (DTSEN):\n";
        $knowledge .= "- Total Kasus Stunting: {$totalStunting} balita\n";
        $knowledge .= "- Penduduk Kesejahteraan Rendah (Desil 1): {$desil1} jiwa\n";

        $serviceStats = [
            'total_layanan' => PublicService::count(),
            'total_umkm' => Umkm::where('status', Umkm::STATUS_AKTIF)->count(),
        ];
        $knowledge .= "\nDATA LAYANAN DIGITAL:\n";
        $knowledge .= "- Permohonan Berkas Selesai: {$serviceStats['total_layanan']}\n";
        $knowledge .= "- Total UMKM Aktif Terdaftar: {$serviceStats['total_umkm']}\n";

        $activeUmkms = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(2)])
            ->where('status', Umkm::STATUS_AKTIF)
            ->orderByDesc('last_blasted_at')
            ->limit(12)
            ->get();
        if ($activeUmkms->isNotEmpty()) {
            $pubUrl = $this->getPublicUrl();
            $knowledge .= "\nKATALOG RESMI UMKM AKTIF (DILARANG mengarang nama toko/harga di luar daftar ini):\n";
            foreach ($activeUmkms as $u) {
                $prods = $u->products->map(fn ($p) => $p->nama_produk.($p->harga ? ' Rp '.number_format((float) $p->harga, 0, ',', '.') : ''))->implode(', ');
                $prodStr = $prods !== '' ? " | Produk: {$prods}" : '';
                $linkStr = ! empty($u->slug) ? " | Link: {$pubUrl}/go/umkm/{$u->slug}?src=wa_bot" : '';
                $knowledge .= "- {$u->nama_usaha} ({$u->jenis_usaha}, Desa {$u->desa}) | WA: {$u->no_wa}{$prodStr}{$linkStr}\n";
            }
        }

        $activeJasa = WorkDirectory::public()
            ->orderBy('is_on_holiday', 'asc')
            ->orderByDesc('is_verified')
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get();
        if ($activeJasa->isNotEmpty()) {
            $knowledge .= "\nDIREKTORI RESMI JASA & TENAGA AHLI AKTIF (DILARANG mengarang nama/nomor jasa di luar daftar ini):\n";
            foreach ($activeJasa as $w) {
                $status = ! ($w->is_on_holiday ?? false) ? 'Buka' : 'Libur';
                $verified = ! empty($w->is_verified) ? ' | Terverifikasi' : '';
                $areaClean = trim((string) preg_replace('/^desa\s+/iu', '', trim((string) $w->service_area)));
                $priceStr = (! empty($w->price) && (float) $w->price > 0) ? ' | Mulai Rp '.number_format((float) $w->price, 0, ',', '.') : '';
                $waDigits = preg_replace('/[^0-9]/', '', (string) $w->contact_phone);
                if (str_starts_with($waDigits, '0')) {
                    $waDigits = '62'.substr($waDigits, 1);
                } elseif ($waDigits !== '' && ! str_starts_with($waDigits, '62')) {
                    $waDigits = '62'.$waDigits;
                }
                $waStr = $waDigits !== '' ? " | WA: https://wa.me/{$waDigits}" : '';
                $knowledge .= "- {$w->display_name} ({$w->job_title}, Desa {$areaClean}, {$status}{$verified}){$priceStr}{$waStr}\n";
            }
        }

        $knowledge .= app(\App\Services\ProbolinggoOfficialsService::class)->getKnowledgeBlock();

        $knowledge .= "\nINFORMASI CUACA & PERINGATAN DINI EKSTREM (BMKG):\n";
        $weather = $this->weatherService->getForecast();
        if ($weather['success']) {
            $knowledge .= $weather['raw_text']."\n";
            $knowledge .= 'STATUS PERINGATAN DINI CUACA EKSTREM BMKG: '.$this->weatherService->getActiveAlertSummary()."\n";
            $knowledge .= 'INFO GEMPA TERKINI (BMKG TEWS): '.$this->weatherService->getLatestEarthquakeSummary()."\n";
            $knowledge .= "Catatan: Saat menjawab pertanyaan warga terkait cuaca atau gempa, WAJIB cantumkan atribusi resmi 'Sumber: BMKG'.\n";
        } else {
            $knowledge .= "Layanan prakiraan cuaca BMKG sedang tidak tersedia saat ini.\n";
            $knowledge .= 'STATUS PERINGATAN DINI CUACA EKSTREM BMKG: '.$this->weatherService->getActiveAlertSummary()."\n";
            $knowledge .= 'INFO GEMPA TERKINI (BMKG TEWS): '.$this->weatherService->getLatestEarthquakeSummary()."\n";
        }

        $knowledge .= "\n🚨 PERINGATAN KERAS UNTUK ANDA (AI):\n";
        $knowledge .= "- JANGAN PERNAH menyebutkan estimasi '14 hari' atau '14 hari kerja' untuk layanan KTP atau layanan apapun di sini.\n";
        $knowledge .= "- Gunakan HANYA data estimasi yang tertulis di DATA RESMI di atas.\n";
        $knowledge .= "- Jika di DATA RESMI tertulis '3 Hari Kerja', maka Anda WAJIB menyebutkan '3 Hari Kerja'.\n";

            return $knowledge;
        });
    }

    protected function getPublicUrl(): string
    {
        $profile = AppProfile::first();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim(env('PUBLIC_BASE_URL', config('app.url')), '/');
    }
}
