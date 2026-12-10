<?php
declare(strict_types=1);

/*
 * Credenciales de la base (enmienda E32, S4). Se leen del archivo de entorno
 * de app/entorno.php, que no está en el repositorio. No hay valores por
 * defecto para usuario ni clave: si faltan, la aplicación no se conecta.
 *
 *   DB_HOST, DB_PORT opcional, DB_NAME     servidor y base
 *   DB_USER, DB_PASS                       cuenta de la aplicación, que escribe
 *   DB_RO_USER, DB_RO_PASS                 cuenta de solo lectura, preverix_ro;
 *                                          si faltan, se usan MCP_DB_USER y MCP_DB_PASSWORD
 */

require_once __DIR__ . '/entorno.php';

final class ConfiguracionError extends RuntimeException {}

/**
 * Configuración de la conexión. $solo_lectura elige la cuenta preverix_ro.
 * El mensaje de la excepción nombra la variable que falta, nunca un valor.
 *
 * @return array{dsn: string, usuario: string, clave: string}
 */
function configuracion_bd(bool $solo_lectura = false): array
{
    $host = preverix_env_valor('DB_HOST') ?? 'localhost';
    $base = preverix_env_valor('DB_NAME') ?? 'preverix';
    $puerto = preverix_env_valor('DB_PORT');
    if ($puerto !== null && !ctype_digit($puerto)) {
        throw new ConfiguracionError('DB_PORT debe ser un número.');
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
        throw new ConfiguracionError('DB_NAME tiene un valor no válido.');
    }

    if ($solo_lectura) {
        $usuario = preverix_env_valor('DB_RO_USER') ?? preverix_env_valor('MCP_DB_USER');
        $clave   = preverix_env_valor('DB_RO_USER') !== null
            ? (preverix_env()['DB_RO_PASS'] ?? '')
            : (preverix_env()['MCP_DB_PASSWORD'] ?? '');
        if ($usuario === null) {
            throw new ConfiguracionError('Falta DB_RO_USER en el archivo de entorno.');
        }
        if ($usuario === preverix_env_valor('DB_USER') || $usuario === 'root') {
            throw new ConfiguracionError('DB_RO_USER debe ser la cuenta de solo lectura preverix_ro, distinta de DB_USER.');
        }
    } else {
        $usuario = preverix_env_valor('DB_USER');
        $clave   = preverix_env()['DB_PASS'] ?? '';
        if ($usuario === null) {
            throw new ConfiguracionError('Falta DB_USER en el archivo de entorno.');
        }
    }

    $dsn = 'mysql:host=' . $host . ($puerto !== null ? ';port=' . $puerto : '') . ';dbname=' . $base . ';charset=utf8mb4';
    return ['dsn' => $dsn, 'usuario' => $usuario, 'clave' => $clave];
}
