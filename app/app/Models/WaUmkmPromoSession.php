<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaUmkmPromoSession extends Model
{
    use HasFactory;

    public const STATE_CHOOSE_MODE = 'choose_mode';

    public const STATE_GUIDED_INPUT = 'guided_input';

    public const STATE_STORY_INPUT = 'story_input';

    public const STATE_CONFIRM_DATA = 'confirm_data';

    public const STATE_PREVIEW = 'preview_confirmation';

    public const STATE_COMPLETED = 'completed';

    public const STATE_CANCELLED = 'cancelled';

    public const STATE_EXPIRED = 'expired';

    protected $fillable = [
        'trusted_number_id',
        'phone',
        'umkm_id',
        'campaign_id',
        'state',
        'mode',
        'raw_inputs',
        'media_paths',
        'extracted_data',
        'ai_draft',
        'last_message_hash',
        'expires_at',
    ];

    protected $casts = [
        'raw_inputs' => 'array',
        'media_paths' => 'array',
        'extracted_data' => 'array',
        'ai_draft' => 'array',
        'expires_at' => 'datetime',
    ];

    public function trustedNumber()
    {
        return $this->belongsTo(AiTrustedNumber::class, 'trusted_number_id');
    }

    public function umkm()
    {
        return $this->belongsTo(Umkm::class, 'umkm_id');
    }

    public function campaign()
    {
        return $this->belongsTo(UmkmBlastCampaign::class, 'campaign_id');
    }

    public static function activeStates(): array
    {
        return [
            self::STATE_CHOOSE_MODE,
            self::STATE_GUIDED_INPUT,
            self::STATE_STORY_INPUT,
            self::STATE_CONFIRM_DATA,
            self::STATE_PREVIEW,
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public static function findActiveForPhone(string $phone): ?self
    {
        $session = static::where('phone', $phone)
            ->whereIn('state', self::activeStates())
            ->latest()
            ->first();

        if ($session && $session->isExpired()) {
            $session->update(['state' => self::STATE_EXPIRED]);

            return null;
        }

        return $session;
    }
}
