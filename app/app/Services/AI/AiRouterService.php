<?php

namespace App\Services\AI;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Lightweight AI cost-saving router & resilience helper.
 *
 * Uses Laravel Cache (kecamatan-redis, allkeys-lru) — never touches queue Redis:
 * 1. Per-provider circuit breaker (skips hanging Gemini/Z.AI immediately for a short cooldown).
 * 2. OpenAI daily call budget guard (protects USD billing during outages or traffic spikes).
 * 3. History trimming helper to minimize token usage on paid fallback providers.
 */
class AiRouterService
{
    public const DEFAULT_FAILURE_THRESHOLD = 2;

    public const DEFAULT_GEMINI_COOLDOWN_SECONDS = 240; // 4 minutes

    public const DEFAULT_ZAI_COOLDOWN_SECONDS = 300; // 5 minutes

    public const DEFAULT_OPENAI_COOLDOWN_SECONDS = 300; // 5 minutes

    public const DEFAULT_OPENAI_DAILY_LIMIT = 40;

    /**
     * Check whether a provider circuit is closed (available for requests).
     */
    public function isAvailable(string $provider): bool
    {
        $openUntil = Cache::get($this->openUntilKey($provider));
        if ($openUntil === null) {
            return true;
        }

        return now()->timestamp >= (int) $openUntil;
    }

    /**
     * Record a successful provider call and reset its failure counter/circuit.
     */
    public function recordSuccess(string $provider): void
    {
        Cache::forget($this->failureCountKey($provider));
        Cache::forget($this->openUntilKey($provider));
    }

    /**
     * Record a provider failure; opens the circuit after reaching threshold.
     *
     * @return bool True if this failure tripped the circuit breaker open.
     */
    public function recordFailure(
        string $provider,
        int $threshold = self::DEFAULT_FAILURE_THRESHOLD,
        int $cooldownSeconds = self::DEFAULT_GEMINI_COOLDOWN_SECONDS
    ): bool {
        $failKey = $this->failureCountKey($provider);
        $failures = (int) Cache::get($failKey, 0) + 1;
        Cache::put($failKey, $failures, now()->addSeconds(max(300, $cooldownSeconds)));

        if ($failures >= max(1, $threshold)) {
            $openUntil = now()->timestamp + max(30, $cooldownSeconds);
            Cache::put($this->openUntilKey($provider), $openUntil, now()->addSeconds(max(30, $cooldownSeconds)));

            try {
                Log::warning('AI_CIRCUIT_OPENED', [
                    'provider' => $provider,
                    'failures' => $failures,
                    'cooldown_seconds' => $cooldownSeconds,
                ]);
            } catch (\Throwable) {
            }

            return true;
        }

        return false;
    }

    /**
     * Check whether an OpenAI paid call is still within the daily Redis budget.
     */
    public function canSpendOpenAi(string $scope = 'wa', int $dailyLimit = self::DEFAULT_OPENAI_DAILY_LIMIT): bool
    {
        if ($dailyLimit <= 0) {
            return false;
        }

        return $this->getOpenAiUsageToday($scope) < $dailyLimit;
    }

    /**
     * Increment today's OpenAI call counter for the given scope.
     */
    public function recordOpenAiUsage(string $scope = 'wa'): int
    {
        $key = $this->openAiDailyKey($scope);
        $ttl = $this->secondsUntilEndOfDayBuffer();

        $current = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $current, $ttl);

        return $current;
    }

    /**
     * Get today's OpenAI call count for the given scope.
     */
    public function getOpenAiUsageToday(string $scope = 'wa'): int
    {
        return (int) Cache::get($this->openAiDailyKey($scope), 0);
    }

    /**
     * Trim conversation history to keep paid fallback token costs minimal.
     *
     * @param  array<int, array<string, mixed>>  $history
     * @return array<int, array<string, mixed>>
     */
    public function trimHistoryForBudget(array $history, int $maxMessages = 6): array
    {
        if ($maxMessages <= 0) {
            return [];
        }

        return array_values(array_slice($history, -$maxMessages));
    }

    /**
     * Diagnostic snapshot for a provider's circuit breaker.
     *
     * @return array{provider: string, available: bool, failures: int, open_until: ?int}
     */
    public function getCircuitState(string $provider): array
    {
        $openUntil = Cache::get($this->openUntilKey($provider));

        return [
            'provider' => $provider,
            'available' => $this->isAvailable($provider),
            'failures' => (int) Cache::get($this->failureCountKey($provider), 0),
            'open_until' => $openUntil !== null ? (int) $openUntil : null,
        ];
    }

    protected function failureCountKey(string $provider): string
    {
        return 'ai_cb:'.$this->normalizeProvider($provider).':failures';
    }

    protected function openUntilKey(string $provider): string
    {
        return 'ai_cb:'.$this->normalizeProvider($provider).':open_until';
    }

    protected function openAiDailyKey(string $scope): string
    {
        $date = Carbon::now('Asia/Jakarta')->format('Y-m-d');
        $cleanScope = preg_replace('/[^a-z0-9_-]/', '', mb_strtolower($scope)) ?: 'wa';

        return "ai_openai_daily:{$cleanScope}:{$date}";
    }

    protected function normalizeProvider(string $provider): string
    {
        $p = preg_replace('/[^a-z0-9_-]/', '', mb_strtolower($provider)) ?: 'unknown';

        return $p === 'zhipu' ? 'zai' : $p;
    }

    protected function secondsUntilEndOfDayBuffer(): int
    {
        $now = Carbon::now('Asia/Jakarta');
        $end = $now->copy()->endOfDay()->addHour();

        return max(3600, abs((int) $now->diffInSeconds($end)));
    }
}
