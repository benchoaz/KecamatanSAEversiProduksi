<?php

namespace App\Console\Commands;

use App\Models\Berita;
use App\Models\Desa;
use App\Services\WhatsApp\AiManagerDispatcher;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ScrapeDesaNews extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scrape:desa-news';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scrape news from TataDesa APIs for registered villages';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting TataDesa News Aggregation...');

        $desas = Desa::whereNotNull('tatadesa_domain')
            ->where('tatadesa_domain', '!=', '')
            ->get();

        if ($desas->isEmpty()) {
            $this->warn('No villages found with a configured tatadesa_domain.');

            return;
        }

        foreach ($desas as $desa) {
            $domain = trim($desa->tatadesa_domain);

            // Clean up domain if user copy-pasted http
            $domain = preg_replace('#^https?://#', '', $domain);
            $domain = rtrim($domain, '/');

            $apiUrl = "https://{$domain}/api/v1/pub?status=PUBLISHED&type=NEWS&page=1&limit=12";
            $this->info("Fetching news from {$desa->nama_desa} ({$apiUrl})");

            try {
                $response = Http::timeout(10)->get($apiUrl);

                if (! $response->successful()) {
                    $this->error("Failed to fetch from {$domain}. Status: ".$response->status());

                    continue;
                }

                $json = $response->json();

                // Determine format (sometimes wrapped in data.data, sometimes just data)
                $articles = [];
                if (isset($json['data']['data']) && is_array($json['data']['data'])) {
                    $articles = $json['data']['data'];
                } elseif (isset($json['data']) && is_array($json['data'])) {
                    $articles = $json['data'];
                }

                if (empty($articles)) {
                    $this->warn("No articles found for {$desa->nama_desa}");

                    continue;
                }

                $count = 0;
                foreach ($articles as $item) {
                    if (empty($item['id'])) {
                        continue;
                    }

                    // Thumbnail extraction logic (TataDesa v1 uses featuredImage)
                    $thumbnailUrl = null;
                    if (! empty($item['featuredImage']) && is_string($item['featuredImage'])) {
                        $thumbnailUrl = $item['featuredImage'];
                    } elseif (! empty($item['thumbnail']) && is_string($item['thumbnail'])) {
                        $thumbnailUrl = $item['thumbnail'];
                    } elseif (! empty($item['media'])) {
                        $media = is_string($item['media']) ? json_decode($item['media'], true) : $item['media'];
                        if (is_array($media) && isset($media[0]['url']) && is_string($media[0]['url'])) {
                            $thumbnailUrl = $media[0]['url'];
                        }
                    }

                    // Fallback: extract first <img> from article HTML content if featuredImage is empty
                    if (empty($thumbnailUrl) && ! empty($item['content']) && is_string($item['content'])) {
                        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $item['content'], $imgMatch)) {
                            $thumbnailUrl = $imgMatch[1];
                        }
                    }

                    // Skip Tatadesa default demo/seed template articles
                    $titleCheck = strtolower(trim($item['title'] ?? ''));
                    $demoTitles = [
                        'pengumuman penerimaan bantuan sosial',
                        'peresmian jalan desa yang baru dibangun',
                        'hasil musyawarah desa tentang rencana pembangunan 2026',
                        'kegiatan posyandu bulan juni 2025',
                        'tentang kami',
                    ];
                    if (
                        in_array($titleCheck, $demoTitles, true)
                        || ($thumbnailUrl && str_contains($thumbnailUrl, '/images/demo/'))
                    ) {
                        continue;
                    }

                    // Prevent duplicates (and backfill missing thumbnails on existing scraped articles)
                    $existing = Berita::where('external_id', $item['id'])->first();
                    if ($existing) {
                        if (empty($existing->thumbnail) && ! empty($thumbnailUrl)) {
                            $existing->update(['thumbnail' => $thumbnailUrl]);
                        }

                        continue;
                    }

                    // Extract logic securely and guarantee unique slug
                    $title = $item['title'] ?? 'Berita Desa';
                    $baseSlug = Str::limit(Str::slug($desa->nama_desa).'-'.($item['slug'] ?? Str::slug($title)), 140, '');
                    $slug = $baseSlug;
                    $attempt = 1;
                    while (Berita::where('slug', $slug)->exists()) {
                        $slug = Str::limit($baseSlug, 140, '').'-'.($attempt === 1 ? Str::lower(Str::random(5)) : $attempt);
                        $attempt++;
                    }

                    // Save directly as external URL to save filesystem space
                    $ringkasan = $item['summary']
                        ?? $item['excerpt']
                        ?? $item['shortDescription']
                        ?? Str::limit(strip_tags($item['content'] ?? ''), 150);
                    $konten = $item['content'] ?? $ringkasan;

                    // Create clickbait headline
                    $clickbait_words = ['TERKINI', 'BARU', 'INFO DESA', 'KABAR DESA'];
                    $clickbait = $clickbait_words[array_rand($clickbait_words)].': '.Str::limit($title, 50);

                    $pubDate = $item['publishedAt'] ?? $item['createdAt'] ?? null;

                    $berita = Berita::create([
                        'desa_id' => $desa->id,
                        'scope' => 'desa',
                        'source_type' => 'scraped',
                        'external_id' => $item['id'],
                        'external_url' => "https://{$domain}/news/".($item['slug'] ?? ''),
                        'external_source' => 'Website Desa '.$desa->nama_desa,
                        'judul' => $title,
                        'slug' => $slug,
                        'ringkasan' => $ringkasan,
                        'konten' => $konten,
                        'kategori' => 'Berita Desa',
                        'thumbnail' => $thumbnailUrl, // Use external asset link
                        'status' => 'published',
                        'view_count' => 0,
                        'author_id' => 1, // System admin
                        'published_at' => ! empty($pubDate) ? Carbon::parse($pubDate) : now(),
                        'clickbait_headline' => $clickbait,
                        'priority_level' => 3,
                    ]);
                    if ($berita->status === 'draft') {
                        try {
                            app(AiManagerDispatcher::class)->dispatchBeritaCard($berita);
                        } catch (\Throwable) {
                        }
                    }
                    $count++;
                }

                $this->info("Successfully imported {$count} new articles for {$desa->nama_desa}.");

            } catch (\Exception $e) {
                $this->error("Exception for {$domain}: ".$e->getMessage());
                Log::error("ScrapeDesaNews Error [{$domain}]: ".$e->getMessage());
            }
        }

        $this->info('TataDesa News Aggregation Completed!');
    }
}
