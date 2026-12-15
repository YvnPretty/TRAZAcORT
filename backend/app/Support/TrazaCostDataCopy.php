<?php

namespace App\Support;

use Illuminate\Database\Connection;
use RuntimeException;

final class TrazaCostDataCopy
{
    private const TABLES = [
        'customers' => ['id'], 'users' => ['id'], 'projects' => ['id'],
        'project_milestones' => ['id'], 'project_movements' => ['id'],
        'project_events' => ['id'], 'project_messages' => ['id'],
        'project_repositories' => ['project_id'], 'project_members' => ['project_id', 'user_id'],
        'project_budget_versions' => ['id'],
        'project_requests' => ['id'], 'project_quotes' => ['id'], 'project_references' => ['id'],
        'github_connections' => ['user_id'], 'project_repository_proposals' => ['id'],
    ];

    public static function run(Connection $source, Connection $target, string $mode): array
    {
        return $source->transaction(function () use ($source, $target, $mode) {
            $source->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $target->transaction(function () use ($source, $target, $mode) {
                $report = [];
                foreach (self::TABLES as $table => $keys) {
                    $from = (int) $source->table($table)->count();
                    $before = (int) $target->table($table)->count();
                    $report[$table] = ['origin' => $from, 'destination' => $before];
                    if ($mode === 'copy' && $before !== 0) {
                        throw new RuntimeException('El destino ya contiene datos. La copia no se sobrescribe.');
                    }
                }
                if ($mode === 'preview') {
                    return $report;
                }

                foreach (self::TABLES as $table => $keys) {
                    $left = self::ordered($source, $table, $keys);
                    $right = self::ordered($target, $table, $keys);
                    if ($mode === 'copy') {
                        $left->chunk($table === 'project_references' ? 1 : 100, function ($batch) use ($target, $table) {
                            $target->table($table)->insert($batch->map(static fn ($row) => (array) $row)->all());
                        });
                    }
                    if ($left->count() !== $right->count() || self::digest($left) !== self::digest($right)) {
                        throw new RuntimeException('No coincidió el contenido de la tabla '.$table.'. No se confirmó la copia.');
                    }
                    $report[$table]['destination'] = $report[$table]['origin'];
                }

                return $report;
            });
        });
    }

    private static function ordered(Connection $connection, string $table, array $keys)
    {
        $query = $connection->table($table);
        foreach ($keys as $key) {
            $query->orderBy($key);
        }

        return $query;
    }

    private static function digest($query): string
    {
        $hash = hash_init('sha256');
        foreach ($query->lazy($query->from === 'project_references' ? 1 : 200) as $row) {
            $normalized = array_map(static fn ($value) => $value === null ? null : (is_bool($value) ? ($value ? '1' : '0') : (string) $value), (array) $row);
            ksort($normalized);
            hash_update($hash, json_encode($normalized, JSON_THROW_ON_ERROR)."\n");
        }

        return hash_final($hash);
    }
}
