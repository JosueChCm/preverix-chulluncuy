<?php
declare(strict_types=1);

/*
 * Cliente del extractor (design.md §4.1). Llama a Gemini y devuelve las
 * propuestas del modelo SIN verificar: no escribe ninguna afirmación.
 * Solo escribe en llamadas_ia y prompts_usados.
 *
 * La clave de la API se lee del .env de la raíz y solo viaja en la cabecera
 * x-goog-api-key: nunca va en la URL, en los mensajes de error ni en registros.
 */

const EXTRACTOR_PROMPT  = __DIR__ . '/../../prompts/extractor_v2.md';
const EXTRACTOR_ESQUEMA = __DIR__ . '/../../schemas/extractor.json';
const EXTRACTOR_ENV     = __DIR__ . '/../../.env';
const GEMINI_URL        = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

/** Error de configuración o de archivos locales. Su mensaje nunca contiene la clave. */
final class ExtractorConfigError extends RuntimeException {}

/**
 * Lee el .env de la raíz: líneas CLAVE=valor, sin comentarios.
 */
function extractor_env(): array
{
    static $env = null;
    if ($env !== null) {
        return $env;
    }
    if (!is_file(EXTRACTOR_ENV)) {
        throw new ExtractorConfigError('Falta el archivo .env en la raíz del proyecto. Cópialo desde .env.example.');
    }
    $env = [];
    foreach (file(EXTRACTOR_ENV, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
            continue;
        }
        [$clave, $valor] = explode('=', $linea, 2);
        $valor = trim($valor);
        if (strlen($valor) >= 2 && ($valor[0] === '"' || $valor[0] === "'") && $valor[-1] === $valor[0]) {
            $valor = substr($valor, 1, -1);
        }
        $env[trim($clave)] = $valor;
    }
    return $env;
}

/**
 * Configuración de Gemini: clave, modelo y límite de llamadas por sesión.
 */
function extractor_config(): array
{
    $env    = extractor_env();
    $clave  = $env['GEMINI_API_KEY'] ?? '';
    $modelo = $env['GEMINI_MODEL'] ?? '';
    $limite = $env['GEMINI_LIMITE_LLAMADAS'] ?? '';
    if ($clave === '') {
        throw new ExtractorConfigError('Falta GEMINI_API_KEY en el archivo .env.');
    }
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $modelo)) {
        throw new ExtractorConfigError('Falta GEMINI_MODEL en el archivo .env, o tiene un valor no válido.');
    }
    if (!ctype_digit($limite) || (int) $limite < 1) {
        throw new ExtractorConfigError('GEMINI_LIMITE_LLAMADAS debe ser un número entero mayor que cero en el archivo .env.');
    }
    return ['clave' => $clave, 'modelo' => $modelo, 'limite' => (int) $limite];
}

/**
 * Colapsa todo bloque de espacios, tabulaciones y saltos de línea en un espacio.
 */
function normalizar_espacios(string $texto): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $texto));
}

/**
 * Lote del texto: el mismo texto de la misma fuente da siempre el mismo lote.
 */
function lote_del_texto(int $fuente_id, string $texto): string
{
    return 'F' . $fuente_id . '-' . substr(hash('sha256', normalizar_espacios($texto)), 0, 32);
}

/**
 * Lee prompts/extractor_v2.md: la sección "Instrucción del sistema" es la
 * instrucción; el bloque de código de "Mensaje de entrada" es la plantilla.
 *
 * @return array{sistema: string, plantilla: string, version: string}
 */
function cargar_prompt_extractor(): array
{
    $md = is_file(EXTRACTOR_PROMPT) ? file_get_contents(EXTRACTOR_PROMPT) : false;
    if ($md === false) {
        throw new ExtractorConfigError('No se encontró prompts/extractor_v2.md.');
    }
    $md = str_replace("\r\n", "\n", $md);

    if (!preg_match('/^## Instrucción del sistema\n(.*?)(?=^## )/msu', $md, $m_sistema)) {
        throw new ExtractorConfigError('El prompt no tiene la sección Instrucción del sistema.');
    }
    if (!preg_match('/^## Mensaje de entrada\n.*?^```[a-z]*\n(.*?)^```/msu', $md, $m_entrada)) {
        throw new ExtractorConfigError('El prompt no tiene la plantilla de la sección Mensaje de entrada.');
    }
    if (!preg_match('/\*\*Versión:\*\*\s*(v\d+)/u', $md, $m_version)) {
        throw new ExtractorConfigError('El prompt no declara su versión.');
    }
    return [
        'sistema'   => trim($m_sistema[1]),
        'plantilla' => rtrim($m_entrada[1], "\n"),
        'version'   => $m_version[1],
    ];
}

/**
 * Rellena los marcadores de la plantilla. strtr reemplaza todo a la vez, así
 * que un marcador escrito dentro del texto fuente no se vuelve a reemplazar.
 */
function armar_mensaje_entrada(string $plantilla, string $organizacion, string $tipo_fuente, string $texto): string
{
    return strtr($plantilla, [
        '{{organizacion_objetivo}}' => $organizacion,
        '{{tipo_fuente}}'           => $tipo_fuente,
        '{{texto_fuente}}'          => $texto,
    ]);
}

/** Lee schemas/extractor.json. */
function cargar_esquema_extractor(): array
{
    $json    = is_file(EXTRACTOR_ESQUEMA) ? file_get_contents(EXTRACTOR_ESQUEMA) : false;
    $esquema = $json === false ? null : json_decode($json, true);
    if (!is_array($esquema)) {
        throw new ExtractorConfigError('No se pudo leer schemas/extractor.json.');
    }
    return $esquema;
}

/**
 * Comprueba un valor contra el subconjunto de esquema que usa extractor.json:
 * type, properties, required, items, enum y nullable.
 *
 * @return string|null Descripción del primer incumplimiento, o null si cumple.
 */
function validar_esquema(mixed $valor, array $esquema, string $ruta = 'raíz'): ?string
{
    if ($valor === null) {
        return !empty($esquema['nullable']) ? null : "$ruta no admite null";
    }
    switch ($esquema['type'] ?? null) {
        case 'object':
            if (!is_array($valor) || ($valor !== [] && array_is_list($valor))) {
                return "$ruta debe ser un objeto";
            }
            foreach ($esquema['required'] ?? [] as $campo) {
                if (!array_key_exists($campo, $valor)) {
                    return "$ruta no tiene el campo $campo";
                }
            }
            foreach ($esquema['properties'] ?? [] as $campo => $sub) {
                if (array_key_exists($campo, $valor)) {
                    $error = validar_esquema($valor[$campo], $sub, "$ruta.$campo");
                    if ($error !== null) {
                        return $error;
                    }
                }
            }
            return null;
        case 'array':
            if (!is_array($valor) || !array_is_list($valor)) {
                return "$ruta debe ser un arreglo";
            }
            foreach ($valor as $i => $elemento) {
                $error = validar_esquema($elemento, $esquema['items'] ?? [], "{$ruta}[$i]");
                if ($error !== null) {
                    return $error;
                }
            }
            return null;
        case 'string':
            if (!is_string($valor)) {
                return "$ruta debe ser una cadena";
            }
            if (isset($esquema['enum']) && !in_array($valor, $esquema['enum'], true)) {
                return "$ruta tiene un valor no admitido";
            }
            return null;
        case 'boolean':
            return is_bool($valor) ? null : "$ruta debe ser true o false";
        default:
            return "$ruta tiene un tipo de esquema no previsto";
    }
}

/** Llamadas a la IA ya hechas en esta sesión. */
function contar_llamadas_sesion(PDO $pdo, string $sesion_id): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM llamadas_ia WHERE sesion_id = ?');
    $st->execute([$sesion_id]);
    return (int) $st->fetchColumn();
}

/** Registra una llamada del extractor y la versión del prompt que usó. */
function registrar_llamada(PDO $pdo, string $sesion_id, string $lote_id, string $version_prompt): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO llamadas_ia (sesion_id, componente, lote_id) VALUES (?, 'extractor', ?)")
            ->execute([$sesion_id, $lote_id]);
        $pdo->prepare("INSERT INTO prompts_usados (componente, prompt_version, lote_id) VALUES ('extractor', ?, ?)")
            ->execute([$version_prompt, $lote_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Una sola petición a Gemini con salida JSON estructurada y temperatura 0.
 *
 * @return string|null Texto de la respuesta del modelo, o null ante cualquier
 *                     error de red o de la API. El motivo no se devuelve ni se
 *                     registra, para no arrastrar la petición ni la clave.
 */
function llamar_gemini(array $config, string $sistema, string $mensaje, array $esquema): ?string
{
    $cuerpo = json_encode([
        'system_instruction' => ['parts' => [['text' => $sistema]]],
        'contents'           => [['role' => 'user', 'parts' => [['text' => $mensaje]]]],
        'generationConfig'   => [
            'temperature'      => 0,
            'responseMimeType' => 'application/json',
            'responseSchema'   => $esquema,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $ch = curl_init(sprintf(GEMINI_URL, rawurlencode($config['modelo'])));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $cuerpo,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $config['clave']],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 90,
    ]);
    $respuesta = curl_exec($ch);
    $http      = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($respuesta) || $http !== 200) {
        return null;
    }
    $datos = json_decode($respuesta, true);
    $texto = $datos['candidates'][0]['content']['parts'][0]['text'] ?? null;
    return is_string($texto) ? $texto : null;
}

/**
 * Pide las afirmaciones al extractor: un intento y, si la respuesta no es JSON
 * válido o no cumple el esquema, un único reintento.
 *
 * @return array{estado: string, datos?: array, version?: string, llamadas: int}
 *   estado: ok | limite | error_api | respuesta_invalida
 */
function extraer_afirmaciones(PDO $pdo, string $sesion_id, string $lote_id,
                              string $organizacion, string $tipo_fuente, string $texto): array
{
    $config  = extractor_config();
    $prompt  = cargar_prompt_extractor();
    $esquema = cargar_esquema_extractor();
    $mensaje = armar_mensaje_entrada($prompt['plantilla'], $organizacion, $tipo_fuente, $texto);

    $llamadas = 0;
    for ($intento = 1; $intento <= 2; $intento++) {
        // Contador: se comprueba antes de cada llamada, también antes del reintento.
        if (contar_llamadas_sesion($pdo, $sesion_id) >= $config['limite']) {
            return ['estado' => 'limite', 'llamadas' => $llamadas];
        }
        // Se registra antes de enviar: una llamada que falla también consume cuota.
        registrar_llamada($pdo, $sesion_id, $lote_id, $prompt['version']);
        $llamadas++;

        $respuesta = llamar_gemini($config, $prompt['sistema'], $mensaje, $esquema);
        if ($respuesta === null) {
            return ['estado' => 'error_api', 'llamadas' => $llamadas];
        }
        $datos = json_decode($respuesta, true);
        if (json_last_error() === JSON_ERROR_NONE && validar_esquema($datos, $esquema) === null) {
            return ['estado' => 'ok', 'datos' => $datos, 'version' => $prompt['version'], 'llamadas' => $llamadas];
        }
        // JSON inválido o fuera del esquema: el bucle hace un único reintento.
    }
    return ['estado' => 'respuesta_invalida', 'llamadas' => $llamadas];
}
