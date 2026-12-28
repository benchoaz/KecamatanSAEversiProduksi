<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-phone rate limiter & human-handoff bot pause manager for WhatsApp Bot.
 *
 * Uses cache keys scoped to normalized phone numbers so all citizens behind
 * the single GOWA container IP never throttle each other.
 */
class WaRateLimiter
{
    public const CHAT_MAX_PER_MINUTE = 25;

    public const AI_MAX_PER_MINUTE = 6;

    public const AI_MAX_PER_HOUR = 30;

    public const DEFAULT_PAUSE_MINUTES = 30;

    public static function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', explode('@', $phone)[0]) ?? '';
        if (str_starts_with($clean, '0')) {
            return '62'.substr($clean, 1);
        }

        return $clean;
    }

    /**
     * General inbound chat rate limit per citizen phone number.
     */
    public static function allowChat(string $phone): bool
    {
        $key = 'wa_chat_rl:'.self::normalizePhone($phone);

        if (RateLimiter::tooManyAttempts($key, self::CHAT_MAX_PER_MINUTE)) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * AI provider rate limit per citizen phone number (protects Gemini Free Tier quota).
     */
    public static function allowAi(string $phone): bool
    {
        $norm = self::normalizePhone($phone);
        $minKey = 'wa_ai_rl_min:'.$norm;
        $hrKey = 'wa_ai_rl_hr:'.$norm;

        if (RateLimiter::tooManyAttempts($minKey, self::AI_MAX_PER_MINUTE)) {
            return false;
        }

        if (RateLimiter::tooManyAttempts($hrKey, self::AI_MAX_PER_HOUR)) {
            return false;
        }

        RateLimiter::hit($minKey, 60);
        RateLimiter::hit($hrKey, 3600);

        return true;
    }

    /**
     * Pause automated bot replies for a citizen (e.g. when an officer sends a manual reply).
     */
    public static function pauseBot(string $phone, int $minutes = self::DEFAULT_PAUSE_MINUTES): void
    {
        $norm = self::normalizePhone($phone);
        if ($norm === '') {
            return;
        }

        Cache::put('wa_bot_paused:'.$norm, now()->toIso8601String(), now()->addMinutes(max(1, $minutes)));
    }

    public static function isBotPaused(string $phone): bool
    {
        $norm = self::normalizePhone($phone);
        if ($norm === '') {
            return false;
        }

        return Cache::has('wa_bot_paused:'.$norm);
    }

    public static function resumeBot(string $phone): void
    {
        $norm = self::normalizePhone($phone);
        if ($norm === '') {
            return;
        }

        Cache::forget('wa_bot_paused:'.$norm);
    }
}
