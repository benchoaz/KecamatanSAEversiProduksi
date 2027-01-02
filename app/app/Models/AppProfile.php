<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AppProfile extends Model
{
    use HasFactory;

    public const DEFAULT_MAP_LATITUDE = -7.7806106;

    public const DEFAULT_MAP_LONGITUDE = 113.4765029;

    protected $fillable = [
        'app_name',
        'region_name',
        'region_level',
        'tagline',
        'logo_path',
        'branding_image_path',
        'is_branding_active',
        'image_pariwisata',
        'image_festival',
        'hero_image_path',
        'hero_image_alt',
        'hero_image_active',
        'hero_bg_path',
        'hero_bg_opacity',
        'hero_bg_blur',
        'is_menu_pengaduan_active',
        'is_menu_umkm_active',
        'is_menu_berita_active',
        'is_menu_pelayanan_active',
        'is_menu_statistik_active',
        'address',
        'phone',
        'whatsapp_complaint',
        'whatsapp_complaint_backup',
        'whatsapp_service',
        'whatsapp_bot_number',
        'is_ai_active',
        'is_web_chat_active',
        'facebook_url',
        'instagram_url',
        'youtube_url',
        'x_url',
        'leader_name',
        'leader_title',
        'office_hours_mon_thu',
        'office_hours_fri',
        'map_latitude',
        'map_longitude',
        'updated_by',
        'is_operator_notification_enabled',
        // Bot Settings
        'public_url',
        'whatsapp_bot_menu',

        // AI Settings
        'ai_provider',
        'openai_api_key',
        'google_api_key',
        'gemini_api_base_url',
        'anthropic_api_key',
        'xai_api_key',
        'deepseek_api_key',
        'dashscope_api_key',
        'zhipu_api_key',
        'openrouter_api_key',
        'alpha_vantage_api_key',
        'ai_bot_name',
        'ai_bot_instruction',
        'google_drive_json',
        'google_drive_folder_id',
        'is_backup_active',
        'backup_frequency',
        'bmkg_adm4_code',
        'document_ai_provider',
        'document_ai_key',
        'is_document_ai_active',
        'validation_sop_text',
        'document_ai_extra_modes',
        'document_ai_consensus_provider',
        'document_ai_consensus_key',
        'umkm_ai_provider',
        'umkm_ai_key',
        'is_umkm_ai_active',
        'complaint_ai_provider',
        'complaint_ai_key',
        'umkm_blast_cooldown_days',
        'umkm_blast_admin_wa',
        'social_default_hashtags',
        'social_default_mentions',
        'wa_manager_enabled',
        'wa_quiet_hours_enabled',
        'wa_morning_digest_time',
        'wa_closing_digest_enabled',
    ];

    protected $casts = [
        'whatsapp_bot_menu' => 'array',
        'is_ai_active' => 'boolean',
        'is_web_chat_active' => 'boolean',
        'is_backup_active' => 'boolean',
        'google_drive_json' => 'encrypted',
        'openai_api_key' => 'encrypted',
        'google_api_key' => 'encrypted',
        'anthropic_api_key' => 'encrypted',
        'xai_api_key' => 'encrypted',
        'deepseek_api_key' => 'encrypted',
        'dashscope_api_key' => 'encrypted',
        'zhipu_api_key' => 'encrypted',
        'openrouter_api_key' => 'encrypted',
        'alpha_vantage_api_key' => 'encrypted',
        'document_ai_key' => 'encrypted',
        'document_ai_consensus_key' => 'encrypted',
        'is_document_ai_active' => 'boolean',
        'umkm_ai_key' => 'encrypted',
        'is_umkm_ai_active' => 'boolean',
        'complaint_ai_key' => 'encrypted',
        'umkm_blast_cooldown_days' => 'integer',
        'wa_manager_enabled' => 'boolean',
        'wa_quiet_hours_enabled' => 'boolean',
        'wa_closing_digest_enabled' => 'boolean',
    ];

    /**
     * Resolve Gemini API Base URL (supports Cloudflare Worker reverse proxy for Option A).
     */
    public function getGeminiBaseUrl(): string
    {
        $configured = trim((string) ($this->gemini_api_base_url ?: config('services.gemini.base_url', '')));
        if ($configured !== '' && preg_match('#^https://[a-z0-9.-]+(?::\d+)?(?:/[^\s]*)?$#i', $configured)) {
            return rtrim($configured, '/');
        }

        return 'https://generativelanguage.googleapis.com';
    }

    /**
     * Collect all configured WhatsApp Bot AI API keys for strict isolation checks.
     *
     * @return array<int, string>
     */
    public function getBotAiKeys(): array
    {
        $fields = [
            'google_api_key',
            'openai_api_key',
            'anthropic_api_key',
            'deepseek_api_key',
            'xai_api_key',
            'openrouter_api_key',
            'dashscope_api_key',
            'zhipu_api_key',
        ];

        $keys = [];
        foreach ($fields as $field) {
            $value = trim((string) ($this->{$field} ?? ''));
            if ($value !== '') {
                $keys[] = $value;
            }
        }

        return array_values(array_unique($keys));
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasCustomMapCoordinates(): bool
    {
        if (! is_numeric($this->map_latitude ?? null) || ! is_numeric($this->map_longitude ?? null)) {
            return false;
        }

        $lat = (float) $this->map_latitude;
        $lng = (float) $this->map_longitude;

        return $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0;
    }

    public function getResolvedMapLatitude(): float
    {
        if (is_numeric($this->map_latitude ?? null)) {
            $lat = (float) $this->map_latitude;
            if ($lat >= -90.0 && $lat <= 90.0) {
                return $lat;
            }
        }

        return self::DEFAULT_MAP_LATITUDE;
    }

    public function getResolvedMapLongitude(): float
    {
        if (is_numeric($this->map_longitude ?? null)) {
            $lng = (float) $this->map_longitude;
            if ($lng >= -180.0 && $lng <= 180.0) {
                return $lng;
            }
        }

        return self::DEFAULT_MAP_LONGITUDE;
    }

    /**
     * Get the full region name, ensuring no double prefixes like "Kecamatan Kecamatan ..."
     */
    public function getFullRegionNameAttribute()
    {
        $level = ucfirst((string) ($this->region_level ?? ''));
        $name = (string) ($this->region_name ?? '');

        if ($level === '') {
            return $name;
        }

        // Check if the level is already at the beginning of the name (case-insensitive)
        if (stripos(trim($name), $level) === 0) {
            return $name;
        }

        return trim($level.' '.$name);
    }

    /**
     * Short region name without administrative prefix (e.g. "Besuk", "Paiton").
     */
    public function getShortRegionNameAttribute(): string
    {
        $raw = trim((string) ($this->region_name ?? ''));
        $cleaned = trim((string) preg_replace('/^(kecamatan|kec\.?|kabupaten|kab\.?|kota)\s+/iu', '', $raw));

        if ($cleaned !== '') {
            return $cleaned;
        }

        $fallback = trim((string) config('services.app_defaults.kecamatan_name', 'Kecamatan'));

        return trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $fallback)) ?: 'Kecamatan';
    }

    /**
     * Parent regency/city name (e.g. "Kabupaten Probolinggo") from profile or config.
     */
    public function getParentRegionNameAttribute(): string
    {
        $raw = trim((string) ($this->attributes['region_parent'] ?? ''));
        if ($raw !== '') {
            return $raw;
        }

        $fromConfig = trim((string) (
            config('services.siskaperbapo.default_area_name')
            ?: config('services.bapanas.default_city_name')
            ?: 'Kabupaten'
        ));

        return $fromConfig !== '' ? $fromConfig : 'Kabupaten';
    }

    /**
     * Short parent regency/city name without "Kabupaten"/"Kota" prefix.
     */
    public function getShortParentRegionNameAttribute(): string
    {
        $cleaned = trim((string) preg_replace('/^(kabupaten|kab\.?|kota)\s+/iu', '', $this->parent_region_name));

        return $cleaned !== '' ? $cleaned : $this->parent_region_name;
    }

    /**
     * Cached total village count for the active district (zero hardcoded "17 Desa").
     */
    public function desaCount(): int
    {
        try {
            return (int) Cache::remember('app_profile_desa_count', 600, function () {
                return Desa::count();
            });
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Cached sample village names for dynamic WhatsApp/UI examples (e.g. "Bago", "Kecik").
     *
     * @return array<int, string>
     */
    public function sampleDesaNames(int $limit = 2): array
    {
        try {
            $all = Cache::remember('app_profile_sample_desas', 600, function () {
                return Desa::orderBy('id')->limit(5)->pluck('nama_desa')->filter()->values()->all();
            });

            $slice = array_slice($all, 0, max(1, $limit));
            if (! empty($slice)) {
                return $slice;
            }
        } catch (\Throwable) {
        }

        return array_slice(['Sukamaju', 'Mekarjaya', 'Harapan'], 0, max(1, $limit));
    }
}
