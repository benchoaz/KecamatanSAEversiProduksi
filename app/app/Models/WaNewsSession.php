<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WaNewsSession extends Model
{
    use HasFactory;

    public const STATE_CHOOSE_MODE = 'choose_mode';

    public const STATE_STORY_INPUT = 'story_input';

    public const STATE_COLLECTING = 'collecting_input';

    public const STATE_CLARIFYING = 'clarifying_5w1h';

    public const STATE_PREVIEW = 'preview_confirmation';

    public const STATE_INTERVIEW = 'interview_5w1h';

    public const STATE_CONFIRM_DATA = 'confirm_data';

    public const STATE_COMPLETED = 'completed';

    public const STATE_CANCELLED = 'cancelled';

    public const STATE_EXPIRED = 'expired';

    protected $fillable = [
        'trusted_number_id',
        'phone',
        'berita_id',
        'state',
        'raw_inputs',
        'media_paths',
        'extracted_5w1h',
        'ai_draft',
        'clarification_round',
        'selected_website_ids',
        'selected_social_ids',
        'last_message_hash',
        'expires_at',
    ];

    protected $casts = [
        'raw_inputs' => 'array',
        'media_paths' => 'array',
        'extracted_5w1h' => 'array',
        'ai_draft' => 'array',
        'selected_website_ids' => 'array',
        'selected_social_ids' => 'array',
        'clarification_round' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function trustedNumber()
    {
        return $this->belongsTo(AiTrustedNumber::class, 'trusted_number_id');
    }

    public function berita()
    {
        return $this->belongsTo(Berita::class, 'berita_id');
    }

    public static function activeStates(): array
    {
        return [
            self::STATE_CHOOSE_MODE,
            self::STATE_STORY_INPUT,
            self::STATE_INTERVIEW,
            self::STATE_CONFIRM_DATA,
            self::STATE_COLLECTING,
            self::STATE_CLARIFYING,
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
