<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use App\Models\NewsDistributionTarget;
use App\Services\News\NewsDistributionOrchestrator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NewsTargetController extends Controller
{
    public function index()
    {
        $this->authorizeAdmin();

        $targets = NewsDistributionTarget::orderByDesc('is_default_selected')
            ->orderBy('name')
            ->get();

        $adapterOptions = NewsDistributionTarget::adapterOptions();

        return view('kecamatan.berita.targets.index', compact('targets', 'adapterOptions'));
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'adapter_type' => 'required|in:laravel_cms_session,wordpress_rest,custom_webhook,manual_handoff',
            'base_url' => 'required|url|max:255',
            'login_path' => 'nullable|string|max:150',
            'create_path' => 'nullable|string|max:150',
            'store_path' => 'nullable|string|max:150',
            'cred_email' => 'nullable|string|max:150',
            'cred_password' => 'nullable|string|max:255',
            'cred_token' => 'nullable|string|max:500',
            'cred_hmac_secret' => 'nullable|string|max:255',
            'default_action' => 'nullable|in:publish,draft',
            'default_category_id' => 'nullable|string|max:120',
            'verify_ssl' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'is_default_selected' => 'nullable|boolean',
        ]);

        if (! $this->isSafePublicUrl($validated['base_url'])) {
            return back()->withErrors(['base_url' => 'URL target harus berupa domain publik HTTP/HTTPS (alamat lokal/IP privat diblokir demi keamanan).'])->withInput();
        }

        $credentials = $this->buildCredentialsArray($request);

        NewsDistributionTarget::create([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(4)),
            'adapter_type' => $validated['adapter_type'],
            'base_url' => rtrim($validated['base_url'], '/'),
            'login_path' => ($validated['login_path'] ?? null) ?: ($validated['adapter_type'] === 'laravel_cms_session' ? '/cms/login' : null),
            'create_path' => ($validated['create_path'] ?? null) ?: ($validated['adapter_type'] === 'laravel_cms_session' ? '/cms/berita-create' : null),
            'store_path' => ($validated['store_path'] ?? null) ?: ($validated['adapter_type'] === 'laravel_cms_session' ? '/cms/berita-store' : null),
            'auth_type' => $this->resolveAuthType($validated['adapter_type']),
            'credentials_encrypted' => $credentials,
            'default_config' => [
                'default_action' => $validated['default_action'] ?? 'publish',
                'default_category_id' => $validated['default_category_id'] ?? null,
                'verify_ssl' => $request->boolean('verify_ssl', true),
            ],
            'is_active' => $request->boolean('is_active', true),
            'is_default_selected' => $request->boolean('is_default_selected', false),
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('kecamatan.berita.targets.index')
            ->with('success', 'Target website berhasil ditambahkan. Kredensial disimpan dalam bentuk terenkripsi.');
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAdmin();

        $target = NewsDistributionTarget::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'adapter_type' => 'required|in:laravel_cms_session,wordpress_rest,custom_webhook,manual_handoff',
            'base_url' => 'required|url|max:255',
            'login_path' => 'nullable|string|max:150',
            'create_path' => 'nullable|string|max:150',
            'store_path' => 'nullable|string|max:150',
            'cred_email' => 'nullable|string|max:150',
            'cred_password' => 'nullable|string|max:255',
            'cred_token' => 'nullable|string|max:500',
            'cred_hmac_secret' => 'nullable|string|max:255',
            'default_action' => 'nullable|in:publish,draft',
            'default_category_id' => 'nullable|string|max:120',
            'verify_ssl' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'is_default_selected' => 'nullable|boolean',
        ]);

        if (! $this->isSafePublicUrl($validated['base_url'])) {
            return back()->withErrors(['base_url' => 'URL target harus berupa domain publik HTTP/HTTPS (alamat lokal/IP privat diblokir demi keamanan).'])->withInput();
        }

        $existingCreds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
        $newCreds = $this->buildCredentialsArray($request, $existingCreds);

        $existingConfig = is_array($target->default_config) ? $target->default_config : [];
        $existingConfig['default_action'] = $validated['default_action'] ?? ($existingConfig['default_action'] ?? 'publish');
        $existingConfig['default_category_id'] = $validated['default_category_id'] ?? null;
        $existingConfig['verify_ssl'] = $request->boolean('verify_ssl', true);

        $target->update([
            'name' => $validated['name'],
            'adapter_type' => $validated['adapter_type'],
            'base_url' => rtrim($validated['base_url'], '/'),
            'login_path' => $validated['login_path'] ?? null,
            'create_path' => $validated['create_path'] ?? null,
            'store_path' => $validated['store_path'] ?? null,
            'auth_type' => $this->resolveAuthType($validated['adapter_type']),
            'credentials_encrypted' => $newCreds,
            'default_config' => $existingConfig,
            'is_active' => $request->boolean('is_active', false),
            'is_default_selected' => $request->boolean('is_default_selected', false),
        ]);

        return redirect()->route('kecamatan.berita.targets.index')
            ->with('success', "Target website \"{$target->name}\" berhasil diperbarui.");
    }

    public function destroy($id)
    {
        $this->authorizeAdmin();

        $target = NewsDistributionTarget::findOrFail($id);
        $name = $target->name;
        $target->delete();

        return redirect()->route('kecamatan.berita.targets.index')
            ->with('success', "Target website \"{$name}\" berhasil dihapus.");
    }

    public function testConnection($id, NewsDistributionOrchestrator $orchestrator)
    {
        $this->authorizeAdmin();

        $target = NewsDistributionTarget::findOrFail($id);

        if (! $this->isSafePublicUrl($target->base_url)) {
            return back()->with('error', 'URL target diblokir karena mengarah ke alamat lokal/IP privat.');
        }

        if ($target->adapter_type === NewsDistributionTarget::ADAPTER_MANUAL_HANDOFF) {
            $target->update([
                'last_health_check_at' => now(),
                'last_health_status' => 'ok',
                'last_health_message' => 'Mode Manual Handoff aktif (tidak memerlukan koneksi API).',
            ]);

            return back()->with('success', 'Mode Manual Handoff siap digunakan.');
        }

        $publisher = $orchestrator->resolvePublisher($target);
        if (! $publisher) {
            return back()->with('error', "Adapter {$target->adapter_type} tidak ditemukan.");
        }

        $result = $publisher->testConnection($target);
        $ok = (bool) ($result['success'] ?? false);

        $updateData = [
            'last_health_check_at' => now(),
            'last_health_status' => $ok ? 'ok' : 'failed',
            'last_health_message' => $result['message'] ?? ($ok ? 'Koneksi berhasil.' : 'Koneksi gagal.'),
        ];

        if ($ok && ! empty($result['categories'])) {
            $updateData['cached_categories'] = $result['categories'];
        }

        if ($ok && ! empty($result['meta']['detected_content_field'])) {
            $cfg = is_array($target->default_config) ? $target->default_config : [];
            $cfg['content_field'] = $result['meta']['detected_content_field'];
            $updateData['default_config'] = $cfg;
        }

        $target->update($updateData);

        return back()->with($ok ? 'success' : 'error', $updateData['last_health_message']);
    }

    protected function buildCredentialsArray(Request $request, array $existing = []): array
    {
        $creds = $existing;

        if ($request->filled('cred_email')) {
            $creds['email'] = trim((string) $request->input('cred_email'));
            $creds['username'] = $creds['email'];
        }

        if ($request->filled('cred_password')) {
            $creds['password'] = (string) $request->input('cred_password');
        }

        if ($request->filled('cred_token')) {
            $creds['token'] = trim((string) $request->input('cred_token'));
        }

        if ($request->filled('cred_hmac_secret')) {
            $creds['hmac_secret'] = trim((string) $request->input('cred_hmac_secret'));
        }

        return $creds;
    }

    protected function resolveAuthType(string $adapterType): string
    {
        return match ($adapterType) {
            NewsDistributionTarget::ADAPTER_LARAVEL_CMS_SESSION => 'session_login',
            NewsDistributionTarget::ADAPTER_WORDPRESS_REST => 'basic_app_password',
            NewsDistributionTarget::ADAPTER_CUSTOM_WEBHOOK => 'bearer_hmac',
            default => 'none',
        };
    }

    /**
     * Hanya Super Admin yang berwenang mengelola kredensial login website eksternal.
     */
    protected function authorizeAdmin(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin yang berwenang mengelola Target Website & Kredensial.');
        }
    }

    /**
     * Perlindungan SSRF: tolak localhost, host internal Docker, dan IP privat/reserved.
     */
    protected function isSafePublicUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || ! str_contains($host, '.')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        $ips = @gethostbynamel($host);
        if (is_array($ips) && ! empty($ips)) {
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return false;
                }
            }
        }

        return true;
    }
}
