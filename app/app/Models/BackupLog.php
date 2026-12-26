<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupLog extends Model
{
    public const STATUS_SUCCESS = 'success';

    public const STATUS_WARNING = 'warning';

    public const STATUS_FAILED = 'failed';

    public const RCLONE_PATH_REGEX = '/^[a-zA-Z0-9_-]+:[a-zA-Z0-9_.\/-]*$/';

    protected $fillable = [
        'trigger_type',
        'filename',
        'size_bytes',
        'sha256_checksum',
        'duration_ms',
        'local_status',
        'offsite_status',
        'encryption_type',
        'status',
        'error_message',
        'meta',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'duration_ms' => 'integer',
        'meta' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Strict validation to prevent rclone argument/path injection.
     */
    public static function isValidRclonePath(?string $path): bool
    {
        if ($path === null) {
            return false;
        }

        $trimmed = trim($path);
        if ($trimmed === '' || str_starts_with($trimmed, '-') || str_contains($trimmed, '..')) {
            return false;
        }

        return preg_match(self::RCLONE_PATH_REGEX, $trimmed) === 1;
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) ($this->size_bytes ?? 0);
        if ($bytes <= 0) {
            return '-';
        }
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1).' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return number_format($bytes / 1073741824, 2).' GB';
    }

    public static function latestHealthy(): ?self
    {
        return static::whereIn('status', [self::STATUS_SUCCESS, self::STATUS_WARNING])
            ->latest('created_at')
            ->first();
    }
}
