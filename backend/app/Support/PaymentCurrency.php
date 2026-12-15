<?php

namespace App\Support;

final class PaymentCurrency
{
    public const CODES = ['MXN', 'USD', 'EUR'];

    public static function toPesos(int $cents, int $rate): int
    {
        $scale = ProjectTracking::RATE_SCALE;
        // Split the multiplication to avoid overflow for large quotes.
        return intdiv($cents, $scale) * $rate
            + ProjectTracking::round(($cents % $scale) * $rate, $scale);
    }
}
