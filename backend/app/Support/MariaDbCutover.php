<?php

namespace App\Support;

use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

final class MariaDbCutover
{
    public static function verify(Connection $target, bool $tls): void
    {
        self::verifyPdo($target->getPdo(), $tls);
    }

    public static function verifyPdo(PDO $pdo, bool $tls): void
    {
        $version = $pdo->query('SELECT VERSION(), @@version_comment')->fetch(PDO::FETCH_NUM);
        if (stripos(implode(' ', $version ?: []), 'mariadb') === false) {
            throw new RuntimeException('El destino no confirmó que sea MariaDB.');
        }
        if (!$tls) return;

        $status = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
        if (!empty($status[1])) return;

        // Algunos proxies presentan un certificado al cliente, pero devuelven
        // el estado TLS del enlace independiente entre el proxy y el motor.
        $url = parse_url(getenv('TRAZACOST_MARIADB_URL') ?: '');
        $host = $url['host'] ?? '';
        $port = $url['port'] ?? 3306;
        $ca = getenv('MYSQL_ATTR_SSL_CA');
        if (!$ca || !is_readable($ca) || !preg_match('/^[a-z0-9.-]+\.db1\.skysql\.com$/Di', $host)) {
            throw new RuntimeException('El destino no confirmó la conexión TLS.');
        }
        $command = 'timeout 12 openssl s_client -starttls mysql -brief -no_ign_eof -verify_return_error'
            .' -connect '.escapeshellarg($host.':'.$port)
            .' -servername '.escapeshellarg($host).' -verify_hostname '.escapeshellarg($host)
            .' -CAfile '.escapeshellarg($ca).' </dev/null 2>&1';
        exec($command, $output, $exit);
        $result = implode("\n", $output);
        if ($exit !== 0 || !str_contains($result, 'Verification: OK')
            || !preg_match('/Protocol version: TLSv1\.[23]\b/', $result)) {
            throw new RuntimeException('El proxy de MariaDB no confirmó un certificado TLS válido.');
        }
    }
}
