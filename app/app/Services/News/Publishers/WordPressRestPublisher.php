<?php

namespace App\Services\News\Publishers;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Services\News\Publishers\Contracts\NewsPublisherInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adapter publikasi untuk website WordPress via WP REST API (/wp-json/wp/v2/posts) + Application Password.
 */
class WordPressRestPublisher implements NewsPublisherInterface
{
    public function testConnection(NewsDistributionTarget $target): array
    {
        try {
            $creds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
            $username = trim((string) ($creds['username'] ?? $creds['email'] ?? ''));
            $appPassword = (string) ($creds['password'] ?? '');

            if ($username === '' || $appPassword === '') {
                return [
                    'success' => false,
                    'message' => 'Username dan Application Password WordPress belum diisi.',
                ];
            }

            $base = rtrim($target->base_url, '/');
            $meResp = Http::timeout(15)
                ->withBasicAuth($username, $appPassword)
                ->get("{$base}/wp-json/wp/v2/users/me");

            if (! $meResp->successful()) {
                return [
                    'success' => false,
                    'message' => "Autentikasi WordPress gagal (HTTP {$meResp->status()}). Pastikan REST API aktif dan Application Password valid.",
                ];
            }

            $categories = [];
            $catResp = Http::timeout(15)
                ->withBasicAuth($username, $appPassword)
                ->get("{$base}/wp-json/wp/v2/categories", ['per_page' => 50]);

            if ($catResp->successful() && is_array($catResp->json())) {
                foreach ($catResp->json() as $cat) {
                    if (! empty($cat['id']) && ! empty($cat['name'])) {
                        $categories[] = ['id' => (string) $cat['id'], 'name' => (string) $cat['name']];
                    }
                }
            }

            $name = $meResp->json('name') ?? $username;

            return [
                'success' => true,
                'message' => "Terhubung ke WordPress sebagai {$name}. Ditemukan ".count($categories).' kategori.',
                'categories' => $categories,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal terhubung ke WordPress REST API: '.$e->getMessage(),
            ];
        }
    }

    public function publish(Berita $berita, NewsDistributionTarget $target, array $options = []): array
    {
        try {
            $creds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
            $username = trim((string) ($creds['username'] ?? $creds['email'] ?? ''));
            $appPassword = (string) ($creds['password'] ?? '');

            if ($username === '' || $appPassword === '') {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => 'Kredensial WordPress belum dikonfigurasi.',
                ];
            }

            $base = rtrim($target->base_url, '/');
            $featuredMediaId = null;

            if (! empty($berita->thumbnail) && ! Str::startsWith($berita->thumbnail, ['http://', 'https://'])) {
                if (Storage::disk('public')->exists($berita->thumbnail)) {
                    $fileContents = Storage::disk('public')->get($berita->thumbnail);
                    $fileName = basename($berita->thumbnail);
                    $mediaResp = Http::timeout(25)
                        ->withBasicAuth($username, $appPassword)
                        ->attach('file', $fileContents, $fileName)
                        ->post("{$base}/wp-json/wp/v2/media");

                    if ($mediaResp->successful()) {
                        $featuredMediaId = $mediaResp->json('id');
                    }
                }
            }

            $config = is_array($target->default_config) ? $target->default_config : [];
            $wpStatus = $options['cms_action'] ?? ($config['default_action'] ?? 'publish');

            $payload = [
                'title' => $berita->judul,
                'content' => $berita->konten,
                'excerpt' => (string) ($berita->ringkasan ?? ''),
                'status' => $wpStatus === 'draft' ? 'draft' : 'publish',
            ];

            if ($featuredMediaId) {
                $payload['featured_media'] = $featuredMediaId;
            }

            $categoryId = $options['category_id'] ?? ($config['default_category_id'] ?? null);
            if (! empty($categoryId)) {
                $payload['categories'] = [(int) $categoryId];
            }

            $resp = Http::timeout(25)
                ->withBasicAuth($username, $appPassword)
                ->post("{$base}/wp-json/wp/v2/posts", $payload);

            if (! $resp->successful()) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'response_excerpt' => mb_substr($resp->body(), 0, 400),
                    'error_message' => "WordPress menolak publikasi (HTTP {$resp->status()}).",
                ];
            }

            return [
                'success' => true,
                'status' => NewsDistributionLog::STATUS_PUBLISHED,
                'remote_post_id' => (string) ($resp->json('id') ?? ''),
                'remote_url' => (string) ($resp->json('link') ?? ''),
                'response_excerpt' => 'Terbit di WordPress (ID: '.($resp->json('id') ?? '-').').',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Error WordPress REST API: '.$e->getMessage(),
            ];
        }
    }
}
