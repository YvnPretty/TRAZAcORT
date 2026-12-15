<?php

namespace App\Support;

final class QuoteEstimate
{
    public const FACTORS = ['low' => 100, 'medium' => 115, 'high' => 130];

    public static function calculate(array $data): array
    {
        $lines = array_map(fn ($line) => [
            'role' => $line['role'], 'hours' => (int) $line['hours'],
            'cost_cents' => (int) $line['hours'] * ProjectTracking::scaled((string) $line['rate'], 2),
        ], $data['lines']);
        $direct = array_sum(array_column($lines, 'cost_cents'));
        $factor = self::FACTORS[$data['complexity']];
        $adjusted = ProjectTracking::round($direct * $factor, 100);
        $indirect = ProjectTracking::round($adjusted * $data['overhead'], 100);
        $cost = $adjusted + $indirect;
        $denominator = 100 - $data['margin'];
        // Round up to the cent so the requested margin is not understated.
        $price = intdiv($cost * 100 + $denominator - 1, $denominator);

        return [
            'currency' => $data['currency'] ?? 'MXN', 'lines' => $lines, 'factor_percent' => $factor,
            'direct_cents' => $direct, 'adjusted_cents' => $adjusted, 'overhead_cents' => $indirect,
            'cost_cents' => $cost, 'profit_cents' => $price - $cost, 'price_cents' => $price,
        ];
    }
}
