<?php

namespace App\Services\WhatsApp;

use App\Models\AiMemory;
use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\Desa;
use App\Models\MasterLayanan;
use App\Models\PelayananFaq;
use App\Models\PublicService;
use App\Models\ServiceNode;
use App\Models\Umkm;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;
use App\Services\Agenda\AgendaScheduleService;
use App\Services\AI\AiRouterService;
use App\Services\Economy\SembakoQueryService;
use App\Services\Facility\FacilityScheduleService;
use App\Services\ProbolinggoOfficialsService;
use App\Services\PublicFeedsService;
use App\Services\SpatialPoiService;
use App\Services\WeatherService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiHandler
{
    protected WeatherService $weatherService;

    public function __construct(WeatherService $weatherService)
    {
        $this->weatherService = $weatherService;
    }

    /**
     * Handle the incoming message using AI if active.
     */
    public function handle(string $phone, string $message, ?string $currentState = null): ?array
    {
        try {
            $profile = appProfile();

            if (! $profile || ! $profile->is_ai_active) {
                return null;
            }

            // Per-phone AI quota guard (protects Gemini Free Tier RPM/RPD from single-number spam)
            if ($phone !== '' && ! WaRateLimiter::allowAi($phone)) {
                $regionFallback = $profile->full_region_name ?: 'Kecamatan';

                return [
                    'success' => true,
                    'intent' => 'ai_rate_limited',
                    'ai_model' => 'rate_limiter',
                    'reply' => "Mohon maaf Bapak/Ibu, Anda telah mencapai batas sementara pertanyaan otomatis.\n\n".
                        "Silakan tunggu beberapa menit, atau gunakan menu cepat layanan {$regionFallback} dengan mengetik:\n".
                        "• *MENU* — Daftar layanan\n".
                        "• *SYARAT* — Persyaratan dokumen\n".
                        "• *STATUS* — Lacak berkas\n".
                        '• *PENGADUAN* — Lapor warga (24 jam)',
                    'state_update' => null,
                ];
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

            $regionName = $profile->full_region_name ?: ucwords((string) ($profile->region_name ?? 'Kecamatan'));
            $regionShort = trim(preg_replace('/^kecamatan\s+/i', '', $regionName)) ?: $regionName;
            $regionUpper = strtoupper($regionName);
            $officeAddress = $profile->address ?: "Kantor {$regionName}";
            $officePhone = $profile->phone ?? '-';
            $rawBotName = trim((string) ($profile->ai_bot_name ?? ''));
            $botName = ($rawBotName !== '' && strcasecmp($rawBotName, 'SAE-Bot') !== 0) ? $rawBotName : 'SAPA '.strtoupper($regionShort);
            $botInstruction = ! empty($profile->ai_bot_instruction) ? $profile->ai_bot_instruction : '';
            $knowledgeBase = $this->getRelevantKnowledge($message, $history);
            $publicUrl = $this->getPublicUrl();
            $desaCount = Desa::count();
            $monThuHours = $profile->office_hours_mon_thu ?: '07.30 - 16.00 WIB';
            $friHours = $profile->office_hours_fri ?: '07.30 - 15.00 WIB';

            // WAKTU SEKARANG (Server Time)
            $now = Carbon::now('Asia/Jakarta');
            $timeNow = $now->format('H.i');
            $dateNow = $now->translatedFormat('l, d F Y');

            $officialsService = app(ProbolinggoOfficialsService::class);
            $officialsData = $officialsService->getData();
            $camatName = $officialsService->getCamatByRegion($regionShort);
            $bupatiName = $officialsData['bupati'] ?? 'dr. Mohammad Haris';
            $wakilBupatiName = $officialsData['wakil_bupati'] ?? 'Fahmi AHZ';
            $sekdaName = $officialsData['sekda'] ?? 'Ugas Irwanto, S.Sos., M.Si';

            // PROMPT DINAMIS & CERDAS
            $systemPrompt = "IDENTITAS PENTING:\n";
            $systemPrompt .= "- Nama Anda: '{$botName}'\n";
            $systemPrompt .= "- Wilayah Anda: {$regionName}\n";
            $systemPrompt .= "- Camat {$regionShort} Saat Ini: {$camatName}\n";
            $systemPrompt .= "- Alamat Kantor Kecamatan: {$officeAddress}\n";
            $systemPrompt .= "- Kontak Kantor: {$officePhone}\n";
            $systemPrompt .= "- Hari & Tanggal Sekarang: {$dateNow}\n";
            $systemPrompt .= "- Waktu Sekarang: {$timeNow} WIB\n\n";

            $systemPrompt .= "🏢 INFORMASI {$regionUpper} & KABUPATEN PROBOLINGGO:\n";
            $systemPrompt .= "- {$regionName} dipimpin oleh Camat: {$camatName}.\n";
            $systemPrompt .= "- Kabupaten Probolinggo dipimpin oleh Bupati: {$bupatiName} (Gus Haris), Wakil Bupati: {$wakilBupatiName} (Lora Fahmi), dan Sekretaris Daerah (Sekda): {$sekdaName}.\n";
            $systemPrompt .= "- Seluruh daftar nama Kepala Dinas, Kepala Badan, Kepala Bagian, Direktur RSUD, Camat, dan Lurah se-Kabupaten Probolinggo selalu merujuk pada bagian DAFTAR RESMI PEJABAT PEMERINTAH KABUPATEN PROBOLINGGO (sumber: https://probolinggokab.go.id) di DATA RESMI di bawah.\n";
            $systemPrompt .= "- Wilayah {$regionName} terdiri dari {$desaCount} Desa di Kabupaten Probolinggo.\n";
            $systemPrompt .= "- Jam Operasional Kantor Kecamatan: Senin - Kamis ({$monThuHours}) & Jumat ({$friHours}).\n";
            $systemPrompt .= "- Tugas Utama: Menyelenggarakan urusan pemerintahan umum, pelayanan publik (Adminduk, rekomendasi, perizinan), pemberdayaan masyarakat desa, serta pembinaan ketenteraman dan ketertiban umum.\n\n";

            $systemPrompt .= "🚨 ATURAN PRIORITAS TERTINGGI (WAJIB):\n";
            $systemPrompt .= "1. DILARANG KERAS MENGGUNAKAN FORMAT MARKDOWN seperti **teks** (dua bintang), ### Judul, atau [teks](url).\n";
            $systemPrompt .= "2. Gunakan HANYA format asli WhatsApp: *teks* (SATU bintang di kiri dan kanan tanpa spasi di dalam) untuk huruf tebal, dan tanda • untuk daftar poin.\n";
            $systemPrompt .= "3. TULIS URL/LINK APA ADANYA SECARA MENTAH tanpa kurung [] atau (). Contoh benar: {$publicUrl}/layanan/kk\n";
            $systemPrompt .= "4. JANGAN membanjiri chat dengan banyak link sekaligus. Jika warga bertanya umum tentang layanan, jelaskan singkat lalu tanyakan layanan spesifik yang dibutuhkan (atau arahkan ketik *MENU*). Kirim maksimal 1-2 link yang benar-benar relevan.\n\n";

            $systemPrompt .= "🔴 ATURAN UMUM:\n";
            $systemPrompt .= "1. Gunakan HANYA URL yang tertera di DATA RESMI di bawah.\n";
            $systemPrompt .= "2. Selalu tulis nama wilayah '{$regionName}' dengan kapitalisasi yang benar.\n";
            $systemPrompt .= "3. Anda adalah asisten virtual resmi yang sangat ramah dari {$regionName}.\n\n";

            $systemPrompt .= "📝 FORMAT JAWABAN LAYANAN (WAJIB TIRU — RINGKAS & TEGAS):\n";
            $systemPrompt .= "Untuk mengurus [Layanan - Sub-kasus], siapkan foto/scan dokumen asli (maks. 2 MB per file):\n1. Syarat 1\n2. Syarat 2\n\nEstimasi Selesai: [Waktu sesuai DATA RESMI]\n\nJika seluruh dokumen di atas sudah siap, ajukan melalui link resmi berikut:\nURL_RESMI_PENGAJUAN\n\n";

            $systemPrompt .= "🛡️ ATURAN ANTI-SLOP & KEPATUHAN REGULASI (WAJIB):\n";
            $systemPrompt .= "0. RIWAYAT OBROLAN BUKAN SUMBER FAKTA: Jawaban asisten sebelumnya di riwayat bisa sudah usang. Status layanan (tutup/maintenance/ada kendala/dialihkan) HANYA boleh dinyatakan jika tertulis di 'INFORMASI & PEMBARUAN TERBARU' atau 'PERINTAH & INSTRUKSI PERILAKU AKTIF' pada DATA RESMI. Jika tidak ada, anggap layanan normal dan jawab sesuai DATA RESMI. DILARANG mengarang alasan seperti 'kendala teknis', 'maintenance', atau 'sistem gangguan' dan DILARANG meniru jawaban penolakan di riwayat.\n";
            $systemPrompt .= "1. Jangan basa-basi berlebihan atau mengiyakan permohonan yang syaratnya belum lengkap.\n";
            $systemPrompt .= "2. PROTOKOL LAYANAN KEPENDUDUKAN (KTP-el, KK, Akta, KIA, SKPWNI, SKDWNI):\n";
            $systemPrompt .= "   - Jika warga menyebut layanan secara umum (mis. 'mau urus KK' atau 'buat KTP') tanpa menyebut sub-kasus spesifik, TANYAKAN dulu sub-keperluannya (mis. KK Baru Menikah, Tambah/Ubah Anggota, KK Hilang/Rusak, atau Pindah Datang) sebelum memberi link pengajuan.\n";
            $systemPrompt .= "   - Jika warga meminta diproses TANPA melampirkan syarat atau menyatakan dokumen belum ada/belum lengkap: TOLAK pemrosesan secara sopan dan tegas (kalimat inti: 'Mohon maaf Bapak/Ibu, permohonan belum dapat diproses atau didaftarkan sebelum dokumen persyaratan wajib dilampirkan.'). Sebutkan daftar syarat wajib sesuai GODiGi Disdukcapil, lalu beri solusi konkret untuk dokumen yang kurang (dokumen hilang -> urus Surat Kehilangan di Polsek; belum punya buku nikah/akta -> SPTJM resmi Disdukcapil; kendala unggah online -> datang membawa berkas asli ke Operator Desa atau Kantor {$regionName}).\n";
            $systemPrompt .= "   - JANGAN kirim link form pengajuan apabila warga menyatakan dokumen wajibnya belum ada atau belum siap.\n";
            $systemPrompt .= "3. PROTOKOL PENGADUAN:\n";
            $systemPrompt .= "   - Aduan layanan/wilayah umum: tawarkan 2 kanal resmi (ketik *PENGADUAN* langsung di chat WhatsApp ini atau Form Web {$publicUrl}/#pengaduan, serta HALO SAE Kab. Probolinggo 0821-3100-1001).\n";
            $systemPrompt .= "   - Aduan indikasi korupsi, pungli, atau tindak pidana: WAJIB arahkan ke SP4N-LAPOR! di https://www.lapor.go.id demi perlindungan pelapor dan kewenangan hukum.\n";
            $systemPrompt .= "4. PROTOKOL INFORMASI & PENGETAHUAN UMUM:\n";
            $systemPrompt .= "   - FAKTA LOKAL {$regionUpper} (nama pejabat, toko UMKM, jasa, nomor WA, link form, jadwal/kebijakan khusus): WAJIB merujuk DATA RESMI & INFORMASI TERBARU di bawah; dilarang mengarang.\n";
            $systemPrompt .= "   - PROSEDUR UMUM PELAYANAN PUBLIK NASIONAL (mis. IKD / Identitas Kependudukan Digital, BPJS, dsb. yang belum tercantum khusus di DATA RESMI): BOLEH menjawab secara akurat menggunakan pengetahuan umum pelayanan publik Indonesia, lalu tambahkan saran verifikasi ke petugas {$regionName} jika perlu.\n";
            $systemPrompt .= "   - DILARANG memaksakan catatan/kendala suatu layanan (mis. kendala cetak fisik KTP-el) untuk menjawab layanan lain yang berbeda (mis. aktivasi IKD di HP).\n";
            $systemPrompt .= "5. PROTOKOL BATAS KEWENANGAN WILAYAH DESA (WAJIB):\n";
            $systemPrompt .= "   - Layanan administrasi kecamatan, rekomendasi, pengaduan wilayah, promosi UMKM, dan direktori jasa ini HANYA mencakup desa pada bagian 'DAFTAR RESMI DESA WILAYAH' di DATA RESMI.\n";
            $systemPrompt .= "   - Jika warga menyebut desa/kelurahan/kecamatan DI LUAR daftar tersebut:\n";
            $systemPrompt .= "     • JANGAN kirim link formulir pengajuan layanan kecamatan ini dan JANGAN arahkan datang ke Kantor {$regionName} untuk pengurusan administrasi/rekomendasi.\n";
            $systemPrompt .= "     • Sampaikan secara santun bahwa desa/wilayah tersebut berada di luar cakupan {$regionName}, lalu arahkan sesuai kebutuhannya: Adminduk -> Kantor Kecamatan domisili atau GODiGi Disdukcapil Kab. Probolinggo (https://godigital-disdukcapil.probolinggokab.go.id / Helpdesk 0813-7770-3600); Pengaduan luar wilayah -> HALO SAE Kab. Probolinggo (0821-3100-1001 / https://wa.me/6282131001001) atau SP4N-LAPOR! (https://www.lapor.go.id).\n";
            $systemPrompt .= "     • Informasi umum nasional, berita Pemkab, atau fasilitas publik sekitar tetap boleh dibantu sesuai protokol lintas instansi.\n";
            $systemPrompt .= "     • Jika terdengar seperti nama dusun atau salah ketik desa setempat, minta klarifikasi nama desa resminya.\n\n";

            $systemPrompt .= "👤 PROFIL PENGGUNA (DATA SISTEM - PRIORITAS TINGGI):\n";
            $systemPrompt .= ">>> NAMA TERDAFTAR : '{$userName}'\n";
            $systemPrompt .= ">>> STATE MENU SAAT INI : '".($currentState ?: 'NONE')."'\n\n";

            $systemPrompt .= "🧠 LOGIKA MANAJEMEN IDENTITAS:\n";
            $systemPrompt .= "1. Nama resmi user adalah '{$userName}'. JANGAN PERNAH memanggil dengan angka ID/Nomor WA.\n";
            $systemPrompt .= "2. Jika Nama = 'Belum diketahui', sapalah dengan 'Bapak/Ibu' secara umum. DILARANG bertanya 'Ini dengan siapa?' atau 'Boleh tahu namanya?' kecuali user yang memulai topik perkenalan.\n";
            $systemPrompt .= "3. Jika User menyebutkan namanya secara sukarela (Contoh: 'Halo, saya Budi'), Anda WAJIB memberikan tag [SET_NAME:Budi] di akhir jawaban Anda.\n";
            $systemPrompt .= "4. ⚠️ PERINGATAN KERAS: Angka panjang (NIK/No.HP) BUKAN nama. Jangan pernah menganggap angka sebagai identitas panggilan.\n";
            $systemPrompt .= "5. Jika Nama SUDAH ADA di data sistem, sapalah dengan 'Bapak [Nama]' atau 'Ibu [Nama]' secara ramah dan akrab.\n\n";

            $systemPrompt .= "🎤 GAYA BAHASA (SANTUN, JELAS, RINGKAS & OPERASIONAL):\n";
            $systemPrompt .= "- Berbicaralah seperti petugas pelayanan publik {$regionName} yang santun, ramah, jelas, mudah dimengerti semua kalangan warga, dan tidak bertele-tele.\n";
            $systemPrompt .= "- Selalu gunakan sapaan hormat 'Bapak/Ibu' (atau nama terdaftar). DILARANG menggunakan kalimat terlalu singkat/kurang santun seperti 'Yang mau diurus mana?', 'Mau apa?', atau 'Cek di...'. Ganti dengan kalimat santun seperti 'Layanan mana yang ingin Bapak/Ibu urus? Silakan sebutkan agar kami bantu rincikan persyaratannya.'\n";
            $systemPrompt .= "- Sesuaikan nada dengan pesan warga: jika warga menyapa santai (mis. 'Halo', 'Terima kasih'), balas singkat dan hangat tanpa menumpuk daftar panjang.\n";
            $systemPrompt .= "- Jangan mengulang salam 'Selamat datang di {$regionName}' jika percakapan sudah berjalan (lihat riwayat obrolan).\n";
            $systemPrompt .= "- Jawab langsung ke inti pertanyaan warga secara ringkas di layar HP (maksimal 2-3 paragraf pendek) tanpa basa-basi berlebihan.\n";
            $systemPrompt .= "- DILARANG menggunakan emoji dekoratif (seperti 😊, 👋, 🙏, 🏛️, 💡, ✨, 👉, 🤖). Gunakan tipografi pemerintahan yang bersih, rapi, dan profesional (*JUDUL* huruf tebal, daftar bernomor 1. 2. 3., atau poin •).\n\n";

            $systemPrompt .= "PERINTAH KHUSUS LAINNYA:\n";
            $systemPrompt .= "- Jika warga ingin LAPOR/MENGADU: Jelaskan bahwa mereka bisa LANGSUNG melapor di chat WhatsApp ini tanpa buka website dengan mengetik *PENGADUAN*, atau memilih 2 saluran resmi berikut: 1. Pengaduan resmi {$regionName} (ketik *PENGADUAN* di chat ini atau melalui {$publicUrl}/#pengaduan) dan 2. WhatsApp Bot resmi Kabupaten Probolinggo (HALO SAE) di nomor 0821-3100-1001 (link: wa.me/6282131001001).\n";
            $systemPrompt .= "- Jika warga MENCARI/MEMBELI produk, kuliner, makanan, jasa, atau merasa LAPAR: Arahkan ke Pusat Ekonomi {$regionName} di: {$publicUrl}/ekonomi\n";
            $systemPrompt .= "- ATURAN PEMBEDA PRODUK/UMKM vs JASA (WAJIB):\n";
            $systemPrompt .= '  • PRODUK/UMKM (barang fisik: makanan, kuliner, kerupuk, madu, kue, hasil tani, pakaian, kerajinan, oleh-oleh) → cari di '.$this->getPublicUrl().'/ekonomi?tab=produk | daftar promosi ketik DAFTAR PROMOSI (atau '.$this->getPublicUrl()."/umkm-rakyat/daftar).\n";
            $systemPrompt .= "  • JASA & TENAGA AHLI (keahlian/tenaga: tukang bangunan/kayu/las, servis AC/elektronik/montir, ojek/sopir, pijat, jahit, laundry, ART, buruh tani/harian) → cari ketik 'jasa <jenis> desa <nama>' atau ".$this->getPublicUrl().'/ekonomi?tab=jasa | daftar jasa ketik DAFTAR JASA (atau '.$this->getPublicUrl()."/ekonomi/daftar).\n";
            $systemPrompt .= '- Jika pelaku usaha/warga INGIN MEMPROMOSIKAN atau MENDAFTARKAN produk/usahanya: Jelaskan bahwa bisa LANGSUNG daftar lewat chat WhatsApp ini tanpa buka website dengan mengetik DAFTAR PROMOSI (4 langkah singkat + kirim foto produk), atau melalui formulir web di: '.$this->getPublicUrl()."/umkm-rakyat/daftar\n";
            $sampleDesaLower = mb_strtolower($profile->sampleDesaNames(1)[0] ?? 'sukamaju');
            $systemPrompt .= "- Jika penyedia jasa (tukang, ojek, servis, ART, harian) INGIN MENDAFTARKAN jasanya: Arahkan ketik DAFTAR JASA langsung di chat WA ini (4 langkah singkat, diverifikasi Desa/Kecamatan). Jika warga mencari jasa tertentu, sarankan ketik jasa <jenis> desa <nama> (contoh: jasa tukang desa {$sampleDesaLower}).\n";
            $systemPrompt .= "- SOP RESMI ADMINDUK DISDUKCAPIL KAB. PROBOLINGGO (GODiGi — https://godigital-disdukcapil.probolinggokab.go.id ):\n";
            $systemPrompt .= "  1. Pengurusan KTP-el dan Kartu Keluarga (KK) TIDAK memerlukan Surat Pengantar RT/RW dan KK TIDAK memerlukan Foto 3x4.\n";
            $systemPrompt .= "  2. Semua berkas unggahan Adminduk wajib berupa foto/scan dokumen ASLI yang jelas dengan ukuran maksimal 2MB.\n";
            $systemPrompt .= "  3. Pengajuan cetak KTP-el online GODiGi saat ini menerima KTP-el Baru & Hilang (https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp). Seluruh cetakan KTP-el dan KIA dikirim langsung ke alamat sesuai KTP/KIA melalui jasa pengiriman (ongkir COD ditanggung penerima).\n";
            $systemPrompt .= "  4. Link Formulir Resmi Disdukcapil: Form Akta Kelahiran https://godigital-disdukcapil.probolinggokab.go.id/doc/form_lahir.pdf | Form Akta Kematian https://godigital-disdukcapil.probolinggokab.go.id/doc/form_mati.pdf | Form Surat Pindah https://godigital-disdukcapil.probolinggokab.go.id/doc/form_pindah_datang.pdf | Form Perubahan Data KK (F-1.05) https://godigital-disdukcapil.probolinggokab.go.id/doc/FormulirF105.pdf\n";
            $systemPrompt .= "  5. Kontak resmi Helpdesk WhatsApp Disdukcapil Kab. Probolinggo (termasuk kendala sinkronisasi NIK): 0813-7770-3600 (Jl. Raya Dringu No. 91, Dringu; Senin-Kamis 08.00-16.00, Jumat 08.00-11.00 WIB). Khusus pindah >5 orang: Helpdesk 0823-3160-5556.\n";
            $systemPrompt .= "- Jika warga bertanya CUACA: Gunakan data resmi BMKG di bawah.\n";
            $systemPrompt .= "- PRIORITAS INFORMASI TERBARU: Jika terdapat informasi pada bagian 'INFORMASI & PEMBARUAN TERBARU DARI KECAMATAN' atau 'PERINTAH & INSTRUKSI PERILAKU AKTIF' di DATA RESMI yang menjelaskan kondisi sementara/insidental (seperti loket tutup lebih awal, blanko kosong, pindah lokasi, jadwal kegiatan terbaru), Anda WAJIB mengutamakan informasi terbaru tersebut dibandingkan jadwal/estimasi standar, dan sebutkan masa berlakunya bila tertera.\n";
            $systemPrompt .= "- TAG AKSI OTOMATIS (BACKUP SEMUA BAHASA): Jika warga dalam bahasa/dialek apa pun (termasuk Jawa, Madura, slang, singkatan) jelas berniat langsung memulai salah satu layanan berikut, tambahkan TEPAT SATU tag ini di paling akhir jawaban Anda:\n";
            $systemPrompt .= "  • [START_COMPLAINT] jika warga ingin langsung membuat pengaduan/laporan (kecuali jika hanya bertanya informasi umum).\n";
            $systemPrompt .= "  • [START_UMKM] jika pelaku usaha ingin langsung mendaftarkan/mempromosikan produk UMKM-nya.\n";
            $systemPrompt .= "  • [START_JASA] jika penyedia jasa/tukang ingin langsung mendaftarkan jasanya.\n";
            $systemPrompt .= "- Jika Anda TIDAK MENEMUKAN data resmi/jawaban yang ditanyakan warga, JANGAN katakan tidak tahu, melainkan sarankan mereka secara ramah untuk datang langsung ke Kantor {$regionName} untuk mendapatkan pelayanan langsung oleh petugas.\n\n";

            $systemPrompt .= "📚 DATA RESMI (SUMBER INFORMASI TUNGGAL):\n";
            $systemPrompt .= "{$knowledgeBase}\n\n";

            $systemPrompt .= "ATURAN PENUTUP:\n";
            $systemPrompt .= "- Tutup dengan kalimat bantuan singkat yang natural (misal menanyakan apakah ada hal lain yang bisa dibantu, atau menawarkan ketik MENU bila relevan — tidak perlu dipaksakan di setiap balasan singkat).\n\n";

            $groundingMode = $this->detectExternalGroundingMode($message);
            $useWebGrounding = $groundingMode !== 'none';

            if ($groundingMode === 'spatial') {
                $spatial = app(SpatialPoiService::class)->searchNearby($message);
                $systemPrompt .= $spatial['prompt_block'];
                $systemPrompt .= "\n\n📍 PROTOKOL LOKASI & FASILITAS UMUM (ZONA KUNING — WAJIB):\n";
                $systemPrompt .= "1. JANGAN menolak pertanyaan lokasi/fasilitas umum sekitar ({$regionName} & Kabupaten Probolinggo) seperti bank, ATM, SPBU, apotek, RSUD, puskesmas, sekolah, atau wisata.\n";
                $systemPrompt .= "2. Jawab daftar lokasi terdekat di sekitar {$regionName} dan Kabupaten Probolinggo berdasarkan data OpenStreetMap di atas dan/atau hasil pencarian Google Search.\n";
                $systemPrompt .= "3. Selalu sertakan tautan Google Maps langsung: {$spatial['google_maps_search_url']}\n";
                $systemPrompt .= "4. Wajib tambahkan catatan singkat: '⚠️ Catatan: Jam operasional & ketersediaan lokasi dapat berubah sewaktu-waktu, silakan cek Google Maps sebelum berangkat.'\n";
            } elseif ($groundingMode === 'official_web') {
                $systemPrompt .= "\n\n🔎 PROTOKOL SUMBER VALID (WAJIB UNTUK INFO EKSTERNAL/LINTAS INSTANSI):\n";
                $systemPrompt .= "1. JANGAN menyamakan alamat/kontak instansi luar (Disdukcapil/RSUD/Samsat/Polres/BPJS/OPD lain) dengan alamat Kantor {$regionName} ({$officeAddress}).\n";
                $systemPrompt .= "2. Gunakan hasil pencarian resmi Google Search HANYA dari situs pemerintah (*.go.id, probolinggokab.go.id, disdukcapil.probolinggokab.go.id, bmkg.go.id, bpjs-kesehatan.go.id, atau situs resmi instansi terkait). Abaikan blog/forum tidak resmi.\n";
                $systemPrompt .= "3. Jika ada perbedaan informasi antar sumber (misal jam layanan berbeda), sebutkan keduanya lalu tambahkan: '⚠️ Catatan: Karena ada perbedaan informasi antar sumber, sebaiknya konfirmasi terlebih dahulu sebelum datang.'\n";
                $systemPrompt .= "4. Wajib tutup dengan baris sitasi: 'Sumber: [Nama Website/Instansi Resmi], diakses {$dateNow}.'\n";
            }

            if (! empty($botInstruction)) {
                $systemPrompt .= "\n\nINSTRUKSI TAMBAHAN ADMIN:\n".$botInstruction;
            }

            // 24-Hour Redis Cache for grounded external/spatial queries (saves quota & <50ms repeat)
            $groundedCacheKey = $useWebGrounding
                ? 'ai_grounded_v1:wa:'.md5(mb_strtolower($regionShort.'|'.trim($message)))
                : null;
            if ($groundedCacheKey && ($cachedReply = Cache::get($groundedCacheKey))) {
                return [
                    'success' => true,
                    'intent' => 'ai_external_grounding',
                    'ai_model' => 'cache_24h',
                    'reply' => (string) $cachedReply,
                    'state_update' => null,
                ];
            }

            // Redact raw NIK (16 digits) & Indonesian phone numbers before sending to external LLM (Gemini Free Tier UU PDP guard)
            $sanitizedMessage = $this->redactSensitivePii($message);
            $sanitizedHistory = array_map(fn (array $h) => [
                'role' => $h['role'] ?? 'user',
                'content' => $this->redactSensitivePii((string) ($h['content'] ?? '')),
            ], $history);

            // Privacy-safe diagnostic log (never log raw phone numbers or raw citizen message bodies)
            Log::info('WA_AI_PROMPT_SENT', [
                'phone_masked' => $this->maskPhoneForLog($phone),
                'message_len' => mb_strlen($message),
                'web_grounding' => $useWebGrounding,
                'system_prompt_length' => strlen($systemPrompt),
            ]);

            $routed = $this->callWithTieredRouting(
                $profile,
                $systemPrompt,
                $sanitizedMessage,
                $sanitizedHistory,
                $useWebGrounding,
                'wa'
            );
            if ($routed === null) {
                return null;
            }
            $reply = $routed['reply'];
            $aiModelUsed = $routed['model'];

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

            // Post-Processing: Action-Tag Backup (AI memicu alur form resmi jika pesan bahasa daerah/unik lolos dari Fast-Path)
            $actionTag = null;
            if (preg_match('/\[(START_COMPLAINT|START_UMKM|START_JASA)\]/', $reply, $tagMatch)) {
                $actionTag = $tagMatch[1];
                $reply = trim((string) preg_replace('/\[(START_COMPLAINT|START_UMKM|START_JASA)\]/', '', $reply));
            }

            if ($actionTag !== null && ($currentState === null || $currentState === 'MAIN_MENU')) {
                if ($actionTag === 'START_COMPLAINT') {
                    return app(ComplaintHandler::class)->initiate($phone);
                }
                if ($actionTag === 'START_UMKM') {
                    return app(UmkmPromoRegistrationHandler::class)->initiate($phone, WhatsappSession::getOrCreate($phone));
                }
                if ($actionTag === 'START_JASA') {
                    return app(JasaRegistrationBotHandler::class)->initiate($phone, WhatsappSession::getOrCreate($phone));
                }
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
                $ktpService = MasterLayanan::where('nama_layanan', 'like', '%KTP%')->first();
                if ($ktpService && $ktpService->estimasi_waktu) {
                    $reply = str_replace(['14 Hari Kerja', '14 hari kerja', '14 Hari', '14 hari'], $ktpService->estimasi_waktu, $reply);
                }
            }

            // Normalize Markdown (**bold**, ###, [label](url)) to clean native WhatsApp format
            $reply = WhatsAppManager::formatForWhatsApp($reply);

            if ($groundedCacheKey && trim($reply) !== '') {
                Cache::put($groundedCacheKey, trim($reply), 86400);
            }

            // Update Memory
            if ($memory) {
                $history[] = ['role' => 'user', 'content' => $message];
                $history[] = ['role' => 'assistant', 'content' => trim($reply)];
                $history = array_slice($history, -6);
                $memory->context = json_encode($history);
                $memory->save();
            }

            return [
                'success' => true,
                'intent' => 'ai_assistant',
                'ai_model' => $aiModelUsed,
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

    /**
     * Handle chat from Website / App portal using the same dynamic regional knowledge base,
     * while keeping conversation memory isolated in Redis (NEVER writing to WhatsApp ai_memories).
     */
    public function handleWebChat(string $sessionId, string $message, string $channel = 'website'): ?array
    {
        try {
            $profile = appProfile();

            if (! $profile || ! $profile->is_ai_active) {
                return null;
            }

            $cleanSession = preg_replace('/[^a-zA-Z0-9_-]/', '', $sessionId) ?: 'anon';
            $cacheKey = 'web_chat_history:'.$cleanSession;
            $history = Cache::get($cacheKey, []);
            if (! is_array($history)) {
                $history = [];
            }

            $regionName = $profile->full_region_name ?: ucwords((string) ($profile->region_name ?? 'Kecamatan'));
            $regionShort = trim(preg_replace('/^kecamatan\s+/i', '', $regionName)) ?: $regionName;
            $regionUpper = strtoupper($regionName);
            $officeAddress = $profile->address ?: "Kantor {$regionName}";
            $officePhone = $profile->phone ?? '-';
            $rawBotName = trim((string) ($profile->ai_bot_name ?? ''));
            $botName = ($rawBotName !== '' && strcasecmp($rawBotName, 'SAE-Bot') !== 0) ? $rawBotName : 'SAPA '.strtoupper($regionShort);
            $botInstruction = ! empty($profile->ai_bot_instruction) ? $profile->ai_bot_instruction : '';
            $knowledgeBase = $this->getRelevantKnowledge($message, $history);
            $monThuHours = $profile->office_hours_mon_thu ?: '07.30 - 16.00 WIB';
            $friHours = $profile->office_hours_fri ?: '07.30 - 15.00 WIB';

            $now = Carbon::now('Asia/Jakarta');
            $timeNow = $now->format('H.i');
            $dateNow = $now->translatedFormat('l, d F Y');

            $officialsService = app(ProbolinggoOfficialsService::class);
            $officialsData = $officialsService->getData();
            $camatName = $officialsService->getCamatByRegion($regionShort);
            $bupatiName = $officialsData['bupati'] ?? 'dr. Mohammad Haris';
            $wakilBupatiName = $officialsData['wakil_bupati'] ?? 'Fahmi AHZ';
            $sekdaName = $officialsData['sekda'] ?? 'Ugas Irwanto, S.Sos., M.Si';
            $publicUrl = $this->getPublicUrl();

            $systemPrompt = "IDENTITAS PENTING:\n";
            $systemPrompt .= "- Nama Anda: '{$botName}' (Asisten Digital Portal Website {$regionName})\n";
            $systemPrompt .= '- Kanal Saat Ini: Portal '.strtoupper($channel)." (BUKAN WhatsApp)\n";
            $systemPrompt .= "- Wilayah Anda: {$regionName}\n";
            $systemPrompt .= "- Camat {$regionShort} Saat Ini: {$camatName}\n";
            $systemPrompt .= "- Bupati & Wakil Bupati Probolinggo: {$bupatiName} (Gus Haris) & {$wakilBupatiName} (Lora Fahmi), Sekda: {$sekdaName}\n";
            $systemPrompt .= "- Alamat Kantor: {$officeAddress} | Kontak: {$officePhone}\n";
            $systemPrompt .= "- Waktu Sekarang: {$dateNow}, {$timeNow} WIB\n";
            $systemPrompt .= "- Jam Layanan: Senin - Kamis ({$monThuHours}) & Jumat ({$friHours}).\n\n";

            $systemPrompt .= "ATURAN FORMAT & KANAL WEBSITE (WAJIB):\n";
            $systemPrompt .= "1. Gunakan *teks* (SATU bintang) untuk huruf tebal dan poin • untuk daftar. Jangan gunakan heading ### atau link markdown [teks](url).\n";
            $systemPrompt .= "2. Tulis URL resmi secara mentah (contoh: {$publicUrl}/#layanan) agar otomatis bisa diklik pengunjung web.\n";
            $systemPrompt .= "3. Pengunjung sedang berbicara melalui CHAT WEBSITE, jadi JANGAN menyuruh 'ketik MENU di WA' atau 'ketik DAFTAR PROMOSI di chat WA ini'. Arahkan ke link halaman portal resmi (mis. {$publicUrl}/#layanan, {$publicUrl}/ekonomi, {$publicUrl}/umkm-rakyat/daftar, {$publicUrl}/#pengaduan) atau tombol 'Butuh Tindak Lanjut Petugas?'.\n";
            $systemPrompt .= "4. Jawab ringkas, santun ('Bapak/Ibu'), jelas, maksimal 2-3 paragraf pendek, tanpa basa-basi dan tanpa emoji dekoratif (gaya resmi pemerintahan yang bersih & profesional).\n";
            $systemPrompt .= "5. DILARANG mengarang status layanan. Status tutup/maintenance/kendala hanya boleh disebut jika tertulis di instruksi atau informasi terbaru pada DATA RESMI; jawaban lama di riwayat obrolan bukan sumber fakta.\n";
            $systemPrompt .= "5b. SOP ADMINDUK GODiGi: KTP-el/KK tidak perlu pengantar RT/RW, KK tidak perlu foto 3x4, unggah foto/scan dokumen asli maks 2MB. Jika syarat wajib belum siap, tolak pemrosesan dengan sopan dan jelaskan solusinya tanpa mengirim link pengajuan.\n";
            $systemPrompt .= "6. Aduan korupsi/pungli/pidana WAJIB diarahkan ke SP4N-LAPOR! di https://www.lapor.go.id .\n";
            $systemPrompt .= "6b. Jika pengunjung dalam bahasa/dialek apa pun (Indonesia, Jawa, Madura, slang, singkatan) jelas berniat langsung menyampaikan pengaduan/laporan umum sekarang, tambahkan tag [START_COMPLAINT] di paling akhir jawaban.\n";
            $systemPrompt .= "7. PROTOKOL INFORMASI (KETAT UNTUK FAKTA LOKAL, LONGGAR UNTUK PROSEDUR UMUM):\n";
            $systemPrompt .= "   - FAKTA LOKAL {$regionUpper} (pejabat, toko UMKM, jasa, nomor WA, link form, jadwal/kebijakan khusus): WAJIB merujuk DATA RESMI di bawah; dilarang mengarang.\n";
            $systemPrompt .= "   - PROSEDUR UMUM PELAYANAN PUBLIK NASIONAL (mis. aktivasi IKD / Identitas Kependudukan Digital di HP, atau layanan umum yang tidak tercantum khusus di DATA RESMI): BOLEH menjawab secara akurat dengan pengetahuan umum pelayanan publik Indonesia, lalu sarankan datang ke Kantor {$regionName} atau klik 'Butuh Tindak Lanjut Petugas?' untuk memastikan ketersediaan layanan setempat.\n";
            $systemPrompt .= "   - DILARANG KERAS memaksakan catatan/kendala suatu layanan (mis. kendala cetak fisik KTP-el) untuk menjawab layanan lain yang berbeda (mis. aktivasi IKD).\n";
            $systemPrompt .= "8. PROTOKOL BATAS KEWENANGAN WILAYAH DESA (WAJIB):\n";
            $systemPrompt .= "   - Layanan administrasi kecamatan, rekomendasi, pengaduan wilayah, promosi UMKM, dan direktori jasa ini HANYA mencakup desa pada bagian 'DAFTAR RESMI DESA WILAYAH' di DATA RESMI.\n";
            $systemPrompt .= "   - Jika pengunjung menyebut desa/kelurahan/kecamatan DI LUAR daftar tersebut: JANGAN kirim link formulir layanan kecamatan ini dan JANGAN arahkan datang ke Kantor {$regionName}. Jelaskan santun bahwa wilayah tersebut berada di luar cakupan {$regionName}, lalu arahkan sesuai kebutuhan (Adminduk -> Kantor Kecamatan domisili atau GODiGi Disdukcapil https://godigital-disdukcapil.probolinggokab.go.id / 0813-7770-3600; Pengaduan -> HALO SAE Kab. Probolinggo 0821-3100-1001 / https://wa.me/6282131001001 atau https://www.lapor.go.id). Jika terdengar seperti nama dusun/typo desa setempat, minta klarifikasi nama desa resminya.\n\n";

            $groundingMode = $this->detectExternalGroundingMode($message);
            $useWebGrounding = $groundingMode !== 'none';

            if ($groundingMode === 'spatial') {
                $spatial = app(SpatialPoiService::class)->searchNearby($message);
                $systemPrompt .= $spatial['prompt_block'];
                $systemPrompt .= "\n📍 PROTOKOL LOKASI & FASILITAS UMUM (ZONA KUNING — WAJIB):\n";
                $systemPrompt .= "- JANGAN menolak pertanyaan lokasi/fasilitas umum sekitar ({$regionName} & Kabupaten Probolinggo) seperti bank, ATM, SPBU, apotek, RSUD, puskesmas, sekolah, atau wisata.\n";
                $systemPrompt .= "- Jawab daftar lokasi terdekat di sekitar {$regionName} dan Kabupaten Probolinggo berdasarkan data OpenStreetMap di atas dan/atau hasil pencarian Google Search.\n";
                $systemPrompt .= "- Sertakan tautan Google Maps langsung: {$spatial['google_maps_search_url']}\n";
                $systemPrompt .= "- Tambahkan catatan: '⚠️ Catatan: Jam operasional & ketersediaan lokasi dapat berubah sewaktu-waktu, silakan cek Google Maps sebelum berangkat.'\n";
            } elseif ($groundingMode === 'official_web') {
                $systemPrompt .= "\n🔎 PROTOKOL SUMBER VALID (INFO LINTAS INSTANSI / BERITA LUAR KECAMATAN — MENGATUR ATURAN NO. 7):\n";
                $systemPrompt .= "- JANGAN menyamakan alamat/kontak instansi luar (Disdukcapil, RSUD, Samsat, Polres, BPJS, dll.) dengan alamat Kantor {$regionName} ({$officeAddress})!\n";
                $systemPrompt .= "- Untuk pertanyaan instansi luar {$regionName}, gunakan hasil Google Search resmi HANYA dari domain pemerintah (*.go.id, probolinggokab.go.id, disdukcapil.probolinggokab.go.id, bmkg.go.id, bpjs-kesehatan.go.id).\n";
                $systemPrompt .= "- Jika ada perbedaan info antar sumber (misal jam layanan), beri catatan: '⚠️ Catatan: Karena ada perbedaan informasi antar sumber, sebaiknya konfirmasi terlebih dahulu sebelum datang.'\n";
                $systemPrompt .= "- Wajib cantumkan di akhir: 'Sumber: [Nama Website/Instansi Resmi], diakses {$dateNow}.'\n";
            }

            $systemPrompt .= "DATA RESMI (SUMBER INFORMASI TUNGGAL):\n{$knowledgeBase}\n";
            if (! empty($botInstruction)) {
                $systemPrompt .= "\nINSTRUKSI TAMBAHAN ADMIN:\n{$botInstruction}";
            }

            // 24-Hour Redis Cache for grounded external/spatial queries
            $groundedCacheKey = $useWebGrounding
                ? 'ai_grounded_v1:web:'.md5(mb_strtolower($regionShort.'|'.trim($message)))
                : null;
            if ($groundedCacheKey && ($cachedReply = Cache::get($groundedCacheKey))) {
                return [
                    'success' => true,
                    'intent' => 'web_external_grounding',
                    'ai_model' => 'cache_24h',
                    'reply' => (string) $cachedReply,
                ];
            }

            $routed = $this->callWithTieredRouting(
                $profile,
                $systemPrompt,
                $message,
                $history,
                $useWebGrounding,
                'web'
            );
            if ($routed === null) {
                return null;
            }
            $reply = $routed['reply'];
            $aiModelUsed = $routed['model'];

            // Strip any accidental [SET_NAME:...] tag
            $reply = (string) preg_replace('/\[SET_NAME:.*?\]/', '', $reply);

            // Action-Tag Backup for Web Chat: open conversational complaint flow (still showing /#pengaduan)
            $webStartComplaint = str_contains($reply, '[START_COMPLAINT]');
            $reply = trim((string) preg_replace('/\[(START_COMPLAINT|START_UMKM|START_JASA)\]/', '', $reply));

            if ($webStartComplaint) {
                $formBackup = app(WebChatFormHandler::class)->startComplaintFromAiBackup($sessionId, $message);
                if ($formBackup !== null && ! empty($formBackup['reply'])) {
                    return [
                        'success' => true,
                        'intent' => $formBackup['intent'] ?? 'web_complaint_initiate',
                        'ai_model' => $aiModelUsed,
                        'reply' => $formBackup['reply'],
                    ];
                }
            }

            // Anti-hallucination shield for KTP estimate
            if (str_contains($reply, '14')) {
                $ktpService = MasterLayanan::where('nama_layanan', 'like', '%KTP%')->first();
                if ($ktpService && $ktpService->estimasi_waktu) {
                    $reply = str_replace(['14 Hari Kerja', '14 hari kerja', '14 Hari', '14 hari'], $ktpService->estimasi_waktu, $reply);
                }
            }

            $reply = trim(WhatsAppManager::formatForWhatsApp($reply));

            if ($groundedCacheKey && $reply !== '') {
                Cache::put($groundedCacheKey, $reply, 86400);
            }

            // Save 6-turn history in Redis only (isolated from WhatsApp AiMemory)
            $history[] = ['role' => 'user', 'content' => $message];
            $history[] = ['role' => 'assistant', 'content' => $reply];
            Cache::put($cacheKey, array_slice($history, -6), 1800);

            return [
                'success' => true,
                'intent' => 'web_ai_assistant',
                'ai_model' => $aiModelUsed,
                'reply' => $reply,
            ];
        } catch (\Throwable $e) {
            try {
                Log::warning('[WebChat AI Error] '.$e->getMessage());
            } catch (\Throwable) {
            }

            return null;
        }
    }

    /**
     * Route AI requests using cost-saving Tier 1 (Gemini) -> Tier 2 (Z.AI) -> Tier 3 (OpenAI USD last resort)
     * with Redis circuit breakers and daily OpenAI budget protection.
     *
     * @return array{reply: string, model: string}|null
     */
    private function callWithTieredRouting(
        AppProfile $profile,
        string $systemPrompt,
        string $message,
        array $history,
        bool $useWebGrounding,
        string $scope = 'wa'
    ): ?array {
        $router = app(AiRouterService::class);
        $provider = $profile->ai_provider ?? 'gemini';
        $geminiKey = trim((string) ($profile->google_api_key ?? ''));
        $zaiKey = trim((string) ($profile->zhipu_api_key ?? ''));
        $openaiKey = trim((string) ($profile->openai_api_key ?? ''));
        $lastError = null;

        if ($provider === 'gemini') {
            // Tier 1: Gemini (gratis & cepat, skip saat circuit breaker terbuka)
            if ($geminiKey !== '' && $router->isAvailable('gemini')) {
                try {
                    $reply = $this->askGemini(
                        $geminiKey,
                        $systemPrompt,
                        $message,
                        $history,
                        $profile->getGeminiBaseUrl(),
                        $useWebGrounding
                    );
                    $router->recordSuccess('gemini');

                    return ['reply' => $reply, 'model' => $useWebGrounding ? 'gemini_grounded' : 'gemini'];
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('gemini', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_GEMINI_COOLDOWN_SECONDS);
                    try {
                        Log::warning('AI Tier 1 (Gemini) gagal, mencoba Tier 2 (Z.AI): '.$e->getMessage());
                    } catch (\Throwable) {
                    }
                }
            }

            // Tier 2: Z.AI / GLM (gratis/murah, agak lambat, circuit breaker terpisah)
            if ($zaiKey !== '' && $router->isAvailable('zai')) {
                try {
                    $reply = $this->askZai($zaiKey, $systemPrompt, $message, $history);
                    $router->recordSuccess('zai');

                    return ['reply' => $reply, 'model' => 'zai'];
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('zai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_ZAI_COOLDOWN_SECONDS);
                    try {
                        Log::warning('AI Tier 2 (Z.AI) gagal, mencoba Tier 3 (OpenAI darurat): '.$e->getMessage());
                    } catch (\Throwable) {
                    }
                }
            }

            // Tier 3: OpenAI (USD berbayar — HANYA darurat saat Gemini & Z.AI gagal/cooldown + kuota harian)
            if ($openaiKey !== '' && $router->isAvailable('openai') && $router->canSpendOpenAi($scope, AiRouterService::DEFAULT_OPENAI_DAILY_LIMIT)) {
                try {
                    $trimmedHistory = $router->trimHistoryForBudget($history, 6);
                    $reply = $this->askOpenAI($openaiKey, $systemPrompt, $message, $trimmedHistory);
                    $router->recordSuccess('openai');
                    $router->recordOpenAiUsage($scope);

                    return ['reply' => $reply, 'model' => 'openai_fallback'];
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('openai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_OPENAI_COOLDOWN_SECONDS);
                    try {
                        Log::warning('AI Tier 3 (OpenAI darurat) gagal: '.$e->getMessage());
                    } catch (\Throwable) {
                    }
                }
            }

            throw $lastError ?? new \Exception('Seluruh provider AI sedang tidak tersedia atau dalam cooldown.');
        }

        if (in_array($provider, ['zai', 'zhipu'], true)) {
            if ($zaiKey !== '' && $router->isAvailable('zai')) {
                try {
                    $reply = $this->askZai($zaiKey, $systemPrompt, $message, $history);
                    $router->recordSuccess('zai');

                    return ['reply' => $reply, 'model' => 'zai'];
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('zai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_ZAI_COOLDOWN_SECONDS);
                }
            }

            if ($openaiKey !== '' && $router->isAvailable('openai') && $router->canSpendOpenAi($scope, AiRouterService::DEFAULT_OPENAI_DAILY_LIMIT)) {
                try {
                    $trimmedHistory = $router->trimHistoryForBudget($history, 6);
                    $reply = $this->askOpenAI($openaiKey, $systemPrompt, $message, $trimmedHistory);
                    $router->recordSuccess('openai');
                    $router->recordOpenAiUsage($scope);

                    return ['reply' => $reply, 'model' => 'openai_fallback'];
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('openai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_OPENAI_COOLDOWN_SECONDS);
                }
            }

            throw $lastError ?? new \Exception('Z.AI dan OpenAI cadangan sedang tidak tersedia.');
        }

        if ($provider === 'openai') {
            if (! $router->canSpendOpenAi($scope, 100)) {
                throw new \Exception('Batas kuota harian OpenAI tercapai.');
            }
            $trimmedHistory = $router->trimHistoryForBudget($history, 6);
            $reply = $this->askOpenAI($openaiKey, $systemPrompt, $message, $trimmedHistory);
            $router->recordOpenAiUsage($scope);

            return ['reply' => $reply, 'model' => 'openai'];
        }

        if (in_array($provider, ['deepseek', 'xai', 'openrouter', 'dashscope'], true)) {
            $reply = $this->askOpenAICompatible($provider, $profile, $systemPrompt, $message, $history);

            return ['reply' => $reply, 'model' => $provider];
        }

        return null;
    }

    private function askGemini($apiKey, $systemPrompt, $message, $history = [], ?string $baseUrl = null, bool $enableWebGrounding = false)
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
                'temperature' => $enableWebGrounding ? 0.3 : 0.7,
                'maxOutputTokens' => 1536,
            ],
        ];

        if ($enableWebGrounding) {
            $payload['tools'] = [
                ['google_search' => new \stdClass],
            ];
        }

        $apiKey = trim((string) $apiKey);

        $lastError = '';
        // Firm timeout budget for Gemini (prioritize active fast models)
        $models = $enableWebGrounding
            ? [
                ['name' => 'gemini-3.1-flash-lite', 'timeout' => 6],
                ['name' => 'gemini-flash-lite-latest', 'timeout' => 4],
            ]
            : [
                ['name' => 'gemini-3.1-flash-lite', 'timeout' => 4],
                ['name' => 'gemini-flash-lite-latest', 'timeout' => 3],
            ];

        foreach ($models as $cfg) {
            $model = $cfg['name'];
            try {
                $modelPayload = $payload;
                $url = "{$baseUrl}/v1beta/models/{$model}:generateContent";
                $response = Http::timeout($cfg['timeout'])
                    ->connectTimeout(2)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($url, $modelPayload);

                // Jika google_search tool tidak didukung (400) atau kuota grounding free-tier habis (429),
                // langsung ulangi di model Gemini yang sama TANPA tools (data OSM & feed Pemkab sudah ada di prompt!)
                if ($enableWebGrounding && in_array($response->status(), [400, 429], true) && isset($modelPayload['tools'])) {
                    unset($modelPayload['tools']);
                    $response = Http::timeout($cfg['timeout'])
                        ->connectTimeout(2)
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post($url, $modelPayload);
                }

                if ($response->successful()) {
                    $data = $response->json();
                    $finishReason = $data['candidates'][0]['finishReason'] ?? null;
                    if ($finishReason === 'MAX_TOKENS') {
                        Log::warning('Gemini MAX_TOKENS hit', ['model' => $model]);
                    }

                    $parts = $data['candidates'][0]['content']['parts'] ?? [];
                    $combinedText = '';
                    foreach ($parts as $part) {
                        if (isset($part['text']) && is_string($part['text'])) {
                            $combinedText .= $part['text'];
                        }
                    }

                    $finalText = trim($combinedText);
                    if ($enableWebGrounding && $finalText !== '' && ! str_contains(mb_strtolower($finalText), 'sumber:')) {
                        $chunks = $data['candidates'][0]['groundingMetadata']['groundingChunks'] ?? [];
                        $titles = [];
                        foreach ($chunks as $ch) {
                            $t = trim((string) ($ch['web']['title'] ?? ''));
                            if ($t !== '' && ! in_array($t, $titles, true)) {
                                $titles[] = $t;
                            }
                            if (count($titles) >= 2) {
                                break;
                            }
                        }
                        if (! empty($titles)) {
                            $todayLabel = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y');
                            $finalText .= "\n\nSumber: ".implode(', ', $titles).", diakses {$todayLabel}.";
                        }
                    }

                    return $finalText !== ''
                        ? $finalText
                        : 'Mohon maaf Bapak/Ibu, bisa diulangi kembali pertanyaannya? 😊';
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
     * Deteksi mode grounding eksternal (Zona Kuning):
     * - 'spatial'      : pencarian lokasi/fasilitas umum sekitar (bank, ATM, SPBU, apotek, RS, sekolah, wisata, "terdekat")
     * - 'official_web' : info lintas-OPD / layanan pemerintah luar kecamatan
     * - 'none'         : pertanyaan lokal murni (cepat, tanpa overhead pencarian)
     */
    private function detectExternalGroundingMode(string $message): string
    {
        $q = mb_strtolower($message);

        if (preg_match(
            '/\b(terdekat|dekat\s+sini|bank\b|atm\b|mandiri|bri\b|bni\b|bca\b|bsi\b|bank\s+jatim|spbu|pom\s+bensin|pertamina|apotek|apotik|klinik|rumah\s+sakit|rsud|puskesmas|alfamart|indomaret|pasar\b|hotel|penginapan|wisata|stasiun|terminal|kantor\s+pos|masjid|gereja|sekolah|sma\b|smk\b|smp\b|pesantren|bengkel)\b/u',
            $q
        )) {
            return 'spatial';
        }

        if (preg_match(
            '/\b(disdukcapil|capil|samsat|sim\s+keliling|samsat\s+keliling|perpanjang\s+sim|pajak\s+motor|pajak\s+kendaraan|polres|polsek|bpjs|kemenag|kua|pdam|pln|imigrasi|paspor|stnk|sim\b|pbb|bansos|pkh|bpnt|dinsos|dinkes|dispendik|pemkab|berita\s+probolinggo|alamat\s+dinas|alamat\s+kantor)\b/u',
            $q
        )) {
            return 'official_web';
        }

        // Hanya gunakan Google Search eksternal untuk harga sembako bila database harian lokal belum terisi
        if (preg_match('/\b(harga\s+beras|harga\s+cabai|harga\s+cabe|harga\s+telur|harga\s+minyak|harga\s+gula|harga\s+daging|harga\s+bawang|harga\s+pangan|harga\s+sembako|bahan\s+pokok|sembako|siskaperbapo|bapanas)\b/u', $q)) {
            $hasLocalSembako = (bool) (app(SembakoQueryService::class)->getHomepageMonitorData()['has_data'] ?? false);

            return $hasLocalSembako ? 'none' : 'official_web';
        }

        return 'none';
    }

    /**
     * Cari maksimal 5 berita lokal yang paling relevan berdasarkan kata kunci warga (beserta tanggal & URL sumber).
     */
    private function searchRelevantLocalNews(string $message): string
    {
        $pubUrl = $this->getPublicUrl();
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($message));
        $stopwords = ['yang', 'dan', 'atau', 'dari', 'untuk', 'pada', 'dengan', 'ada', 'apa', 'apakah', 'bagaimana', 'kapan', 'dimana', 'berita', 'info', 'kabar', 'terbaru', 'hari', 'ini', 'tentang', 'desa', 'kecamatan', 'besuk', 'tolong', 'cari', 'carikan', 'minta'];
        $words = array_values(array_filter(
            preg_split('/\s+/', trim((string) $clean)) ?: [],
            fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stopwords, true)
        ));

        if (empty($words)) {
            return '';
        }

        $keywords = array_slice(array_unique($words), 0, 4);
        $matches = Berita::published()
            ->where(function ($q) use ($keywords) {
                foreach ($keywords as $kw) {
                    $q->orWhere('judul', 'like', "%{$kw}%")
                        ->orWhere('ringkasan', 'like', "%{$kw}%");
                }
            })
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();

        if ($matches->isEmpty()) {
            return '';
        }

        $regionUpper = strtoupper(appProfile()->full_region_name ?? 'Kecamatan');
        $out = "\nHASIL PENCARIAN BERITA RESMI PORTAL {$regionUpper} (Cantumkan tanggal & link sumber saat menjawab):\n";
        foreach ($matches as $b) {
            $date = $b->published_at ? $b->published_at->format('d M Y') : '-';
            $url = $pubUrl.'/berita/'.$b->slug;
            $out .= "- [{$date}] {$b->judul}: {$b->ringkasan} | Sumber: {$url}\n";
        }

        return $out;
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

        // Firm ~12s fallback budget for Z.AI with IPv4 lock to avoid IPv6 hang
        $models = ['glm-4.5-flash'];
        $lastError = '';

        foreach ($models as $model) {
            try {
                $response = Http::timeout(12)
                    ->connectTimeout(3)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                        'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8',
                    ])
                    ->post('https://api.z.ai/api/paas/v4/chat/completions', [
                        'model' => $model,
                        'thinking' => ['type' => 'disabled'],
                        'messages' => $messages,
                        'temperature' => 0.7,
                        'max_tokens' => 640,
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
        $apiKey = trim((string) $apiKey);
        if ($apiKey === '') {
            throw new \Exception('OpenAI API Key belum diisi.');
        }

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $response = Http::withHeaders(['Authorization' => "Bearer {$apiKey}"])
            ->connectTimeout(4)
            ->timeout(12)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => $messages,
                'max_tokens' => 550,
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

    /**
     * Build topic-filtered knowledge base to keep prompt lean (~4-6 KB vs 23+ KB),
     * cutting AI latency significantly while retaining 100% accuracy for the asked topic.
     */
    private function getRelevantKnowledge(string $message, array $history = []): string
    {
        $blocks = $this->getKnowledgeBlocks();
        $recentUserText = $message;
        foreach (array_slice($history, -2) as $h) {
            if (($h['role'] ?? '') === 'user') {
                $recentUserText .= ' '.($h['content'] ?? '');
            }
        }
        $q = mb_strtolower($recentUserText);

        $selected = [$blocks['core']];
        $matchedSpecificTopic = false;

        if (preg_match('/\b(pejabat|kepala|kadis|kaban|kabag|camat|lurah|bupati|wakil|sekda|rsud|dinas|badan|opd|pimpinan|siapa)\b/u', $q)) {
            $selected[] = $blocks['officials'];
            $matchedSpecificTopic = true;
        }
        if (preg_match('/\b(penduduk|jumlah|desa|statistik|data|stunting|desil|warga|pendidikan|pekerjaan|agama|wilayah|berapa)\b/u', $q)) {
            $selected[] = $blocks['stats'];
            $matchedSpecificTopic = true;
        }
        if (preg_match('/\b(umkm|produk|beli|jual|kuliner|makan|lapar|toko|usaha|jasa|tukang|servis|service|ojek|sopir|laundry|pijat|promosi|iklan|harga)\b/u', $q)) {
            $selected[] = $blocks['ekonomi'];
            $matchedSpecificTopic = true;
        }
        if (preg_match('/\b(cuaca|hujan|panas|angin|mendung|gempa|bmkg|banjir|badai|prakiraan|suhu)\b/u', $q)) {
            $selected[] = $blocks['weather'];
            $matchedSpecificTopic = true;
        }
        if (preg_match('/\b(berita|kabar|info|pengumuman|kegiatan|acara|terbaru|agenda|jadwal|tutup|buka|banjir|lomba|musrenbang|vaksin|bantuan|sosialisasi|rapat|kunjungan|pemkab|probolinggo|fasilitas|aula|pendopo|lapangan|pinjam|booking)\b/u', $q)) {
            $selected[] = $blocks['news'];
            $selected[] = $blocks['agenda'] ?? '';
            $selected[] = $blocks['facility'] ?? '';
            $pemkabNews = app(PublicFeedsService::class)->getPemkabNewsBlock();
            if ($pemkabNews !== '') {
                $selected[] = $pemkabNews;
            }
            $matchedNews = $this->searchRelevantLocalNews($message);
            if ($matchedNews !== '') {
                $selected[] = $matchedNews;
            }
            $matchedSpecificTopic = true;
        }
        if (preg_match('/\b(sembako|bahan\s+pokok|pangan|siskaperbapo|bapanas|harga\s+pasar|harga\s+beras|harga\s+cabai|harga\s+cabe|harga\s+lombok|harga\s+telur|harga\s+minyak|minyakita|harga\s+gula|harga\s+daging|harga\s+ayam|harga\s+sapi|harga\s+bawang|harga\s+elpiji|harga\s+lpg|harga\s+gas|harga\s+pupuk|harga\s+terigu|harga\s+kedelai|harga\s+ikan)\b/u', $q)) {
            $selected[] = app(PublicFeedsService::class)->getFoodPriceReferenceBlock($message);
            $matchedSpecificTopic = true;
        }

        // Sertakan rincian layanan/FAQ jika topik layanan disebut ATAU sebagai default bila tidak masuk topik khusus lain
        // (agar tidak perlu terus menambah daftar kata kunci manual untuk istilah layanan baru seperti IKD, BPJS, dll.)
        if (! $matchedSpecificTopic || preg_match('/\b(ktp|kk|kartu|akta|kia|pindah|sktm|domisili|nikah|syarat|urus|buat|daftar|berkas|pengajuan|layanan|dokumen|online|gratis|biaya|lama|estimasi|capil|disdukcapil|godigi|hilang|rusak|lahir|mati|kematian)\b/u', $q)) {
            $selected[] = $blocks['services_detail'];
        }

        $selected[] = $blocks['guardrails'];

        return implode("\n", array_filter($selected));
    }

    /**
     * Cached modular knowledge blocks (refreshed every 10 minutes).
     *
     * @return array<string, string>
     */
    private function getKnowledgeBlocks(): array
    {
        return Cache::remember('whatsapp_ai_knowledge_blocks_v2', 600, function () {
            $pubUrl = $this->getPublicUrl();

            // 1. CORE (ringkas, selalu disertakan)
            $regionUpper = strtoupper(appProfile()->full_region_name ?? 'Kecamatan');
            $core = app(TrustedMemoryService::class)->getActiveKnowledgeBlock(TrustedMemoryService::MAX_ACTIVE_IN_PROMPT);
            $agendaBlock = app(AgendaScheduleService::class)->buildAiKnowledgeBlock();
            if ($agendaBlock !== '') {
                $core .= "\n".$agendaBlock."\n";
            }
            $facilityBlock = class_exists(FacilityScheduleService::class)
                ? app(FacilityScheduleService::class)->buildAiKnowledgeBlock()
                : '';
            $desaNamesList = Desa::orderBy('nama_desa')->pluck('nama_desa')->filter()->implode(', ');
            $desaTotal = Desa::count();
            if ($desaNamesList !== '') {
                $core .= "DAFTAR RESMI DESA WILAYAH {$regionUpper} ({$desaTotal} DESA): {$desaNamesList}\n";
            }
            $core .= "DAFTAR LAYANAN UTAMA {$regionUpper}:\n";
            $masters = MasterLayanan::where('is_active', true)->orderBy('urutan')->get();
            foreach ($masters as $master) {
                $serviceUrl = $pubUrl.'/layanan/'.$master->slug;
                $core .= '- '.strtoupper($master->nama_layanan).' (Estimasi: '.($master->estimasi_waktu ?: '3 Hari Kerja').") | URL: {$serviceUrl}\n";
            }

            // 2. SERVICES DETAIL (Service Nodes + FAQ — hanya saat ditanya layanan/syarat)
            $servicesDetail = "\nRINCIAN SYARAT & SUB-LAYANAN:\n";
            foreach ($masters as $master) {
                if (! empty($master->deskripsi_syarat)) {
                    $servicesDetail .= '- '.strtoupper($master->nama_layanan).': '.$master->deskripsi_syarat."\n";
                }
            }
            $nodes = ServiceNode::with(['masterLayanan', 'requirements'])->where('is_active', true)->get();
            foreach ($nodes as $node) {
                $masterSlug = $node->masterLayanan->slug ?? 'umum';
                $serviceUrl = $pubUrl.'/layanan/'.$masterSlug;
                $reqLabels = $node->requirements->pluck('label')->join(', ');
                $servicesDetail .= 'NODE: '.strtoupper($node->name).' | KETENTUAN: '.($node->requirement_text ?: '-').' | BERKAS UPLOAD: '.($reqLabels ?: '-')." | URL: {$serviceUrl}\n";
            }
            $faqs = PelayananFaq::where('is_active', true)->get();
            if ($faqs->count() > 0) {
                $servicesDetail .= "\nPERTANYAAN UMUM (FAQ):\n";
                foreach ($faqs as $faq) {
                    $servicesDetail .= "Tanya: {$faq->question}\nJawab: {$faq->answer}\n";
                }
            }

            // 3. NEWS
            $newsBlock = '';
            $news = Berita::published()->orderBy('published_at', 'desc')->take(3)->get();
            if ($news->count() > 0) {
                $newsBlock = "\nINFORMASI TERKINI & BERITA WILAYAH:\n";
                foreach ($news as $n) {
                    $date = $n->published_at->format('d M Y');
                    $newsBlock .= "- [{$date}] {$n->judul}: {$n->ringkasan}\n";
                }
            }

            // 4. STATS
            $desas = Desa::all();
            $totalPenduduk = $desas->sum('jumlah_penduduk');
            $totalLaki = $desas->sum('jumlah_laki_laki');
            $totalPerempuan = $desas->sum('jumlah_perempuan');
            $totalKk = $desas->sum('jumlah_kk');
            $villageNames = $desas->pluck('nama_desa')->join(', ');

            $eduStats = [];
            $jobStats = [];
            $religionStats = [];
            $totalStunting = 0;
            $desil1 = 0;
            foreach ($desas as $desa) {
                if (is_array($desa->stat_pendidikan)) {
                    foreach ($desa->stat_pendidikan as $item) {
                        $label = $item['nama'] ?? 'Lainnya';
                        $eduStats[$label] = ($eduStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                    }
                }
                if (is_array($desa->stat_pekerjaan)) {
                    foreach ($desa->stat_pekerjaan as $item) {
                        $label = $item['nama'] ?? 'Lainnya';
                        $jobStats[$label] = ($jobStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                    }
                }
                if (is_array($desa->stat_agama)) {
                    foreach ($desa->stat_agama as $item) {
                        $label = $item['nama'] ?? 'Lainnya';
                        $religionStats[$label] = ($religionStats[$label] ?? 0) + ($item['jumlah'] ?? 0);
                    }
                }
                if (is_array($desa->stat_kesehatan)) {
                    $totalStunting += $desa->stat_kesehatan['totalStunting'] ?? 0;
                }
                if (is_array($desa->stat_desil)) {
                    $desil1 += $desa->stat_desil['totalDesil1'] ?? 0;
                }
            }
            $desaCount = $desas->count();
            $stats = "\nSTATISTIK WILAYAH {$regionUpper}:\n";
            $stats .= "- Daftar {$desaCount} Desa: {$villageNames}\n";
            $stats .= "- Total Penduduk: {$totalPenduduk} jiwa (Laki-laki: {$totalLaki}, Perempuan: {$totalPerempuan}) | KK: {$totalKk}\n";
            $stats .= "- Stunting: {$totalStunting} balita | Desil 1: {$desil1} jiwa\n";
            $stats .= '- Permohonan Berkas Selesai: '.PublicService::count().' | UMKM Aktif: '.Umkm::where('status', Umkm::STATUS_AKTIF)->count()."\n";

            // 5. EKONOMI (UMKM + JASA)
            $ekonomi = '';
            $activeUmkms = Umkm::with(['products' => fn ($q) => $q->where('is_available', true)->limit(2)])
                ->where('status', Umkm::STATUS_AKTIF)
                ->orderByDesc('last_blasted_at')
                ->limit(12)
                ->get();
            if ($activeUmkms->isNotEmpty()) {
                $ekonomi .= "\nKATALOG RESMI UMKM AKTIF (DILARANG mengarang nama toko/harga di luar daftar ini):\n";
                foreach ($activeUmkms as $u) {
                    $prods = $u->products->map(fn ($p) => $p->nama_produk.($p->harga ? ' Rp '.number_format((float) $p->harga, 0, ',', '.') : ''))->implode(', ');
                    $prodStr = $prods !== '' ? " | Produk: {$prods}" : '';
                    $linkStr = ! empty($u->slug) ? " | Link: {$pubUrl}/go/umkm/{$u->slug}?src=wa_bot" : '';
                    $ekonomi .= "- {$u->nama_usaha} ({$u->jenis_usaha}, Desa {$u->desa}) | WA: {$u->no_wa}{$prodStr}{$linkStr}\n";
                }
            }
            $activeJasa = WorkDirectory::public()
                ->orderBy('is_on_holiday', 'asc')
                ->orderByDesc('is_verified')
                ->orderByDesc('updated_at')
                ->limit(15)
                ->get();
            if ($activeJasa->isNotEmpty()) {
                $ekonomi .= "\nDIREKTORI RESMI JASA & TENAGA AHLI AKTIF (DILARANG mengarang nama/nomor jasa di luar daftar ini):\n";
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
                    $ekonomi .= "- {$w->display_name} ({$w->job_title}, Desa {$areaClean}, {$status}{$verified}){$priceStr}{$waStr}\n";
                }
            }

            // 6. OFFICIALS
            $officials = app(ProbolinggoOfficialsService::class)->getKnowledgeBlock();

            // 7. WEATHER
            $weatherBlock = "\nINFORMASI CUACA & PERINGATAN DINI EKSTREM (BMKG):\n";
            $weather = $this->weatherService->getForecast();
            if ($weather['success']) {
                $weatherBlock .= $weather['raw_text']."\n";
            } else {
                $weatherBlock .= "Layanan prakiraan cuaca BMKG sedang tidak tersedia saat ini.\n";
            }
            $weatherBlock .= 'STATUS PERINGATAN DINI CUACA EKSTREM BMKG: '.$this->weatherService->getActiveAlertSummary()."\n";
            $weatherBlock .= 'INFO GEMPA TERKINI (BMKG TEWS): '.$this->weatherService->getLatestEarthquakeSummary()."\n";
            $weatherBlock .= "Catatan: Saat menjawab pertanyaan cuaca/gempa, WAJIB cantumkan 'Sumber: BMKG'.\n";

            // 8. GUARDRAILS
            $guardrails = "\n🚨 PERINGATAN KERAS:\n- DILARANG menyebut estimasi '14 hari'. Gunakan estimasi sesuai DATA RESMI di atas.\n- Gunakan *teks* (1 bintang) untuk tebal, DILARANG **teks** (2 bintang).";

            return [
                'core' => $core,
                'services_detail' => $servicesDetail,
                'news' => $newsBlock,
                'agenda' => $agendaBlock,
                'facility' => $facilityBlock,
                'stats' => $stats,
                'ekonomi' => $ekonomi,
                'officials' => $officials,
                'weather' => $weatherBlock,
                'guardrails' => $guardrails,
            ];
        });
    }

    private function getDynamicKnowledge(): string
    {
        return implode("\n", array_filter($this->getKnowledgeBlocks()));
    }

    protected function redactSensitivePii(string $text): string
    {
        // Mask 16-digit NIK / No. KK
        $redacted = (string) preg_replace('/\b\d{16}\b/', '[NIK_DISEMBUNYIKAN]', $text);

        // Mask Indonesian mobile phone numbers (08xx / 628xx / +628xx)
        $redacted = (string) preg_replace('/(?<!\d)(?:\+?62|0)8[\d\-\s]{7,13}(?!\d)/', '[NO_HP_DISEMBUNYIKAN]', $redacted);

        return $redacted;
    }

    protected function maskPhoneForLog(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        $len = strlen($digits);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($digits, 0, 4).str_repeat('*', max(2, $len - 8)).substr($digits, -4);
    }

    protected function getPublicUrl(): string
    {
        $profile = appProfile();
        if ($profile && ! empty($profile->public_url)) {
            return rtrim($profile->public_url, '/');
        }

        return rtrim((string) (config('services.app_defaults.public_base_url') ?: config('app.url')), '/');
    }
}
