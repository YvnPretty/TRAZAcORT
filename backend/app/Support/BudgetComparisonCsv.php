<?php

namespace App\Support;

use App\Models\Project;

final class BudgetComparisonCsv
{
    private const TOTALS = ['cost' => 'Costos base', 'surcharges' => 'Recargos', 'total_cost' => 'Costo total'];

    public static function write(Project $project, object $base, object $target): void
    {
        $output = fopen('php://output', 'wb');
        fwrite($output, "\xEF\xBB\xBF");
        $row = static fn (array $fields) => fputcsv($output, $fields, escape: '', eol: "\r\n");
        $row([
            'ID proyecto', 'Proyecto', 'Exportado (UTC)',
            'Versión base', 'Nombre de la base', 'Autor de la base', 'Fecha base (UTC)', 'Nota base',
            'Versión comparada', 'Nombre de comparación', 'Autor de comparación', 'Fecha comparación (UTC)', 'Nota comparación',
            'Concepto', 'Base (MXN)', 'Comparación (MXN)', 'Variación (MXN)',
        ]);
        $meta = [$project->id, self::text($project->name), now()->utc()->format('Y-m-d H:i:s'),
            ...self::metadata($base), ...self::metadata($target)];
        foreach (self::TOTALS as $key => $label) {
            $before = (int) $base->totals[$key];
            $after = (int) $target->totals[$key];
            $row([...$meta, $label, self::decimal($before), self::decimal($after), self::decimal($after - $before)]);
        }
        fclose($output);
    }

    private static function metadata(object $version): array
    {
        return [
            $version->number ?? '',
            self::text($version->label), self::text($version->actor ?? ''), $version->created_at ?? '',
            self::text($version->note ?? ''),
        ];
    }

    private static function text(string $value): string
    {
        return preg_match('/^[\p{Z}\p{C}]*[=+\-@＝＋－＠]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }

    private static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').abs(intdiv($cents, 100)).'.'
            .str_pad((string) abs($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
