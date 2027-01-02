<?php

namespace App\Services\Media;

use Illuminate\Support\Str;

/**
 * Prompt Studio Mode Berita (Editorial Cinema / Real Documentary)
 * untuk berita yang belum memiliki foto lapangan memadai.
 * Mematuhi etika jurnalistik: selalu menandai label wajib "Ilustrasi" dan melarang
 * rekayasa wajah pejabat nyata maupun kata klise AI slop.
 */
class NewsPromptStudioService
{
    public const ILLUSTRATION_LABEL = 'Ilustrasi';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function generate(array $input): array
    {
        $engine = strtolower(trim((string) ($input['engine'] ?? 'nano_banana')));
        if (! in_array($engine, ['nano_banana', 'chatgpt_image', 'flux', 'generic'], true)) {
            $engine = 'nano_banana';
        }

        $ratio = trim((string) ($input['aspect_ratio'] ?? '9:16'));
        if (! in_array($ratio, ['9:16', '4:5', '1:1', '16:9'], true)) {
            $ratio = '9:16';
        }

        $region = trim((string) (appProfile()?->region_name ?? '')) ?: 'Indonesian sub-district';
        $judul = $this->scrubBanned(trim(strip_tags((string) ($input['judul'] ?? 'Kegiatan pelayanan publik'))));
        $ringkasan = $this->scrubBanned(trim(strip_tags((string) ($input['ringkasan'] ?? ''))));
        $kategori = trim((string) ($input['kategori'] ?? 'Pemerintahan')) ?: 'Pemerintahan';
        $lokasi = trim((string) ($input['lokasi'] ?? $region));

        $contextLine = $ringkasan !== '' ? "{$judul}. {$ringkasan}" : $judul;
        $contextLine = Str::limit($contextLine, 260, '');

        $style = 'Editorial documentary photography, natural daylight, authentic East Java civic atmosphere, candid wide-to-medium framing, muted natural tones, subtle depth of field, clean composition suitable for official public information.';
        $ethics = 'Do NOT depict identifiable real government officials or fabricate official documents/seals. Reserve a clean corner area for the mandatory caption badge "Ilustrasi".';

        $prompt = match ($engine) {
            'nano_banana' => "Create a {$ratio} editorial illustration photograph depicting: {$contextLine}. Setting: {$lokasi}, category: {$kategori}. {$style} {$ethics}",
            'chatgpt_image' => "A realistic {$ratio} documentary-style editorial illustration for a local civic news article about: {$contextLine} (Location: {$lokasi}, Topic: {$kategori}). {$style} {$ethics}",
            'flux' => "Documentary editorial illustration, {$ratio}, {$contextLine}, {$lokasi}, {$kategori}, natural daylight, authentic civic environment, 35mm lens look, no real faces of public figures, clean safe-zone for label 'Ilustrasi'.",
            default => "Subject: {$contextLine}\nLocation: {$lokasi} ({$kategori})\nAspect Ratio: {$ratio}\nStyle: {$style}\nJournalistic Rule: {$ethics}",
        };

        $negative = 'text overlays, watermarks, fake official seals, distorted hands, identifiable real politicians, neon colors, CGI cartoon look, excessive HDR';

        return [
            'engine' => $engine,
            'aspect_ratio' => $ratio,
            'illustration_label' => self::ILLUSTRATION_LABEL,
            'prompt' => trim($prompt),
            'negative_prompt' => $negative,
            'ethics_notice' => 'Wajib cantumkan label/watermark "Ilustrasi" saat mengunggah gambar hasil AI ke web maupun media sosial.',
        ];
    }

    protected function scrubBanned(string $text): string
    {
        $banned = (array) config('umkm_prompt.banned_words', []);
        foreach ($banned as $word) {
            $w = trim((string) $word);
            if ($w === '') {
                continue;
            }
            $text = preg_replace('/\b'.preg_quote($w, '/').'\b/i', '', $text) ?? $text;
        }

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }
}
