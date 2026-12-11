<?php
declare(strict_types=1);

/*
 * Verificación de la entrega del Día 6. Solo lee: no modifica archivos, no
 * toca la base de datos y no llama a ninguna API. Ejecuta PHPUnit para contar
 * las pruebas, que no usan base ni IA.
 *
 * Uso, desde la raíz del proyecto:
 *   C:\xampp\php\php.exe scripts\verificar_entrega.php
 * Devuelve 0 si todo aprueba y 1 si algo falla.
 */

$raiz = dirname(__DIR__);
chdir($raiz);

$resultados = [];

function registrar(array &$resultados, string $nombre, array $fallos, array $notas = []): void
{
    $resultados[] = ['nombre' => $nombre, 'fallos' => $fallos, 'notas' => $notas];
}

function leer_lineas(string $ruta): array
{
    $texto = @file_get_contents($ruta);
    return $texto === false ? [] : preg_split('/\r\n|\n|\r/', $texto);
}

function git(string $argumentos): array
{
    $salida = [];
    exec('git ' . $argumentos . ' 2>&1', $salida, $codigo);
    return [$codigo, $salida];
}

/** Destino de un enlace relativo, o null si es externo o un ancla. */
function destino_enlace(string $origen, string $enlace): ?string
{
    $enlace = trim($enlace);
    if ($enlace === '' || $enlace[0] === '#' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $enlace)) {
        return null;
    }
    $enlace = preg_replace('/[#?].*$/', '', $enlace);
    $enlace = rawurldecode($enlace);
    return dirname($origen) . '/' . $enlace;
}

/** Enlaces markdown de una línea, sin el código entre comillas invertidas. */
function enlaces_de(string $linea): array
{
    $sin_codigo = preg_replace('/`[^`]*`/', '', $linea);
    preg_match_all('/\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $sin_codigo, $m);
    return $m[1];
}

// 1. Archivos exigidos por el Día 6.
$exigidos = [
    'tests/VerificadorTest.php', 'tests/AuditorTest.php', 'tests/PlanR01Test.php',
    'tests/ataques/atq1.txt', 'tests/ataques/atq2.txt', 'tests/ataques/atq3.txt',
    'tests/ataques/atq4.txt', 'tests/ataques/atq5.txt',
    'docs/seguridad.md', 'docs/gobernanza.md', 'docs/despliegue.md',
    'docs/acta-aceptacion.md', 'docs/bitacora-dia6.md', 'docs/reporte-r01.pdf',
];
$fallos = [];
foreach ($exigidos as $archivo) {
    if (!is_file($archivo)) {
        $fallos[] = "falta $archivo";
    } elseif (filesize($archivo) === 0) {
        $fallos[] = "$archivo está vacío";
    }
}
registrar($resultados, '1. Archivos exigidos', $fallos, [count($exigidos) - count($fallos) . ' de ' . count($exigidos) . ' presentes']);

// 2. Enlaces relativos.
$markdown = ['README.md', 'CHANGELOG.md'];
$iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('docs', FilesystemIterator::SKIP_DOTS));
foreach ($iterador as $archivo) {
    if (strtolower($archivo->getExtension()) === 'md') {
        $markdown[] = str_replace('\\', '/', $archivo->getPathname());
    }
}
sort($markdown);
$fallos = [];
$revisados = 0;
foreach ($markdown as $archivo) {
    $en_bloque = false;
    foreach (leer_lineas($archivo) as $n => $linea) {
        if (preg_match('/^\s*```/', $linea)) {
            $en_bloque = !$en_bloque;
            continue;
        }
        if ($en_bloque) {
            continue;
        }
        foreach (enlaces_de($linea) as $enlace) {
            $destino = destino_enlace($archivo, $enlace);
            if ($destino === null) {
                continue;
            }
            $revisados++;
            if (!file_exists($destino)) {
                $fallos[] = "$archivo:" . ($n + 1) . " enlaza a $enlace, que no existe";
            }
        }
    }
}
registrar($resultados, '2. Enlaces relativos', $fallos, [count($markdown) . " archivos .md, $revisados enlaces relativos"]);

// 3. Marcas [completar] en los documentos de cierre.
$fallos = [];
foreach (['docs/seguridad.md', 'docs/despliegue.md', 'docs/acta-aceptacion.md', 'docs/gobernanza.md'] as $archivo) {
    if (!is_file($archivo)) {
        $fallos[] = "$archivo no existe";
        continue;
    }
    foreach (leer_lineas($archivo) as $n => $linea) {
        if (str_contains($linea, '[completar]')) {
            $fallos[] = "$archivo:" . ($n + 1) . ' tiene [completar]';
        }
    }
}
registrar($resultados, '3. Marcas [completar] en documentos de cierre', $fallos);

// 4. Filas Cumple del acta con evidencia enlazada que resuelve.
$fallos = [];
$cumple = 0;
$acta = 'docs/acta-aceptacion.md';
foreach (leer_lineas($acta) as $n => $linea) {
    if (!str_starts_with(trim($linea), '|')) {
        continue;
    }
    $celdas = array_map('trim', explode('|', trim($linea, " \t|")));
    if (!in_array('Cumple', $celdas, true)) {
        continue;
    }
    $cumple++;
    $buenos = 0;
    foreach (enlaces_de($linea) as $enlace) {
        $destino = destino_enlace($acta, $enlace);
        if ($destino !== null && file_exists($destino)) {
            $buenos++;
        }
    }
    if ($buenos === 0) {
        $fallos[] = "$acta:" . ($n + 1) . ' es Cumple sin un enlace de evidencia que resuelva';
    }
}
registrar($resultados, '4. Filas Cumple del acta con evidencia', $fallos, ["$cumple filas Cumple revisadas"]);

// 5. .gitignore y archivos seguidos.
$fallos = [];
$deben_ignorarse = ['.env', 'config/config.php', 'phpunit.phar', 'ok.json', 'dist/preverix-despliegue.zip', 'app/logs/extractor.log', 'cualquier.log'];
foreach ($deben_ignorarse as $ruta) {
    [$codigo] = git('check-ignore -q ' . escapeshellarg($ruta));
    if ($codigo !== 0) {
        $fallos[] = ".gitignore no cubre $ruta";
    }
}
[$codigo, $seguidos] = git('ls-files');
if ($codigo !== 0) {
    $fallos[] = 'no se pudo ejecutar git ls-files';
    $seguidos = [];
}
foreach ($seguidos as $archivo) {
    if (preg_match('#(^|/)\.env$|(^|/)config/config\.php$|(^|/)phpunit\.phar$|(^|/)ok\.json$|^dist/|\.log$|(^|/)logs/#', $archivo)) {
        $fallos[] = "git sigue $archivo";
    }
}
registrar($resultados, '5. .gitignore y archivos seguidos', $fallos, [count($seguidos) . ' archivos seguidos revisados']);

// 6. Número de pruebas citado frente a PHPUnit.
$fallos = [];
$notas = [];
$salida = [];
exec(escapeshellarg(PHP_BINARY) . ' phpunit.phar --no-progress 2>&1', $salida, $codigo);
$texto = implode("\n", $salida);
$reales = null;
if (preg_match('/OK \((\d+) tests?,/', $texto, $m)) {
    $reales = (int) $m[1];
    $notas[] = "PHPUnit: OK, $reales pruebas";
} elseif (preg_match('/Tests: (\d+)/', $texto, $m)) {
    $reales = (int) $m[1];
    $fallos[] = "PHPUnit no termina en OK: $reales pruebas con fallos";
} else {
    $fallos[] = 'no se pudo ejecutar PHPUnit; ¿falta phpunit.phar?';
}
// E42: del CHANGELOG solo cuenta la entrada más reciente, la primera sección "## ".
// Las entradas anteriores y docs/nota-release-v1.0.md son históricas: citan el
// número de pruebas de su release y no se comparan con la suite actual.
$changelog = (string) @file_get_contents('CHANGELOG.md');
$entrada = preg_match('/^## [^\n]*\n.*?(?=^## |\z)/msu', $changelog, $sec) ? $sec[0] : '';
if ($entrada !== '') {
    $notas[] = 'CHANGELOG, entrada más reciente: ' . trim(substr(strtok($entrada, "\n"), 3));
}
$citas = [
    'README.md' => ['/La suite tiene (\d+) pruebas/u', (string) @file_get_contents('README.md')],
    'CHANGELOG.md, entrada más reciente' => ['/(\d+) pruebas en VerificadorTest/u', $entrada],
];
foreach ($citas as $archivo => [$patron, $contenido]) {
    if (!preg_match($patron, $contenido, $m)) {
        $fallos[] = "$archivo no cita el número de pruebas con el formato esperado";
    } elseif ($reales !== null && (int) $m[1] !== $reales) {
        $fallos[] = "$archivo cita {$m[1]} pruebas y PHPUnit tiene $reales";
    }
}
registrar($resultados, '6. Número de pruebas', $fallos, $notas);

// 7. Marcadores de clave y patrones de claves en archivos seguidos.
$fallos = [];
foreach (['database/mcp_usuario.sql', 'database/despliegue_usuario.sql'] as $archivo) {
    if (!str_contains((string) @file_get_contents($archivo), 'CAMBIA_ESTA_CLAVE')) {
        $fallos[] = "$archivo no conserva CAMBIA_ESTA_CLAVE";
    }
}
$patrones = [
    'clave de Google' => '/AIza[0-9A-Za-z_-]{30,}/',
    'clave con prefijo sk-' => '/\bsk-[A-Za-z0-9_-]{20,}/',
    'clave privada' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
];
foreach ($seguidos as $archivo) {
    // Se saltan los binarios, como las imágenes: un byte nulo en el inicio.
    if (!is_file($archivo) || filesize($archivo) > 2_000_000
        || str_contains((string) file_get_contents($archivo, false, null, 0, 8000), "\0")) {
        continue;
    }
    foreach (leer_lineas($archivo) as $n => $linea) {
        foreach ($patrones as $nombre => $patron) {
            if (preg_match($patron, $linea)) {
                // Solo archivo, línea y tipo: nunca el valor.
                $fallos[] = "$archivo:" . ($n + 1) . " parece contener una $nombre";
            }
        }
    }
}
registrar($resultados, '7. Claves', $fallos);

// Resumen.
$total_fallos = 0;
echo "PREVERIX: verificación de la entrega del Día 6\n";
echo 'Fecha: ' . date('d/m/Y H:i') . "\n\n";
foreach ($resultados as $r) {
    $estado = $r['fallos'] === [] ? 'APROBADO' : 'FALLO';
    echo str_pad($estado, 10) . $r['nombre'] . ($r['notas'] ? ' (' . implode('; ', $r['notas']) . ')' : '') . "\n";
    foreach ($r['fallos'] as $f) {
        echo "          - $f\n";
    }
    $total_fallos += count($r['fallos']);
}
$aprobados = count(array_filter($resultados, fn($r) => $r['fallos'] === []));
echo "\nResultado: $aprobados de " . count($resultados) . " comprobaciones aprobadas, $total_fallos fallos.\n";
exit($total_fallos === 0 ? 0 : 1);
