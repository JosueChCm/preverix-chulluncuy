<?php
declare(strict_types=1);

/*
 * Manejo global de errores (enmienda E33, S6).
 *
 * - display_errors queda apagado: el navegador nunca recibe un mensaje de PHP.
 * - Los avisos y advertencias se registran y no interrumpen la página, como antes.
 * - Una excepción no atrapada o un error fatal se registran con su detalle y la
 *   persona ve un mensaje genérico con un número de incidente, sin rutas,
 *   consultas ni credenciales. Los endpoints de app/api responden JSON.
 * - El registro va a PREVERIX_LOG_DIR del archivo de entorno, o a la carpeta
 *   temporal del sistema, siempre fuera de la carpeta pública.
 */

require_once __DIR__ . '/entorno.php';
require_once __DIR__ . '/escape.php';

/** Carpeta del registro de errores, fuera de htdocs. */
function errores_carpeta(): string
{
    $carpeta = preverix_env_valor('PREVERIX_LOG_DIR') ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'preverix-logs');
    if (!is_dir($carpeta)) {
        @mkdir($carpeta, 0700, true);
    }
    return $carpeta;
}

function errores_archivo(): string
{
    return errores_carpeta() . DIRECTORY_SEPARATOR . 'php_errores.log';
}

/** Quita del detalle los valores del archivo de entorno que pudieran colarse, como una clave en un mensaje. */
function errores_limpiar(string $detalle): string
{
    foreach (preverix_env() as $valor) {
        if (strlen($valor) >= 6) {
            $detalle = str_replace($valor, '[oculto]', $detalle);
        }
    }
    return $detalle;
}

/** Registra el detalle y devuelve el número de incidente. */
function errores_registrar(string $tipo, string $detalle): string
{
    $incidente = strtoupper(bin2hex(random_bytes(4)));
    $linea = sprintf("[%s] %s %s %s %s\n", date('Y-m-d H:i:s'), $incidente, $tipo,
        $_SERVER['REQUEST_URI'] ?? (PHP_SAPI === 'cli' ? 'cli' : '-'), errores_limpiar($detalle));
    @file_put_contents(errores_archivo(), $linea, FILE_APPEND | LOCK_EX);
    return $incidente;
}

/** Respuesta genérica: HTML para las pantallas, JSON para app/api, texto en consola. */
function errores_responder(string $incidente): void
{
    $mensaje = 'Ocurrió un error interno. Si se repite, informa el incidente ' . $incidente . '.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $mensaje . "\n");
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['error' => 'Error interno', 'incidente' => $incidente], JSON_UNESCAPED_UNICODE);
        return;
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Error · PREVERIX</title></head>'
       . '<body><main><h1>No se pudo completar la operación</h1><p>' . e($mensaje) . '</p>'
       . '<p><a href="index.php">Volver al inicio</a></p></main></body></html>';
}

/** Configura PHP y registra los manejadores. Se llama una sola vez, desde db.php. */
function errores_instalar(): void
{
    static $instalado = false;
    if ($instalado) {
        return;
    }
    $instalado = true;

    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ini_set('html_errors', '0');
    ini_set('error_log', errores_archivo());
    error_reporting(E_ALL);

    set_error_handler(static function (int $nivel, string $mensaje, string $archivo, int $linea): bool {
        if (!(error_reporting() & $nivel)) {
            return false;
        }
        errores_registrar('aviso ' . $nivel, "$mensaje en $archivo:$linea");
        return true; // No se muestra y la página sigue, igual que con display_errors apagado.
    });

    set_exception_handler(static function (Throwable $ex): void {
        $incidente = errores_registrar(get_class($ex),
            $ex->getMessage() . ' en ' . $ex->getFile() . ':' . $ex->getLine() . "\n" . $ex->getTraceAsString());
        errores_responder($incidente);
    });

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            $incidente = errores_registrar('fatal', "{$error['message']} en {$error['file']}:{$error['line']}");
            errores_responder($incidente);
        }
    });
}
