<?php

namespace App\Support;

final class InstantQuote
{
    public const RATES = ['MXN' => 1000000, 'USD' => 18000000, 'EUR' => 20500000];

    public const FEATURES = [
        'accounts' => ['Cuentas y roles', 8],
        'catalog' => ['Catálogo y búsqueda', 10],
        'orders' => ['Pedidos o reservaciones', 16],
        'reports' => ['Reportes y exportación', 10],
        'integrations' => ['Integración con un servicio externo', 18],
    ];

    public const TYPES = [
        'site' => ['Sitio informativo', [4, 10, 3, 4, 4, 3]],
        'portal' => ['Portal de clientes', [8, 20, 15, 8, 8, 5]],
        'internal' => ['Sistema de gestión', [14, 26, 32, 10, 12, 8]],
    ];

    public static function calculate(string $type, array $features, string $currency): array
    {
        [$name, $hours] = self::TYPES[$type];
        foreach ($features as $feature) {
            $work = self::FEATURES[$feature][1];
            $hours[1] += (int) ceil($work / 3);
            $hours[2] += $work;
            $hours[4] += (int) ceil($work / 4);
        }
        $roles = ['Análisis' => 250, 'Frontend' => 300, 'Backend' => 350, 'Diseño' => 250, 'Pruebas' => 250, 'Gestión' => 300];
        $lines = [];
        foreach (array_keys($roles) as $index => $role) {
            $lines[] = ['role' => $role, 'hours' => $hours[$index], 'rate' => $roles[$role]];
        }
        $complexity = count($features) < 2 ? 'low' : (count($features) < 4 ? 'medium' : 'high');
        $base = QuoteEstimate::calculate(['lines' => $lines, 'complexity' => $complexity, 'overhead' => 10, 'margin' => 25])['price_cents'];
        $rate = self::RATES[$currency];
        $amount = PaymentCurrency::fromPesos($base, $rate);

        return [
            'project_type' => $name,
            'features' => array_map(fn ($feature) => self::FEATURES[$feature][0], $features),
            'hours' => array_sum($hours), 'currency' => $currency, 'amount_cents' => $amount,
            'rate_units' => $rate, 'mxn_cents' => PaymentCurrency::toPesos($amount, $rate),
            'base_mxn_cents' => $base, 'demo' => true,
        ];
    }
}
