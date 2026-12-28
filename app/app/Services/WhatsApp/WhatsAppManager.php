<?php

namespace App\Services\WhatsApp;

use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\Contracts\WhatsAppProviderInterface;
use App\Services\WhatsApp\Providers\FonnteProvider;
use App\Services\WhatsApp\Providers\GenericHttpProvider;
use App\Services\WhatsApp\Providers\GowaProvider;
use App\Services\WhatsApp\Providers\UltraMsgProvider;
use App\Services\WhatsApp\Providers\WahaProvider;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp Manager / Factory
 *
 * Usage (anywhere in the app):
 *   WhatsAppManager::driver()->sendMessage($phone, $message);
 *   WhatsAppManager::driver()->checkConnection();
 *   WhatsAppManager::make('fonnte')->sendMessage(...);
 */
class WhatsAppManager
{
    /**
     * Build the provider for the currently-active setting.
     */
    public static function driver(): WhatsAppProviderInterface
    {
        $settings = WahaN8nSetting::getSettings();

        if (! $settings) {
            // No settings saved yet → fall back to WAHA using .env values
            return new WahaProvider(
                config('services.waha.url', 'http://localhost:3000'),
                config('services.waha.api_key'),
                config('services.waha.session', 'default'),
            );
        }

        return self::make($settings->active_provider ?? 'waha', $settings);
    }

    /**
     * Build a specific provider (regardless of active setting).
     *
     * @param  string  $type  'waha' | 'fonnte' | 'ultramsg' | 'generic_http'
     * @param  WahaN8nSetting|null  $settings  Loaded settings (avoids extra DB query)
     */
    public static function make(string $type, ?WahaN8nSetting $settings = null): WhatsAppProviderInterface
    {
        $settings = $settings ?? WahaN8nSetting::getSettings();

        return match ($type) {
            'gowa' => self::buildGowa($settings),
            'fonnte' => self::buildFonnte($settings),
            'ultramsg' => self::buildUltraMsg($settings),
            'generic_http' => self::buildGenericHttp($settings),
            default => self::buildWaha($settings),   // 'waha' + any unknown → WAHA
        };
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Private builders
    // ──────────────────────────────────────────────────────────────────────────

    private static function buildWaha(?WahaN8nSetting $settings): WahaProvider
    {
        return new WahaProvider(
            $settings?->waha_api_url ?? config('services.waha.url', 'http://localhost:3000'),
            $settings?->waha_api_key ?? config('services.waha.api_key'),
            $settings?->waha_session_name ?? config('services.waha.session', 'default'),
        );
    }

    private static function buildGowa(?WahaN8nSetting $settings): GowaProvider
    {
        return new GowaProvider(
            $settings?->waha_api_url ?: config('services.gowa.url', 'http://gowa:3000'),
            $settings?->waha_api_key ?: (string) config('services.gowa.basic_auth', ''),
        );
    }

    private static function buildFonnte(?WahaN8nSetting $settings): FonnteProvider
    {
        return new FonnteProvider(
            $settings?->fonnte_token ?? '',
            $settings?->fonnte_device ?? null,
        );
    }

    private static function buildUltraMsg(?WahaN8nSetting $settings): UltraMsgProvider
    {
        return new UltraMsgProvider(
            $settings?->ultramsg_instance_id ?? '',
            $settings?->ultramsg_token ?? '',
        );
    }

    private static function buildGenericHttp(?WahaN8nSetting $settings): GenericHttpProvider
    {
        $rawHeaders = $settings?->generic_http_headers ?? [];
        $headers = is_array($rawHeaders) ? $rawHeaders : [];

        $rawExtra = $settings?->generic_http_extra_body ?? [];
        $extra = is_array($rawExtra) ? $rawExtra : [];

        return new GenericHttpProvider(
            $settings?->generic_http_url ?? '',
            $headers,
            $settings?->generic_http_phone_field ?? 'target',
            $settings?->generic_http_message_field ?? 'message',
            $extra,
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Convenience helpers
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * List of all supported providers for the UI dropdown.
     */
    public static function supportedProviders(): array
    {
        return [
            'gowa' => 'GOWA (Go Lightweight — Hemat RAM)',
            'waha' => 'WAHA (Self-hosted)',
            'fonnte' => 'Fonnte',
            'ultramsg' => 'UltraMsg',
            'generic_http' => 'Generic HTTP (custom)',
        ];
    }

    /**
     * Quick-send helper — use the active driver.
     * Automatically normalizes Markdown (**bold**, ### heading, [text](url)) to native WhatsApp formatting.
     */
    public static function send(string $phone, string $message): array
    {
        try {
            $formatted = self::formatForWhatsApp($message);

            return self::driver()->sendMessage($phone, $formatted);
        } catch (\Exception $e) {
            Log::error('[WhatsAppManager] Unexpected error', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error: '.$e->getMessage()];
        }
    }

    /**
     * Convert standard Markdown from AI/templates into clean native WhatsApp formatting
     * so bold text renders cleanly without stray visible asterisks (*).
     */
    public static function formatForWhatsApp(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // 1. Convert Markdown links [label](https://url) -> plain URL or "label: URL"
        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u', function (array $m) {
            $label = trim($m[1]);
            $url = trim($m[2]);

            return str_starts_with($label, 'http') ? $url : "{$label}: {$url}";
        }, $text) ?? $text;

        // 2. Convert Markdown headings (### Title) -> WhatsApp bold (*Title*)
        $text = preg_replace('/^[ \t]*#{1,6}[ \t]+(.+?)[ \t]*#*$/mu', '*$1*', $text) ?? $text;

        // 3. Convert Markdown asterisk/dash bullets at line start (* item or - item) -> bullet dot (• item)
        $text = preg_replace('/^[ \t]*[\*\-][ \t]+/mu', '• ', $text) ?? $text;

        // 4. Convert ***bold italic*** and **bold** -> native WhatsApp *bold*
        $text = preg_replace('/\*{3}([^*\n]+?)\*{3}/u', '*$1*', $text) ?? $text;
        $text = preg_replace('/\*{2}([^*\n]+?)\*{2}/u', '*$1*', $text) ?? $text;

        // 5. Convert __underline/italic__ -> native WhatsApp _italic_
        $text = preg_replace('/__([^_\n]+?)__/u', '_$1_', $text) ?? $text;

        // 6. Collapse consecutive asterisks (**, ***) and fix unbalanced * safely per line
        //    (NEVER use a cross-span regex that eats spaces between two separate *bold* words!)
        $text = preg_replace('/\*{2,}/u', '*', $text) ?? $text;
        $lines = explode("\n", $text);
        foreach ($lines as &$line) {
            // Strip decorative AI-slop emojis for clean, authoritative civic/enterprise typography
            $line = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]+/u', '', $line) ?? $line;
            $line = preg_replace('/^[ \t]+/', '', $line) ?? $line;
            $line = preg_replace('/[ \t]{2,}/', ' ', $line) ?? $line;

            // Remove stray single * if count of * in a line is odd (prevents raw literal * showing in WA)
            $starCount = substr_count($line, '*');
            if ($starCount % 2 !== 0) {
                $line = str_replace('*', '', $line);
            } elseif ($starCount >= 2) {
                // Safely trim accidental inner spaces inside each paired *...* span from left to right
                $parts = explode('*', $line);
                $rebuilt = '';
                $total = count($parts);
                for ($i = 0; $i < $total; $i++) {
                    if ($i % 2 === 1) {
                        $inner = trim($parts[$i]);
                        $rebuilt .= $inner !== '' ? "*{$inner}*" : '';
                    } else {
                        $rebuilt .= $parts[$i];
                    }
                }
                $line = $rebuilt;
            }
        }
        unset($line);

        // Collapse excessive blank lines (max 2 consecutive newlines)
        $clean = implode("\n", $lines);
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean) ?? $clean;

        return trim($clean);
    }
}
