<?php

namespace Tests\Unit\Support;

use App\Support\NumberFormatter;
use PHPUnit\Framework\TestCase;

class NumberFormatterTest extends TestCase
{
    public function test_it_removes_unnecessary_decimal_zeros(): void
    {
        $this->assertSame('0', NumberFormatter::quantity(0));
        $this->assertSame('1', NumberFormatter::quantity(1));
        $this->assertSame('10', NumberFormatter::quantity(10));
        $this->assertSame('1.000', NumberFormatter::quantity(1000));
    }

    public function test_it_preserves_significant_decimal_places(): void
    {
        $this->assertSame('2,5', NumberFormatter::quantity(2.5));
        $this->assertSame('2,25', NumberFormatter::quantity(2.25));
        $this->assertSame('0,125', NumberFormatter::quantity(0.125));
    }

    public function test_it_handles_null_as_zero(): void
    {
        $this->assertSame('0', NumberFormatter::quantity(null));
    }
}
