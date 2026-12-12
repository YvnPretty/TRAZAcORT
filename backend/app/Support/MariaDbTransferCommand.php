<?php

namespace App\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class MariaDbTransferCommand
{
    public static function run(Command $command): int
    {
        $sourceUrl = env('TRAZACOST_SOURCE_PG_URL');
        $targetUrl = env('TRAZACOST_MARIADB_URL');
        $mode = $command->option('copy') ? 'copy' : ($command->option('verify') ? 'verify' : 'preview');
        if (!$sourceUrl || !$targetUrl || ($command->option('copy') && $command->option('verify'))) {
            $command->error('Configura las dos conexiones y elige solo --copy o --verify.');

            return 1;
        }
        $isTest = app()->environment('testing');
        $privateRender = filter_var(env('RENDER', false), FILTER_VALIDATE_BOOLEAN) && env('TRAZACOST_CUTOVER') === 'copy'
            && preg_match('/^dpg-[a-z0-9]+-[a-z]$/D', (string) parse_url($sourceUrl, PHP_URL_HOST));
        $sslMode = $isTest ? 'prefer' : ($privateRender ? 'require' : 'verify-full');
        config(['database.connections.trazacost_source' => array_replace(
            config('database.connections.pgsql'), [
                'url' => preg_replace('/\?.*$/s', '', $sourceUrl), 'sslmode' => $sslMode,
                'sslrootcert' => $privateRender ? null : '/etc/ssl/certs/ca-certificates.crt',
            ],
        )]);
        if (!$isTest && !config('database.connections.mariadb.options')) {
            $command->error('Configura la CA TLS de MariaDB antes de ejecutar la migración.');

            return 1;
        }
        try {
            $source = DB::connection('trazacost_source');
            $target = DB::connection('mariadb');
            if ($source->getDriverName() !== 'pgsql') throw new RuntimeException('El origen debe ser PostgreSQL.');
            MariaDbCutover::verify($target, !$isTest);
            if ($mode === 'copy' && env('TRAZACOST_IMPORT_WRITE') !== 'yes') {
                $command->error('Autorización local faltante: TRAZACOST_IMPORT_WRITE=yes.');

                return 1;
            }
            $report = TrazaCostDataCopy::run($source, $target, $mode);
        } catch (Throwable $failure) {
            $command->error(get_class($failure) === RuntimeException::class
                ? $failure->getMessage() : 'No se pudo completar la verificación o la copia. Revisa TLS, acceso y esquema sin publicar las credenciales.');

            return 1;
        }
        $command->table(['Tabla', 'Origen', 'Destino'], array_map(static fn ($table, $counts) =>
            [$table, $counts['origin'], $counts['destination']], array_keys($report), array_values($report)));
        $command->info($mode === 'preview' ? 'Diagnóstico: no se escribió ningún dato.'
            : ($mode === 'copy' ? 'Copia verificada y confirmada. No se modificó el origen.' : 'Contenido idéntico verificado.'));

        return 0;
    }
}
