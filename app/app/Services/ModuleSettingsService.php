<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\JobVacancy;
use App\Models\Loker;
use App\Models\ModuleSetting;
use App\Models\TrantibumKejadian;
use App\Models\TrantibumRelawan;
use App\Models\Umkm;
use App\Models\UmkmLocal;
use App\Models\UmkmProduct;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ModuleSettingsService
{
    /**
     * Cache duration in seconds (1 hour)
     */
    protected int $cacheDuration = 3600;

    /**
     * Get a setting value by module and key
     *
     * @param  string  $module  Module name (trantibum, umkm, loker, pelayanan)
     * @param  string  $key  Setting key
     * @param  mixed  $default  Default value if not found
     * @return mixed
     */
    public function get(string $module, string $key, $default = null)
    {
        $cacheKey = "module_settings.{$module}.{$key}";

        return Cache::remember($cacheKey, $this->cacheDuration, function () use ($module, $key, $default) {
            return ModuleSetting::getValue($module, $key, $default);
        });
    }

    /**
     * Set a setting value
     *
     * @param  string  $module  Module name
     * @param  string  $key  Setting key
     * @param  mixed  $value  Setting value
     * @param  string  $type  Value type (string, boolean, json, integer)
     * @param  string|null  $description  Optional description
     */
    public function set(string $module, string $key, $value, string $type = 'string', ?string $description = null): ModuleSetting
    {
        $setting = ModuleSetting::setValue($module, $key, $value, $type, $description);

        // Clear cache for this setting
        $this->clearCache($module, $key);

        return $setting;
    }

    /**
     * Get all settings for a module
     *
     * @param  string  $module  Module name
     */
    public function all(string $module): array
    {
        $cacheKey = "module_settings.{$module}.all";

        return Cache::remember($cacheKey, $this->cacheDuration, function () use ($module) {
            return ModuleSetting::where('module', $module)
                ->get()
                ->mapWithKeys(function ($setting) {
                    return [$setting->key => $setting->typed_value];
                })
                ->toArray();
        });
    }

    /**
     * Check if a setting exists
     *
     * @param  string  $module  Module name
     * @param  string  $key  Setting key
     */
    public function has(string $module, string $key): bool
    {
        return ModuleSetting::where('module', $module)
            ->where('key', $key)
            ->exists();
    }

    /**
     * Delete a setting
     *
     * @param  string  $module  Module name
     * @param  string  $key  Setting key
     */
    public function delete(string $module, string $key): bool
    {
        $deleted = ModuleSetting::where('module', $module)
            ->where('key', $key)
            ->delete();

        $this->clearCache($module, $key);

        return $deleted > 0;
    }

    /**
     * Clear cache for a specific setting
     *
     * @param  string  $module  Module name
     * @param  string  $key  Setting key
     */
    public function clearCache(string $module, string $key): void
    {
        Cache::forget("module_settings.{$module}.{$key}");
        Cache::forget("module_settings.{$module}.all");
    }

    /**
     * Clear all cache for a module
     *
     * @param  string  $module  Module name
     */
    public function clearModuleCache(string $module): void
    {
        // Get all keys for this module
        $keys = ModuleSetting::where('module', $module)->pluck('key');

        foreach ($keys as $key) {
            Cache::forget("module_settings.{$module}.{$key}");
        }

        Cache::forget("module_settings.{$module}.all");
    }

    /**
     * Get module announcements (helper for view composers)
     * Uses target_type field to filter announcements for specific modules
     *
     * @param  string  $module  Module name
     * @return Collection
     */
    public function getModuleAnnouncements(string $module)
    {
        // Map module names to target_type values
        $targetTypeMap = [
            'trantibum' => 'trantibum',
            'umkm' => 'umkm',
            'loker' => 'loker',
            'pelayanan' => 'pelayanan',
        ];

        $targetType = $targetTypeMap[$module] ?? $module;

        return Announcement::where('target_type', $targetType)
            ->where('is_active', true)
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString())
            ->orderBy('priority', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get Trantibum statistics for dashboard
     */
    public function getTrantibumStats(): array
    {
        return [
            'total_kejadian' => TrantibumKejadian::count(),
            'kejadian_bulan_ini' => TrantibumKejadian::whereMonth('waktu_kejadian', now()->month)
                ->whereYear('waktu_kejadian', now()->year)
                ->count(),
            'total_relawan' => TrantibumRelawan::count(),
            'kejadian_belum_ditangani' => TrantibumKejadian::where('status', '!=', 'Selesai')->count(),
        ];
    }

    /**
     * Get UMKM statistics for dashboard
     */
    public function getUmkmStats(): array
    {
        if (Schema::hasTable('umkm')) {
            return [
                'total_umkm' => Umkm::count(),
                'umkm_aktif' => Umkm::where('status', Umkm::STATUS_AKTIF)
                    ->where('is_verified', true)
                    ->count(),
                'umkm_pending' => Umkm::where('status', Umkm::STATUS_PENDING)->count(),
                'total_produk' => Schema::hasTable('umkm_products')
                    ? UmkmProduct::count()
                    : 0,
            ];
        }

        return [
            'total_umkm' => UmkmLocal::count(),
            'umkm_aktif' => UmkmLocal::where('is_active', true)
                ->where('is_verified', true)
                ->where('is_flagged', false)
                ->count(),
            'umkm_pending' => UmkmLocal::where(function ($query) {
                $query->where('is_active', false)
                    ->orWhere('is_verified', false)
                    ->orWhere('is_flagged', true);
            })->count(),
            'total_produk' => UmkmProduct::count(),
        ];
    }

    /**
     * Get Loker statistics for dashboard
     */
    public function getLokerStats(): array
    {
        if (Schema::hasTable('job_vacancies')) {
            return [
                'total_loker' => JobVacancy::count(),
                'loker_aktif' => JobVacancy::where('is_active', true)->count(),
                'loker_pending' => JobVacancy::where('is_active', false)->count(),
                'loker_ditutup' => 0,
            ];
        }

        return [
            'total_loker' => Loker::count(),
            'loker_aktif' => Loker::where('status', 'aktif')->count(),
            'loker_pending' => Loker::where('status', 'pending')->count(),
            'loker_ditutup' => Loker::where('status', 'ditutup')->count(),
        ];
    }
}
