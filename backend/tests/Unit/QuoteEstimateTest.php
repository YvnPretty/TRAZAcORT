<?php

namespace Tests\Unit;

use App\Support\QuoteEstimate;
use PHPUnit\Framework\TestCase;

final class QuoteEstimateTest extends TestCase
{
    public function test_illustrative_price_uses_margin_not_markup(): void
    {
        $roles = [['Analista', 40, 250], ['Frontend', 100, 300], ['Backend', 120, 350],
            ['UX', 40, 250], ['QA', 40, 250], ['Gestor', 30, 300]];
        $result = QuoteEstimate::calculate([
            'lines' => array_map(fn ($line) => ['role' => $line[0], 'hours' => $line[1], 'rate' => $line[2]], $roles),
            'complexity' => 'medium', 'overhead' => 10, 'margin' => 25,
        ]);
        self::assertSame(11100000, $result['direct_cents']);
        self::assertSame(12765000, $result['adjusted_cents']);
        self::assertSame(1276500, $result['overhead_cents']);
        self::assertSame(14041500, $result['cost_cents']);
        self::assertSame(4680500, $result['profit_cents']);
        self::assertSame(18722000, $result['price_cents']);
    }

    public function test_rounding_uses_cents_and_preserves_the_requested_margin(): void
    {
        $data = ['lines' => [['role' => 'QA', 'hours' => '3', 'rate' => '10.01']],
            'complexity' => 'high', 'overhead' => 7, 'margin' => 33];
        $result = QuoteEstimate::calculate($data);
        self::assertSame(3003, $result['direct_cents']);
        self::assertSame(3904, $result['adjusted_cents']);
        self::assertSame(273, $result['overhead_cents']);
        self::assertSame(6235, $result['price_cents']);
        self::assertGreaterThanOrEqual(33, $result['profit_cents'] / $result['price_cents'] * 100);
    }
}
