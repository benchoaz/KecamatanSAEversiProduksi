<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebhookEndpoint extends Model
{
    use HasFactory;

    public const MAX_CONSECUTIVE_FAILURES = 10;

    public const EVENTS = [
        'berita.published' => 'Berita / pengumuman baru dipublikasikan',
        'umkm.verified' => 'Data UMKM atau Jasa baru diverifikasi',
        'loker.published' => 'Lowongan kerja baru diverifikasi & tayang',
        'pengaduan.created' => 'Tiket pengaduan baru masuk (thin payload, nol PII)',
        'pengaduan.status_changed' => 'Status tiket pengaduan diperbarui (nol PII)',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'url',
        'secret',
        'events',
        'is_active',
        'last_triggered_at',
        'last_status_code',
        'failure_count',
    ];

    protected $hidden = [
        'secret',
    ];

    protected $casts = [
        'secret' => 'encrypted',
        'events' => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
        'last_status_code' => 'integer',
        'failure_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class)->orderByDesc('created_at');
    }

    public function subscribesTo(string $event): bool
    {
        return is_array($this->events) && in_array($event, $this->events, true);
    }

    public static function generateSecret(): string
    {
        return 'whsec_'.bin2hex(random_bytes(24));
    }

    /**
     * Anti-SSRF URL validation:
     * - Requires HTTPS in production (HTTP allowed only in local/testing).
     * - Rejects localhost, private/reserved IPv4 & IPv6 ranges.
     */
    public static function isSafePublicUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if (app()->environment('production') && $scheme !== 'https') {
            return false;
        }
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower(trim($parsed['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        // If host is directly an IP, validate it is strictly public
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }

        // Resolve IPv4 (A) and IPv6 (AAAA) DNS records and verify every resolved IP is strictly public
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($ips)) {
            $fallbackIps = @gethostbynamel($host);
            if (is_array($fallbackIps)) {
                $ips = $fallbackIps;
            }
        }

        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }
}
