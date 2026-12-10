<?php
declare(strict_types=1);

/*
 * Token propio de los endpoints que llama n8n, enmienda E22. Las pantallas
 * usan el token CSRF de la sesión; n8n no tiene sesión, por eso manda el
 * encabezado X-Preverix-Token, que se compara con N8N_TOKEN del archivo .env.
 * El valor nunca se escribe en el repositorio, en respuestas ni en el log.
 */

require_once __DIR__ . '/../entorno.php';

const API_TOKEN_EJEMPLO = 'CAMBIA_ESTE_TOKEN';
const API_TOKEN_MINIMO  = 32;

/** Una variable de configuración: config.php o .env, ver app/entorno.php. */
function api_env(string $clave): ?string
{
    // E32 y E34: misma configuración que el resto de la aplicación, ver app/entorno.php.
    return preverix_env_valor($clave);
}

/** Responde JSON con el código dado y termina. */
function api_responder(int $codigo, array $datos): never
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/** El token configurado sirve: existe, no es el valor de ejemplo y tiene largo suficiente. */
function api_token_configurado(): ?string
{
    $token = api_env('N8N_TOKEN');
    if ($token === null || $token === API_TOKEN_EJEMPLO || strlen($token) < API_TOKEN_MINIMO) {
        return null;
    }
    return $token;
}

/** Hay encabezado X-Preverix-Token en la petición. */
function api_trae_token(): bool
{
    return isset($_SERVER['HTTP_X_PREVERIX_TOKEN']);
}

/**
 * Exige el encabezado X-Preverix-Token: 401 si falta o no coincide, 500 si
 * N8N_TOKEN no está configurado. La comparación es de tiempo constante.
 */
function api_exigir_token(): void
{
    $esperado = api_token_configurado();
    if ($esperado === null) {
        error_log('PREVERIX api: N8N_TOKEN falta en .env, es el valor de ejemplo o es demasiado corto.');
        api_responder(500, ['error' => 'El token de n8n no está configurado en el servidor.']);
    }
    $recibido = (string) ($_SERVER['HTTP_X_PREVERIX_TOKEN'] ?? '');
    if ($recibido === '' || !hash_equals($esperado, $recibido)) {
        header('WWW-Authenticate: X-Preverix-Token');
        api_responder(401, ['error' => 'Falta el encabezado X-Preverix-Token o no es válido.']);
    }
}
