<?php

namespace App\Support;

final class QuotedWork
{
    public const RATES = [250, 300, 350, 250, 250, 300];

    public static function catalog(string $type, array $features): array
    {
        [, $hours] = InstantQuote::TYPES[$type];
        $base = [
            ['area' => 'análisis', 'title' => 'Validar requisitos y referencias del cliente'],
            ['area' => 'frontend', 'title' => 'Construir las pantallas del proyecto'],
            ['area' => 'backend', 'title' => 'Implementar la lógica y los datos'],
            ['area' => 'diseño', 'title' => 'Diseñar la interfaz y sus estados'],
            ['area' => 'pruebas', 'title' => 'Probar el flujo y preparar evidencia de entrega'],
        ];
        $work = [];
        foreach ($base as $i => $line) {
            $work[] = $line + ['hours' => $hours[$i], 'rate' => self::RATES[$i]];
        }
        foreach ($features as $id) {
            [$label, $effort] = InstantQuote::FEATURES[$id];
            foreach ([
                [1, 'Interfaz', (int) ceil($effort / 3)],
                [2, 'Implementación', $effort],
                [4, 'Pruebas', (int) ceil($effort / 4)],
            ] as [$role, $task, $duration]) {
                $work[] = ['area' => $base[$role]['area'], 'title' => "$task: $label", 'hours' => $duration, 'rate' => self::RATES[$role]];
            }
        }
        return $work;
    }
}
