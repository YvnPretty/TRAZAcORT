<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class OfficialQuoteRate
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    public static function for(string $currency): array
    {
        if ($currency === 'MXN') return ['units' => ProjectTracking::RATE_SCALE, 'date' => null];
        try {
            $feed = Cache::remember('quote:ecb:official-v1', now()->addMinutes(30), function (): ?array {
                $response = Http::timeout(5)->get(self::URL);
                if (! $response->successful() || strlen($response->body()) > 50000) return null;
                $xml = @simplexml_load_string($response->body(), options: LIBXML_NONET);
                if (! $xml) return null;
                $day = $xml->xpath('//*[local-name()="Cube" and @time]')[0] ?? null;
                if (! $day) return null;
                $date = (string) $day['time'];
                $values = [];
                foreach ($day->children('http://www.ecb.int/vocabulary/2002-08-01/eurofxref') as $entry) {
                    $attrs = $entry->attributes();
                    $values[(string) $attrs['currency']] = (string) $attrs['rate'];
                }
                foreach (['MXN', 'USD'] as $key) {
                    if (! preg_match('/^\d{1,3}(?:\.\d{1,6})?$/D', $values[$key] ?? '') || (float) $values[$key] <= 0) return null;
                }
                return ['date' => $date, 'mxn' => ProjectTracking::scaled($values['MXN'], 6),
                    'usd' => ProjectTracking::scaled($values['USD'], 6)];
            });
        } catch (ConnectionException) {
            $feed = null;
        }
        abort_unless($feed && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $feed['date'])
            && $feed['date'] <= today()->toDateString() && $feed['date'] >= today()->subDays(7)->toDateString(),
            503, 'La referencia oficial de divisas no está disponible. Reintenta o cotiza en MXN.');
        $units = $currency === 'EUR' ? $feed['mxn']
            : ProjectTracking::round($feed['mxn'] * ProjectTracking::RATE_SCALE, $feed['usd']);

        return ['units' => $units, 'date' => $feed['date']];
    }
}
