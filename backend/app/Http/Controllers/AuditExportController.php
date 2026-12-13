<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\AuditFilters;
use App\Support\AuditPdf;
use App\Support\AuditRows;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuditExportController
{
    public function __invoke(Request $request, Project $project, string $format): Response
    {
        $date = now()->utc()->format('Y-m-d H:i:s').' UTC';
        $filters = AuditFilters::from($request);
        $values = $filters->values();
        $rows = AuditRows::for($project, $filters);
        $totals = Tracking::totals(Tracking::movements($project));
        $filename = "TrazaCost-auditoria-{$project->id}.$format";
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($project, $date, $rows, $totals, $values) {
                $output = fopen('php://output', 'wb');
                fwrite($output, "\xEF\xBB\xBF");
                $scope = $values ? ['Desde (UTC)', 'Hasta (UTC)', 'Filtro responsable', 'Filtro tipo de evento'] : [];
                $balanceLabel = $values ? 'Saldo actual del proyecto MXN' : 'Saldo actual MXN';
                fputcsv($output, array_merge(['ID proyecto', 'Proyecto', 'Exportado (UTC)', $balanceLabel, 'ID evento',
                    'Fecha evento (UTC)', 'Responsable', 'Acción', 'Tipo movimiento', 'Moneda',
                    'Importe original', 'Tipo de cambio a MXN', 'Importe MXN', 'Detalle'], $scope), escape: '', eol: "\r\n");
                $prefix = [$project->id, self::safe($project->name), $date, AuditRows::decimal($totals['balance'])];
                $applied = $values ? array_map(self::safe(...), [
                    $values['from'] ?? '', $values['to'] ?? '', $values['actor'] ?? '',
                    isset($values['action']) ? AuditRows::actionLabel($values['action'], $values['action']) : '',
                ]) : [];
                $count = 0;
                foreach ($rows as $row) {
                    fputcsv($output, array_merge($prefix, array_map(self::safe(...), array_values($row)), $applied),
                        escape: '', eol: "\r\n");
                    $count++;
                }
                if (!$count) fputcsv($output, array_merge($prefix, ['', '', '', 'Sin eventos', '', '', '', '', '', ''], $applied),
                    escape: '', eol: "\r\n");
                fclose($output);
            }, $filename, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response(AuditPdf::render($project->name, $date, $totals, $rows, $values), 200, $headers + [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private static function safe(int|string $value): int|string
    {
        if (is_string($value) && (preg_match('/^[\p{Z}\p{C}]*[=+\-@＝＋－＠]/u', $value)
            || preg_match('/^[\t\r\n]/', $value))) {
            return "'".$value;
        }

        return $value;
    }
}
