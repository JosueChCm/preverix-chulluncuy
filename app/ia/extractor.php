<?php
declare(strict_types=1);
require_once __DIR__ . '/../verificador/normalizar.php';
require_once __DIR__ . '/../verificador/vr1_esquema.php';

/*
 * Cliente del extractor (design.md §4.1). Llama a Gemini y devuelve las
 * propuestas del modelo SIN verificar: no escribe ninguna afirmación; eso lo
 * decide el verificador (app/verificador/). Solo escribe en llamadas_ia y prompts_usados.
 * El esquema se valida con vr1_validar_esquema (VR-1).
 *
 * La clave de la API se lee del .env de la raíz y solo viaja en la cabecera
 * x-goog-api-key: nunca va en la URL, en los mensajes de error ni en registros.
 */

const EXTRACTOR_PROMPT  = __DIR__ . '/../../prompts/extractor_v2.md';
const EXTRACTOR_ENV     = __DIR__ . '/../../.env';
const GEMINI_URL        = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
const EXTRACTOR_LOG_DIR = __DIR__ . '/../logs';
const EXTRACTOR_LOG     = EXTRACTOR_LOG_DIR . '/extractor.log';
const EXTRACTOR_LOG_MAX = 500;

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
 * Registra un error del extractor en app/logs/extractor.log: fecha, código HTTP,
 * error de cURL y mensaje de la API truncado a 500 caracteres.
 * Nunca recibe el texto de la fuente ni la petición; la clave se borra por si
 * la API la repitiera en su mensaje. Un fallo al escribir no interrumpe la pantalla.
 */
function registrar_error_extractor(array $config, int $http, string $error_curl, string $mensaje_api): void
{
    $limpiar = static function (string $texto) use ($config): string {
        if ($config['clave'] !== '') {
            $texto = str_replace($config['clave'], '[clave oculta]', $texto);
        }
        $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
        return mb_strlen($texto, 'UTF-8') > EXTRACTOR_LOG_MAX
            ? mb_substr($texto, 0, EXTRACTOR_LOG_MAX, 'UTF-8') . '…'
            : $texto;
    };
    if (!is_dir(EXTRACTOR_LOG_DIR) && !@mkdir(EXTRACTOR_LOG_DIR, 0770, true)) {
        return;
    }
    // La carpeta está dentro de htdocs: Apache no debe servirla.
    $htaccess = EXTRACTOR_LOG_DIR . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Require all denied" . PHP_EOL);
    }
    $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d H:i:s');
    $linea = sprintf(
        "[%s] modelo=%s http=%d curl=%s api=%s" . PHP_EOL,
        $fecha,
        $config['modelo'],
        $http,
        $error_curl === '' ? '-' : $limpiar($error_curl),
        $mensaje_api === '' ? '-' : $limpiar($mensaje_api)
    );
    @file_put_contents(EXTRACTOR_LOG, $linea, FILE_APPEND | LOCK_EX);
}

/**
 * Mensaje de error que devuelve la API, o la causa de una respuesta 200 sin texto
 * (bloqueo del prompt o candidato terminado sin contenido). Nunca incluye el texto generado.
 */
function mensaje_error_api(string|false $respuesta): string
{
    if (!is_string($respuesta) || $respuesta === '') {
        return '';
    }
    $datos = json_decode($respuesta, true);
    if (!is_array($datos)) {
        return 'Respuesta no JSON de ' . strlen($respuesta) . ' bytes';
    }
    if (isset($datos['error'])) {
        return trim(($datos['error']['status'] ?? '') . ' ' . ($datos['error']['message'] ?? ''));
    }
    $partes = [];
    if (isset($datos['promptFeedback']['blockReason'])) {
        $partes[] = 'blockReason=' . $datos['promptFeedback']['blockReason'];
    }
    if (isset($datos['candidates'][0]['finishReason'])) {
        $partes[] = 'finishReason=' . $datos['candidates'][0]['finishReason'];
    }
    return $partes === [] ? 'Respuesta sin candidatos' : 'Respuesta sin texto: ' . implode(' ', $partes);
}

/**
 * Una sola petición a Gemini con salida JSON estructurada y razonamiento bajo
 * (thinkingConfig.thinkingLevel = low). Sin temperature, top_p ni top_k: los
 * modelos nuevos los consideran obsoletos. Tiempo máximo: 60 segundos.
 * Un 503 o un 429 se tratan como cualquier error de la API: se registran y se
 * devuelve null, sin reintento automático; la pantalla ofrece Reintentar.
 *
 * @return string|null Texto de la respuesta del modelo, o null ante cualquier
 *                     error de red o de la API. La causa va a app/logs/extractor.log
 *                     (registrar_error_extractor), nunca a la pantalla.
 */
function llamar_gemini(array $config, string $sistema, string $mensaje, array $esquema): ?string
{
    $cuerpo = json_encode([
        'system_instruction' => ['parts' => [['text' => $sistema]]],
        'contents'           => [['role' => 'user', 'parts' => [['text' => $mensaje]]]],
        'generationConfig'   => [
            'responseMimeType' => 'application/json',
            'responseSchema'   => $esquema,
            'thinkingConfig'   => ['thinkingLevel' => 'low'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $ch = curl_init(sprintf(GEMINI_URL, rawurlencode($config['modelo'])));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $cuerpo,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $config['clave']],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 60,
    ]);
    // Nunca se espera a la API con la sesión bloqueada; quien llama la reabre si necesita guardar algo.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $respuesta  = curl_exec($ch);
    $http       = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error_curl = curl_errno($ch) !== 0 ? 'cURL ' . curl_errno($ch) . ': ' . curl_error($ch) : '';
    curl_close($ch);

    if (!is_string($respuesta) || $http !== 200) {
        registrar_error_extractor($config, $http, $error_curl, mensaje_error_api($respuesta));
        return null;
    }
    $datos = json_decode($respuesta, true);
    $texto = $datos['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!is_string($texto)) {
        registrar_error_extractor($config, $http, $error_curl, mensaje_error_api($respuesta));
        return null;
    }
    return $texto;
}

/**
 * Pide las afirmaciones al extractor: un intento y, si la respuesta no es JSON
 * válido o no cumple el esquema, un único reintento.
 *
 * @return array{estado: string, datos?: array, respuesta?: string, version?: string, llamadas: int}
 *   estado: ok | limite | error_api | respuesta_invalida. Con respuesta_invalida,
 *   'respuesta' trae el último texto del modelo para el descarte de VR-1.
 */
function extraer_afirmaciones(PDO $pdo, string $sesion_id, string $lote_id,
                              string $organizacion, string $tipo_fuente, string $texto): array
{
    $config  = extractor_config();
    $prompt  = cargar_prompt_extractor();
    $esquema = vr1_cargar_esquema();
    $mensaje = armar_mensaje_entrada($prompt['plantilla'], $organizacion, $tipo_fuente, $texto);

    $llamadas  = 0;
    $respuesta = null;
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
        if (json_last_error() === JSON_ERROR_NONE && vr1_validar_esquema($datos, $esquema) === null) {
            return ['estado' => 'ok', 'datos' => $datos, 'version' => $prompt['version'], 'llamadas' => $llamadas];
        }
        // JSON inválido o fuera del esquema: el bucle hace un único reintento.
    }
    return ['estado' => 'respuesta_invalida', 'respuesta' => $respuesta, 'version' => $prompt['version'], 'llamadas' => $llamadas];
}
