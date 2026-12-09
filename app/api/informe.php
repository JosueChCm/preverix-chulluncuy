<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auditor/reglas.php';
require_once __DIR__ . '/../plan/validador.php';
require_once __DIR__ . '/token.php';

/*
 * Recibe el resumen que n8n arma con Gemini y lo guarda como dato en
 * informes_auditoria, con origen n8n y fecha, enmienda E22. Solo POST con
 * JSON y con el encabezado X-Preverix-Token. El código valida y escribe; el
 * resumen no cambia afirmaciones, cargos ni acciones. No envía correos ni
 * mensajes a nadie.
 *
 * Respuestas: 201 guardado, 401 sin token o con token errado, 405 otro
 * método, 422 cuerpo o resumen no válidos, 500 error del servidor.
 */

const INFORME_MIN_CARACTERES = 20;
const INFORME_MAX_CARACTERES = 1000;
const INFORME_MAX_BYTES      = 16384;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/**
 * Valida el resumen recibido. Devuelve el texto limpio o la lista de motivos
 * por los que no se acepta.
 *
 * @return array{0: ?string, 1: list<string>}
 */
function informe_validar_resumen(mixed $cuerpo): array
{
    if (!is_array($cuerpo) || array_is_list($cuerpo)) {
        return [null, ['El cuerpo debe ser un objeto JSON con el campo resumen.']];
    }
    $extra = array_diff(array_keys($cuerpo), ['resumen']);
    if ($extra !== []) {
        return [null, ['Campos no permitidos: ' . implode(', ', $extra) . '. Solo se acepta resumen.']];
    }
    if (!isset($cuerpo['resumen']) || !is_string($cuerpo['resumen'])) {
        return [null, ['El campo resumen es obligatorio y debe ser texto.']];
    }
    $resumen = trim($cuerpo['resumen']);
    $motivos = [];
    $largo = mb_strlen($resumen, 'UTF-8');
    if ($largo < INFORME_MIN_CARACTERES || $largo > INFORME_MAX_CARACTERES) {
        $motivos[] = 'El resumen debe tener entre ' . INFORME_MIN_CARACTERES . ' y ' . INFORME_MAX_CARACTERES
                   . " caracteres; tiene $largo.";
    }
    $t = mb_strtolower($resumen, 'UTF-8');
    $correo = '/[\w.+-]+@[\w-]+(\.[\w-]+)+/u';
    if (preg_match($correo, $t)) {
        $motivos[] = 'El resumen no puede contener correos.';
        // El dominio del correo no se cuenta otra vez como dirección web.
        $t = (string) preg_replace($correo, ' ', $t);
    }
    if (preg_match('#https?://|www\.|\b[a-z0-9-]+\.(com|pe|org|net|io|edu|gob|info)(\.[a-z]{2})?\b#u', $t)) {
        $motivos[] = 'El resumen no puede contener direcciones web.';
    }
    if (!auditor_texto_permitido($resumen)) {
        $motivos[] = 'El resumen no puede afirmar cobertura total.';
    }
    if (plan_promete_cotizacion($resumen)) {
        $motivos[] = 'El resumen no puede prometer una solicitud de cotización.';
    }
    return $motivos === [] ? [$resumen, []] : [null, $motivos];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    api_responder(405, ['error' => 'Método no permitido. Usa POST con JSON.']);
}

api_exigir_token();

$tipo = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
if ($tipo !== 'application/json') {
    api_responder(422, ['error' => 'El cuerpo debe enviarse con Content-Type application/json.']);
}
$crudo = file_get_contents('php://input', false, null, 0, INFORME_MAX_BYTES + 1);
if ($crudo === false || strlen($crudo) > INFORME_MAX_BYTES) {
    api_responder(422, ['error' => 'El cuerpo es demasiado grande.']);
}
try {
    $cuerpo = json_decode($crudo, true, 8, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    api_responder(422, ['error' => 'El cuerpo no es JSON válido.']);
}

[$resumen, $motivos] = informe_validar_resumen($cuerpo);
if ($resumen === null) {
    api_responder(422, ['error' => 'El resumen no es válido.', 'motivos' => $motivos]);
}

try {
    $pdo = db();
    $pdo->prepare("INSERT INTO informes_auditoria (origen, resumen) VALUES ('n8n', ?)")->execute([$resumen]);
    $id = (int) $pdo->lastInsertId();
    $st = $pdo->prepare('SELECT creado_en FROM informes_auditoria WHERE id = ?');
    $st->execute([$id]);
    api_responder(201, ['id' => $id, 'origen' => 'n8n', 'creado_en' => $st->fetchColumn()]);
} catch (Throwable $e) {
    error_log('PREVERIX informe: ' . $e->getMessage());
    api_responder(500, ['error' => 'No se pudo guardar el informe.']);
}
