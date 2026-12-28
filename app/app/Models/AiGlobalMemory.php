<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiGlobalMemory extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending_approval';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_ARCHIVED = 'archived';

    public const CATEGORIES = [
        'pengumuman' => 'Pengumuman',
        'layanan' => 'Layanan & Blanko',
        'jadwal' => 'Jadwal & Jam Operasional',
        'kegiatan' => 'Kegiatan & Acara',
        'kebijakan' => 'Kebijakan Daerah',
        'pejabat' => 'Pejabat & Struktur',
        'instruksi_ai' => 'Instruksi Perilaku AI',
    ];

    protected $fillable = [
        'topic_key',
        'category',
        'title',
        'content',
        'priority',
        'status',
        'valid_from',
        'expires_at',
        'supersedes_id',
        'source_type',
        'source_trusted_number_id',
        'created_by_user_id',
        'approved_by',
    ];

    protected $casts = [
        'priority' => 'integer',
        'valid_from' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function scopeActiveNow(Builder $query): Builder
    {
        $now = Carbon::now('Asia/Jakarta');

        return $query->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now);
            })
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now);
            });
    }

    public function getCodeAttribute(): string
    {
        return 'M-'.$this->id;
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    protected static function booted()
    {
        static::saved(fn () => \Illuminate\Support\Facades\Cache::forget('whatsapp_ai_knowledge_blocks_v2'));
        static::deleted(fn () => \Illuminate\Support\Facades\Cache::forget('whatsapp_ai_knowledge_blocks_v2'));
    }

    public function trustedNumber()
    {
        return $this->belongsTo(AiTrustedNumber::class, 'source_trusted_number_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function supersedes()
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
