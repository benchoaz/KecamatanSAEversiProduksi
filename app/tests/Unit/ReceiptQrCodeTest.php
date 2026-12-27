<?php

namespace Tests\Unit;

use App\Http\Controllers\ReceiptController;
use ReflectionMethod;
use Tests\TestCase;

class ReceiptQrCodeTest extends TestCase
{
    public function test_builds_valid_svg_qr_code(): void
    {
        $controller = new ReceiptController;
        $method = new ReflectionMethod($controller, 'buildSvgQr');
        $method->setAccessible(true);

        $svg = $method->invoke($controller, 'https://kecamatanbesuk.web.id/tracking?q=test-uuid', 200);

        $this->assertIsString($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
    }
}
