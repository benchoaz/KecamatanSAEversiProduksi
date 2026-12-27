<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * 5-Angle Product Image & Video Prompt Generator (15-Second Promo Pack).
 *
 * Deterministic, ultra-fast template engine (zero LLM cost required) that turns
 * 1 real UMKM product photo into 5 paired Image-to-Image (Dreamina/FLUX) and
 * Image-to-Video (Seedance/Kling) prompts (5 scenes x 3s = 15s).
 */
class UmkmFiveAnglePromptService
{
    public const LOCK_SENTENCE = 'Keep the exact product shape, colors, logo, and label text from the reference image 100% identical and sharp. 8k resolution, photorealistic.';

    public const CATEGORIES = [
        'kuliner' => [
            'label' => 'Kuliner/Makanan',
            'subject' => 'Indonesian culinary food product',
            'props' => 'fresh banana leaf accent, small ceramic serving bowl, subtle crispy garnish crumbs, woven bamboo coaster',
            'macro_focus' => 'appetizing food surface texture, crisp golden edges, and printed packaging details',
            'lifestyle_scene' => 'served neatly on a dining table beside a warm cup of tea as a hand reaches gently toward the serving plate',
            'cta_hook' => 'Gurih Renyah Bikin Nagih',
        ],
        'minuman' => [
            'label' => 'Minuman',
            'subject' => 'refreshing bottled or cupped beverage product',
            'props' => 'fine cold condensation droplets, crystal ice cubes, fresh mint leaf or coffee beans beside the base',
            'macro_focus' => 'chilled condensation beads glistening on the container surface and crisp label typography',
            'lifestyle_scene' => 'placed on a cafe table next to a poured glass of the drink with soft sunlit reflections',
            'cta_hook' => 'Segar Nikmat Setiap Tegukan',
        ],
        'skincare' => [
            'label' => 'Skincare/Kosmetik',
            'subject' => 'skincare or cosmetic product bottle',
            'props' => 'smooth travertine stone plinth, gentle water ripples, clean botanical leaf shadow, soft frosted glass accent',
            'macro_focus' => 'luxurious bottle finish, metallic cap sheen, serum droplet accent, and sharp brand label lettering',
            'lifestyle_scene' => 'arranged on a clean vanity countertop beside a small mirror and soft cotton towel in morning sunlight',
            'cta_hook' => 'Rawat Kulit Lebih Cerah',
        ],
        'fashion' => [
            'label' => 'Fashion/Pakaian',
            'subject' => 'fashion apparel or wearable item',
            'props' => 'natural linen drape, warm wooden hanger or folded fabric texture, minimalist studio backdrop',
            'macro_focus' => 'fine woven fabric threads, neat stitching craftsmanship, pattern details, and brand tag clarity',
            'lifestyle_scene' => 'styled neatly in a bright boutique dressing corner with soft natural window light falling across the fabric',
            'cta_hook' => 'Nyaman Dipakai Tampil Elegan',
        ],
        'kerajinan' => [
            'label' => 'Kerajinan/Produk Umum',
            'subject' => 'handcrafted local UMKM product',
            'props' => 'woven rattan mat, raw linen cloth, natural wood block riser, soft organic leaf shadows',
            'macro_focus' => 'authentic handmade material grain, finely finished edges, and crisp product label details',
            'lifestyle_scene' => 'displayed naturally in a cozy home living space or workspace table showing its practical everyday use',
            'cta_hook' => 'Karya Lokal Kualitas Juara',
        ],
    ];

    public const THEMES = [
        'minimalis' => [
            'label' => 'Minimalis & Bersih',
            'surface' => 'matte off-white stone surface',
            'background' => 'clean soft neutral light-gray studio seamless backdrop',
            'lighting' => 'bright even diffused studio softbox lighting with gentle crisp contact shadows',
            'mood' => 'clean modern commercial catalog aesthetic',
        ],
        'hangat' => [
            'label' => 'Hangat & Estetik',
            'surface' => 'warm natural teak wood table',
            'background' => 'soft cream plaster wall with warm golden-hour window light rays',
            'lighting' => 'warm morning sunlight from the side with soft inviting shadows',
            'mood' => 'cozy artisanal Indonesian boutique aesthetic',
        ],
        'mewah' => [
            'label' => 'Mewah & Dramatis',
            'surface' => 'dark slate stone podium with subtle reflection',
            'background' => 'deep charcoal gradient studio background',
            'lighting' => 'dramatic rim lighting and focused key spotlight highlighting contours and sheen',
            'mood' => 'high-end luxury commercial hero advertisement',
        ],
        'segar' => [
            'label' => 'Segar & Alami',
            'surface' => 'light natural stone counter with subtle greenery accents',
            'background' => 'bright airy outdoor-inspired soft bokeh daylight backdrop',
            'lighting' => 'crisp natural daylight with dappled sunlight through foliage',
            'mood' => 'fresh organic eco-friendly brand aesthetic',
        ],
    ];

    public const ANGLES = [
        [
            'scene_number' => 1,
            'angle_name' => 'Eye-Level (Tampilan Utama Katalog)',
            'duration_sec' => 3,
            'camera_setup' => 'Straight-on eye-level commercial product shot, centered balanced framing, 50mm DSLR lens f/2.8',
            'video_motion' => 'Slow, steady cinematic push-in directly toward the centered product, smooth gimbal stabilization, gentle ambient light shimmer',
        ],
        [
            'scene_number' => 2,
            'angle_name' => '45-Degree High-Angle (Dimensi & Bentuk)',
            'duration_sec' => 3,
            'camera_setup' => '45-degree high-angle three-quarter perspective revealing full product depth, silhouette, and surrounding props, 50mm lens f/3.2',
            'video_motion' => 'Smooth 30-degree orbital arc camera movement gliding around the product from the 45-degree high angle, showcasing its 3D form and packaging depth',
        ],
        [
            'scene_number' => 3,
            'angle_name' => 'Low-Angle Hero Shot (Kesan Premium)',
            'duration_sec' => 3,
            'camera_setup' => 'Dramatic low-angle hero shot looking slightly upward at the product to create a bold, prestigious presence, 35mm commercial lens f/2.4',
            'video_motion' => 'Slow confident upward tilt reveal starting from the product base up to the top cap and label, with subtle light sweep across the surface',
        ],
        [
            'scene_number' => 4,
            'angle_name' => 'Macro Close-Up (Detail & Tekstur)',
            'duration_sec' => 3,
            'camera_setup' => 'Extreme macro close-up shot with shallow depth of field (85mm macro lens f/2.0), razor-sharp focus on material texture and fine craftsmanship',
            'video_motion' => 'Subtle slow horizontal macro pan gliding across the fine surface texture and product details with creamy background bokeh',
        ],
        [
            'scene_number' => 5,
            'angle_name' => 'Lifestyle Shot (Konteks Penggunaan)',
            'duration_sec' => 3,
            'camera_setup' => 'Natural lifestyle commercial composition showing the product in its real everyday context, 50mm lens f/2.2, authentic inviting atmosphere',
            'video_motion' => 'Gentle smooth pull-back reveal from the product into the full lifestyle environment, natural subtle ambient motion in the background',
        ],
    ];

    /**
     * Generate 5 paired Image-to-Image & Image-to-Video scenes (5 x 3s = 15s).
     *
     * @param  array{product_name: string, category: string, advantage?: string, theme: string}  $input
     * @return array<string, mixed>
     */
    public function generate(array $input): array
    {
        $productName = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($input['product_name'] ?? ''))) ?? '');
        if ($productName === '') {
            $productName = 'Produk UMKM Lokal';
        }
        $productName = Str::limit($productName, 80, '');

        $catKey = array_key_exists((string) ($input['category'] ?? ''), self::CATEGORIES)
            ? (string) $input['category']
            : 'kuliner';
        $themeKey = array_key_exists((string) ($input['theme'] ?? ''), self::THEMES)
            ? (string) $input['theme']
            : 'minimalis';

        $advantage = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($input['advantage'] ?? ''))) ?? '');
        $advantage = Str::limit($advantage, 140, '');

        $cat = self::CATEGORIES[$catKey];
        $theme = self::THEMES[$themeKey];

        $overlays = $this->buildShortOverlays($productName, $advantage, $cat);

        $scenes = [];
        foreach (self::ANGLES as $idx => $angle) {
            $sceneNum = $angle['scene_number'];
            $advClause = $advantage !== '' ? " highlighting its key appeal ({$advantage})" : '';

            $sceneSpecific = match ($sceneNum) {
                4 => "Close-up focus on {$cat['macro_focus']}, styled on {$theme['surface']}.",
                5 => "Product {$cat['lifestyle_scene']}, styled with {$theme['mood']}.",
                default => "Placed on {$theme['surface']} with {$cat['props']}, against {$theme['background']}.",
            };

            $imagePrompt = "{$angle['camera_setup']} of \"{$productName}\" ({$cat['subject']}){$advClause}. "
                ."{$sceneSpecific} "
                ."Lighting: {$theme['lighting']}. Mood: {$theme['mood']}. "
                .self::LOCK_SENTENCE;

            $videoPrompt = "{$angle['video_motion']} for \"{$productName}\" (3 seconds, 9:16 vertical commercial clip, 24fps cinematic smoothness). "
                .'Keep the exact product shape, colors, logo, and printed label text 100% stable, sharp, and unwarped throughout the entire motion. No morphing, no flickering text, no extra watermarks.';

            $scenes[] = [
                'scene_number' => $sceneNum,
                'angle_name' => $angle['angle_name'],
                'duration_sec' => $angle['duration_sec'],
                'image_prompt' => $imagePrompt,
                'video_prompt' => $videoPrompt,
                'suggested_caption_overlay' => $overlays[$idx],
            ];
        }

        return [
            'success' => true,
            'product_name' => $productName,
            'category' => $catKey,
            'category_label' => $cat['label'],
            'theme' => $themeKey,
            'theme_label' => $theme['label'],
            'advantage' => $advantage,
            'total_duration_sec' => 15,
            'scenes' => $scenes,
        ];
    }

    /**
     * Build 5 concise Indonesian caption overlays (strictly max 5 words each).
     *
     * @param  array<string, string>  $cat
     * @return array<int, string>
     */
    protected function buildShortOverlays(string $productName, string $advantage, array $cat): array
    {
        $shortProd = $this->limitWords($productName, 3);
        $shortAdv = $advantage !== '' ? $this->limitWords($advantage, 4) : $cat['cta_hook'];

        return [
            $this->limitWords("Kenalin {$shortProd} Asli!", 5),
            $this->limitWords($shortAdv, 5),
            $this->limitWords('Tampilan Rapi Kualitas Premium', 5),
            $this->limitWords('Detail Asli Bikin Yakin', 5),
            $this->limitWords('Yuk Pesan Lewat WA Sekarang!', 5),
        ];
    }

    protected function limitWords(string $text, int $maxWords): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($clean === '') {
            return '';
        }
        $words = explode(' ', $clean);

        return implode(' ', array_slice($words, 0, $maxWords));
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        $out = [];
        foreach (self::CATEGORIES as $k => $v) {
            $out[$k] = $v['label'];
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function themeOptions(): array
    {
        $out = [];
        foreach (self::THEMES as $k => $v) {
            $out[$k] = $v['label'];
        }

        return $out;
    }
}
