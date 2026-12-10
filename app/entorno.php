<?php
declare(strict_types=1);

/*
 * Lector único de la configuración (enmiendas E32 y E34).
 *
 * Se usa la primera fuente que exista, en este orden:
 *   1. El archivo PHP que indique la variable del servidor PREVERIX_CONFIG.
 *   2. preverix-config/config.php en la carpeta que contiene al proyecto,
 *      es decir fuera del repositorio y, en un hosting, fuera de la carpeta pública.
 *   3. config/config.php dentro del proyecto, que git ignora y Apache no publica.
 *   4. El archivo .env de E32: el que indique PREVERIX_ENV_FILE o el de la raíz.
 * Un config.php devuelve un arreglo con las mismas claves que .env.example;
 * ver config/config.example.php. Ninguna función de este archivo imprime ni
 * registra valores.
 */

/** Carpeta raíz del proyecto. */
function preverix_raiz(): string
{
    return dirname(__DIR__);
}

/** Rutas candidatas de config.php, en orden de búsqueda. */
function preverix_config_candidatos(): array
{
    $candidatos = [];
    $externo = getenv('PREVERIX_CONFIG');
    if (is_string($externo) && $externo !== '') {
        $candidatos[] = $externo;
    }
    $candidatos[] = dirname(preverix_raiz()) . '/preverix-config/config.php';
    $candidatos[] = preverix_raiz() . '/config/config.php';
    return $candidatos;
}

/** Ruta del config.php en uso, o null si no hay ninguno y se usa .env. */
function preverix_config_archivo(): ?string
{
    foreach (preverix_config_candidatos() as $ruta) {
        if (is_file($ruta)) {
            return $ruta;
        }
    }
    return null;
}

/** Ruta del archivo .env de E32. */
function preverix_env_archivo(): string
{
    $externo = getenv('PREVERIX_ENV_FILE');
    return is_string($externo) && $externo !== '' ? $externo : preverix_raiz() . '/.env';
}

/** true si hay alguna fuente de configuración. */
function preverix_config_existe(): bool
{
    return preverix_config_archivo() !== null || is_file(preverix_env_archivo());
}

/** Lee un .env: CLAVE=valor, comentarios #, comillas opcionales y CRLF. */
function preverix_leer_env(string $archivo): array
{
    $valores = [];
    $lineas = is_file($archivo) ? file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
    foreach ($lineas ?: [] as $linea) {
        $linea = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $linea));
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
            continue;
        }
        [$clave, $valor] = explode('=', $linea, 2);
        $valor = trim($valor);
        if (strlen($valor) >= 2 && ($valor[0] === '"' || $valor[0] === "'") && $valor[-1] === $valor[0]) {
            $valor = substr($valor, 1, -1);
        }
        $valores[trim($clave)] = $valor;
    }
    return $valores;
}

/** Lee un config.php que devuelve un arreglo; los valores se pasan a texto. */
function preverix_leer_config(string $archivo): array
{
    $datos = (static fn (string $ruta) => include $ruta)($archivo);
    if (!is_array($datos)) {
        return [];
    }
    $valores = [];
    foreach ($datos as $clave => $valor) {
        if (is_string($clave) && (is_scalar($valor) || $valor === null)) {
            $valores[$clave] = $valor === null ? '' : (is_bool($valor) ? ($valor ? '1' : '0') : (string) $valor);
        }
    }
    return $valores;
}

/**
 * Valores de configuración de la primera fuente que exista.
 *
 * @return array<string, string>
 */
function preverix_env(): array
{
    static $valores = null;
    if ($valores === null) {
        $config = preverix_config_archivo();
        $valores = $config !== null ? preverix_leer_config($config) : preverix_leer_env(preverix_env_archivo());
    }
    return $valores;
}

/** Un valor de configuración, o null si falta o está vacío. */
function preverix_env_valor(string $clave): ?string
{
    $valor = preverix_env()[$clave] ?? '';
    return $valor === '' ? null : $valor;
}
