<?php

namespace App\Actions\SocialMedia;

use App\Models\Berita;
use App\Services\News\NewsSocialCopyService;
use Illuminate\Support\Str;

/**
 * Menyusun draf Kompilasi Berita Mingguan ("3 Kabar Utama [Wilayah] Minggu Ini")
 * dengan memilih hingga 3 berita populer lintas desa agar siap dijadikan Carousel
 * atau Video Mode A 1-klik.
 */
class CreateWeeklyNewsRoundupAction
{
    public function __construct(
        protected NewsSocialCopyService $copyService
    ) {}

    public function execute(?int $authorId = null): ?Berita
    {
        $candidates = Berita::with('desa')
            ->where('status', 'published')
            ->where('published_at', '>=', now()->subDays(7))
            ->orderByDesc('view_count')
            ->orderByDesc('published_at')
            ->take(20)
            ->get();

        if ($candidates->count() < 2) {
            $candidates = Berita::with('desa')
                ->where('status', 'published')
                ->where('published_at', '>=', now()->subDays(30))
                ->orderByDesc('view_count')
                ->orderByDesc('published_at')
                ->take(20)
                ->get();
        }

        if ($candidates->count() < 2) {
            return null;
        }

        // Utamakan 3 berita dari desa/sumber berbeda
        $selected = collect();
        $usedDesaKeys = [];
        foreach ($candidates as $item) {
            $key = $item->desa_id ? 'desa:'.$item->desa_id : 'kec:'.$item->id;
            if (! in_array($key, $usedDesaKeys, true)) {
                $selected->push($item);
                $usedDesaKeys[] = $key;
            }
            if ($selected->count() >= 3) {
                break;
            }
        }
        if ($selected->count() < 3) {
            foreach ($candidates as $item) {
                if (! $selected->contains('id', $item->id)) {
                    $selected->push($item);
                }
                if ($selected->count() >= 3) {
                    break;
                }
            }
        }

        $region = trim((string) (appProfile()?->region_name ?? '')) ?: 'Wilayah Setempat';
        $judul = "{$selected->count()} Kabar Utama {$region} Minggu Ini";

        $listHtml = '<ol>';
        $gallery = [];
        $summaryParts = [];

        foreach ($selected as $idx => $item) {
            $sumber = $item->desa ? 'Desa '.$item->desa->nama_desa : $region;
            $safeTitle = e((string) $item->judul);
            $safeSum = e(Str::limit(strip_tags((string) ($item->ringkasan ?: $item->konten)), 160));
            $listHtml .= "<li><strong>{$safeTitle}</strong> ({$sumber}) — {$safeSum}</li>";
            $summaryParts[] = ($idx + 1).'. '.$item->judul;

            $thumb = trim((string) ($item->thumbnail ?? ''));
            if ($thumb !== '' && ! str_starts_with($thumb, 'http') && ! str_contains($thumb, '..')) {
                $gallery[] = $thumb;
            }
        }
        $listHtml .= '</ol>';

        $ringkasan = Str::limit(implode(' | ', $summaryParts), 450, '');
        $konten = "<p>Rangkuman {$selected->count()} informasi utama dari {$region} dan desa binaan selama sepekan terakhir:</p>{$listHtml}<p>Simak berita selengkapnya di portal resmi {$region}.</p>";

        $generated = $this->copyService->generate([
            'judul' => $judul,
            'ringkasan' => $ringkasan,
            'konten' => $konten,
            'kategori' => 'Umum',
            'media_type' => 'carousel',
        ], allowAi: false);

        $captions = array_merge($generated, [
            '_campaign_type' => 'weekly_roundup',
            '_source_berita_ids' => $selected->pluck('id')->values()->all(),
        ]);

        return Berita::create([
            'judul' => $judul,
            'slug' => Str::slug($judul).'-'.now()->format('Ymd').'-'.Str::lower(Str::random(4)),
            'ringkasan' => $ringkasan,
            'konten' => $konten,
            'kategori' => 'Umum',
            'thumbnail' => $gallery[0] ?? null,
            'gallery_images' => array_slice(array_values(array_unique($gallery)), 0, 4),
            'social_captions' => $captions,
            'status' => 'draft',
            'author_id' => $authorId,
        ]);
    }
}
