<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class AiTrustedNumber extends Model
{
    use HasFactory;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_CONTRIBUTOR = 'contributor';

    protected $fillable = [
        'phone_number',
        'lid_identifier',
        'name',
        'position',
        'role',
        'pin_hash',
        'is_active',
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
        'is_active' => 'boolean',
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

        return static::where('is_active', true)
            ->where(function ($q) use ($normalized, $rawDigits) {
                if ($normalized !== '') {
                    $q->where('phone_number', $normalized);
                }
                if ($rawDigits !== '') {
                    $q->orWhere('lid_identifier', $rawDigits);
                }
            })
            ->first();
    }

    public function hasPin(): bool
    {
        return ! empty($this->pin_hash);
    }

    public function verifyPin(string $pin): bool
    {
        if (! $this->hasPin()) {
            return true;
        }

        return Hash::check(trim($pin), $this->pin_hash);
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

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
