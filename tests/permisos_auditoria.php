<?php
declare(strict_types=1);

/**
 * PREVERIX PMV - Prueba de la enmienda E41, hallazgo de la auditoría forense EXF-0041.
 *
 * Se conecta con la cuenta de la aplicación (la de app/configuracion.php, la
 * misma que usa la web) y comprueba que sobre registro_descartes, llamadas_ia
 * y prompts_usados:
 *   1. SHOW GRANTS FOR CURRENT_USER() da SELECT e INSERT, sin UPDATE ni DELETE.
 *   2. MariaDB rechaza con el error 1142 un UPDATE y un DELETE que no tocarían
 *      ninguna fila (WHERE 1 = 0), dentro de una transacción que se deshace.
 * No escribe nada, no imprime la clave y nunca muestra la línea GRANT USAGE,
 * que incluye el hash de la clave: solo imprime los permisos de las tres tablas.
 *
 * Uso: C:\xampp\php\php.exe tests\permisos_auditoria.php
 * Antes de aplicar E41 debe fallar; después, pasar. Código de salida 0 o 1; 2 si no conecta.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/configuracion.php';

const E41_TABLAS = ['registro_descartes', 'llamadas_ia', 'prompts_usados'];

try {
    $c = configuracion_bd();
    $pdo = new PDO($c['dsn'], $c['usuario'], $c['clave'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (ConfiguracionError $e) {
    fwrite(STDERR, 'E41: ' . $e->getMessage() . "\n");
    exit(2);
} catch (PDOException $e) {
    fwrite(STDERR, 'E41: no se pudo conectar con la cuenta de la aplicación (código ' . $e->getCode() . ").\n");
    exit(2);
}

$fallos = 0;
$cuenta = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
echo "E41 · permisos de auditoría de la cuenta $cuenta\n";
if (str_starts_with($cuenta, 'root@')) {
    echo "FALLA: la aplicación se conecta como root; la prueba no tiene sentido así.\n";
    exit(1);
}

// 1. SHOW GRANTS, solo las líneas de las tres tablas.
$privilegios = array_fill_keys(E41_TABLAS, []);
foreach ($pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN) as $linea) {
    if (preg_match('/^GRANT (.+) ON `preverix`\.`(registro_descartes|llamadas_ia|prompts_usados)` TO /', (string) $linea, $m)) {
        $privilegios[$m[2]] = array_map('trim', explode(',', $m[1]));
    }
}
echo "\n1. SHOW GRANTS (solo las tres tablas):\n";
foreach ($privilegios as $tabla => $lista) {
    sort($lista);
    $ok = in_array('SELECT', $lista, true) && in_array('INSERT', $lista, true)
        && !in_array('UPDATE', $lista, true) && !in_array('DELETE', $lista, true)
        && !in_array('ALL PRIVILEGES', $lista, true);
    printf("   %-18s %-30s %s\n", $tabla, $lista === [] ? '(sin permisos por tabla)' : implode(', ', $lista), $ok ? 'OK' : 'FALLA');
    $fallos += $ok ? 0 : 1;
}

// 2. UPDATE y DELETE sin efecto: deben ser rechazados por permisos (1142).
echo "\n2. UPDATE y DELETE sin filas, en una transacción que se deshace:\n";
$pdo->beginTransaction();
foreach (E41_TABLAS as $tabla) {
    foreach (["UPDATE $tabla SET id = id WHERE 1 = 0", "DELETE FROM $tabla WHERE 1 = 0"] as $sql) {
        $verbo = strtok($sql, ' ');
        try {
            $pdo->exec($sql);
            $ok = false;
            $detalle = 'permitido';
        } catch (PDOException $e) {
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            $ok = $codigo === 1142;
            $detalle = $ok ? 'rechazado, error 1142' : "otro error ($codigo)";
        }
        printf("   %-6s %-18s %-24s %s\n", $verbo, $tabla, $detalle, $ok ? 'OK' : 'FALLA');
        $fallos += $ok ? 0 : 1;
    }
}
$pdo->rollBack();

echo "\nE41: " . ($fallos === 0 ? 'OK, la cuenta de la aplicación solo lee e inserta en las tablas de auditoría.' : "$fallos comprobación(es) fallaron.") . "\n";
exit($fallos === 0 ? 0 : 1);
