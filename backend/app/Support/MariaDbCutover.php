<?php

namespace App\Support;

use Illuminate\Database\Connection;
use RuntimeException;

final class MariaDbCutover
{
    public static function verify(Connection $target, bool $tls): void
    {
        $row = $target->selectOne('SELECT VERSION() AS version');
        if (stripos((string) $row?->version, 'mariadb') === false) {
            throw new RuntimeException('El destino no es MariaDB.');
        }
        if ($tls) {
            $status = (array) $target->selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
            if (empty($status['Value'] ?? $status['value'] ?? '')) {
                throw new RuntimeException('La conexión a MariaDB no tiene TLS.');
            }
        }
    }
}
