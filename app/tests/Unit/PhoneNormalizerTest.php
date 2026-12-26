<?php

namespace Tests\Unit;

use App\Support\PhoneNormalizer;
use PHPUnit\Framework\TestCase;

class PhoneNormalizerTest extends TestCase
{
    public function test_normalizes_local_zero_prefix_to_62(): void
    {
        $this->assertSame('6281234567890', PhoneNormalizer::toIndonesian('0812-3456-7890'));
        $this->assertSame('+6281234567890', PhoneNormalizer::toIndonesian('0812 3456 7890', true));
    }

    public function test_preserves_62_prefix_and_handles_missing_prefix(): void
    {
        $this->assertSame('628561112223', PhoneNormalizer::toIndonesian('+62 856-111-2223'));
        $this->assertSame('628561112223', PhoneNormalizer::toIndonesian('8561112223'));
    }

    public function test_handles_empty_input(): void
    {
        $this->assertSame('', PhoneNormalizer::toIndonesian(''));
        $this->assertSame('', PhoneNormalizer::toIndonesian(null));
        $this->assertSame([], PhoneNormalizer::variants(''));
    }

    public function test_returns_unique_variants(): void
    {
        $variants = PhoneNormalizer::variants('08123456789');
        $this->assertContains('628123456789', $variants);
        $this->assertContains('08123456789', $variants);
        $this->assertContains('+628123456789', $variants);
    }
}
