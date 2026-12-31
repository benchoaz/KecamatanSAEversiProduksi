<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialMediaAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'platform',
        'account_name',
        'external_account_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'is_active',
        'audit_status',
        'meta',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'is_active' => 'boolean',
        'meta' => 'array',
    ];

    /**
     * Kembalikan URL profil publik akun media sosial tanpa hardcode nama wilayah/akun.
     */
    public function profileUrl(): ?string
    {
        $metaUrl = is_array($this->meta) ? ($this->meta['url'] ?? null) : null;
        if (is_string($metaUrl)) {
            $trimmed = trim($metaUrl);
            if ($trimmed !== '' && (str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'http://'))) {
                return $trimmed;
            }
        }

        $platform = strtolower((string) $this->platform);

        if ($platform === 'facebook') {
            $extId = trim((string) ($this->external_account_id ?? ''));

            return $extId !== '' ? "https://www.facebook.com/{$extId}" : null;
        }

        if ($platform === 'instagram') {
            $handle = ltrim((string) preg_replace('/\s+/', '', trim((string) ($this->account_name ?? ''))), '@');
            if ($handle !== '' && preg_match('/^[A-Za-z0-9._]+$/', $handle)) {
                return "https://www.instagram.com/{$handle}/";
            }

            return null;
        }

        if ($platform === 'tiktok') {
            $candidates = [
                trim((string) ($this->external_account_id ?? '')),
                trim((string) ($this->account_name ?? '')),
            ];
            foreach ($candidates as $candidate) {
                if ($candidate === '' || str_contains($candidate, ' ') || str_contains($candidate, '-')) {
                    continue;
                }
                $handle = ltrim($candidate, '@');
                if ($handle !== '' && preg_match('/^[A-Za-z0-9._]+$/', $handle)) {
                    return "https://www.tiktok.com/@{$handle}";
                }
            }

            return null;
        }

        return null;
    }
}
