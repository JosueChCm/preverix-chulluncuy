<?php
declare(strict_types=1);

/**
 * PREVERIX PMV - Procesa una fuente guardada con el extractor y el verificador
 * reales, igual que la pantalla P-04 Extractor (app/extraer.php). Examen final.
 *
 * Uso:
 *   C:\xampp\php\php.exe scripts\extraer_fuente.php --fuente=DEMO-F-EXF-0041
 *
 * Opciones:
 *   --fuente=CODIGO   Código de la fuente en la tabla fuentes. Obligatoria.
 *   --comprobar       Hace todas las comprobaciones previas y no llama a Gemini.
 *   --base=NOMBRE     Usa otra base de la misma instancia, por ejemplo una temporal.
 *
 * Flujo, el mismo de extraer.php:
 *   1. Lee la fuente y su texto_fuente guardado; ese texto es el que se envía.
 *      E43: si la fuente se dio de alta por la pantalla Registrar fuente, no
 *      tiene texto guardado; para DEMO-F-EXF-0041 se lee entonces
 *      docs/examen-final/fuente_exf0041.txt, tal cual, y el verificador lo
 *      guarda en texto_fuente en la primera extracción (verificador.php).
 *   2. Arma la organización del expediente como organizacion_expediente().
 *   3. Calcula el lote con lote_del_texto() y llama a extraer_afirmaciones()
 *      con una sesión propia de consola; cuenta contra GEMINI_LIMITE_LLAMADAS.
 *   4. Pasa el resultado a verificar_lote(), que escribe en la base.
 *   5. Escribe la respuesta cruda del modelo, sin editar ni reformatear, en
 *      docs/examen-final/salida_extractor.json (campo respuesta_cruda, E40).
 *   6. Imprime las aceptadas con estado y vigencia, y los descartes con regla
 *      y motivo.
 * La IA propone y el verificador decide: este script no cambia ninguna regla.
 * Deshacer: scripts/reiniciar_exf0041.php para DEMO-F-EXF-0041.
 * Termina con 0 si el verificador procesó el lote y con 1 o 2 si no.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/configuracion.php';
require_once $raiz . '/app/verificador/verificador.php';
require_once $raiz . '/app/ia/extractor.php';

const EXF_SALIDA = 'docs/examen-final/salida_extractor.json';

/** E43: texto de respaldo, por código, para una fuente sin texto guardado. */
const EXF_TEXTOS_ARCHIVO = ['DEMO-F-EXF-0041' => 'docs/examen-final/fuente_exf0041.txt'];

$opciones  = getopt('', ['fuente:', 'comprobar', 'base:']);
$codigo    = isset($opciones['fuente']) ? trim((string) $opciones['fuente']) : '';
$comprobar = isset($opciones['comprobar']);
$base      = $opciones['base'] ?? null;

if ($codigo === '') {
    fwrite(STDERR, "Falta --fuente=CODIGO. Ejemplo: --fuente=DEMO-F-EXF-0041\n");
    exit(2);
}
if ($base !== null && !preg_match('/^[A-Za-z0-9_]+$/', (string) $base)) {
    fwrite(STDERR, "Nombre de base no válido.\n");
    exit(2);
}

// E32: misma cuenta y archivo de entorno que la aplicación; --base solo cambia la base.
try {
    $c = configuracion_bd();
} catch (ConfiguracionError $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}
$dsn = $base === null ? $c['dsn'] : (string) preg_replace('/dbname=[A-Za-z0-9_]+/', 'dbname=' . $base, $c['dsn']);
try {
    $pdo = new PDO($dsn, $c['usuario'], $c['clave'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,"
                                      . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
    ]);
} catch (PDOException $e) {
    // Solo el código del error: el mensaje de PDO no se imprime.
    fwrite(STDERR, 'No se pudo conectar a la base (código ' . $e->getCode() . ").\n");
    exit(2);
}

// 1. Fuente y texto guardado.
$st = $pdo->prepare('SELECT id, codigo, tipo, es_simulado, autor, texto_fuente FROM fuentes WHERE codigo = ?');
$st->execute([$codigo]);
$fuente = $st->fetch();
if (!$fuente) {
    fwrite(STDERR, "No existe la fuente $codigo. Dala de alta en la pantalla Registrar fuente (app/fuente.php, E43).\n");
    exit(2);
}
$texto = (string) ($fuente['texto_fuente'] ?? '');
$origen_texto = 'texto_fuente guardado en la base';
if (trim($texto) === '' && isset(EXF_TEXTOS_ARCHIVO[$fuente['codigo']])) {
    // E43: fuente dada de alta por la pantalla, sin texto. Se lee el archivo sin cambiar un byte.
    $archivo = EXF_TEXTOS_ARCHIVO[$fuente['codigo']];
    $leido = @file_get_contents($raiz . '/' . $archivo);
    if (!is_string($leido) || trim($leido) === '' || !mb_check_encoding($leido, 'UTF-8')) {
        fwrite(STDERR, "La fuente $codigo no tiene texto guardado y no se pudo leer $archivo en UTF-8.\n");
        exit(2);
    }
    $texto = $leido;
    $origen_texto = $archivo . ' (la fuente no tiene texto guardado; el verificador lo guardará)';
}
if (trim($texto) === '') {
    fwrite(STDERR, "La fuente $codigo no tiene texto_fuente guardado.\n");
    exit(2);
}

// 2. Organización del expediente, igual que organizacion_expediente() en extraer.php.
$org = $pdo->query('SELECT razon_social, nombre_comercial FROM organizaciones ORDER BY id LIMIT 1')->fetch();
if (!$org) {
    fwrite(STDERR, "No hay una organización registrada en el expediente.\n");
    exit(2);
}
$organizacion = $org['razon_social'] === $org['nombre_comercial']
    ? $org['razon_social']
    : $org['razon_social'] . ', nombre comercial ' . $org['nombre_comercial'];

// 3. Lote y sesión de consola.
$lote   = lote_del_texto((int) $fuente['id'], $texto);
$sesion = 'examen-cli-' . date('YmdHis') . '-' . $fuente['id'];
$salida = $raiz . '/' . EXF_SALIDA;

echo "Fuente: {$fuente['codigo']} (id {$fuente['id']}, {$fuente['tipo']}, simulada {$fuente['es_simulado']})\n";
echo 'Texto: ' . strlen($texto) . " bytes · lote $lote\n";
echo "Origen del texto: $origen_texto\n";
echo "Organización: $organizacion\n";

if ($comprobar) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM llamadas_ia WHERE lote_id = ?');
    $st->execute([$lote]);
    echo 'Llamadas ya registradas para este lote: ' . (int) $st->fetchColumn() . "\n";
    echo 'Salida: ' . EXF_SALIDA . (is_dir(dirname($salida)) ? ' (carpeta lista)' : ' (falta la carpeta)') . "\n";
    echo "Modo --comprobar: no se llamó a Gemini ni se escribió nada.\n";
    exit(0);
}

try {
    $r = extraer_afirmaciones($pdo, $sesion, $lote, $organizacion, $fuente['tipo'], $texto);
} catch (ExtractorConfigError $e) {
    // Mensajes escritos en extractor.php: nunca incluyen la clave.
    fwrite(STDERR, 'No se pudo llamar al extractor. ' . $e->getMessage() . "\n");
    exit(2);
}
echo "Extractor: estado {$r['estado']}, llamadas {$r['llamadas']}" . (isset($r['version']) ? ", prompt {$r['version']}" : '') . "\n";

// 5. Respuesta cruda, byte a byte como llegó del modelo.
if (isset($r['respuesta_cruda']) && is_string($r['respuesta_cruda'])) {
    if (file_put_contents($salida, $r['respuesta_cruda']) === false) {
        fwrite(STDERR, 'No se pudo escribir ' . EXF_SALIDA . "\n");
        exit(2);
    }
    echo 'Respuesta cruda: ' . EXF_SALIDA . ' (' . strlen($r['respuesta_cruda']) . " bytes)\n";
} else {
    echo "Respuesta cruda: no hubo texto del modelo; no se escribió el archivo.\n";
}

if ($r['estado'] !== 'ok' && $r['estado'] !== 'respuesta_invalida') {
    echo $r['estado'] === 'limite'
        ? "Se alcanzó el límite de llamadas de la sesión.\n"
        : "La API no respondió; el detalle está en app/logs/extractor.log.\n";
    exit(1);
}

// 4. Verificador real, con los mismos argumentos que extraer.php.
$v = verificar_lote($pdo, (int) $fuente['id'], $texto, $lote, $r['datos'] ?? null, $r['respuesta'] ?? null);

// 6. Resumen en consola.
echo "\nACEPTADAS: " . count($v['aceptadas']) . "\n";
foreach ($v['aceptadas'] as $i => $a) {
    printf("  %d. %s · %s = %s\n     estado %s · vigencia %s%s\n     cita: %s\n",
        $i + 1, $a['entidad'], $a['atributo'], $a['valor'], $a['estado'], $a['vigencia'],
        $a['nueva'] ? ' · entidad nueva' : '', $a['cita']);
}
echo "\nDESCARTES: " . count($v['descartadas']) . "\n";
foreach ($v['descartadas'] as $i => $d) {
    printf("  %d. %s · %s%s\n     propuesta: %s\n",
        $i + 1, $d['regla'], $d['motivo'], $d['ya_estaba'] ? ' · ya estaba registrado' : '',
        str_replace(["\r", "\n"], ' ', (string) $d['propuesta']));
}
if (!empty($v['rechazo_total'])) {
    echo "\nVR-1 rechazó la respuesta completa.\n";
}
exit(0);
