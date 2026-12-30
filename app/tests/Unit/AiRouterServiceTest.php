<?php

namespace Tests\Unit;

use App\Services\AI\AiRouterService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AiRouterServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_circuit_breaker_opens_after_threshold_and_resets_on_success(): void
    {
        $router = new AiRouterService;

        $this->assertTrue($router->isAvailable('gemini'));
        $this->assertFalse($router->recordFailure('gemini', threshold: 2, cooldownSeconds: 120));
        $this->assertTrue($router->isAvailable('gemini'));

        // Second failure trips the circuit open
        $this->assertTrue($router->recordFailure('gemini', threshold: 2, cooldownSeconds: 120));
        $this->assertFalse($router->isAvailable('gemini'));

        $state = $router->getCircuitState('gemini');
        $this->assertFalse($state['available']);
        $this->assertSame(2, $state['failures']);
        $this->assertNotNull($state['open_until']);

        // Other provider stays isolated and available
        $this->assertTrue($router->isAvailable('zai'));

        // Success resets the circuit
        $router->recordSuccess('gemini');
        $this->assertTrue($router->isAvailable('gemini'));
        $this->assertSame(0, $router->getCircuitState('gemini')['failures']);
    }

    public function test_zhipu_alias_normalizes_to_zai_circuit(): void
    {
        $router = new AiRouterService;

        $router->recordFailure('zhipu', threshold: 1, cooldownSeconds: 60);
        $this->assertFalse($router->isAvailable('zai'));
        $this->assertFalse($router->isAvailable('zhipu'));

        $router->recordSuccess('zai');
        $this->assertTrue($router->isAvailable('zhipu'));
    }

    public function test_openai_daily_budget_guard_and_scope_isolation(): void
    {
        $router = new AiRouterService;

        $this->assertTrue($router->canSpendOpenAi('wa', dailyLimit: 2));
        $this->assertSame(0, $router->getOpenAiUsageToday('wa'));

        $this->assertSame(1, $router->recordOpenAiUsage('wa'));
        $this->assertTrue($router->canSpendOpenAi('wa', dailyLimit: 2));

        $this->assertSame(2, $router->recordOpenAiUsage('wa'));
        $this->assertFalse($router->canSpendOpenAi('wa', dailyLimit: 2));

        // Different scope has its own counter
        $this->assertTrue($router->canSpendOpenAi('web', dailyLimit: 2));
        $this->assertSame(0, $router->getOpenAiUsageToday('web'));

        // Zero limit always denies spending
        $this->assertFalse($router->canSpendOpenAi('web', dailyLimit: 0));
    }

    public function test_trim_history_for_budget_keeps_latest_messages(): void
    {
        $router = new AiRouterService;

        $history = [
            ['role' => 'user', 'content' => '1'],
            ['role' => 'assistant', 'content' => '2'],
            ['role' => 'user', 'content' => '3'],
            ['role' => 'assistant', 'content' => '4'],
            ['role' => 'user', 'content' => '5'],
            ['role' => 'assistant', 'content' => '6'],
        ];

        $trimmed = $router->trimHistoryForBudget($history, 4);
        $this->assertCount(4, $trimmed);
        $this->assertSame('3', $trimmed[0]['content']);
        $this->assertSame('6', $trimmed[3]['content']);
        $this->assertSame([], $router->trimHistoryForBudget($history, 0));
    }
}
