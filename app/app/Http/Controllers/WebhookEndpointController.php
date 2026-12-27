<?php

namespace App\Http\Controllers;

use App\Models\WebhookEndpoint;
use App\Services\WebhookDispatcherService;
use Illuminate\Http\Request;

class WebhookEndpointController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (! auth()->user()->isSuperAdmin()) {
                abort(403, 'Unauthorized. Only Super Admin can manage webhooks.');
            }

            return $next($request);
        });
    }

    /**
     * Store a new outbound webhook endpoint with anti-SSRF validation.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'url' => ['required', 'url', 'max:500', function ($attribute, $value, $fail) {
                if (! WebhookEndpoint::isSafePublicUrl((string) $value)) {
                    $fail('URL webhook ditolak oleh kebijakan keamanan anti-SSRF (wajib HTTPS publik di produksi dan bukan alamat lokal/privat).');
                }
            }],
            'events' => 'required|array|min:1',
            'events.*' => 'string|in:'.implode(',', array_keys(WebhookEndpoint::EVENTS)),
        ], [
            'name.required' => 'Nama aplikasi penerima wajib diisi.',
            'url.required' => 'URL tujuan webhook wajib diisi.',
            'events.required' => 'Pilih minimal 1 kejadian (event) yang akan dikirim.',
        ]);

        $plainSecret = WebhookEndpoint::generateSecret();

        WebhookEndpoint::create([
            'user_id' => auth()->id(),
            'name' => $validated['name'],
            'url' => $validated['url'],
            'secret' => $plainSecret,
            'events' => array_values(array_unique($validated['events'])),
            'is_active' => true,
        ]);

        WebhookDispatcherService::clearCache();

        return redirect()
            ->route('kecamatan.settings.api-tokens.index', ['tab' => 'webhooks'])
            ->with('webhook_secret', $plainSecret)
            ->with('webhook_name', $validated['name'])
            ->with('success', 'Webhook "'.$validated['name'].'" berhasil ditambahkan. Simpan Signing Secret di bawah untuk verifikasi HMAC-SHA256.');
    }

    /**
     * Toggle active/paused state of a webhook endpoint.
     */
    public function toggle(WebhookEndpoint $webhook)
    {
        $newState = ! $webhook->is_active;
        $webhook->update([
            'is_active' => $newState,
            'failure_count' => $newState ? 0 : $webhook->failure_count,
        ]);

        WebhookDispatcherService::clearCache();

        return redirect()
            ->route('kecamatan.settings.api-tokens.index', ['tab' => 'webhooks'])
            ->with('success', 'Webhook "'.$webhook->name.'" kini '.($newState ? 'aktif' : 'dijeda').'.');
    }

    /**
     * Send an immediate synchronous test ping to the webhook URL.
     */
    public function test(WebhookEndpoint $webhook, WebhookDispatcherService $dispatcher)
    {
        $delivery = $dispatcher->sendTest($webhook);

        $isOk = $delivery->status_code && $delivery->status_code >= 200 && $delivery->status_code < 300;
        $statusText = $delivery->status_code ? "HTTP {$delivery->status_code}" : 'Gagal Terhubung';

        return redirect()
            ->route('kecamatan.settings.api-tokens.index', ['tab' => 'webhooks'])
            ->with(
                $isOk ? 'success' : 'error',
                "Tes webhook \"{$webhook->name}\": {$statusText} ({$delivery->duration_ms} ms) — ".($delivery->response_excerpt ?: 'OK')
            );
    }

    /**
     * Delete a webhook endpoint permanently.
     */
    public function destroy(WebhookEndpoint $webhook)
    {
        $name = $webhook->name;
        $webhook->delete();

        WebhookDispatcherService::clearCache();

        return redirect()
            ->route('kecamatan.settings.api-tokens.index', ['tab' => 'webhooks'])
            ->with('success', 'Webhook "'.$name.'" berhasil dihapus.');
    }
}
