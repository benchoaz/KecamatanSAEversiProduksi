<?php

namespace App\Services\News\Publishers;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Services\News\Publishers\Contracts\NewsPublisherInterface;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Adapter publikasi untuk CMS Custom berbasis Laravel dengan autentikasi session login + CSRF _token.
 * Diverifikasi terhadap https://besuk.probolinggokab.go.id (/cms/login, /cms/berita-create, /cms/berita-store).
 */
class LaravelCmsSessionPublisher implements NewsPublisherInterface
{
    public function testConnection(NewsDistributionTarget $target): array
    {
        try {
            $session = $this->authenticate($target);
            if (! $session['success']) {
                return [
                    'success' => false,
                    'message' => $session['message'],
                ];
            }

            $createUrl = $this->buildUrl($target->base_url, $target->create_path ?: '/cms/berita-create');
            $createResp = $this->makeClient($session['jar'], $target)->get($createUrl);

            if (! $createResp->successful()) {
                return [
                    'success' => false,
                    'message' => "Login berhasil, tetapi halaman form tambah berita ({$createUrl}) mengembalikan HTTP {$createResp->status()}.",
                ];
            }

            $html = $createResp->body();
            if ($this->looksLikeLoginPage($html, (string) $createResp->effectiveUri())) {
                return [
                    'success' => false,
                    'message' => 'Sesi login ditolak saat membuka halaman tambah berita. Periksa kembali Email & Kata Sandi CMS.',
                ];
            }

            $categories = $this->extractCategories($html);
            $contentField = $this->extractTextareaName($html);
            $csrf = $this->extractCsrfToken($html);

            if (! $csrf) {
                return [
                    'success' => false,
                    'message' => 'Halaman form tambah berita terbuka, tetapi CSRF _token tidak ditemukan.',
                ];
            }

            $catCount = count($categories);

            return [
                'success' => true,
                'message' => "Login CMS berhasil. Ditemukan {$catCount} kategori dan field konten `{$contentField}`.",
                'categories' => $categories,
                'meta' => [
                    'detected_content_field' => $contentField,
                    'create_url' => $createUrl,
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal terhubung ke CMS: '.$e->getMessage(),
            ];
        }
    }

    public function publish(Berita $berita, NewsDistributionTarget $target, array $options = []): array
    {
        try {
            $session = $this->authenticate($target);
            if (! $session['success']) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => $session['message'],
                ];
            }

            $jar = $session['jar'];
            $createUrl = $this->buildUrl($target->base_url, $target->create_path ?: '/cms/berita-create');
            $storeUrl = $this->buildUrl($target->base_url, $target->store_path ?: '/cms/berita-store');

            $createResp = $this->makeClient($jar, $target)->get($createUrl);
            if (! $createResp->successful()) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => "Gagal membuka form tambah berita ({$createUrl}): HTTP {$createResp->status()}.",
                ];
            }

            $formHtml = $createResp->body();
            $csrf = $this->extractCsrfToken($formHtml);
            if (! $csrf) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => 'CSRF _token tidak ditemukan di halaman form tambah berita CMS.',
                ];
            }

            $config = is_array($target->default_config) ? $target->default_config : [];
            $titleField = $config['title_field'] ?? 'title';
            $categoryField = $config['category_field'] ?? 'category_id';
            $contentField = $config['content_field'] ?? $this->extractTextareaName($formHtml);
            $imageField = $config['image_field'] ?? 'image';
            $actionField = $config['action_field'] ?? 'action';
            $actionValue = $options['cms_action'] ?? ($config['default_action'] ?? 'publish');

            $categoryId = $options['category_id']
                ?? $this->resolveCategoryId($berita->kategori, $target, $formHtml);

            $client = $this->makeClient($jar, $target)
                ->withHeaders(['Referer' => $createUrl]);

            // Attach thumbnail jika ada di storage public
            $hasAttachedFile = false;
            if (! empty($berita->thumbnail) && ! Str::startsWith($berita->thumbnail, ['http://', 'https://'])) {
                if (Storage::disk('public')->exists($berita->thumbnail)) {
                    $fileContents = Storage::disk('public')->get($berita->thumbnail);
                    $fileName = basename($berita->thumbnail);
                    $client = $client->attach($imageField, $fileContents, $fileName);
                    $hasAttachedFile = true;
                }
            }

            if (! $hasAttachedFile) {
                $client = $client->asForm();
            }

            $multipartPayload = [
                '_token' => $csrf,
                $titleField => $berita->judul,
                $contentField => $berita->konten,
                $actionField => $actionValue,
            ];

            if (! empty($categoryId)) {
                $multipartPayload[$categoryField] = $categoryId;
            }

            $storeResp = $client->post($storeUrl, $multipartPayload);
            $finalUrl = (string) $storeResp->effectiveUri();
            $body = $storeResp->body();

            if ($storeResp->status() >= 400) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'response_excerpt' => mb_substr(strip_tags($body), 0, 400),
                    'error_message' => "CMS menolak publikasi dengan HTTP {$storeResp->status()}.",
                ];
            }

            if ($this->looksLikeLoginPage($body, $finalUrl)) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => 'Sesi login CMS berakhir saat mengirim berita.',
                ];
            }

            // Deteksi error validasi Laravel jika dikembalikan kembali ke halaman create dengan alert-danger
            if (Str::contains($finalUrl, 'berita-create') && preg_match('/alert-danger|invalid-feedback|is-invalid/i', $body)) {
                $errExcerpt = $this->extractValidationError($body);

                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'response_excerpt' => $errExcerpt,
                    'error_message' => 'Validasi form CMS gagal: '.($errExcerpt ?: 'Periksa field kategori/konten.'),
                ];
            }

            return [
                'success' => true,
                'status' => NewsDistributionLog::STATUS_PUBLISHED,
                'remote_url' => $finalUrl ?: $this->buildUrl($target->base_url, '/cms/berita'),
                'response_excerpt' => "Berhasil dikirim ({$actionValue}) ke {$storeUrl} (HTTP {$storeResp->status()}).",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Error koneksi CMS Laravel: '.$e->getMessage(),
            ];
        }
    }

    protected function authenticate(NewsDistributionTarget $target): array
    {
        $creds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
        $email = trim((string) ($creds['email'] ?? ''));
        $password = (string) ($creds['password'] ?? '');

        if ($email === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'Email atau Kata Sandi login CMS belum diisi pada Pengaturan Target Website.',
            ];
        }

        $jar = new CookieJar();
        $loginUrl = $this->buildUrl($target->base_url, $target->login_path ?: '/cms/login');

        $getLogin = $this->makeClient($jar, $target)->get($loginUrl);
        if (! $getLogin->successful()) {
            return [
                'success' => false,
                'message' => "Tidak dapat membuka halaman login ({$loginUrl}): HTTP {$getLogin->status()}.",
            ];
        }

        $loginHtml = $getLogin->body();
        if (preg_match('/g-recaptcha|cf-turnstile|h-captcha/i', $loginHtml)) {
            return [
                'success' => false,
                'message' => 'Halaman login CMS sekarang memasang CAPTCHA. Gunakan mode Manual Handoff atau ajukan REST API resmi.',
            ];
        }

        $csrf = $this->extractCsrfToken($loginHtml);
        if (! $csrf) {
            return [
                'success' => false,
                'message' => 'Token CSRF (_token) tidak ditemukan di halaman login CMS.',
            ];
        }

        $postLogin = $this->makeClient($jar, $target)
            ->withHeaders(['Referer' => $loginUrl])
            ->asForm()
            ->post($loginUrl, [
                '_token' => $csrf,
                'email' => $email,
                'password' => $password,
            ]);

        $effectiveUrl = (string) $postLogin->effectiveUri();
        $postBody = $postLogin->body();

        if ($postLogin->status() >= 400 || $this->looksLikeLoginPage($postBody, $effectiveUrl)) {
            return [
                'success' => false,
                'message' => 'Login CMS gagal. Pastikan Email dan Kata Sandi yang dimasukkan benar.',
            ];
        }

        return [
            'success' => true,
            'jar' => $jar,
        ];
    }

    protected function makeClient(CookieJar $jar, NewsDistributionTarget $target)
    {
        $config = is_array($target->default_config) ? $target->default_config : [];
        $verifySsl = array_key_exists('verify_ssl', $config) ? (bool) $config['verify_ssl'] : true;

        return Http::timeout(25)
            ->connectTimeout(8)
            ->withOptions([
                'cookies' => $jar,
                'verify' => $verifySsl,
                'allow_redirects' => ['max' => 5, 'track_redirects' => true],
            ])
            ->withHeaders([
                'User-Agent' => 'KecamatanSAE-NewsPublisher/1.0',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ]);
    }

    protected function buildUrl(string $baseUrl, string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }

    protected function extractCsrfToken(string $html): ?string
    {
        if (preg_match('/<input[^>]+name=["\']_token["\'][^>]+value=["\']([^"\']+)["\']/i', $html, $m)) {
            return $m[1];
        }
        if (preg_match('/<input[^>]+value=["\']([^"\']+)["\'][^>]+name=["\']_token["\']/i', $html, $m)) {
            return $m[1];
        }
        if (preg_match('/<meta[^>]+name=["\']csrf-token["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function extractTextareaName(string $html): string
    {
        if (preg_match('/<textarea[^>]+name=["\']([^"\']+)["\']/i', $html, $m)) {
            return $m[1];
        }

        return 'description';
    }

    protected function extractCategories(string $html): array
    {
        $categories = [];
        if (preg_match('/<select[^>]+name=["\']category_id["\'][^>]*>(.*?)<\/select>/is', $html, $selectMatch)) {
            if (preg_match_all('/<option[^>]+value=["\']([^"\']+)["\'][^>]*>(.*?)<\/option>/is', $selectMatch[1], $matches, PREG_SET_ORDER)) {
                foreach ($matches as $opt) {
                    $id = trim($opt[1]);
                    $name = trim(html_entity_decode(strip_tags($opt[2])));
                    if ($id !== '') {
                        $categories[] = ['id' => $id, 'name' => $name];
                    }
                }
            }
        }

        return $categories;
    }

    protected function resolveCategoryId(?string $localCategory, NewsDistributionTarget $target, string $formHtml): ?string
    {
        $config = is_array($target->default_config) ? $target->default_config : [];
        if (! empty($config['default_category_id'])) {
            return (string) $config['default_category_id'];
        }

        $categories = $this->extractCategories($formHtml);
        if (empty($categories)) {
            $categories = is_array($target->cached_categories) ? $target->cached_categories : [];
        }

        if (empty($categories)) {
            return null;
        }

        $needle = strtolower(trim((string) $localCategory));
        foreach ($categories as $cat) {
            if ($needle !== '' && Str::contains(strtolower($cat['name'] ?? ''), $needle)) {
                return (string) $cat['id'];
            }
        }

        // Default: pilih kategori yang mengandung "KEGIATAN" atau kategori pertama
        foreach ($categories as $cat) {
            if (Str::contains(strtolower($cat['name'] ?? ''), 'kegiatan')) {
                return (string) $cat['id'];
            }
        }

        return (string) $categories[0]['id'];
    }

    protected function looksLikeLoginPage(string $html, string $effectiveUrl): bool
    {
        if (Str::contains(strtolower($effectiveUrl), '/login')) {
            return true;
        }

        return (bool) preg_match('/<form[^>]+action=["\'][^"\']*\/login["\']/i', $html);
    }

    protected function extractValidationError(string $html): string
    {
        if (preg_match('/<div[^>]+class=["\'][^"\']*alert-danger[^"\']*["\'][^>]*>(.*?)<\/div>/is', $html, $m)) {
            return trim(preg_replace('/\s+/', ' ', strip_tags($m[1])) ?? '');
        }

        return '';
    }
}
