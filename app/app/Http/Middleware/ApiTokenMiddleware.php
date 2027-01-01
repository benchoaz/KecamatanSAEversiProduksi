<?php

namespace App\Http\Middleware;

use App\Models\ApiAccessLog;
use App\Models\ApiToken;
use App\Models\WahaN8nSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenMiddleware
{
    /**
     * Handle an incoming request for API authentication.
     *
     * Supports both:
     * - Database-stored hashed tokens (with granular abilities, expiration, and per-token rate limit)
     * - Legacy env/dashboard-based tokens for backward compatibility (WHATSAPP_API_TOKEN / n8n)
     *
     * @param  string|null  $ability  Required ability for this endpoint
     */
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        // 1. Try Bearer token
        $token = $request->bearerToken();

        // 2. Fallback to custom header X-API-TOKEN (in case Authorization is stripped by proxy)
        if (empty($token)) {
            $token = $request->header('X-API-TOKEN');
        }

        if (empty($token)) {
            Log::warning('API access attempt with NO token provided', [
                'ip' => $request->ip(),
                'path' => $request->path(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. No API token provided.',
                'error' => [
                    'code' => 'UNAUTHORIZED_MISSING_TOKEN',
                    'message' => 'Kunci akses (Bearer token) tidak ditemukan pada header permintaan.',
                ],
            ], 401);
        }

        // First, try database token validation
        $apiToken = $this->validateDatabaseToken($token);

        if ($apiToken) {
            $startedAt = microtime(true);

            // Enforce per-token rate limit
            $maxAttempts = max(10, (int) ($apiToken->rate_limit_per_minute ?? 60));
            $rateKey = 'api_token:'.$apiToken->id;

            if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
                $retryAfter = RateLimiter::availableIn($rateKey);
                $this->recordAccessLog($apiToken->id, $request, 429, $startedAt);

                return response()->json([
                    'success' => false,
                    'message' => 'Too many requests. Rate limit exceeded.',
                    'error' => [
                        'code' => 'RATE_LIMIT_EXCEEDED',
                        'message' => "Batas permintaan ({$maxAttempts}/menit) terlampaui. Coba lagi dalam {$retryAfter} detik.",
                    ],
                ], 429)->header('Retry-After', (string) $retryAfter);
            }

            RateLimiter::hit($rateKey, 60);

            // Check if token has required ability
            if ($ability && ! $apiToken->can($ability)) {
                $this->recordAccessLog($apiToken->id, $request, 403, $startedAt);

                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden. Token lacks required ability: '.$ability,
                    'error' => [
                        'code' => 'FORBIDDEN_SCOPE',
                        'message' => "Kunci akses ini tidak memiliki izin '{$ability}'.",
                    ],
                ], 403);
            }

            // Update last used timestamp (throttled in model)
            $apiToken->markAsUsed();

            // Add token to request for controllers
            $request->attributes->set('api_token', $apiToken);

            $response = $next($request);
            $this->recordAccessLog($apiToken->id, $request, $response->getStatusCode(), $startedAt);

            return $response;
        }

        // Legacy fallback tokens (backward compatibility for active WhatsApp/n8n workflows)
        // Deprecated: migrasikan ke ApiToken database ter-hash, lalu set ALLOW_LEGACY_API_TOKENS=false.
        if (config('services.api_tokens.allow_legacy', false)) {
            $legacySource = $this->matchLegacyTokenSource((string) $token);

            if ($legacySource !== null) {
                $rateKey = 'api_legacy:'.$legacySource.':'.$request->ip();
                $maxAttempts = 60;

                if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
                    $retryAfter = RateLimiter::availableIn($rateKey);

                    return response()->json([
                        'success' => false,
                        'message' => 'Too many requests. Rate limit exceeded.',
                        'error' => [
                            'code' => 'RATE_LIMIT_EXCEEDED',
                            'message' => "Batas permintaan ({$maxAttempts}/menit) terlampaui. Coba lagi dalam {$retryAfter} detik.",
                        ],
                    ], 429)->header('Retry-After', (string) $retryAfter);
                }

                RateLimiter::hit($rateKey, 60);

                $legacyAllowedAbilities = [
                    'env_whatsapp' => ['umkm-read', 'faq-read', 'owner-verify', 'owner-toggle'],
                    'db_n8n' => ['umkm-read', 'faq-read', 'owner-verify', 'owner-toggle'],
                    'env_dashboard' => ['umkm-read', 'faq-read', 'stats-read'],
                ];
                if ($ability !== null && ! in_array($ability, $legacyAllowedAbilities[$legacySource] ?? [], true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden. Legacy token lacks required ability: '.$ability,
                        'error' => [
                            'code' => 'FORBIDDEN_SCOPE',
                            'message' => "Kunci akses legacy tidak memiliki izin '{$ability}'.",
                        ],
                    ], 403);
                }

                Log::warning('Deprecated legacy API token used', [
                    'source' => $legacySource,
                    'ip' => $request->ip(),
                    'path' => $request->path(),
                    'ability' => $ability,
                ]);

                return $next($request);
            }
        }

        // Log unauthorized attempt without exposing token prefix or value
        Log::warning('Unauthorized API access attempt with INVALID token', [
            'ip' => $request->ip(),
            'path' => $request->path(),
            'token_len' => strlen($token),
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Unauthorized. Invalid or revoked API token.',
            'error' => [
                'code' => 'UNAUTHORIZED_INVALID_TOKEN',
                'message' => 'Kunci akses tidak valid, sudah dicabut, atau telah kedaluwarsa.',
            ],
        ], 401);
    }

    /**
     * Validate a token against the database.
     */
    private function validateDatabaseToken(string $plainToken): ?ApiToken
    {
        $hashedToken = ApiToken::hashToken($plainToken);

        $apiToken = ApiToken::where('token', $hashedToken)->first();

        if (! $apiToken || ! $apiToken->isValid()) {
            return null;
        }

        return $apiToken;
    }

    /**
     * Record a lightweight audit entry in api_access_logs without risking request failures.
     */
    private function recordAccessLog(?int $apiTokenId, Request $request, int $statusCode, float $startedAt): void
    {
        try {
            ApiAccessLog::create([
                'api_token_id' => $apiTokenId,
                'method' => strtoupper($request->method()),
                'endpoint' => '/'.ltrim($request->path(), '/'),
                'status_code' => $statusCode,
                'ip_address' => $request->ip(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never disrupt API responses if audit logging fails or table is not yet migrated
        }
    }

    /**
     * Match a plain token against configured legacy fallback tokens.
     * Returns only a safe source identifier (never the token value).
     */
    private function matchLegacyTokenSource(string $token): ?string
    {
        $whatsappToken = config('services.api_tokens.whatsapp');
        if (! empty($whatsappToken) && hash_equals((string) $whatsappToken, $token)) {
            return 'env_whatsapp';
        }

        $dashboardToken = config('services.api_tokens.dashboard');
        if (! empty($dashboardToken) && hash_equals((string) $dashboardToken, $token)) {
            return 'env_dashboard';
        }

        $n8nSetting = WahaN8nSetting::getSettings();
        $dbN8nToken = $n8nSetting ? $n8nSetting->n8n_token : null;
        if (! empty($dbN8nToken) && hash_equals((string) $dbN8nToken, $token)) {
            return 'db_n8n';
        }

        return null;
    }
}
