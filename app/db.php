<?php
declare(strict_types=1);

$configuracion = __DIR__ . '/config.php';
if (!is_file($configuracion)) {
    http_response_code(500);
    exit('Falta app/config.php. Cópialo desde app/config.example.php.');
}
require_once $configuracion;

/**
 * Devuelve una única conexión PDO por petición.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            // Modo estricto: un valor inválido se rechaza en lugar de guardarse truncado
            // ('' en un ENUM, '0000-00-00' en una fecha). XAMPP no lo trae activado.
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,"
                                          . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
        ]);
    } catch (PDOException $e) {
        // Detalle al log, mensaje genérico al usuario (design.md §6).
        error_log('PREVERIX conexión: ' . $e->getMessage());
        http_response_code(500);
        exit('No se pudo conectar con la base de datos.');
    }
    return $pdo;
}

/**
 * Conexión aparte de solo lectura para validar el plan R01 (enmienda E19).
 * La sesión queda en SET SESSION TRANSACTION READ ONLY: MariaDB rechaza
 * cualquier escritura que se intente por ella.
 */
function db_solo_lectura(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET SESSION TRANSACTION READ ONLY',
        ]);
    } catch (PDOException $e) {
        error_log('PREVERIX conexión de solo lectura: ' . $e->getMessage());
        http_response_code(500);
        exit('No se pudo conectar con la base de datos.');
    }
    return $pdo;
}

/**
 * Escapa texto para HTML.
 */
function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
