<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MasterLayanan extends Model
{
    use HasFactory;

    protected $table = 'master_layanan';

    protected $fillable = [
        'nama_layanan',
        'slug',
        'deskripsi_syarat',
        'attachment_requirements',
        'estimasi_waktu',
        'ikon',
        'warna_bg',
        'warna_text',
        'is_active',
        'urutan',
        'is_popular',
        'link_type',
        'custom_link',
        'has_nodes',
        'requires_desa_confirmation',
        'desa_sla_hours',
        'handler_scope',
        'requires_camat_sign',
    ];

    public function serviceNodes(): HasMany
    {
        return $this->hasMany(ServiceNode::class, 'master_layanan_id')
            ->whereNull('parent_id')
            ->orderBy('urutan');
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(ServiceNode::class, 'master_layanan_id');
    }

    protected $casts = [
        'is_active' => 'boolean',
        'is_popular' => 'boolean',
        'urutan' => 'integer',
        'attachment_requirements' => 'array',
        'requires_desa_confirmation' => 'boolean',
        'desa_sla_hours' => 'integer',
        'requires_camat_sign' => 'boolean',
    ];

    /**
     * Boot function for model events.
     */
    protected static function booted()
    {
        static::saving(function ($layanan) {
            if (empty($layanan->slug) && ! empty($layanan->nama_layanan)) {
                $layanan->slug = Str::slug($layanan->nama_layanan);
            }
        });

        static::saved(fn () => Cache::forget('whatsapp_ai_knowledge_blocks_v2'));
        static::deleted(fn () => Cache::forget('whatsapp_ai_knowledge_blocks_v2'));
    }
}
