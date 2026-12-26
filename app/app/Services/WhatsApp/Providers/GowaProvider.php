<?php

namespace App\Services\WhatsApp\Providers;

use App\Services\WhatsApp\Contracts\WhatsAppProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GOWA (go-whatsapp-web-multidevice) Provider.
 * Native Go + whatsmeow (~25-60 MB RAM), zero Chromium/Node.js overhead.
 */
class GowaProvider implements WhatsAppProviderInterface
{
    protected string $apiUrl;

    protected ?string $basicAuth;

    public function __construct(string $apiUrl, ?string $basicAuth = null)
    {
        $this->apiUrl = rtrim($apiUrl, '/');
        $this->basicAuth = $basicAuth;
    }

    public function getName(): string
    {
        return 'GOWA (Go Lightweight)';
    }

    public function getProviderType(): string
    {
        return 'gowa';
    }

    public function sendMessage(string $phone, string $message): array
    {
        try {
            $jid = $this->resolveTargetJid($phone);
            $deviceId = $this->resolveDeviceId();

            $req = $this->client(20);
            if ($deviceId) {
                $req = $req->withHeaders(['X-Device-Id' => $deviceId]);
            }

            $response = $req->post("{$this->apiUrl}/send/message", [
                'phone' => $jid,
                'message' => $message,
            ]);

            if ($response->successful()) {
                Log::info('[GOWA] Message sent', ['jid' => $jid, 'device_id' => $deviceId]);

                return ['success' => true, 'message' => 'Pesan berhasil dikirim via GOWA', 'data' => $response->json()];
            }

            Log::error('[GOWA] Send failed', ['jid' => $jid, 'status' => $response->status(), 'body' => $response->body()]);

            return ['success' => false, 'message' => 'Gagal kirim via GOWA: '.$response->body()];
        } catch (\Throwable $e) {
            Log::error('[GOWA] Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error GOWA: '.$e->getMessage()];
        }
    }

    /**
     * Fetch joined WhatsApp groups from GOWA (GET /user/my/groups).
     *
     * @return array{success: bool, message?: string, groups: array<int, array{jid: string, name: string, participant_count: int|null}>}
     */
    public function getGroups(): array
    {
        try {
            $deviceId = $this->resolveDeviceId();
            $req = $this->client(12);
            if ($deviceId) {
                $req = $req->withHeaders(['X-Device-Id' => $deviceId]);
            }

            $response = $req->get("{$this->apiUrl}/user/my/groups");

            if (! $response->successful()) {
                Log::warning('[GOWA] Failed fetching groups', ['status' => $response->status(), 'body' => $response->body()]);

                return [
                    'success' => false,
                    'message' => 'Gagal mengambil daftar grup dari GOWA (HTTP '.$response->status().')',
                    'groups' => [],
                ];
            }

            $rawGroups = $response->json('results.data') ?? $response->json('results') ?? [];
            if (! is_array($rawGroups)) {
                $rawGroups = [];
            }

            $groups = [];
            foreach ($rawGroups as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $jid = trim((string) ($item['jid'] ?? $item['JID'] ?? $item['id'] ?? ''));
                if ($jid === '' || ! str_ends_with(strtolower($jid), '@g.us')) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? $item['Name'] ?? $item['subject'] ?? $jid));
                $participantCount = isset($item['participant_count'])
                    ? (int) $item['participant_count']
                    : (isset($item['Participants']) && is_array($item['Participants']) ? count($item['Participants']) : null);

                $groups[] = [
                    'jid' => $jid,
                    'name' => $name !== '' ? $name : $jid,
                    'participant_count' => $participantCount,
                ];
            }

            usort($groups, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return [
                'success' => true,
                'groups' => $groups,
            ];
        } catch (\Throwable $e) {
            Log::error('[GOWA] getGroups exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => 'Error koneksi GOWA: '.$e->getMessage(),
                'groups' => [],
            ];
        }
    }

    public function checkConnection(): array
    {
        try {
            $response = $this->client(10)->get("{$this->apiUrl}/devices");

            if ($response->successful()) {
                $data = $response->json();
                $devices = $data['results']['data'] ?? $data['results'] ?? [];
                $count = is_array($devices) ? count($devices) : 0;
                $connected = $count > 0;

                return [
                    'success' => true,
                    'message' => $connected
                        ? "GOWA terhubung ({$count} device WhatsApp aktif)"
                        : 'Server GOWA aktif (17 MB RAM) — silakan buka http://127.0.0.1:3099 untuk tambah device & scan QR WhatsApp',
                    'status' => $connected ? 'WORKING' : 'SCAN_QR_CODE',
                    'data' => $data,
                ];
            }

            return ['success' => false, 'message' => 'HTTP '.$response->status(), 'status' => 'error'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'status' => 'error'];
        }
    }

    protected function resolveDeviceId(bool $forceRefresh = false): ?string
    {
        $cacheKey = 'gowa:active_device_id:'.md5($this->apiUrl);
        if ($forceRefresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addMinutes(10), function () {
            try {
                $resp = $this->client(5)->get("{$this->apiUrl}/devices");
                if ($resp->successful()) {
                    $devices = $resp->json('results.data') ?? $resp->json('results') ?? [];
                    if (is_array($devices) && ! empty($devices[0]['id'])) {
                        return (string) $devices[0]['id'];
                    }
                }
            } catch (\Throwable $e) {
                // ignore and fall back
            }

            return null;
        });
    }

    protected function client(int $timeout)
    {
        $req = Http::timeout($timeout)->acceptJson();

        if (! empty($this->basicAuth) && str_contains($this->basicAuth, ':')) {
            [$user, $pass] = explode(':', $this->basicAuth, 2);
            $req = $req->withBasicAuth($user, $pass);
        }

        return $req;
    }

    /**
     * Preserve WhatsApp JID suffixes (@g.us, @s.whatsapp.net, @lid) intact.
     * Only normalize bare phone numbers into 62...@s.whatsapp.net.
     */
    public function resolveTargetJid(string $target): string
    {
        $clean = trim($target);
        $lower = strtolower($clean);

        if (
            str_ends_with($lower, '@g.us')
            || str_ends_with($lower, '@s.whatsapp.net')
            || str_ends_with($lower, '@lid')
        ) {
            return preg_replace('/\s+/', '', $clean);
        }

        return $this->normalizePhone($clean).'@s.whatsapp.net';
    }

    protected function normalizePhone(string $phone): string
    {
        if (str_contains($phone, '@')) {
            $phone = explode('@', $phone)[0];
        }
        $phone = explode(':', $phone)[0];
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return $phone;
    }
}
