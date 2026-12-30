<?php

namespace App\Services\WhatsApp;

use App\Models\WaSilentDigestItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for Kecamatan office hours, AI Asisten Manager quiet hours,
 * and silent-digest queueing during off-hours.
 */
class WorkingHoursGuard
{
    public const DEFAULT_MON_THU = '07:30 - 16:00 WIB';

    public const DEFAULT_FRI = '07:30 - 15:00 WIB';

    public const DEFAULT_QUIET_START = '21:00';

    public const DEFAULT_QUIET_END = '06:30';

    public const DEFAULT_DIGEST_TIME = '07:35';

    public const DEFAULT_CLOSING_TIME = '15:30';

    public function now(): Carbon
    {
        return Carbon::now('Asia/Jakarta');
    }

    /**
     * Check whether the given time falls within official Kecamatan working hours (Mon-Fri).
     */
    public function isWorkingHours(?Carbon $at = null): bool
    {
        $dt = ($at ? $at->copy() : $this->now())->timezone('Asia/Jakarta');
        $dayOfWeek = (int) $dt->dayOfWeekIso; // 1 = Mon ... 7 = Sun

        if ($dayOfWeek >= 6) {
            return false;
        }

        $profile = appProfile();
        $rawRange = $dayOfWeek === 5
            ? (string) ($profile->office_hours_fri ?? self::DEFAULT_FRI)
            : (string) ($profile->office_hours_mon_thu ?? self::DEFAULT_MON_THU);

        [$startMin, $endMin] = $this->parseTimeRange($rawRange, $dayOfWeek === 5 ? [450, 900] : [450, 960]);
        $currentMin = ((int) $dt->hour * 60) + (int) $dt->minute;

        return $currentMin >= $startMin && $currentMin <= $endMin;
    }

    /**
     * Check whether quiet hours are currently active (crosses midnight: 21:00 - 06:30 WIB).
     */
    public function isQuietHours(?Carbon $at = null): bool
    {
        $profile = appProfile();
        if ($profile && isset($profile->wa_quiet_hours_enabled) && ! $profile->wa_quiet_hours_enabled) {
            return false;
        }

        $dt = ($at ? $at->copy() : $this->now())->timezone('Asia/Jakarta');
        $currentMin = ((int) $dt->hour * 60) + (int) $dt->minute;

        $startMin = $this->parseSingleTime(self::DEFAULT_QUIET_START, 21 * 60);
        $endMin = $this->parseSingleTime(self::DEFAULT_QUIET_END, (6 * 60) + 30);

        if ($startMin > $endMin) {
            return $currentMin >= $startMin || $currentMin < $endMin;
        }

        return $currentMin >= $startMin && $currentMin < $endMin;
    }

    /**
     * Formatted office hours label for citizens/operators (no hardcoded duplicates elsewhere).
     */
    public function officeHoursSummary(): string
    {
        $profile = appProfile();
        $monThu = trim((string) ($profile->office_hours_mon_thu ?? ''));
        $fri = trim((string) ($profile->office_hours_fri ?? ''));

        $monThu = $monThu !== '' ? $monThu : self::DEFAULT_MON_THU;
        $fri = $fri !== '' ? $fri : self::DEFAULT_FRI;

        return "Senin-Kamis {$monThu}, Jumat {$fri}";
    }

    public function morningDigestTime(): string
    {
        $raw = trim((string) (appProfile()->wa_morning_digest_time ?? ''));

        return preg_match('/^\d{2}:\d{2}$/', $raw) ? $raw : self::DEFAULT_DIGEST_TIME;
    }

    public function queueSilentItem(
        string $scope,
        string $subjectType,
        int $subjectId,
        string $title,
        string $summary,
        string $priority = 'normal',
        array $payload = [],
        ?string $subjectUuid = null
    ): ?WaSilentDigestItem {
        try {
            if (! Schema::hasTable('wa_silent_digest_items')) {
                return null;
            }

            $attrs = [
                'scope' => $scope,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'priority' => $priority,
                'title' => mb_substr($title, 0, 180),
                'summary' => $summary,
                'payload' => $payload,
            ];

            if ($subjectUuid !== null && Schema::hasColumn('wa_silent_digest_items', 'subject_uuid')) {
                $attrs['subject_uuid'] = $subjectUuid;
            }

            return WaSilentDigestItem::create($attrs);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Fetch pending silent items (optionally filtered by scope). Does not mark dispatched until caller confirms.
     *
     * @return Collection<int, WaSilentDigestItem>
     */
    public function pendingSilentItems(?array $scopes = null): Collection
    {
        try {
            if (! Schema::hasTable('wa_silent_digest_items')) {
                return collect();
            }

            $q = WaSilentDigestItem::pending()->orderBy('created_at');
            if ($scopes !== null) {
                $q->whereIn('scope', $scopes);
            }

            return $q->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Mark specified silent digest item IDs as dispatched.
     *
     * @param  array<int, int>  $ids
     */
    public function markSilentItemsDispatched(array $ids): void
    {
        if (empty($ids)) {
            return;
        }

        try {
            if (! Schema::hasTable('wa_silent_digest_items')) {
                return;
            }

            WaSilentDigestItem::whereIn('id', $ids)
                ->whereNull('dispatched_at')
                ->update(['dispatched_at' => now()]);
        } catch (\Throwable) {
            // Non-blocking
        }
    }

    /**
     * @param  array{0: int, 1: int}  $fallback
     * @return array{0: int, 1: int}
     */
    protected function parseTimeRange(string $raw, array $fallback): array
    {
        if (! preg_match('/(\d{1,2})[:.](\d{2})\s*[-–]\s*(\d{1,2})[:.](\d{2})/', $raw, $m)) {
            return $fallback;
        }

        $start = ((int) $m[1] * 60) + (int) $m[2];
        $end = ((int) $m[3] * 60) + (int) $m[4];

        if ($start < 0 || $end > 1440 || $end <= $start) {
            return $fallback;
        }

        return [$start, $end];
    }

    protected function parseSingleTime(string $raw, int $fallback): int
    {
        if (! preg_match('/(\d{1,2})[:.](\d{2})/', $raw, $m)) {
            return $fallback;
        }

        $minutes = ((int) $m[1] * 60) + (int) $m[2];

        return ($minutes >= 0 && $minutes < 1440) ? $minutes : $fallback;
    }
}
