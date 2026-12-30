<?php

namespace App\Services\Security;

use App\Models\SecurityControl;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Single source of truth for persistent runtime security controls:
 * IP blocklist, public anonymous POST lockdown, and GOWA webhook kill-switch.
 *
 * Persisted in MariaDB `security_controls` (immune to Redis allkeys-lru eviction)
 * with a short 60s cache layer invalidated immediately on every mutation.
 */
class SecurityControlService
{
    public const CACHE_IP_BLOCKS = 'sec_ctrl:ip_blocks';

    public const CACHE_PUBLIC_LOCKDOWN = 'sec_ctrl:public_lockdown';

    public const CACHE_GOWA_WEBHOOK_LOCK = 'sec_ctrl:gowa_webhook_lock';

    private const CACHE_TTL_SECONDS = 60;

    private const PROTECTED_CIDRS = [
        '127.0.0.0/8',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '0.0.0.0/8',
        '169.254.0.0/16',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ];

    /**
     * Check whether an IP or CIDR belongs to protected loopback/private/Docker/VPS ranges.
     */
    public function isProtectedIpOrCidr(string $target): bool
    {
        $clean = strtolower(trim($target));
        if ($clean === '' || $clean === 'localhost') {
            return true;
        }

        $baseIp = str_contains($clean, '/') ? explode('/', $clean, 2)[0] : $clean;
        if (! filter_var($baseIp, FILTER_VALIDATE_IP)) {
            return true;
        }

        $protected = self::PROTECTED_CIDRS;
        $vpsIp = trim((string) config('services.vps.public_ip', ''));
        if ($vpsIp !== '' && filter_var($vpsIp, FILTER_VALIDATE_IP)) {
            $protected[] = $vpsIp;
        }

        // Check both the base IP against protected CIDRs and (for CIDR input) prevent broad ranges overlapping private space
        if (IpUtils::checkIp($baseIp, $protected)) {
            return true;
        }

        if (str_contains($clean, '/')) {
            foreach ($protected as $cidr) {
                $protectedBase = str_contains($cidr, '/') ? explode('/', $cidr, 2)[0] : $cidr;
                if (filter_var($protectedBase, FILTER_VALIDATE_IP) && IpUtils::checkIp($protectedBase, [$clean])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if a client IP matches any active persistent block entry.
     */
    public function isIpBlocked(string $ip): bool
    {
        $clean = trim($ip);
        if ($clean === '' || $this->isProtectedIpOrCidr($clean)) {
            return false;
        }

        try {
            $targets = $this->getActiveIpBlockTargets();
            if (empty($targets)) {
                return false;
            }

            return IpUtils::checkIp($clean, $targets);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, string>
     */
    public function getActiveIpBlockTargets(): array
    {
        try {
            return Cache::remember(self::CACHE_IP_BLOCKS, self::CACHE_TTL_SECONDS, function () {
                return SecurityControl::activeNow()
                    ->where('type', SecurityControl::TYPE_IP_BLOCK)
                    ->pluck('target')
                    ->filter(fn ($v) => is_string($v) && trim($v) !== '')
                    ->values()
                    ->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Persist an IP or CIDR block in MariaDB and invalidate cache.
     *
     * @return array{success: bool, message: string, control: ?SecurityControl}
     */
    public function blockIp(string $target, int $hours = 24, string $reason = '', ?int $trustedId = null): array
    {
        $clean = trim($target);
        if (! $this->isValidIpOrCidr($clean)) {
            return [
                'success' => false,
                'message' => "Format IP/CIDR tidak valid: {$clean}. Gunakan IPv4/IPv6 valid atau CIDR /24 hingga /32.",
                'control' => null,
            ];
        }

        if ($this->isProtectedIpOrCidr($clean)) {
            return [
                'success' => false,
                'message' => "IP {$clean} termasuk alamat terlindungi (localhost, jaringan internal Docker/private, atau IP VPS) sehingga tidak boleh diblokir.",
                'control' => null,
            ];
        }

        $safeHours = max(1, min(720, $hours));
        $expiresAt = now()->addHours($safeHours);

        SecurityControl::where('type', SecurityControl::TYPE_IP_BLOCK)
            ->where('target', $clean)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $control = SecurityControl::create([
            'type' => SecurityControl::TYPE_IP_BLOCK,
            'target' => $clean,
            'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : 'Blokir darurat keamanan',
            'expires_at' => $expiresAt,
            'is_active' => true,
            'created_by_trusted_id' => $trustedId,
        ]);

        $this->invalidateCache();

        return [
            'success' => true,
            'message' => "IP {$clean} berhasil diblokir selama {$safeHours} jam (berakhir ".$expiresAt->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB).',
            'control' => $control,
        ];
    }

    public function unblockIp(string $target): int
    {
        $clean = trim($target);
        $updated = SecurityControl::where('type', SecurityControl::TYPE_IP_BLOCK)
            ->where('target', $clean)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $this->invalidateCache();

        return $updated;
    }

    public function setPublicLockdown(bool $active, int $minutes = 60, string $reason = '', ?int $trustedId = null): void
    {
        SecurityControl::where('type', SecurityControl::TYPE_PUBLIC_LOCKDOWN)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        if ($active) {
            $safeMinutes = max(5, min(1440, $minutes));
            SecurityControl::create([
                'type' => SecurityControl::TYPE_PUBLIC_LOCKDOWN,
                'target' => 'all_public_post',
                'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : 'Mode darurat publik aktif',
                'expires_at' => now()->addMinutes($safeMinutes),
                'is_active' => true,
                'created_by_trusted_id' => $trustedId,
            ]);
        }

        $this->invalidateCache();
    }

    public function isPublicLockdownActive(): bool
    {
        try {
            return (bool) Cache::remember(self::CACHE_PUBLIC_LOCKDOWN, self::CACHE_TTL_SECONDS, function () {
                return SecurityControl::activeNow()
                    ->where('type', SecurityControl::TYPE_PUBLIC_LOCKDOWN)
                    ->exists();
            });
        } catch (\Throwable) {
            return false;
        }
    }

    public function setGowaWebhookLock(bool $locked, string $reason = '', ?int $trustedId = null): void
    {
        SecurityControl::where('type', SecurityControl::TYPE_GOWA_WEBHOOK_LOCK)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        if ($locked) {
            SecurityControl::create([
                'type' => SecurityControl::TYPE_GOWA_WEBHOOK_LOCK,
                'target' => 'gowa_webhook',
                'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : 'Webhook GOWA dikunci darurat',
                'expires_at' => null,
                'is_active' => true,
                'created_by_trusted_id' => $trustedId,
            ]);
        }

        $this->invalidateCache();
    }

    public function isGowaWebhookLocked(): bool
    {
        try {
            return (bool) Cache::remember(self::CACHE_GOWA_WEBHOOK_LOCK, self::CACHE_TTL_SECONDS, function () {
                return SecurityControl::activeNow()
                    ->where('type', SecurityControl::TYPE_GOWA_WEBHOOK_LOCK)
                    ->exists();
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Deterministic 10-minute rolling & 24h security metric counter (0 AI tokens).
     */
    public function recordSecurityMetric(string $bucket, string $source = ''): int
    {
        try {
            $cleanBucket = preg_replace('/[^a-z0-9_]/', '', strtolower($bucket)) ?: 'generic';
            $window = (int) floor(now()->timestamp / 600);
            $windowKey = "sec_metric:{$cleanBucket}:{$window}";
            $dailyKey = "sec_metric_24h:{$cleanBucket}:".now('Asia/Jakarta')->format('Y-m-d');

            $count10m = (int) Cache::get($windowKey, 0) + 1;
            Cache::put($windowKey, $count10m, now()->addMinutes(20));

            $count24h = (int) Cache::get($dailyKey, 0) + 1;
            Cache::put($dailyKey, $count24h, now()->addHours(26));

            if ($source !== '') {
                $srcKey = "sec_metric_last:{$cleanBucket}";
                Cache::put($srcKey, mb_substr($source, 0, 64), now()->addHours(24));
            }

            return $count10m;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return array{
     *   active_ip_blocks: array<int, string>,
     *   active_ip_blocks_count: int,
     *   public_lockdown: bool,
     *   gowa_webhook_locked: bool,
     *   gowa_hmac_401_24h: int,
     *   telegram_auth_401_24h: int,
     *   pin_lockout_24h: int,
     *   outbound_rate_guard_24h: int,
     *   login_fail_24h: int
     * }
     */
    public function getSecuritySummary24h(): array
    {
        $date = now('Asia/Jakarta')->format('Y-m-d');
        $blocks = $this->getActiveIpBlockTargets();

        return [
            'active_ip_blocks' => $blocks,
            'active_ip_blocks_count' => count($blocks),
            'public_lockdown' => $this->isPublicLockdownActive(),
            'gowa_webhook_locked' => $this->isGowaWebhookLocked(),
            'gowa_hmac_401_24h' => $this->getDailyMetric('gowa_hmac_401', $date),
            'telegram_auth_401_24h' => $this->getDailyMetric('telegram_auth_401', $date),
            'pin_lockout_24h' => $this->getDailyMetric('pin_lockout', $date),
            'outbound_rate_guard_24h' => $this->getDailyMetric('outbound_rate_guard', $date),
            'login_fail_24h' => $this->getDailyMetric('login_fail', $date),
        ];
    }

    public function invalidateCache(): void
    {
        try {
            Cache::forget(self::CACHE_IP_BLOCKS);
            Cache::forget(self::CACHE_PUBLIC_LOCKDOWN);
            Cache::forget(self::CACHE_GOWA_WEBHOOK_LOCK);
        } catch (\Throwable) {
        }
    }

    protected function getDailyMetric(string $bucket, string $date): int
    {
        try {
            return (int) Cache::get("sec_metric_24h:{$bucket}:{$date}", 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    protected function isValidIpOrCidr(string $target): bool
    {
        if (filter_var($target, FILTER_VALIDATE_IP)) {
            return true;
        }

        if (! str_contains($target, '/')) {
            return false;
        }

        [$ip, $prefix] = explode('/', $target, 2);
        if (! ctype_digit($prefix)) {
            return false;
        }

        $prefixLen = (int) $prefix;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $prefixLen >= 24 && $prefixLen <= 32;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $prefixLen >= 64 && $prefixLen <= 128;
        }

        return false;
    }
}
