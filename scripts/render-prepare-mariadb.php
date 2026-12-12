<?php

$stage = 'configuración';
try {
    $url = parse_url(getenv('TRAZACOST_MARIADB_URL') ?: '');
    if (!$url || ($url['path'] ?? '') !== '/trazacost'
        || !in_array($url['scheme'] ?? '', ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('Invalid target URL.');
    }
    $host = $url['host'] ?? '';
    $port = $url['port'] ?? 3306;
    if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $host)) {
        throw new RuntimeException('Invalid target host.');
    }
    $stage = 'conexión TLS';
    $db = new PDO("mysql:host=$host;port=$port;charset=utf8mb4",
        rawurldecode($url['user'] ?? ''), rawurldecode($url['pass'] ?? ''), [
            Pdo\Mysql::ATTR_SSL_CA => getenv('MYSQL_ATTR_SSL_CA'),
            Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true,
        ]);
    $stage = 'motor y cifrado';
    $version = $db->query('SELECT VERSION()')->fetchColumn();
    $status = $db->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
    if (stripos((string) $version, 'mariadb') === false || empty($status[1])) {
        throw new RuntimeException('TLS and MariaDB are required.');
    }
    $stage = 'creación del esquema';
    $db->exec('CREATE DATABASE IF NOT EXISTS trazacost CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    echo "Esquema de MariaDB preparado con TLS.\n";
} catch (Throwable $failure) {
    $code = $failure instanceof PDOException ? (int) ($failure->errorInfo[1] ?? $failure->getCode()) : 0;
    $hint = match ($code) {
        1044, 1142 => 'permisos insuficientes',
        1045 => 'credencial rechazada',
        2002, 2003 => 'no se pudo abrir la conexión',
        2026 => 'certificado TLS rechazado',
        default => get_class($failure),
    };
    fwrite(STDERR, "MariaDB: fallo en $stage ($code: $hint).\n");
    exit(1);
}
