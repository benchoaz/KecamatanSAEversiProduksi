<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NewsDistributionTarget extends Model
{
    use HasFactory;

    public const ADAPTER_LOCAL = 'local';

    public const ADAPTER_LARAVEL_CMS_SESSION = 'laravel_cms_session';

    public const ADAPTER_WORDPRESS_REST = 'wordpress_rest';

    public const ADAPTER_CUSTOM_WEBHOOK = 'custom_webhook';

    public const ADAPTER_MANUAL_HANDOFF = 'manual_handoff';

    protected $fillable = [
        'name',
        'slug',
        'adapter_type',
        'base_url',
        'login_path',
        'create_path',
        'store_path',
        'auth_type',
        'credentials_encrypted',
        'default_config',
        'cached_categories',
        'is_active',
        'is_default_selected',
        'last_health_check_at',
        'last_health_status',
        'last_health_message',
        'created_by',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    protected $casts = [
        'credentials_encrypted' => 'encrypted:array',
        'default_config' => 'array',
        'cached_categories' => 'array',
        'is_active' => 'boolean',
        'is_default_selected' => 'boolean',
        'last_health_check_at' => 'datetime',
    ];

    public static function adapterOptions(): array
    {
        return [
            self::ADAPTER_LARAVEL_CMS_SESSION => 'CMS Laravel (Login Email & Password)',
            self::ADAPTER_WORDPRESS_REST => 'WordPress REST API (Application Password)',
            self::ADAPTER_CUSTOM_WEBHOOK => 'Custom REST API / Webhook (Bearer / HMAC)',
            self::ADAPTER_MANUAL_HANDOFF => 'Manual Handoff (Salin HTML Siap Tempel)',
        ];
    }

    public function getAdapterLabelAttribute(): string
    {
        return self::adapterOptions()[$this->adapter_type] ?? ucfirst((string) $this->adapter_type);
    }

    public function hasCredentials(): bool
    {
        $creds = $this->credentials_encrypted;
        if (! is_array($creds) || empty($creds)) {
            return false;
        }

        return ! empty($creds['email']) || ! empty($creds['username']) || ! empty($creds['token']) || ! empty($creds['password']);
    }

    public function getCredentialSummaryAttribute(): string
    {
        $creds = $this->credentials_encrypted;
        if (! is_array($creds) || empty($creds)) {
            return 'Belum diatur';
        }

        if (! empty($creds['email'])) {
            return $creds['email'].' (Password tersimpan terenkripsi)';
        }

        if (! empty($creds['username'])) {
            return $creds['username'].' (App Password terenkripsi)';
        }

        if (! empty($creds['token'])) {
            return 'Bearer/API Token tersimpan terenkripsi';
        }

        return 'Tersimpan terenkripsi';
    }

    public function distributionLogs()
    {
        return $this->hasMany(NewsDistributionLog::class, 'target_id')
            ->where('channel_type', NewsDistributionLog::CHANNEL_WEBSITE);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
