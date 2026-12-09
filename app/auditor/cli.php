<?php
declare(strict_types=1);
require_once __DIR__ . '/auditor.php';

/*
 * Auditor por línea de comandos para la herramienta ver_vacios del servidor
 * MCP (enmienda E17). Se conecta con las variables MCP_DB_*, es decir con
 * preverix_ro, en una transacción de solo lectura, e imprime el informe en
 * JSON por la salida estándar. No usa app/config.php.
 *
 * Uso: php app/auditor/cli.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$faltan = array_filter(['MCP_DB_HOST', 'MCP_DB_NAME', 'MCP_DB_USER', 'MCP_DB_PASSWORD'],
                       static fn (string $v): bool => getenv($v) === false);
if ($faltan !== []) {
    fwrite(STDERR, 'Faltan variables de entorno: ' . implode(', ', $faltan) . PHP_EOL);
    exit(2);
}

try {
    $pdo = new PDO(
        'mysql:host=' . getenv('MCP_DB_HOST') . ';dbname=' . getenv('MCP_DB_NAME') . ';charset=utf8mb4',
        (string) getenv('MCP_DB_USER'),
        (string) getenv('MCP_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
} catch (PDOException) {
    // Sin el mensaje del driver: podría incluir el usuario o el servidor.
    fwrite(STDERR, 'No se pudo conectar con la base de datos.' . PHP_EOL);
    exit(3);
}

try {
    $pdo->exec('START TRANSACTION READ ONLY');
    $informe = auditar_matriz($pdo);
    $pdo->rollBack();
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo ejecutar la auditoría.' . PHP_EOL);
    exit(4);
}

echo json_encode($informe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
