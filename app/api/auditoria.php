<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auditor/auditor.php';
require_once __DIR__ . '/token.php';

/*
 * Endpoint del auditor de vacíos, enmiendas E16 y E22. Solo GET: devuelve el
 * informe de auditar_matriz() en JSON, leído con la conexión de solo lectura.
 * No escribe nada.
 *
 * Token de n8n, E22: si la petición trae X-Preverix-Token, se compara siempre
 * con N8N_TOKEN del .env. Si AUDITORIA_EXIGE_TOKEN=1 en el .env, el encabezado
 * es obligatorio y una petición sin él recibe 401.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    api_responder(405, ['error' => 'Método no permitido. Usa GET.']);
}

if (api_trae_token() || api_env('AUDITORIA_EXIGE_TOKEN') === '1') {
    api_exigir_token();
}

try {
    $informe = auditar_matriz(db_solo_lectura());
} catch (Throwable $e) {
    error_log('PREVERIX auditoría: ' . $e->getMessage());
    api_responder(500, ['error' => 'No se pudo ejecutar la auditoría.']);
}

echo json_encode($informe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
