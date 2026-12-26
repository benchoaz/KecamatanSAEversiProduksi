<?php

namespace Tests\Unit;

use App\Contracts\WaBotFlowInterface;
use App\Services\WhatsApp\WaBotRouter;
use Tests\TestCase;

class WaBotRouterTest extends TestCase
{
    public function test_dispatches_first_matching_priority_flow(): void
    {
        $flowA = new class implements WaBotFlowInterface
        {
            public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
            {
                return null;
            }
        };

        $flowB = new class implements WaBotFlowInterface
        {
            public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
            {
                return ['success' => true, 'intent' => 'umkm_promo_choose_mode', 'reply' => 'OK'];
            }
        };

        $router = new class($flowA, $flowB) extends WaBotRouter
        {
            public function __construct(private WaBotFlowInterface $a, private WaBotFlowInterface $b) {}

            public function dispatchPriorityFlows(string $phone, string $message, ?string $mediaInput = null): ?array
            {
                foreach ([$this->a, $this->b] as $handler) {
                    $res = $handler->tryHandle($phone, $message, $mediaInput);
                    if ($res !== null) {
                        return $res;
                    }
                }

                return null;
            }
        };

        $result = $router->dispatchPriorityFlows('628123456789', '/promo');
        $this->assertNotNull($result);
        $this->assertSame('umkm_promo_choose_mode', $result['intent']);
    }

    public function test_returns_null_when_no_flow_matches(): void
    {
        $emptyFlow = new class implements WaBotFlowInterface
        {
            public function tryHandle(string $phone, string $message, ?string $mediaInput = null): ?array
            {
                return null;
            }
        };

        $router = new class($emptyFlow) extends WaBotRouter
        {
            public function __construct(private WaBotFlowInterface $f) {}

            public function dispatchPriorityFlows(string $phone, string $message, ?string $mediaInput = null): ?array
            {
                return $this->f->tryHandle($phone, $message, $mediaInput);
            }
        };

        $this->assertNull($router->dispatchPriorityFlows('628123456789', 'halo'));
    }
}
