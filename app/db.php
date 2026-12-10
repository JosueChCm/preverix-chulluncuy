<?php
declare(strict_types=1);

// E33, S6: errores sin mostrar detalles, registrados fuera de la carpeta pública.
require_once __DIR__ . '/errores.php';
errores_instalar();
// E32, S4: credenciales desde el archivo de entorno, fuera del repositorio.
require_once __DIR__ . '/configuracion.php';
// S2: función única de escape.
require_once __DIR__ . '/escape.php';

/**
 * Abre una conexión con la configuración indicada. Si falla, registra el
 * detalle y responde con el mensaje genérico de errores.php.
 */
function db_abrir(bool $solo_lectura, string $comando_inicial): PDO
{
    try {
        $c = configuracion_bd($solo_lectura);
        return new PDO($c['dsn'], $c['usuario'], $c['clave'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => $comando_inicial,
        ]);
    } catch (ConfiguracionError | PDOException $e) {
        // Detalle al registro, mensaje genérico a la persona (design.md §6).
        $incidente = errores_registrar($solo_lectura ? 'conexión de solo lectura' : 'conexión', $e->getMessage());
        errores_responder($incidente);
        exit(1);
    }
}

/**
 * Devuelve una única conexión PDO por petición, con la cuenta de la aplicación.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    // Modo estricto: un valor inválido se rechaza en lugar de guardarse truncado
    // ('' en un ENUM, '0000-00-00' en una fecha). XAMPP no lo trae activado.
    $pdo = db_abrir(false, "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,"
                         . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

/**
 * Conexión aparte de solo lectura (enmiendas E19 y E32), con la cuenta
 * preverix_ro, que solo tiene SELECT. Además la sesión queda en
 * SET SESSION TRANSACTION READ ONLY.
 */
function db_solo_lectura(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = db_abrir(true, 'SET SESSION TRANSACTION READ ONLY');
    return $pdo;
}
