<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\AuditPdf;
use App\Support\AuditRows;
use App\Support\ProjectTracking as Tracking;
use Symfony\Component\HttpFoundation\Response;

final class AuditExportController
{
    public function __invoke(Project $project, string $format): Response
    {
        $date = now()->utc()->format('Y-m-d H:i:s').' UTC';
        $rows = AuditRows::for($project);
        $totals = Tracking::totals(Tracking::movements($project));
        $filename = "TrazaCost-auditoria-{$project->id}.$format";
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($project, $date, $rows, $totals) {
                $output = fopen('php://output', 'wb');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['ID proyecto', 'Proyecto', 'Exportado (UTC)', 'Saldo actual MXN', 'ID evento',
                    'Fecha evento (UTC)', 'Responsable', 'Acción', 'Tipo movimiento', 'Moneda',
                    'Importe original', 'Tipo de cambio a MXN', 'Importe MXN', 'Detalle'], escape: '', eol: "\r\n");
                $prefix = [$project->id, self::safe($project->name), $date, AuditRows::decimal($totals['balance'])];
                $count = 0;
                foreach ($rows as $row) {
                    fputcsv($output, array_merge($prefix, array_map(self::safe(...), array_values($row))),
                        escape: '', eol: "\r\n");
                    $count++;
                }
                if (!$count) fputcsv($output, array_merge($prefix, ['', '', '', 'Sin eventos', '', '', '', '', '', '']),
                    escape: '', eol: "\r\n");
                fclose($output);
            }, $filename, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response(AuditPdf::render($project->name, $date, $totals, $rows), 200, $headers + [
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
