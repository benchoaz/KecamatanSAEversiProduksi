<?php

namespace App\Services\News\Publishers;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Services\Media\NewsImageCompressor;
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

                    // Kompres otomatis sebelum dikirim ke portal: maks 1600 px & < 1 MB
                    $compressed = app(NewsImageCompressor::class)->compress($fileContents);
                    if ($compressed) {
                        $fileContents = $compressed['content'];
                        $fileName = pathinfo($fileName, PATHINFO_FILENAME).'.'.$compressed['extension'];
                    }
                    $client = $client->attach($imageField, $fileContents, $fileName);
                    $hasAttachedFile = true;
                }
            }

            if (! $hasAttachedFile) {
                $client = $client->asForm();
            }

            // Sertakan hidden input lain dari form portal (selain _token) agar field wajib tersembunyi tidak hilang.
            $multipartPayload = $this->extractHiddenFields($formHtml);
            $multipartPayload['_token'] = $csrf;
            $multipartPayload[$titleField] = $berita->judul;
            $multipartPayload[$contentField] = $berita->konten;
            $multipartPayload[$actionField] = $actionValue;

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

            // Deteksi error validasi: server dikembalikan ke halaman create, atau halaman memuat elemen error (bukan sekadar CSS/JS).
            $createPathNeedle = trim((string) ($target->create_path ?: '/cms/berita-create'), '/');
            $redirectedBack = Str::contains($finalUrl, $createPathNeedle) && ! Str::contains($finalUrl, '/store');
            $errExcerpt = $this->extractValidationError($body);

            if ($errExcerpt !== '' || $redirectedBack) {
                $sent = implode(', ', array_keys($multipartPayload));
                $imgInfo = $hasAttachedFile ? 'foto terlampir' : 'tanpa foto';

                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'response_excerpt' => $errExcerpt ?: mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($this->stripScriptsAndStyles($body))) ?? ''), 0, 400),
                    'error_message' => 'Validasi form CMS gagal: '.($errExcerpt ?: 'portal tidak menyebut field penyebab')
                        ." [field terkirim: {$sent}; kategori: ".($categoryId ?: 'kosong')."; {$imgInfo}]",
                ];
            }

            $remoteUrl = $this->resolvePublishedUrl(
                $body,
                $finalUrl,
                $berita,
                $target,
                (string) $actionValue,
                $config
            );

            return [
                'success' => true,
                'status' => NewsDistributionLog::STATUS_PUBLISHED,
                'remote_url' => $remoteUrl,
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

        $jar = new CookieJar;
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
                'force_ip_resolve' => 'v4',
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
        if (! preg_match_all('/<textarea[^>]+name=["\']([^"\']+)["\']/i', $html, $all) || empty($all[1])) {
            return 'description';
        }

        $names = $all[1];

        // Prioritaskan textarea yang namanya menunjukkan isi berita, bukan ringkasan/meta.
        foreach (['content', 'isi', 'konten', 'body', 'description', 'text', 'editor'] as $preferred) {
            foreach ($names as $name) {
                if (strtolower($name) === $preferred || Str::contains(strtolower($name), $preferred)) {
                    if (! Str::contains(strtolower($name), ['meta', 'excerpt', 'ringkas', 'summary', 'seo'])) {
                        return $name;
                    }
                }
            }
        }

        // Fallback: textarea terakhir (biasanya editor utama; yang pertama sering ringkasan).
        return end($names);
    }

    /**
     * Ambil hidden input statis dari form (selain _token/_method) agar field wajib tersembunyi ikut terkirim.
     */
    protected function extractHiddenFields(string $html): array
    {
        $fields = [];
        if (preg_match_all('/<input[^>]*type=["\']hidden["\'][^>]*>/i', $html, $inputs)) {
            foreach ($inputs[0] as $tag) {
                if (preg_match('/name=["\']([^"\']+)["\']/i', $tag, $n)
                    && preg_match('/value=["\']([^"\']*)["\']/i', $tag, $v)
                    && ! in_array($n[1], ['_token', '_method'], true)
                    && ! Str::endsWith($n[1], '[]')) {
                    $fields[$n[1]] = html_entity_decode($v[1]);
                }
            }
        }

        return $fields;
    }

    protected function stripScriptsAndStyles(string $html): string
    {
        return preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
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

    /**
     * Kumpulkan pesan error validasi asli dari portal (alert, daftar error, invalid-feedback, text-danger).
     * Hanya membaca elemen nyata (script/style dibuang) agar CSS/JS tidak memicu false-positive.
     */
    protected function extractValidationError(string $html): string
    {
        $html = $this->stripScriptsAndStyles($html);
        $messages = [];

        $patterns = [
            '/<div[^>]+class=["\'][^"\']*alert-danger[^"\']*["\'][^>]*>(.*?)<\/div>/is',
            '/<(?:div|span|small|p)[^>]+class=["\'][^"\']*invalid-feedback[^"\']*["\'][^>]*>(.*?)<\/(?:div|span|small|p)>/is',
            '/<(?:div|span|small|p)[^>]+class=["\'][^"\']*text-danger[^"\']*["\'][^>]*>(.*?)<\/(?:div|span|small|p)>/is',
            '/<(?:div|span)[^>]+class=["\'][^"\']*(?:error|help-block)[^"\']*["\'][^>]*>(.*?)<\/(?:div|span)>/is',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $html, $matches)) {
                foreach ($matches[1] as $chunk) {
                    $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($chunk))) ?? '');
                    if (mb_strlen($text) > 2 && ! in_array($text, $messages, true)) {
                        $messages[] = $text;
                    }
                }
            }
        }

        return mb_substr(implode(' | ', $messages), 0, 500);
    }

    /**
     * Tentukan URL publik berita setelah submit CMS sukses.
     * CMS Laravel umumnya redirect ke halaman index admin (/cms/berita), bukan ke URL publik (/berita/{slug}).
     */
    protected function resolvePublishedUrl(
        string $body,
        string $finalUrl,
        Berita $berita,
        NewsDistributionTarget $target,
        string $actionValue,
        array $config = []
    ): string {
        $fallbackUrl = $finalUrl ?: $this->buildUrl($target->base_url, '/cms/berita');

        if (strtolower(trim($actionValue)) === 'draft') {
            return $fallbackUrl;
        }

        $publicPathPrefix = '/'.trim((string) ($config['public_path_prefix'] ?? 'berita'), '/');
        $expectedSlug = Str::slug((string) $berita->judul);

        if ($expectedSlug !== '') {
            $extracted = $this->extractPublicArticleUrlFromHtml($body, $target->base_url, $publicPathPrefix, $expectedSlug);
            if ($extracted !== null) {
                return $extracted;
            }
        }

        if ($finalUrl !== '' && ! $this->isCmsAdminUrl($finalUrl, $target)) {
            return $finalUrl;
        }

        if ($expectedSlug !== '') {
            return $this->buildUrl($target->base_url, "{$publicPathPrefix}/{$expectedSlug}");
        }

        return $fallbackUrl;
    }

    protected function extractPublicArticleUrlFromHtml(
        string $html,
        string $baseUrl,
        string $publicPathPrefix,
        string $expectedSlug
    ): ?string {
        if ($html === '' || $expectedSlug === '') {
            return null;
        }

        $targetHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        if (! preg_match_all('/href=["\']([^"\']+)["\']/i', $html, $matches)) {
            return null;
        }

        $normalizedPrefix = strtolower(rtrim($publicPathPrefix, '/')).'/';
        $normalizedSlug = strtolower($expectedSlug);

        foreach ($matches[1] as $rawHref) {
            $href = trim(html_entity_decode($rawHref));
            if ($href === '' || Str::startsWith($href, ['#', 'javascript:', 'mailto:', 'tel:'])) {
                continue;
            }

            $candidate = Str::startsWith($href, ['http://', 'https://'])
                ? $href
                : $this->buildUrl($baseUrl, $href);

            $host = strtolower((string) parse_url($candidate, PHP_URL_HOST));
            if ($targetHost !== '' && $host !== $targetHost) {
                continue;
            }

            $path = strtolower((string) parse_url($candidate, PHP_URL_PATH));
            if (Str::startsWith($path, '/cms/') || $path === '/cms') {
                continue;
            }

            if (Str::startsWith($path, $normalizedPrefix)) {
                $slugSegment = trim(substr($path, strlen($normalizedPrefix)), '/');
                if ($slugSegment === $normalizedSlug || Str::startsWith($slugSegment, $normalizedSlug.'-')) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    protected function isCmsAdminUrl(string $url, NewsDistributionTarget $target): bool
    {
        $path = '/'.trim(strtolower((string) parse_url($url, PHP_URL_PATH)), '/');
        if ($path === '/cms' || Str::startsWith($path, '/cms/')) {
            return true;
        }

        foreach ([$target->login_path, $target->create_path, $target->store_path] as $cmsPath) {
            $normalized = '/'.trim(strtolower((string) $cmsPath), '/');
            if ($normalized !== '/' && $path === $normalized) {
                return true;
            }
        }

        return false;
    }
}
