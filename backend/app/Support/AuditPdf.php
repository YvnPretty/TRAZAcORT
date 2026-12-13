<?php

namespace App\Support;

final class AuditPdf
{
    private const PURPLE = '0.26 0.15 0.44';
    private const INK = '0.14 0.10 0.21';
    private const MUTED = '0.36 0.30 0.42';
    private array $pages = [];
    private string $body = '';
    private int $cursor = 0;

    private function __construct(private string $project, private string $date, private array $totals,
        private array $filters) {}

    public static function render(string $project, string $date, array $totals, iterable $rows, array $filters = []): string
    {
        $pdf = new self($project, $date, $totals, $filters);
        $pdf->beginPage();
        $count = 0;
        foreach ($rows as $row) {
            $lines = $row['detail'] === '' ? [] : explode("\n", wordwrap(self::encode($row['detail']), 81, "\n", true));
            if ($row['kind'] !== '') {
                array_unshift($lines, self::encode($row['kind']."  |  {$row['currency']} {$row['original']}"
                    ."  ×  {$row['rate']}  =  MXN {$row['mxn']}"));
            }
            $pdf->record($row, array_slice($lines, 0, 30));
            $count++;
        }
        if ($count === 0) $pdf->text(40, $pdf->cursor, 11, 'No hay eventos registrados.', self::MUTED);
        $pdf->finishPage();

        return $pdf->document();
    }

    private function beginPage(): void
    {
        $this->body = self::PURPLE." rg 0 664 595 178 re f\n";
        $this->text(40, 805, 10, 'TRAZACOST  /  CONTROL DE PROYECTOS', '0.88 0.83 0.98');
        $this->text(40, 768, 26, 'Informe de auditoría', '1 1 1');
        $this->text(40, 729, 13, mb_strimwidth($this->project, 0, 64, '…'), '1 1 1');
        $this->text(40, 701, 10, 'Exportado: '.$this->date, '0.88 0.83 0.98');
        $this->body .= "0.95 0.93 0.98 rg 40 590 515 51 re f\n";
        $this->text(54, 621, 10, 'Resumen actual del proyecto · MXN', self::PURPLE);
        $this->text(54, 603, 9, 'Facturado '.AuditRows::decimal($this->totals['invoiced'])
            .'    Cobrado '.AuditRows::decimal($this->totals['collected'])
            .'    Saldo '.AuditRows::decimal($this->totals['balance']), self::INK);
        $this->text(40, 560, 14, 'Historial de cambios', self::PURPLE);
        $this->cursor = 533;
        if ($this->filters) $this->describeFilters();
    }

    private function describeFilters(): void
    {
        $date = 'Desde '.($this->filters['from'] ?? 'sin límite').' · Hasta '.($this->filters['to'] ?? 'sin límite').' (UTC)';
        $actor = 'Responsable: '.mb_strimwidth($this->filters['actor'] ?? 'todos', 0, 53, '…');
        $action = isset($this->filters['action']) ? AuditRows::actionLabel($this->filters['action'], $this->filters['action']) : 'todos';
        $this->text(40, 535, 10, 'Eventos filtrados · '.$date, self::MUTED);
        $this->text(40, 520, 9, $actor, self::MUTED);
        $this->text(40, 505, 9, 'Tipo: '.$action, self::MUTED);
        $this->cursor = 474;
    }

    private function record(array $row, array $lines): void
    {
        $height = 41 + 13 * count($lines);
        if ($this->cursor - $height < 43) { $this->finishPage(); $this->beginPage(); }
        $this->text(40, $this->cursor, 12, "#{$row['id']} · {$row['action']}", self::INK);
        $actor = mb_strimwidth($row['actor'], 0, 49, '…');
        $this->text(40, $this->cursor - 15, 9, "{$row['date']} UTC  |  $actor", self::MUTED);
        foreach ($lines as $i => $line) {
            $this->text(40, $this->cursor - 31 - $i * 13, 9, $line, self::INK, true);
        }
        $this->cursor -= $height;
        $this->body .= "0.88 0.85 0.91 RG 0.5 w 40 {$this->cursor} m 555 {$this->cursor} l S\n";
        $this->cursor -= 13;
    }

    private function finishPage(): void
    {
        $this->text(40, 23, 9, 'TrazaCost · Página '.(count($this->pages) + 1).' · Uso interno', self::MUTED);
        $this->pages[] = $this->body;
    }

    private static function encode(string $text): string
    {
        $text = preg_replace('/[\p{C}\s]+/u', ' ', $text) ?? '';
        return iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: '';
    }

    private function text(int $x, int $y, int $size, string $text, string $color, bool $encoded = false): void
    {
        $literal = addcslashes($encoded ? $text : self::encode($text), "\\()");
        $font = $encoded ? 'F2' : 'F1';
        $this->body .= "BT /$font $size Tf $color rg 1 0 0 1 $x $y Tm ($literal) Tj ET\n";
    }

    private function document(): string
    {
        $kids = implode(' ', array_map(fn ($i) => (5 + 2 * $i).' 0 R', array_keys($this->pages)));
        $fonts = fn ($font) => "<< /Type /Font /Subtype /Type1 /BaseFont /$font /Encoding /WinAnsiEncoding >>";
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Count '.count($this->pages)." /Kids [$kids] >>", $fonts('Helvetica'), $fonts('Courier')];
        foreach ($this->pages as $body) {
            $next = count($objects) + 2;
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $next 0 R >>";
            $objects[] = '<< /Length '.strlen($body)." >>\nstream\n".$body."endstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf)); $pdf .= "$id 0 obj\n$object\nendobj\n";
        }
        return $pdf."xref\n0 ".(count($objects) + 1)."\n$offsets"."trailer\n<< /Size "
            .(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
