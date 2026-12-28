<?php

namespace Tests\Feature;

use App\Http\Middleware\ApiTokenMiddleware;
use App\Services\HtmlSanitizerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityHardeningBatchTwoTest extends TestCase
{
    public function test_html_sanitizer_strips_dangerous_tags_and_attributes_while_keeping_safe_article_markup(): void
    {
        $sanitizer = new HtmlSanitizerService;

        $dirty = '<p onclick="alert(1)">Halo <strong>Warga</strong></p>'
            .'<script>alert("xss")</script>'
            .'<style>body{display:none}</style>'
            .'<iframe src="https://evil.example"></iframe>'
            .'<img src="x" onerror="alert(2)">'
            .'<ul><li>Poin 1</li></ul>';

        $clean = $sanitizer->sanitizeArticle($dirty);

        $this->assertStringContainsString('<p>Halo <strong>Warga</strong></p>', $clean);
        $this->assertStringContainsString('<ul><li>Poin 1</li></ul>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<style', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('alert(', $clean);
    }

    public function test_html_sanitizer_escapes_plain_text_without_html_tags(): void
    {
        $sanitizer = new HtmlSanitizerService;

        $plain = "Baris 1 <script>alert(1)</script>\nBaris 2";
        $clean = $sanitizer->sanitizeArticle($plain);

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $clean);
        $this->assertStringContainsString('<br />', $clean);
    }

    public function test_legacy_api_token_logs_deprecation_without_raw_token_and_respects_kill_switch(): void
    {
        $secretToken = 'legacy-secret-token-for-test-only';
        Config::set('services.api_tokens.whatsapp', $secretToken);
        Config::set('services.api_tokens.dashboard', null);
        Config::set('services.api_tokens.allow_legacy', true);
        RateLimiter::clear('api_legacy:env_whatsapp:127.0.0.1');

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($secretToken): bool {
                $encoded = json_encode($context);

                return $message === 'Deprecated legacy API token used'
                    && ($context['source'] ?? null) === 'env_whatsapp'
                    && ! str_contains((string) $encoded, $secretToken);
            });

        $middleware = new ApiTokenMiddleware;
        $request = Request::create('/api/whatsapp/handle', 'POST');
        $request->headers->set('Authorization', 'Bearer '.$secretToken);

        $response = $middleware->handle($request, fn () => new Response('ok', 200));
        $this->assertSame(200, $response->getStatusCode());

        // Disable legacy fallback tokens via kill-switch
        Config::set('services.api_tokens.allow_legacy', false);
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($secretToken): bool {
                $encoded = json_encode($context);

                return $message === 'Unauthorized API access attempt with INVALID token'
                    && ! array_key_exists('token_prefix', $context)
                    && ! str_contains((string) $encoded, $secretToken);
            });

        $blocked = $middleware->handle($request, fn () => new Response('ok', 200));
        $this->assertSame(401, $blocked->getStatusCode());
    }
}
