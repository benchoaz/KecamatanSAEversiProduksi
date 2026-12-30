<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class AiTrustedNumber extends Model
{
    use HasFactory;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_CONTRIBUTOR = 'contributor';

    public const SCOPE_CAMAT = 'camat';

    public const SCOPE_PELAYANAN_CAPIL = 'pelayanan_capil';

    public const SCOPE_PEMERINTAHAN = 'pemerintahan';

    public const SCOPE_KESRA = 'kesra';

    public const SCOPE_PENGADUAN = 'pengaduan';

    public const SCOPE_UMKM_EKONOMI = 'umkm_ekonomi';

    public const SCOPE_HUMAS_BERITA = 'humas_berita';

    public const SCOPE_TRANTIBUM = 'trantibum';

    public const SCOPE_SISTEM_KEAMANAN = 'sistem_keamanan';

    public const ALL_SCOPES = [
        self::SCOPE_CAMAT,
        self::SCOPE_PELAYANAN_CAPIL,
        self::SCOPE_PEMERINTAHAN,
        self::SCOPE_KESRA,
        self::SCOPE_PENGADUAN,
        self::SCOPE_UMKM_EKONOMI,
        self::SCOPE_HUMAS_BERITA,
        self::SCOPE_TRANTIBUM,
        self::SCOPE_SISTEM_KEAMANAN,
    ];

    public const MAX_PIN_ATTEMPTS = 3;

    public const PIN_LOCK_MINUTES = 30;

    protected $fillable = [
        'user_id',
        'phone_number',
        'lid_identifier',
        'telegram_chat_id',
        'name',
        'position',
        'role',
        'scopes',
        'pin_hash',
        'pin_failed_attempts',
        'pin_locked_until',
        'is_active',
        'on_duty',
        'can_create_news',
        'can_auto_publish_news',
        'can_create_umkm_promo',
        'can_auto_publish_umkm_promo',
        'last_command_at',
        'created_by',
    ];

    protected $hidden = [
        'pin_hash',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'scopes' => 'array',
        'is_active' => 'boolean',
        'on_duty' => 'boolean',
        'pin_failed_attempts' => 'integer',
        'pin_locked_until' => 'datetime',
        'can_create_news' => 'boolean',
        'can_auto_publish_news' => 'boolean',
        'can_create_umkm_promo' => 'boolean',
        'can_auto_publish_umkm_promo' => 'boolean',
        'last_command_at' => 'datetime',
    ];

    public static function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if ($clean === '') {
            return '';
        }
        if (str_starts_with($clean, '0')) {
            return '62'.substr($clean, 1);
        }
        if (! str_starts_with($clean, '62')) {
            return '62'.$clean;
        }

        return $clean;
    }

    public static function findActiveByPhone(string $phone): ?self
    {
        $normalized = static::normalizePhone($phone);
        $rawDigits = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if ($normalized === '' && $rawDigits === '') {
            return null;
        }

        $record = static::where('is_active', true)
            ->where(function ($q) use ($normalized, $rawDigits) {
                if ($normalized !== '') {
                    $q->where('phone_number', $normalized);
                }
                if ($rawDigits !== '') {
                    $q->orWhere('lid_identifier', $rawDigits);
                }
            })
            ->first();

        return ($record && $record->isEffectivelyActive()) ? $record : null;
    }

    public static function findActiveByTelegramChatId(string $chatId): ?self
    {
        $clean = trim($chatId);
        if ($clean === '') {
            return null;
        }

        $record = static::where('is_active', true)
            ->where('telegram_chat_id', $clean)
            ->first();

        return ($record && $record->isEffectivelyActive()) ? $record : null;
    }

    public function isEffectivelyActive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->user_id !== null) {
            $linkedUser = $this->relationLoaded('user') ? $this->user : $this->user()->first();
            if (! $linkedUser) {
                return false;
            }
            if (strtolower((string) ($linkedUser->status ?? 'aktif')) !== 'aktif') {
                return false;
            }
        }

        return true;
    }

    public function hasScope(string $scope): bool
    {
        if ($this->role === self::ROLE_SUPER_ADMIN && $this->scopes === null) {
            return true;
        }

        return is_array($this->scopes) && in_array($scope, $this->scopes, true);
    }

    public function canExecuteMutation(): bool
    {
        return $this->isEffectivelyActive() && $this->user_id !== null;
    }

    public function hasPin(): bool
    {
        return ! empty($this->pin_hash);
    }

    public function isPinLocked(): bool
    {
        return $this->pin_locked_until !== null && $this->pin_locked_until->isFuture();
    }

    public function pinLockRemainingMinutes(): int
    {
        if (! $this->isPinLocked()) {
            return 0;
        }

        return max(1, (int) ceil(abs(now()->diffInSeconds($this->pin_locked_until)) / 60));
    }

    /**
     * Fail-closed PIN verification: rejects when PIN is unset or account is locked.
     */
    public function verifyPinFailClosed(string $pin): bool
    {
        if (! $this->hasPin() || $this->isPinLocked()) {
            return false;
        }

        return Hash::check(trim($pin), $this->pin_hash);
    }

    public function verifyPin(string $pin): bool
    {
        return $this->verifyPinFailClosed($pin);
    }

    /**
     * Record a failed PIN attempt (shared across WhatsApp & Telegram).
     *
     * @return array{attempts: int, locked: bool, locked_until: ?Carbon}
     */
    public function recordPinFailure(): array
    {
        $attempts = ((int) ($this->pin_failed_attempts ?? 0)) + 1;

        if ($attempts >= self::MAX_PIN_ATTEMPTS) {
            $lockedUntil = now()->addMinutes(self::PIN_LOCK_MINUTES);
            $this->pin_failed_attempts = 0;
            $this->pin_locked_until = $lockedUntil;
            $this->save();

            return [
                'attempts' => self::MAX_PIN_ATTEMPTS,
                'locked' => true,
                'locked_until' => $lockedUntil,
            ];
        }

        $this->pin_failed_attempts = $attempts;
        $this->save();

        return [
            'attempts' => $attempts,
            'locked' => false,
            'locked_until' => null,
        ];
    }

    public function resetPinFailures(): void
    {
        if ((int) ($this->pin_failed_attempts ?? 0) === 0 && $this->pin_locked_until === null) {
            return;
        }

        $this->pin_failed_attempts = 0;
        $this->pin_locked_until = null;
        $this->save();
    }

    public function canManageGlobalMemories(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_EDITOR], true);
    }

    public function canModifySystemInstruction(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function canCreateNews(): bool
    {
        return (bool) $this->is_active && ((bool) $this->can_create_news || $this->role === self::ROLE_SUPER_ADMIN);
    }

    public function canAutoPublishNews(): bool
    {
        return $this->canCreateNews() && ((bool) $this->can_auto_publish_news || $this->role === self::ROLE_SUPER_ADMIN);
    }

    public function canCreateUmkmPromo(): bool
    {
        return (bool) $this->is_active && (
            (bool) ($this->can_create_umkm_promo ?? true)
            || (bool) $this->can_create_news
            || in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_EDITOR], true)
        );
    }

    public function canAutoPublishUmkmPromo(): bool
    {
        return $this->canCreateUmkmPromo() && (
            (bool) ($this->can_auto_publish_umkm_promo ?? false)
            || (bool) $this->can_auto_publish_news
            || in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_EDITOR], true)
        );
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_EDITOR => 'Editor',
            self::ROLE_CONTRIBUTOR => 'Kontributor',
            default => ucfirst((string) $this->role),
        };
    }

    public function memories()
    {
        return $this->hasMany(AiGlobalMemory::class, 'source_trusted_number_id');
    }

    public function commandLogs()
    {
        return $this->hasMany(AiCommandLog::class, 'trusted_number_id')->orderByDesc('created_at');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
