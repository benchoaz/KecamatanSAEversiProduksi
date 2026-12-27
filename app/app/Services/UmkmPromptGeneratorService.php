<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * UMKM Prompt Studio — merakit prompt foto/video produk siap tempel untuk aplikasi AI eksternal
 * (Dreamina/Seedance, Kling, Google Flow/Veo, Gemini Nano Banana, atau aplikasi lain).
 *
 * Tier 1 (lokal, deterministik, tanpa jaringan) selalu tersedia.
 * Tier 2 (opsional) menyempurnakan draf lewat AI Promosi UMKM terisolasi, termasuk membaca foto produk.
 */
class UmkmPromptGeneratorService
{
    public const MEDIA_TYPES = ['image', 'video'];

    public const ASPECTS = ['9:16', '1:1', '4:5', '16:9'];

    public const STYLES = [
        'auto' => 'Otomatis sesuai kategori',
        'marketplace_packshot' => 'Packshot marketplace (putih bersih)',
        'clean_catalog' => 'Katalog bersih (latar polos)',
        'hero_studio' => 'Studio premium (podium)',
        'kuliner_lifestyle' => 'Suasana meja makan/dapur',
        'lokal_kerajinan' => 'Sentuhan lokal (rotan, linen)',
        'flat_lay' => 'Tampak atas (flat lay)',
        'ugc_handheld' => 'Gaya HP natural (dipegang tangan)',
    ];

    public const MOTIONS = [
        'auto' => ['label' => 'Otomatis sesuai kategori', 'en' => '', 'id' => ''],
        'slow_push_in' => ['label' => 'Mendekat pelan', 'en' => 'slow, steady push-in toward the product', 'id' => 'kamera mendekat pelan ke produk'],
        'orbit_15' => ['label' => 'Memutar sedikit (orbit)', 'en' => 'smooth 15-degree arc around the product', 'id' => 'kamera memutar sedikit mengelilingi produk'],
        'macro_pan' => ['label' => 'Geser dekat menyusuri tekstur', 'en' => 'slow close-up pan across the surface texture', 'id' => 'kamera menggeser dekat menyusuri tekstur'],
        'top_down_reveal' => ['label' => 'Dari atas turun perlahan', 'en' => 'overhead shot slowly lowering to reveal the product', 'id' => 'kamera dari atas turun perlahan memperlihatkan produk'],
        'light_sweep_static' => ['label' => 'Kamera diam, cahaya bergeser', 'en' => 'locked-off camera while soft light slowly sweeps across the product', 'id' => 'kamera diam, cahaya bergeser pelan di permukaan produk'],
        'handheld_ugc' => ['label' => 'Goyang natural ala HP', 'en' => 'gentle handheld phone-style movement, natural and unpolished', 'id' => 'gerakan kamera natural seperti direkam dengan HP'],
    ];

    public const GOALS = [
        'hook_ads' => 'Iklan medsos (hook cepat)',
        'catalog' => 'Katalog (tenang & rapi)',
    ];

    public const AUDIO_MODES = [
        'natural_sfx' => 'Efek suara natural & musik ringan',
        'asmr_only' => 'Hanya suara fisik produk (ASMR)',
        'silent' => 'Tanpa suara (musik ditambah di CapCut)',
    ];

    /**
     * Profil visual per kategori UMKM. Semua teks EN ditulis dengan verba & kondisi fisik (tanpa kata klise).
     */
    protected const CATEGORIES = [
        'kuliner' => [
            'label' => 'Kuliner & camilan',
            'regex' => '/kuliner|makanan|cangkarok|kerupuk|krupuk|keripik|kripik|kue|roti|sambal|nasi|gorengan|lontong|soto|bakso|ayam|peyek|cemilan|camilan|jajanan|snack|rengginang|opak|tape|tempe|tahu|dodol|bolu|brownies|donat|pecel|rujak|sate|catering|katering|frozen|abon|terasi|petis/iu',
            'subject' => 'local Indonesian snack',
            'surface' => 'a warm teak wood table',
            'surface_id' => 'meja kayu jati hangat',
            'props' => 'a small woven bamboo tray and a banana leaf',
            'props_id' => 'nampan anyaman bambu dan daun pisang',
            'light' => 'soft morning window light from the left',
            'light_id' => 'cahaya pagi dari jendela sebelah kiri',
            'lens' => '50mm lens look, shallow depth of field',
            'angle' => 'eye-level 30-degree angle',
            'audio' => 'light acoustic guitar, soft crunch sounds, quiet kitchen ambience',
            'motions' => ['slow_push_in', 'macro_pan', 'orbit_15'],
            'hooks' => [
                ['label' => 'Uap hangat', 'video' => 'faint warm steam rises behind the product', 'image' => 'a faint wisp of warm steam in the background', 'id' => 'uap hangat tipis di belakang produk'],
                ['label' => 'Remah renyah', 'video' => 'a few crispy pieces tumble gently beside the product', 'image' => 'a few crispy pieces placed naturally beside the product', 'id' => 'beberapa potong renyah jatuh di samping produk'],
                ['label' => 'Tangan mengambil', 'video' => 'a hand reaches in and lifts one piece next to the product', 'image' => 'one piece resting on a small ceramic plate beside the product', 'id' => 'tangan mengambil satu potong di samping produk'],
            ],
        ],
        'minuman' => [
            'label' => 'Minuman, kopi & jamu',
            'regex' => '/minuman|kopi|coffee|jamu|teh|tea|susu|sirup|sirop|madu|es |juice|jus|wedang|sari |kunyit|jahe|temulawak|boba|cokelat|coklat/iu',
            'subject' => 'local Indonesian drink',
            'surface' => 'a natural stone counter',
            'surface_id' => 'meja batu alami',
            'props' => 'a few coffee beans or spices',
            'props_id' => 'biji kopi atau rempah',
            'light' => 'soft backlight that makes the glass glow',
            'light_id' => 'cahaya dari belakang yang membuat kaca berkilau',
            'lens' => '85mm lens look, shallow depth of field',
            'angle' => 'eye-level angle',
            'audio' => 'soft lo-fi beat, ice clinking, a gentle pouring sound',
            'motions' => ['orbit_15', 'slow_push_in', 'light_sweep_static'],
            'hooks' => [
                ['label' => 'Embun menetes', 'video' => 'cold condensation droplets slide down the container', 'image' => 'fine cold condensation droplets on the container', 'id' => 'embun dingin menetes di wadah'],
                ['label' => 'Tuangan', 'video' => 'the drink is poured into a clear glass beside the product', 'image' => 'a filled clear glass beside the product', 'id' => 'minuman dituang ke gelas di samping produk'],
                ['label' => 'Es berdenting', 'video' => 'ice cubes drop into a glass beside the product', 'image' => 'a glass with ice cubes beside the product', 'id' => 'es batu jatuh ke gelas di samping produk'],
            ],
        ],
        'kerajinan' => [
            'label' => 'Kerajinan, batik & kriya',
            'regex' => '/kerajinan|batik|anyaman|rotan|tenun|kayu|ukir|gerabah|keramik|rajut|souvenir|suvenir|kriya|bambu|tas |sulam|bordir|lukis|mebel/iu',
            'subject' => 'handmade Indonesian craft',
            'surface' => 'natural linen cloth',
            'surface_id' => 'kain linen natural',
            'props' => 'a woven rattan tray and soft leaf shadows',
            'props_id' => 'nampan rotan dan bayangan daun',
            'light' => 'warm late-afternoon sunlight from the side',
            'light_id' => 'cahaya matahari sore yang hangat dari samping',
            'lens' => '50mm lens look, crisp material texture',
            'angle' => 'slightly high 45-degree angle',
            'audio' => 'warm plucked strings with a gamelan feel, light breeze',
            'motions' => ['macro_pan', 'slow_push_in', 'orbit_15'],
            'hooks' => [
                ['label' => 'Detail serat', 'video' => 'light glides across the weave, revealing fine handmade detail', 'image' => 'side light revealing fine handmade weave detail', 'id' => 'cahaya menyusuri serat dan detail buatan tangan'],
                ['label' => 'Tangan pengrajin', 'video' => 'an artisan hand gently adjusts the product', 'image' => 'an artisan hand resting near the product', 'id' => 'tangan pengrajin merapikan produk'],
                ['label' => 'Kain bergerak', 'video' => 'the fabric underneath ripples slightly in a breeze', 'image' => 'softly draped fabric underneath', 'id' => 'kain di bawah produk bergerak tertiup angin'],
            ],
        ],
        'fashion_beauty' => [
            'label' => 'Fashion, kecantikan & herbal',
            'regex' => '/fashion|baju|busana|kaos|hijab|jilbab|kerudung|gamis|sepatu|sandal|skincare|kosmetik|sabun|herbal|minyak|parfum|botol|aksesoris|perhiasan|gelang|kalung|lulur|masker/iu',
            'subject' => 'local Indonesian product',
            'surface' => 'a smooth travertine stone pedestal against a soft beige wall',
            'surface_id' => 'podium batu travertine dengan dinding krem',
            'props' => 'a dried leaf and a small fabric swatch',
            'props_id' => 'daun kering dan potongan kain kecil',
            'light' => 'a large softbox from the left with a gentle rim light',
            'light_id' => 'lampu studio lembut dari kiri dengan cahaya tepi',
            'lens' => '85mm lens look, shallow depth of field',
            'angle' => 'eye-level angle',
            'audio' => 'minimal soft piano, subtle fabric rustle',
            'motions' => ['orbit_15', 'light_sweep_static', 'slow_push_in'],
            'hooks' => [
                ['label' => 'Kilau cahaya', 'video' => 'a soft highlight travels across the surface of the product', 'image' => 'a clean soft highlight along the product edge', 'id' => 'kilau cahaya bergeser di permukaan produk'],
                ['label' => 'Kain jatuh', 'video' => 'a light fabric falls softly behind the product', 'image' => 'a light fabric draped softly behind the product', 'id' => 'kain tipis jatuh lembut di belakang produk'],
                ['label' => 'Tetesan air', 'video' => 'a few water droplets land on the stone beside the product', 'image' => 'a few water droplets on the stone beside the product', 'id' => 'tetesan air di batu samping produk'],
            ],
        ],
        'hasil_bumi' => [
            'label' => 'Hasil bumi & pertanian',
            'regex' => '/beras|padi|buah|sayur|ikan|telur|gula|tembakau|jagung|singkong|ubi|kacang|cabai|cabe|bawang|mangga|pisang|kelapa|ternak|kambing|sapi|lele|bibit|pupuk|tani|kebun/iu',
            'subject' => 'fresh local farm produce',
            'surface' => 'a rustic wooden crate on burlap',
            'surface_id' => 'peti kayu di atas karung goni',
            'props' => 'a bamboo basket and green leaves',
            'props_id' => 'keranjang bambu dan daun hijau',
            'light' => 'natural early-morning outdoor light',
            'light_id' => 'cahaya alami pagi hari di luar ruangan',
            'lens' => '35mm lens look, natural depth of field',
            'angle' => 'slightly high angle',
            'audio' => 'morning birdsong, light rural ambience, soft acoustic strum',
            'motions' => ['top_down_reveal', 'slow_push_in', 'macro_pan'],
            'hooks' => [
                ['label' => 'Segar berembun', 'video' => 'morning dew glistens on the produce as light rises', 'image' => 'morning dew on the produce', 'id' => 'embun pagi berkilau di hasil panen'],
                ['label' => 'Dituang ke keranjang', 'video' => 'a handful of produce is poured into the basket', 'image' => 'a generous handful arranged in the basket', 'id' => 'segenggam hasil panen dituang ke keranjang'],
                ['label' => 'Latar kebun', 'video' => 'a softly blurred green field sways in the background', 'image' => 'a softly blurred green field in the background', 'id' => 'latar sawah/kebun hijau samar'],
            ],
        ],
        'jasa' => [
            'label' => 'Jasa & bengkel',
            'regex' => '/jasa|bengkel|servis|service|jahit|penjahit|las |salon|cukur|barber|laundry|rental|sewa|fotokopi|percetakan|sablon|tukang|reparasi|cuci/iu',
            'subject' => 'local service business',
            'surface' => 'a tidy, clean workshop',
            'surface_id' => 'tempat kerja yang rapi dan bersih',
            'props' => 'neatly arranged tools',
            'props_id' => 'peralatan tertata rapi',
            'light' => 'natural daylight from an open doorway',
            'light_id' => 'cahaya siang dari pintu yang terbuka',
            'lens' => '35mm documentary lens look',
            'angle' => 'eye-level angle',
            'audio' => 'light upbeat percussion, natural workshop sounds at low volume',
            'motions' => ['handheld_ugc', 'slow_push_in', 'macro_pan'],
            'hooks' => [
                ['label' => 'Tangan bekerja', 'video' => 'skilled hands work carefully on the task in close-up', 'image' => 'skilled hands at work in close-up', 'id' => 'tangan terampil bekerja dari dekat'],
                ['label' => 'Hasil akhir', 'video' => 'the finished result is turned toward the camera', 'image' => 'the finished result presented to the camera', 'id' => 'hasil kerja diperlihatkan ke kamera'],
                ['label' => 'Alat siap', 'video' => 'light falls across neatly arranged tools', 'image' => 'neatly arranged tools in clean light', 'id' => 'peralatan rapi tersinari cahaya'],
            ],
        ],
        'lainnya' => [
            'label' => 'Produk lokal lainnya',
            'regex' => '',
            'subject' => 'local Indonesian product',
            'surface' => 'a clean light wooden surface',
            'surface_id' => 'permukaan kayu terang yang bersih',
            'props' => 'a simple linen cloth',
            'props_id' => 'kain linen sederhana',
            'light' => 'balanced soft studio light from the left',
            'light_id' => 'cahaya studio lembut dari kiri',
            'lens' => '50mm lens look, shallow depth of field',
            'angle' => 'eye-level angle',
            'audio' => 'soft acoustic background music',
            'motions' => ['slow_push_in', 'orbit_15', 'light_sweep_static'],
            'hooks' => [
                ['label' => 'Cahaya bergeser', 'video' => 'soft light slowly brightens across the product', 'image' => 'soft directional light shaping the product', 'id' => 'cahaya lembut perlahan menerangi produk'],
                ['label' => 'Tangan meletakkan', 'video' => 'a hand places the product gently on the surface', 'image' => 'a hand resting near the product', 'id' => 'tangan meletakkan produk dengan pelan'],
                ['label' => 'Fokus berpindah', 'video' => 'focus shifts from the background onto the product', 'image' => 'crisp focus on the product with a soft background', 'id' => 'fokus berpindah dari latar ke produk'],
            ],
        ],
    ];

    /**
     * Override latar sesuai gaya visual yang dipilih (null = pakai profil kategori).
     */
    protected const STYLE_OVERRIDES = [
        'marketplace_packshot' => [
            'surface' => 'a seamless pure matte white studio surface (#FFFFFF)', 'surface_id' => 'latar putih bersih polos standar marketplace',
            'props' => null, 'props_id' => null,
            'light' => 'even three-point softbox studio lighting with a clean soft contact shadow underneath', 'light_id' => 'cahaya softbox studio merata dengan bayangan kontak halus di bawah produk',
            'angle' => 'clean three-quarter eye-level angle filling about 85 percent of the frame',
        ],
        'clean_catalog' => [
            'surface' => 'a seamless warm-white backdrop', 'surface_id' => 'latar putih hangat polos',
            'props' => null, 'props_id' => null,
            'light' => 'large diffused softbox light from above-left with a soft contact shadow', 'light_id' => 'cahaya studio lembut dari kiri atas dengan bayangan tipis',
        ],
        'hero_studio' => [
            'surface' => 'a smooth travertine stone pedestal against a soft beige wall', 'surface_id' => 'podium batu travertine dengan dinding krem',
            'light' => 'directional key light from the left with a gentle rim light', 'light_id' => 'lampu utama dari kiri dengan cahaya tepi',
        ],
        'kuliner_lifestyle' => [
            'surface' => 'a warm teak wood table', 'surface_id' => 'meja kayu jati hangat',
            'props' => 'a small woven bamboo tray and a banana leaf', 'props_id' => 'nampan anyaman bambu dan daun pisang',
            'light' => 'soft morning window light from the left', 'light_id' => 'cahaya pagi dari jendela sebelah kiri',
        ],
        'lokal_kerajinan' => [
            'surface' => 'natural linen cloth', 'surface_id' => 'kain linen natural',
            'props' => 'a woven rattan tray and soft leaf shadows', 'props_id' => 'nampan rotan dan bayangan daun',
            'light' => 'warm late-afternoon sunlight from the side', 'light_id' => 'cahaya matahari sore dari samping',
        ],
        'flat_lay' => [
            'surface' => 'a clean matte surface seen from directly above', 'surface_id' => 'permukaan polos dilihat dari atas',
            'props' => 'two or three minimal props arranged with open space', 'props_id' => 'dua-tiga properti sederhana tertata rapi',
            'angle' => 'straight overhead top-down view',
        ],
        'ugc_handheld' => [
            'surface' => 'a village front yard in natural daylight', 'surface_id' => 'halaman rumah desa di siang hari',
            'props' => 'the product held naturally in one hand', 'props_id' => 'produk dipegang satu tangan',
            'light' => 'natural daylight', 'light_id' => 'cahaya siang alami',
            'lens' => 'smartphone camera look, natural depth of field',
        ],
    ];

    protected const ASPECT_COMPOSITION = [
        '9:16' => ['en' => 'vertical 9:16 frame with the product in the lower-middle area and clean space at the top', 'id' => 'tegak 9:16, produk di tengah-bawah, ruang kosong di atas untuk judul'],
        '1:1' => ['en' => 'square 1:1 frame with the product centered and breathing room around it', 'id' => 'kotak 1:1, produk di tengah dengan ruang lega'],
        '4:5' => ['en' => 'portrait 4:5 frame with the product slightly below center and space at the top', 'id' => 'potret 4:5, produk sedikit di bawah tengah'],
        '16:9' => ['en' => 'wide 16:9 frame with the product on the right third and open space on the left', 'id' => 'lebar 16:9, produk di sepertiga kanan, ruang kosong di kiri'],
    ];

    /**
     * Kata kunci catatan operator (Bahasa Indonesia) yang aman diterjemahkan oleh generator lokal.
     */
    protected const NOTE_KEYWORDS = [
        'pedas' => 'a few fresh red chilies',
        'cabai' => 'a few fresh red chilies',
        'daun pisang' => 'a banana leaf',
        'bambu' => 'bamboo accents',
        'kayu' => 'a wooden surface',
        'batik' => 'a folded batik cloth',
        'es batu' => 'ice cubes',
        'gelas' => 'a clear glass',
        'piring' => 'a ceramic plate',
        'daun' => 'fresh green leaves',
        'bunga' => 'a few small flowers',
        'kopi' => 'scattered coffee beans',
        'rempah' => 'whole spices like cinnamon and star anise',
        'jahe' => 'fresh ginger root',
        'buah' => 'a few fresh fruits',
        'sawah' => 'rice fields softly blurred in the background',
        'malam' => 'warm evening lamp light',
        'pagi' => 'early morning light',
        'luar ruangan' => 'an outdoor setting',
        'putih' => 'a white backdrop',
        'hijau' => 'green accents',
        'merah' => 'red accents',
        'keluarga' => 'a family sharing it at a table in the background',
    ];

    /**
     * @param  array<string, mixed>  $opts
     * @return array<string, mixed>
     */
    public function generate(array $opts, Umkm $umkm, ?UmkmProduct $product = null, ?UmkmBlastCampaign $campaign = null): array
    {
        $ctx = $this->buildContext($opts, $umkm, $product, $campaign);
        $warnings = $ctx['warnings'];

        $variants = [];
        for ($i = 0; $i < $ctx['variants']; $i++) {
            $variants[] = $this->buildVariant($ctx, $i);
        }

        $tier = 'local';
        if (! empty($opts['refine_with_ai'])) {
            [$refined, $tierLabel, $aiWarning] = $this->tryRefineWithAi($ctx, $variants, $product, $umkm);
            if ($refined !== null) {
                $variants = $refined;
                $tier = $tierLabel;
            }
            if ($aiWarning) {
                $warnings[] = $aiWarning;
            }
        }

        $engineCfg = $ctx['engine_cfg'];

        return [
            'success' => true,
            'tier' => $tier,
            'engine' => $ctx['engine'],
            'engine_label' => $engineCfg['label'],
            'engine_note' => $engineCfg['note'] ?? '',
            'media_type' => $ctx['media_type'],
            'aspect_ratio' => $ctx['aspect'],
            'duration' => $ctx['media_type'] === 'video' ? $ctx['duration'] : null,
            'category' => $ctx['category'],
            'category_label' => $ctx['profile']['label'],
            'subject_name' => $ctx['product_name'],
            'negative_separate' => (bool) $engineCfg['negative_separate'],
            'reference_image' => $ctx['reference'],
            'variants' => $variants,
            'settings_hint' => [
                'mode' => $ctx['media_type'] === 'video'
                    ? ($ctx['has_photo'] ? 'Image to Video (foto acuan sebagai frame pertama)' : 'Text to Video (tanpa foto acuan)')
                    : ($ctx['has_photo'] ? 'Edit gambar dengan foto acuan (Image to Image)' : 'Text to Image (tanpa foto acuan)'),
                'aspect_ratio' => $ctx['aspect'],
                'duration' => $ctx['media_type'] === 'video' ? $ctx['duration'].' detik' : null,
                'tool_url' => $engineCfg['url'] ?? null,
                'tool_label' => $engineCfg['label'],
            ],
            'steps_id' => array_values($engineCfg['steps'][$ctx['media_type']] ?? []),
            'follow_up_prompts' => $ctx['engine'] === 'nano_banana' ? $this->nanoBananaFollowUps() : [],
            'warnings' => array_values(array_unique(array_filter($warnings))),
        ];
    }

    /**
     * Kategori produk dari jenis usaha, nama/deskripsi produk, dan nama usaha.
     */
    public function detectCategory(Umkm $umkm, ?UmkmProduct $product = null): string
    {
        $primary = mb_strtolower(trim(($umkm->jenis_usaha ?? '').' '.($product?->nama_produk ?? '')));
        $secondary = mb_strtolower(trim(($product?->deskripsi ?? '').' '.($umkm->nama_usaha ?? '').' '.($umkm->deskripsi ?? '')));

        foreach ([$primary, $secondary] as $haystack) {
            if ($haystack === '') {
                continue;
            }
            foreach (self::CATEGORIES as $key => $profile) {
                if ($profile['regex'] !== '' && preg_match($profile['regex'], ' '.$haystack.' ')) {
                    return $key;
                }
            }
        }

        return 'lainnya';
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return array_map(fn ($p) => $p['label'], self::CATEGORIES);
    }

    /**
     * @return array<string, string>
     */
    public static function motionOptions(): array
    {
        return array_map(fn ($m) => $m['label'], self::MOTIONS);
    }

    /**
     * Engine list for the UI (no secrets).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function engineOptions(): array
    {
        $out = [];
        foreach ((array) config('umkm_prompt.engines', []) as $key => $cfg) {
            $out[$key] = [
                'label' => $cfg['label'],
                'vendor' => $cfg['vendor'] ?? '',
                'note' => $cfg['note'] ?? '',
                'url' => $cfg['url'] ?? null,
                'image' => (bool) ($cfg['image'] ?? false),
                'video' => (bool) ($cfg['video'] ?? false),
                'negative_separate' => (bool) ($cfg['negative_separate'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Hapus kata klise & klaim terlarang lalu rapikan spasi/tanda baca.
     */
    public function sanitizeText(string $text): string
    {
        $words = array_merge(
            (array) config('umkm_prompt.banned_words', []),
            (array) config('umkm_prompt.claim_words', [])
        );
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($words as $w) {
            $w = trim((string) $w);
            if ($w === '') {
                continue;
            }
            $quoted = preg_quote($w, '/');
            $prefix = preg_match('/^\w/u', $w) ? '\b' : '';
            $suffix = preg_match('/\w$/u', $w) ? '\b' : '';
            $text = preg_replace("/{$prefix}{$quoted}{$suffix}/iu", '', $text) ?? $text;
        }

        $text = str_replace(['**', '`'], '', $text);
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace('/ +([,.;:])/', '$1', $text) ?? $text;
        $text = preg_replace('/,\s*,+/', ',', $text) ?? $text;
        $text = preg_replace('/\(\s*\)/', '', $text) ?? $text;
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;

        return trim($text);
    }

    // ------------------------------------------------------------------
    // Context
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $opts
     * @return array<string, mixed>
     */
    protected function buildContext(array $opts, Umkm $umkm, ?UmkmProduct $product, ?UmkmBlastCampaign $campaign): array
    {
        $warnings = [];
        $engines = (array) config('umkm_prompt.engines', []);

        $mediaType = in_array($opts['media_type'] ?? '', self::MEDIA_TYPES, true) ? $opts['media_type'] : 'video';
        $engine = array_key_exists($opts['engine'] ?? '', $engines) ? $opts['engine'] : 'seedance';
        if (empty($engines[$engine][$mediaType])) {
            $warnings[] = "{$engines[$engine]['label']} tidak mendukung ".($mediaType === 'video' ? 'video' : 'foto').'. Prompt dibuat dalam format umum (Aplikasi AI lain).';
            $engine = 'generic';
        }

        $aspect = in_array($opts['aspect_ratio'] ?? '', self::ASPECTS, true)
            ? $opts['aspect_ratio']
            : ($mediaType === 'video' ? '9:16' : '1:1');
        $style = array_key_exists($opts['style'] ?? '', self::STYLES) ? $opts['style'] : 'auto';
        $motionReq = array_key_exists($opts['camera_motion'] ?? '', self::MOTIONS) ? $opts['camera_motion'] : 'auto';
        $rawDuration = (int) ($opts['duration'] ?? 5);
        $duration = in_array($rawDuration, [5, 8, 10], true) ? $rawDuration : 5;
        $goal = array_key_exists($opts['goal'] ?? '', self::GOALS) ? $opts['goal'] : 'hook_ads';
        $audioMode = array_key_exists($opts['audio_mode'] ?? '', self::AUDIO_MODES) ? $opts['audio_mode'] : 'natural_sfx';
        $variantsCount = max(1, min(3, (int) ($opts['variants'] ?? 1)));

        $categoryOverride = is_string($opts['category_override'] ?? null) ? $opts['category_override'] : '';
        $category = ($categoryOverride !== '' && array_key_exists($categoryOverride, self::CATEGORIES))
            ? $categoryOverride
            : $this->detectCategory($umkm, $product);
        $profile = self::CATEGORIES[$category];
        if ($style !== 'auto' && isset(self::STYLE_OVERRIDES[$style])) {
            foreach (self::STYLE_OVERRIDES[$style] as $k => $v) {
                $profile[$k] = $v;
            }
        }

        [$productName, $nameChanged] = $this->cleanName((string) ($product?->nama_produk ?: ''));
        if ($productName === '') {
            [$productName] = $this->cleanName((string) ($umkm->jenis_usaha ?: $umkm->nama_usaha ?: ''));
        }
        if ($nameChanged) {
            $warnings[] = 'Kata klaim (mis. halal/BPOM/diskon) pada nama produk tidak dimasukkan ke prompt agar AI tidak menggambar label/stempel palsu.';
        }

        $reference = $this->resolveReferenceImage($umkm, $product, $campaign);
        $hasPhoto = $reference !== null;
        if (! $hasPhoto) {
            $warnings[] = 'Produk ini belum punya foto. Tanpa foto acuan, AI akan mengarang bentuk kemasan — tidak disarankan untuk iklan produk. Unggah foto produk di Etalase UMKM terlebih dahulu.';
        } elseif (! empty($reference['quality_warning'])) {
            $warnings[] = $reference['quality_warning'];
        }

        [$noteProps, $notesIgnored] = $this->parseNotes((string) ($opts['extra_notes'] ?? ''));
        if ($notesIgnored && empty($opts['refine_with_ai'])) {
            $warnings[] = 'Sebagian catatan tidak dikenali generator lokal. Centang "Sempurnakan dengan AI" agar catatan bebas ikut dipakai.';
        }

        $includeHuman = ! empty($opts['include_human']) || $style === 'ugc_handheld';
        if ($includeHuman) {
            $warnings[] = 'Tangan/orang di video AI kadang terlihat janggal (jari berlebih). Periksa hasil sebelum dipakai.';
        }

        return [
            'engine' => $engine,
            'engine_cfg' => $engines[$engine],
            'media_type' => $mediaType,
            'aspect' => $aspect,
            'style' => $style,
            'motion_req' => $motionReq,
            'duration' => $duration,
            'goal' => $goal,
            'audio_mode' => $audioMode,
            'variants' => $variantsCount,
            'category' => $category,
            'profile' => $profile,
            'product_name' => $productName,
            'business_name' => trim((string) $umkm->nama_usaha),
            'desa' => trim((string) $umkm->desa),
            'price' => $product?->discount_price ?: $product?->harga,
            'has_photo' => $hasPhoto,
            'reference' => $reference,
            'note_props' => $noteProps,
            'notes_raw' => mb_substr(trim((string) ($opts['extra_notes'] ?? '')), 0, 300),
            'include_human' => $includeHuman,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{0: string, 1: bool}
     */
    protected function cleanName(string $raw): array
    {
        $clean = trim((string) preg_replace("/[^\p{L}\p{N}\s\-&'.]/u", ' ', $raw));
        $clean = trim((string) preg_replace('/\s{2,}/', ' ', $clean));
        $before = $clean;
        foreach ((array) config('umkm_prompt.claim_words', []) as $w) {
            $quoted = preg_quote((string) $w, '/');
            $clean = (string) preg_replace("/\b{$quoted}\b/iu", '', $clean);
        }
        $clean = trim((string) preg_replace('/\s{2,}/', ' ', $clean));

        return [mb_substr($clean, 0, 60), $clean !== $before];
    }

    /**
     * @return array{0: array<int, string>, 1: bool}
     */
    protected function parseNotes(string $notes): array
    {
        $notes = mb_strtolower(trim($notes));
        if ($notes === '') {
            return [[], false];
        }

        $found = [];
        $remaining = $notes;
        $keys = array_keys(self::NOTE_KEYWORDS);
        usort($keys, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($keys as $kw) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/u', $remaining)) {
                $found[] = self::NOTE_KEYWORDS[$kw];
                $remaining = (string) preg_replace('/\b'.preg_quote($kw, '/').'\b/u', ' ', $remaining);
            }
        }
        $leftover = trim((string) preg_replace('/\b(dan|atau|yang|dengan|pakai|tambah|tambahkan|ada|di|ke|lebih|agak|sedikit|tolong|buat)\b|[^\p{L}]+/u', ' ', $remaining));

        return [array_slice(array_values(array_unique($found)), 0, 3), $leftover !== ''];
    }

    /**
     * Foto acuan: foto produk → foto usaha (urutan sama dengan UmkmPosterService::resolveSourceImage).
     *
     * @return array<string, mixed>|null
     */
    public function resolveReferenceImage(Umkm $umkm, ?UmkmProduct $product = null, ?UmkmBlastCampaign $campaign = null): ?array
    {
        $candidates = array_filter([
            ['rel' => $product?->foto_produk, 'source' => 'Foto produk'],
            ['rel' => $umkm->foto_usaha, 'source' => 'Foto usaha'],
        ], fn ($c) => ! empty($c['rel']));

        foreach ($candidates as $c) {
            $rel = ltrim((string) $c['rel'], '/');
            if (str_contains($rel, '..')) {
                continue;
            }
            $abs = null;
            if (Storage::disk('public')->exists($rel)) {
                $abs = Storage::disk('public')->path($rel);
            } elseif (is_file(public_path('storage/'.$rel))) {
                $abs = public_path('storage/'.$rel);
            }
            if (! $abs) {
                continue;
            }

            $w = $h = null;
            $info = @getimagesize($abs);
            if ($info) {
                [$w, $h] = [$info[0], $info[1]];
            }
            $size = @filesize($abs) ?: 0;
            $quality = null;
            if (($w && $h && min($w, $h) < 768) || $size < 40000) {
                $quality = 'Foto acuan kecil/kurang tajam ('.($w ?: '?').'x'.($h ?: '?').' px). Hasil video bisa buram — sebaiknya perbaiki dulu lewat mode Foto, lalu jadikan hasilnya acuan video.';
            }

            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION) ?: 'jpg');
            $slug = \Illuminate\Support\Str::slug(($product?->nama_produk ?: $umkm->nama_usaha) ?: 'produk-umkm');

            $studio = null;
            if ($campaign) {
                $studioRel = "umkm_blasts/{$campaign->id}/ai_studio.jpg";
                if (Storage::disk('public')->exists($studioRel)) {
                    $studio = asset('storage/'.$studioRel);
                }
            }

            return [
                'url' => asset('storage/'.$rel),
                'path' => $abs,
                'source' => $c['source'],
                'download_name' => "acuan-{$slug}.{$ext}",
                'width' => $w,
                'height' => $h,
                'quality_warning' => $quality,
                'studio_url' => $studio,
            ];
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Tier 1 builders
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    protected function buildVariant(array $ctx, int $index): array
    {
        $p = $ctx['profile'];
        $hook = $p['hooks'][$index % count($p['hooks'])];
        if (! $ctx['include_human'] && preg_match('/\bhand\b/', $hook['video'])) {
            // Hindari tangan bila tidak diminta: ganti ke hook berikutnya yang tanpa tangan.
            foreach ($p['hooks'] as $alt) {
                if (! preg_match('/\bhand\b/', $alt['video'])) {
                    $hook = $alt;
                    break;
                }
            }
        }

        $motionKey = $ctx['motion_req'] !== 'auto'
            ? $ctx['motion_req']
            : ($ctx['style'] === 'ugc_handheld' ? 'handheld_ugc' : $p['motions'][$index % count($p['motions'])]);
        $motion = self::MOTIONS[$motionKey];
        $composition = self::ASPECT_COMPOSITION[$ctx['aspect']];

        $parts = [
            'subject' => $this->subjectPhrase($ctx),
            'identity' => $this->identityLock($ctx),
            'surface' => $p['surface'],
            'props' => $this->propsPhrase($ctx),
            'light' => $p['light'],
            'lens' => $p['lens'],
            'angle' => $p['angle'],
            'composition' => $composition['en'],
            'motion' => $motion['en'],
            'hook_video' => $hook['video'],
            'hook_image' => $hook['image'],
            'audio' => $p['audio'],
            'guard' => $this->guardrail($ctx),
            'negative' => $this->negativeList($ctx),
        ];

        $prompt = match ($ctx['engine']) {
            'seedance' => $ctx['media_type'] === 'video' ? $this->seedanceVideo($ctx, $parts) : $this->seedanceImage($ctx, $parts),
            'kling' => $ctx['media_type'] === 'video' ? $this->klingVideo($ctx, $parts) : $this->klingImage($ctx, $parts),
            'veo' => $this->veoVideo($ctx, $parts),
            'nano_banana' => $this->nanoBananaImage($ctx, $parts),
            default => $this->genericPrompt($ctx, $parts),
        };

        $prompt = $this->fitLength($this->sanitizeText($prompt), $parts['guard'], (int) $ctx['engine_cfg']['max_chars']);
        $negative = $ctx['engine_cfg']['negative_separate'] ? $parts['negative'] : null;

        return [
            'label' => $hook['label'].($ctx['media_type'] === 'video' ? ' · '.$motion['label'] : ''),
            'prompt' => $prompt,
            'negative_prompt' => $negative,
            'audio_cue' => $ctx['media_type'] === 'video'
                ? ($ctx['audio_mode'] === 'silent' ? 'Tanpa suara (tambahkan musik di CapCut/TikTok)' : $p['audio'])
                : null,
            'on_screen_text_suggestion' => $this->onScreenText($ctx),
            'explanation_id' => $this->explanation($ctx, $hook, $motion, $composition),
            'char_count' => mb_strlen($prompt),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function subjectPhrase(array $ctx): string
    {
        $name = $ctx['product_name'] !== '' ? "\"{$ctx['product_name']}\"" : '';
        $noun = $ctx['profile']['subject'];

        return trim($name !== '' ? "{$name}, a {$noun}" : "a {$noun}");
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function identityLock(array $ctx): string
    {
        if (! $ctx['has_photo']) {
            return '';
        }
        if ($ctx['category'] === 'jasa') {
            return 'Keep the real place, tools and work shown in the reference photo; do not add equipment or people that are not there.';
        }

        return 'Keep the exact product from the reference photo: same packaging shape, colors, logo and label text, unchanged and legible.';
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function propsPhrase(array $ctx): string
    {
        $props = array_filter(array_merge(
            [$ctx['profile']['props'] ?? null],
            $ctx['note_props']
        ));

        return implode(', ', $props);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function guardrail(array $ctx): string
    {
        $rules = $ctx['media_type'] === 'video'
            ? 'No on-screen text, no watermark, no extra logos, no morphing or warping of the product; the product stays sharp.'
            : 'No added text, no watermark, no extra logos, no distorted packaging.';
        if ($ctx['include_human']) {
            $rules .= ' Hands look natural with five fingers.';
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function negativeList(array $ctx): string
    {
        $items = [
            'altered label text', 'misspelled text', 'typography drift', 'label warping', 'shifting logo',
            'extra logos', 'watermark', 'on-screen text', 'distorted packaging', 'blurry product',
            'cartoon', '3D render look', 'oversaturated colors',
        ];
        if ($ctx['media_type'] === 'video') {
            array_push($items, 'morphing', 'flickering', 'product changing shape', 'jittery camera', 'erratic camera shake');
        }
        if ($ctx['include_human']) {
            array_push($items, 'extra fingers', 'deformed hands');
        }

        return implode(', ', $items);
    }

    /**
     * Timeline video sesuai tujuan konten.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     * @return array<int, string>
     */
    protected function timeline(array $ctx, array $parts): array
    {
        $d = $ctx['duration'];
        if ($ctx['goal'] === 'hook_ads') {
            if ($d >= 8) {
                return [
                    "0s–2s: tight establishing reveal on the product while {$parts['hook_video']}.",
                    "2s–6s: {$parts['motion']}, {$parts['light']}.",
                    "6s–{$d}s: steady hero hold keeping the packaging and label sharp and legible.",
                ];
            }

            return [
                "0s–1s: tight framing on the product while {$parts['hook_video']}.",
                "1s–{$d}s: {$parts['motion']}, {$parts['light']}.",
            ];
        }

        return ["0s–{$d}s: {$parts['motion']}, {$parts['light']}, calm and steady pacing."];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function audioDirective(array $ctx, array $parts): string
    {
        return match ($ctx['audio_mode'] ?? 'natural_sfx') {
            'silent' => 'Audio: silent, no music, no sound effects, no voice-over.',
            'asmr_only' => 'Audio: subtle natural physical product sounds only, no background music, no voice-over.',
            default => "Audio: {$parts['audio']}; no voice-over, no song lyrics.",
        };
    }

    /**
     * Follow-up chat edit prompts khusus Gemini (Nano Banana).
     *
     * @return array<int, array{label: string, prompt: string}>
     */
    protected function nanoBananaFollowUps(): array
    {
        return [
            [
                'label' => 'Kembalikan label & bentuk asli',
                'prompt' => 'Keep the new background and lighting, but revert the product shape, logo, and label text to be 100% identical to the original uploaded photo.',
            ],
            [
                'label' => 'Perhalus bayangan bawah produk',
                'prompt' => 'Keep the product identical, and make the contact shadow directly underneath the product softer and more grounded on the surface.',
            ],
            [
                'label' => 'Cahaya lebih hangat & natural',
                'prompt' => 'Keep the product and label untouched, and shift the lighting slightly warmer like soft morning window light.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function seedanceVideo(array $ctx, array $parts): string
    {
        $lines = [];
        $lines[] = $ctx['has_photo']
            ? '@Image1 is the hero product: keep its exact packaging shape, colors, logo and label text unchanged and legible.'
            : "Hero product: {$parts['subject']}.";
        if ($ctx['category'] === 'jasa' && $ctx['has_photo']) {
            $lines[0] = '@Image1 shows the real business: '.lcfirst($parts['identity']);
        }
        $lines[] = 'Setting: '.$parts['surface'].($parts['props'] !== '' ? ", {$parts['props']} softly blurred behind" : '').'.';
        array_push($lines, ...$this->timeline($ctx, $parts));
        $lines[] = ucfirst("{$parts['lens']}, {$parts['composition']}.");
        $lines[] = $this->audioDirective($ctx, $parts);
        if ($ctx['has_photo']) {
            $lines[] = 'Keep product shape, colors, and label text strictly identical to @Image1; zero structural morphing.';
        }
        $lines[] = $parts['guard'];

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function seedanceImage(array $ctx, array $parts): string
    {
        $lines = [];
        $lines[] = $ctx['has_photo']
            ? 'Use @Image1 as the product reference. '.$parts['identity']
            : 'Commercial product photo of '.$parts['subject'].'.';
        $lines[] = 'Place it on '.$parts['surface'].($parts['props'] !== '' ? " with {$parts['props']} softly blurred behind" : '').", {$parts['hook_image']}.";
        $lines[] = ucfirst("{$parts['light']}, natural soft shadows.");
        $lines[] = ucfirst("{$parts['angle']}, {$parts['lens']}, {$parts['composition']}.");
        $lines[] = 'Photorealistic commercial product photography.';
        $lines[] = $parts['guard'];

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function klingVideo(array $ctx, array $parts): string
    {
        $subject = $ctx['has_photo'] ? "The exact product from the reference image ({$parts['subject']})" : ucfirst($parts['subject']);
        $s = "{$subject} rests on {$parts['surface']}";
        $s .= $parts['props'] !== '' ? ", with {$parts['props']} softly blurred in the background. " : '. ';
        if ($ctx['goal'] === 'hook_ads') {
            $s .= ucfirst($parts['hook_video']).'. ';
        }
        $s .= "Camera: {$parts['motion']} over {$ctx['duration']} seconds. ";
        $s .= 'Lighting: '.$parts['light'].'. ';
        $s .= ucfirst("{$parts['lens']}, {$parts['composition']}. ");
        $s .= 'Realistic physics, stable product shape, label stays legible.';
        if ($ctx['has_photo'] && $ctx['category'] === 'jasa') {
            $s .= ' '.$parts['identity'];
        }

        return $s;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function klingImage(array $ctx, array $parts): string
    {
        $subject = $ctx['has_photo'] ? "The exact product from the reference image ({$parts['subject']})" : ucfirst($parts['subject']);
        $s = "Commercial product photo. {$subject} on {$parts['surface']}";
        $s .= $parts['props'] !== '' ? ", {$parts['props']} softly blurred behind" : '';
        $s .= ", {$parts['hook_image']}. ";
        $s .= ucfirst($parts['light']).', natural soft shadows. ';
        $s .= ucfirst("{$parts['angle']}, {$parts['lens']}, {$parts['composition']}. ");
        $s .= $ctx['has_photo'] ? $parts['identity'] : 'Photorealistic.';

        return $s;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function veoVideo(array $ctx, array $parts): string
    {
        $subject = $ctx['has_photo'] ? "the {$ctx['profile']['subject']} from the reference image".($ctx['product_name'] !== '' ? " (\"{$ctx['product_name']}\")" : '') : $parts['subject'];
        $s = "A {$ctx['duration']}-second commercial shot of {$subject}, resting on {$parts['surface']}";
        $s .= $parts['props'] !== '' ? " with {$parts['props']} softly out of focus. " : '. ';
        if ($ctx['goal'] === 'hook_ads') {
            $s .= 'It opens tight on the product as '.$parts['hook_video'].'. ';
        }
        $s .= "The camera performs a {$parts['motion']}, while {$parts['light']} shapes the product. ";
        $s .= ucfirst("{$parts['lens']}, {$parts['composition']}. ");
        if ($ctx['has_photo']) {
            $s .= $parts['identity'].' ';
        }
        $s .= $this->audioDirective($ctx, $parts).' ';
        $s .= $parts['guard'];

        return $s;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function nanoBananaImage(array $ctx, array $parts): string
    {
        $lines = [];
        if ($ctx['has_photo']) {
            $lines[] = 'Using the provided photo, '.lcfirst($parts['identity']);
            $lines[] = 'Change only the background and lighting: place it on '.$parts['surface'].($parts['props'] !== '' ? " with {$parts['props']} softly blurred behind" : '').", {$parts['hook_image']}.";
        } else {
            $lines[] = 'Create a product photo of '.$parts['subject'].' on '.$parts['surface'].($parts['props'] !== '' ? " with {$parts['props']} softly blurred behind" : '').'.';
        }
        $lines[] = ucfirst("{$parts['light']}, natural contact shadow, crisp texture.");
        $lines[] = ucfirst("{$parts['angle']}, {$parts['lens']}, {$parts['composition']}.");
        $lines[] = 'It should look like a real photo taken by a product photographer, not a 3D render.';
        $lines[] = $parts['guard'];

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $parts
     */
    protected function genericPrompt(array $ctx, array $parts): string
    {
        $lines = [];
        $lines[] = 'Subject: '.$parts['subject'].'.';
        if ($ctx['has_photo']) {
            $lines[] = 'Reference: '.$parts['identity'];
        }
        $lines[] = 'Setting: '.$parts['surface'].($parts['props'] !== '' ? ", {$parts['props']} softly blurred behind" : '').'.';
        $lines[] = 'Lighting: '.$parts['light'].'.';
        $lines[] = 'Camera: '.($ctx['media_type'] === 'video' ? $parts['lens'] : "{$parts['angle']}, {$parts['lens']}").', '.$parts['composition'].'.';
        if ($ctx['media_type'] === 'video') {
            $lines[] = 'Motion ('.$ctx['duration'].'s): '.implode(' ', $this->timeline($ctx, $parts));
            $lines[] = $this->audioDirective($ctx, $parts);
        } else {
            $lines[] = 'Detail: '.$parts['hook_image'].'.';
            $lines[] = 'Style: photorealistic commercial product photography.';
        }
        $lines[] = 'Rules: '.$parts['guard'];

        return implode("\n", $lines);
    }

    protected function fitLength(string $prompt, string $guard, int $max): string
    {
        if ($max <= 0 || mb_strlen($prompt) <= $max) {
            return $prompt;
        }
        $guard = $this->sanitizeText($guard);
        $body = str_replace($guard, '', $prompt);
        $budget = max(100, $max - mb_strlen($guard) - 1);
        $cut = mb_substr($body, 0, $budget);
        $lastStop = max(mb_strrpos($cut, '.') ?: 0, mb_strrpos($cut, "\n") ?: 0);
        if ($lastStop > $budget * 0.5) {
            $cut = mb_substr($cut, 0, $lastStop + 1);
        }

        return trim($cut)."\n".$guard;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    protected function onScreenText(array $ctx): string
    {
        $name = $ctx['product_name'] ?: $ctx['business_name'];
        $text = $ctx['desa'] !== '' ? "{$name} — Desa {$ctx['desa']}" : $name;
        if (! empty($ctx['price']) && (float) $ctx['price'] > 0) {
            $text .= ' · Rp '.number_format((float) $ctx['price'], 0, ',', '.');
        }

        return $text;
    }

    /**
     * Penjelasan Bahasa Indonesia agar operator paham isi prompt.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, string>  $hook
     * @param  array<string, string>  $motion
     * @param  array<string, string>  $composition
     */
    protected function explanation(array $ctx, array $hook, array $motion, array $composition): string
    {
        $p = $ctx['profile'];
        $s = [];
        $s[] = $ctx['has_photo']
            ? 'Foto acuan dipakai supaya bentuk kemasan, warna, dan tulisan label tidak diubah AI.'
            : 'Tanpa foto acuan: AI akan membayangkan produk sendiri.';
        $latar = $p['surface_id'].(! empty($p['props_id']) ? ' dengan '.$p['props_id'] : '');
        $s[] = 'Latar: '.$latar.'. Cahaya: '.$p['light_id'].'.';
        if ($ctx['media_type'] === 'video') {
            if ($ctx['goal'] === 'hook_ads') {
                $s[] = 'Detik pertama: '.$hook['id'].' untuk menarik perhatian.';
            }
            $s[] = 'Gerakan: '.$motion['id'].' selama '.$ctx['duration'].' detik. Ada saran musik latar, tanpa suara narator.';
        } else {
            $s[] = 'Detail tambahan: '.$hook['id'].'.';
        }
        $s[] = 'Bingkai: '.$composition['id'].'. Tidak ada tulisan/watermark tambahan — teks promosi ditambahkan belakangan.';

        return implode(' ', $s);
    }

    // ------------------------------------------------------------------
    // Tier 2
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<int, array<string, mixed>>  $draftVariants
     * @return array{0: ?array, 1: string, 2: ?string}
     */
    protected function tryRefineWithAi(array $ctx, array $draftVariants, ?UmkmProduct $product, Umkm $umkm): array
    {
        $profile = AppProfile::first();
        if (! $profile || ! $profile->is_umkm_ai_active || empty($profile->umkm_ai_key)) {
            return [null, 'local', 'AI Promosi UMKM belum aktif (atur di panel "AI Promosi UMKM"). Prompt dibuat dengan generator lokal.'];
        }

        $quotaKey = 'umkm_prompt_ai_quota:'.now()->format('Ymd');
        $limit = max(1, (int) config('umkm_prompt.ai_daily_quota', 100));
        Cache::add($quotaKey, 0, now()->endOfDay());
        $used = (int) Cache::increment($quotaKey);
        if ($used > $limit) {
            return [null, 'local', "Kuota \"Sempurnakan dengan AI\" hari ini ({$limit}x) sudah habis. Prompt dibuat dengan generator lokal."];
        }

        $payload = [
            'engine' => $ctx['engine'],
            'engine_label' => $ctx['engine_cfg']['label'],
            'media_type' => $ctx['media_type'],
            'aspect_ratio' => $ctx['aspect'],
            'duration' => $ctx['duration'],
            'goal' => $ctx['goal'],
            'max_chars' => (int) $ctx['engine_cfg']['max_chars'],
            'negative_separate' => (bool) $ctx['engine_cfg']['negative_separate'],
            'has_reference_photo' => $ctx['has_photo'],
            'dialect_rules' => $this->dialectRules($ctx['engine'], $ctx['media_type']),
            'product_data' => [
                'product_name' => $ctx['product_name'],
                'category' => $ctx['profile']['label'],
                'business_type' => (string) $umkm->jenis_usaha,
                'village' => $ctx['desa'],
                'product_description' => mb_substr(trim((string) ($product?->deskripsi ?: $umkm->deskripsi)), 0, 400),
                'operator_notes' => $ctx['notes_raw'],
            ],
            'drafts' => array_map(fn ($v) => ['label' => $v['label'], 'prompt' => $v['prompt']], $draftVariants),
        ];

        $started = microtime(true);
        try {
            $result = app(UmkmMarketingAiService::class)->refineMediaPrompt(
                $payload,
                $ctx['has_photo'] ? ($ctx['reference']['path'] ?? null) : null
            );
        } catch (\Throwable $e) {
            Log::warning('[UmkmPrompt] AI refine exception: '.$e->getMessage());
            $result = null;
        }

        Log::info('[UmkmPrompt] refine', [
            'engine' => $ctx['engine'],
            'media' => $ctx['media_type'],
            'ok' => $result !== null,
            'latency_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        if ($result === null || empty($result['variants'])) {
            return [null, 'local', 'AI sedang tidak tersedia. Prompt dibuat dengan generator lokal (tetap siap dipakai).'];
        }

        $merged = [];
        $identity = $this->identityLock($ctx);
        $guard = $this->guardrail($ctx);
        foreach ($draftVariants as $i => $draft) {
            $ai = $result['variants'][$i] ?? null;
            if (! is_array($ai) || trim((string) ($ai['prompt'] ?? '')) === '') {
                $merged[] = $draft;

                continue;
            }
            $prompt = $this->sanitizeText((string) $ai['prompt']);
            if ($ctx['has_photo'] && stripos($prompt, 'label') === false && stripos($prompt, 'reference') === false) {
                $prompt = $identity."\n".$prompt;
            }
            if (stripos($prompt, 'watermark') === false) {
                $prompt .= "\n".$guard;
            }
            $prompt = $this->fitLength($prompt, $guard, (int) $ctx['engine_cfg']['max_chars']);

            $negative = $ctx['engine_cfg']['negative_separate']
                ? ($this->sanitizeText((string) ($ai['negative_prompt'] ?? '')) ?: $draft['negative_prompt'])
                : null;

            $merged[] = [
                'label' => mb_substr(trim((string) ($ai['label'] ?? '')) ?: $draft['label'], 0, 60),
                'prompt' => $prompt,
                'negative_prompt' => $negative,
                'audio_cue' => $ctx['media_type'] === 'video'
                    ? ($this->sanitizeText((string) ($ai['audio_cue'] ?? '')) ?: $draft['audio_cue'])
                    : null,
                'on_screen_text_suggestion' => $draft['on_screen_text_suggestion'],
                'explanation_id' => mb_substr(trim((string) ($ai['explanation_id'] ?? '')), 0, 600) ?: $draft['explanation_id'],
                'char_count' => mb_strlen($prompt),
            ];
        }

        $tier = 'ai:'.($result['provider'] ?? 'unknown').(! empty($result['used_vision']) ? '_vision' : '');

        return [$merged, $tier, null];
    }

    public function dialectRules(string $engine, string $mediaType): string
    {
        return match ($engine) {
            'seedance' => $mediaType === 'video'
                ? 'Start with "@Image1 is the hero product" when a reference photo exists. Use short lines with a time-coded timeline (e.g. 0s–1s, 1s–5s). Do not re-describe details already visible in the photo; focus on action, camera and light. End with an "Audio:" line and the no-text rule.'
                : 'Start with "Use @Image1 as the product reference" when a reference photo exists. Short lines: placement, light, camera, composition, rules.',
            'kling' => 'One paragraph: subject + physical action + environment + an explicit camera movement + lighting/style. The camera movement must be explicit. Put unwanted elements only in negative_prompt (comma-separated).',
            'veo' => 'One flowing cinematic paragraph in natural English, then a sentence starting with "Audio:" describing music/ambient sound. No voice-over unless the operator notes ask for it. Negatives are written inside the paragraph.',
            'nano_banana' => 'Conversational edit instruction starting with "Using the provided photo," that says to keep the product and label unchanged and to change only the background and lighting.',
            default => 'Labelled lines: Subject, Reference, Setting, Lighting, Camera, Motion (video), Audio (video), Rules. Put unwanted elements in negative_prompt.',
        };
    }
}
