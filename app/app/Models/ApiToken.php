<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    use HasFactory;

    public const TOKEN_PREFIX = 'bsk_live_';

    /**
     * Available token abilities with clear Indonesian descriptions.
     */
    public const ABILITIES = [
        'berita-read' => 'Baca berita & pengumuman resmi kecamatan',
        'layanan-read' => 'Baca katalog layanan, SOP & persyaratan',
        'desa-read' => 'Baca profil & daftar desa wilayah kecamatan',
        'stats-read' => 'Baca statistik agregat pelayanan & pengaduan (non-PII)',
        'umkm-read' => 'Baca direktori UMKM & Jasa terverifikasi',
        'umkm-write' => 'Tambah atau ubah data UMKM',
        'loker-read' => 'Baca lowongan kerja aktif & terverifikasi',
        'loker-write' => 'Tambah atau ubah lowongan kerja',
        'faq-read' => 'Baca data FAQ pelayanan',
        'faq-write' => 'Tambah atau ubah data FAQ',
        'complaint-read' => 'Baca status tiket pengaduan masyarakat',
        'complaint-write' => 'Kirim pengaduan baru dari kanal mitra',
        'owner-verify' => 'Verifikasi PIN pemilik lapak (Bot WA)',
        'owner-toggle' => 'Buka/tutup status lapak via Bot WA',
    ];

    /**
     * User-friendly role presets so non-technical admins don't have to memorize scopes.
     */
    public const PRESETS = [
        'website-desa' => [
            'label' => 'Website Desa / Media Lokal',
            'summary' => 'Membaca berita, pengumuman, layanan, UMKM, loker, dan profil desa.',
            'abilities' => ['berita-read', 'layanan-read', 'umkm-read', 'loker-read', 'desa-read'],
        ],
        'portal-kabupaten' => [
            'label' => 'Portal Kabupaten / Satu Data (SPBE)',
            'summary' => 'Membaca statistik agregat (tanpa data pribadi), berita, layanan, dan UMKM.',
            'abilities' => ['stats-read', 'berita-read', 'layanan-read', 'umkm-read', 'desa-read'],
        ],
        'bot-wa' => [
            'label' => 'Bot WhatsApp / Automasi n8n',
            'summary' => 'Akses penuh kebutuhan bot layanan: FAQ, UMKM, loker, pengaduan, dan verifikasi pemilik.',
            'abilities' => ['faq-read', 'umkm-read', 'loker-read', 'complaint-read', 'complaint-write', 'owner-verify', 'owner-toggle'],
        ],
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'name',
        'description',
        'token',
        'token_prefix',
        'token_last4',
        'abilities',
        'rate_limit_per_minute',
        'rotated_from_id',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'token',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'abilities' => 'array',
        'rate_limit_per_minute' => 'integer',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /**
     * Get the user that owns the token.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the previous token if this token was created via rotation.
     */
    public function rotatedFrom()
    {
        return $this->belongsTo(self::class, 'rotated_from_id');
    }

    /**
     * Check if the token is revoked.
     */
    public function isRevoked(): bool
    {
        return ! is_null($this->revoked_at);
    }

    /**
     * Check if the token is expired.
     */
    public function isExpired(): bool
    {
        return ! is_null($this->expires_at) && $this->expires_at->isPast();
    }

    /**
     * Check if the token is valid (not revoked and not expired).
     */
    public function isValid(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    /**
     * Check if the token has a specific ability.
     */
    public function can(string $ability): bool
    {
        // Backward compatibility for legacy tokens created before granular scopes were mandatory
        if (is_null($this->abilities)) {
            return true;
        }

        if (in_array('*', $this->abilities, true)) {
            return true;
        }

        $normalizedTarget = str_replace(':', '-', $ability);
        foreach ($this->abilities as $granted) {
            if ($granted === $ability || str_replace(':', '-', (string) $granted) === $normalizedTarget) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate a cryptographically secure prefixed token string.
     */
    public static function generateTokenString(): string
    {
        return self::TOKEN_PREFIX.bin2hex(random_bytes(24));
    }

    /**
     * Extract a safe display prefix (e.g., bsk_live_a4f9).
     */
    public static function extractPrefix(string $plainToken): string
    {
        return substr($plainToken, 0, min(13, strlen($plainToken)));
    }

    /**
     * Extract last 4 characters for visual confirmation.
     */
    public static function extractLast4(string $plainToken): string
    {
        return substr($plainToken, -4);
    }

    /**
     * Masked token representation safe for UI display.
     */
    public function maskedToken(): string
    {
        if ($this->token_prefix && $this->token_last4) {
            return $this->token_prefix.'••••'.$this->token_last4;
        }

        if ($this->token_prefix) {
            return $this->token_prefix.'••••';
        }

        return 'bsk_legacy_••••';
    }

    /**
     * Hash a plain token for storage.
     */
    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Find a token by the plain text token.
     */
    public static function findByToken(string $plainToken): ?self
    {
        $hashedToken = self::hashToken($plainToken);

        return self::where('token', $hashedToken)->first();
    }

    /**
     * Scope to get only valid (non-revoked, non-expired) tokens.
     */
    public function scopeValid($query)
    {
        return $query->whereNull('revoked_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Scope to get only revoked tokens.
     */
    public function scopeRevoked($query)
    {
        return $query->whereNotNull('revoked_at');
    }

    /**
     * Scope to get only expired tokens.
     */
    public function scopeExpired($query)
    {
        return $query->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    /**
     * Revoke the token.
     */
    public function revoke(): bool
    {
        return $this->update(['revoked_at' => now()]);
    }

    /**
     * Update the last used timestamp (throttled to once per minute to avoid write contention).
     */
    public function markAsUsed(): bool
    {
        if ($this->last_used_at && $this->last_used_at->gt(now()->subMinute())) {
            return true;
        }

        return $this->update(['last_used_at' => now()]);
    }

    /**
     * Get ability description by key.
     */
    public static function getAbilityDescription(string $ability): string
    {
        return self::ABILITIES[$ability] ?? $ability;
    }

    /**
     * Get all abilities as options for form select.
     */
    public static function getAbilityOptions(): array
    {
        return self::ABILITIES;
    }
}
