<?php
declare(strict_types=1);

/**
 * PREVERIX PMV - Examen EXF-0041. Limpieza declarada de los datos del ensayo
 * de extracción de la fuente DEMO-F-EXF-0041 (id 93), para repetirla grabando.
 *
 * Uso:
 *   C:\xampp\php\php.exe scripts\reiniciar_exf0041.php             simulación: lista y comprueba, no cambia nada
 *   C:\xampp\php\php.exe scripts\reiniciar_exf0041.php --aplicar   borra en una sola transacción
 *   C:\xampp\php\php.exe scripts\reiniciar_exf0041.php --incluir-fuente             simulación con la fuente
 *   C:\xampp\php\php.exe scripts\reiniciar_exf0041.php --incluir-fuente --aplicar   también borra la fuente
 *
 * Opciones:
 *   --incluir-fuente   Además borra la fuente DEMO-F-EXF-0041, buscada por su código y
 *                      con el id que tenga, solo si no le queda ninguna afirmación,
 *                      descarte, llamada, prompt, acción, persona ni fuente que la cite.
 *                      Va en la misma transacción, después de la limpieza del ensayo si
 *                      la hay, y exige borrar exactamente una fila. Para volver a darla
 *                      de alta: pantalla Registrar fuente (app/fuente.php, E43).
 *   --base=NOMBRE      Otra base de la misma instancia, por ejemplo una copia temporal.
 *   --usuario=NOMBRE   Cuenta con la que se aplica; por defecto root. La clave se lee
 *                      de la variable de entorno PREVERIX_ROOT_PASS si existe, y nunca
 *                      se imprime. XAMPP trae root sin clave.
 *
 * Qué borra, solo estas filas y solo si siguen siendo de la fuente 93 y del lote
 * F93-1b3e0cfd0fc99e6a7edc96e9275acd03:
 *   afirmaciones AF-50, AF-51 y AF-52; cargos 16 (DEMO-C15) y 17 (DEMO-C16);
 *   registro_descartes 29 a 34; llamadas_ia 17; prompts_usados 17.
 *
 * Por qué usa la excepción de ataques: trg_afirmaciones_no_borrar (schema.sql,
 * E29) solo deja borrar afirmaciones con @preverix_reiniciar_ataques = 1 y de
 * una fuente cuyo código empiece por DEMO-ATQ-. Dentro de la transacción, la
 * fuente 93 se renombra a DEMO-ATQ-EXF-0041, se borra y se le devuelve su código
 * DEMO-F-EXF-0041 antes del COMMIT. Ningún trigger se modifica y, fuera de la
 * transacción, la fuente nunca tiene otro código. Si algo falla, ROLLBACK completo.
 *
 * No reinicia ningún AUTO_INCREMENT: los huecos quedan como rastro del ensayo.
 * Aborta si algún cargo está referenciado por algo que no sea la fuente 93.
 * Sin --incluir-fuente no toca la fuente 93 salvo el renombre transitorio, ni nada
 * de la release v1.0.
 * Respaldo previo: %USERPROFILE%\Documents\ensayo-EXF-0041\preverix_antes_reinicio.sql.
 * Termina con 0 si todo salió bien, 1 si abortó o falló una comprobación, 2 por configuración.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/configuracion.php';

const EXF_FUENTE_ID     = 93;
const EXF_CODIGO        = 'DEMO-F-EXF-0041';
const EXF_CODIGO_TEMP   = 'DEMO-ATQ-EXF-0041';
const EXF_LOTE          = 'F93-1b3e0cfd0fc99e6a7edc96e9275acd03';
const EXF_AFIRMACIONES  = [50, 51, 52];
const EXF_CARGOS        = [16 => 'DEMO-C15', 17 => 'DEMO-C16'];
const EXF_DESCARTES     = [29, 30, 31, 32, 33, 34];
const EXF_LLAMADAS      = [17];
const EXF_PROMPTS       = [17];
const EXF_TEXTO_SHA256  = '53ef2522a87e4b4c3b6a26cd9dc08936374a8159f2a6306f2d6e601fa2a2c8c1';

$opciones = getopt('', ['aplicar', 'incluir-fuente', 'base:', 'usuario:']);
$aplicar  = isset($opciones['aplicar']);
$incluir_fuente = isset($opciones['incluir-fuente']);
$base     = $opciones['base'] ?? null;
$usuario  = (string) ($opciones['usuario'] ?? 'root');

if ($base !== null && !preg_match('/^[A-Za-z0-9_]+$/', (string) $base)) {
    fwrite(STDERR, "EXF-0041: nombre de base no válido.\n");
    exit(2);
}

try {
    $c = configuracion_bd();
} catch (ConfiguracionError $e) {
    fwrite(STDERR, 'EXF-0041: ' . $e->getMessage() . "\n");
    exit(2);
}
$dsn = $base === null ? $c['dsn'] : (string) preg_replace('/dbname=[A-Za-z0-9_]+/', 'dbname=' . $base, $c['dsn']);
try {
    $pdo = new PDO($dsn, $usuario, (string) (getenv('PREVERIX_ROOT_PASS') ?: ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    // Solo el código: el mensaje de PDO podría nombrar la cuenta o el servidor.
    fwrite(STDERR, 'EXF-0041: no se pudo conectar a la base (código ' . $e->getCode() . ").\n");
    exit(2);
}

/** Lista de enteros para una consulta con IN; solo recibe las constantes de arriba. */
function exf_in(array $ids): string
{
    return implode(',', array_map('intval', $ids));
}

function exf_contar(PDO $pdo, string $sql, array $params = []): int
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
}

/**
 * Comprueba que las filas objetivo existen, son de la fuente 93 y que nada ajeno
 * a esa fuente las referencia. Devuelve la lista de problemas; vacía si se puede aplicar.
 */
function exf_comprobar(PDO $pdo, bool $bloquear): array
{
    $p = [];
    $forUpdate = $bloquear ? ' FOR UPDATE' : '';

    $st = $pdo->prepare('SELECT codigo, SHA2(texto_fuente, 256) AS huella FROM fuentes WHERE id = ?' . $forUpdate);
    $st->execute([EXF_FUENTE_ID]);
    $f = $st->fetch();
    if (!$f) {
        return ['No existe la fuente ' . EXF_FUENTE_ID . '.'];
    }
    if ($f['codigo'] !== EXF_CODIGO) {
        $p[] = 'La fuente ' . EXF_FUENTE_ID . ' tiene el código ' . $f['codigo'] . ', no ' . EXF_CODIGO . '.';
    }
    if ($f['huella'] !== EXF_TEXTO_SHA256) {
        $p[] = 'El texto_fuente de la fuente ' . EXF_FUENTE_ID . ' no es el de E39.';
    }
    if (exf_contar($pdo, 'SELECT COUNT(*) FROM fuentes WHERE codigo = ?', [EXF_CODIGO_TEMP]) > 0) {
        $p[] = 'Ya existe una fuente con el código temporal ' . EXF_CODIGO_TEMP . '.';
    }

    // Afirmaciones: exactamente AF-50 a AF-52 en la fuente 93, sin validaciones ni versiones posteriores.
    $ids = exf_in(EXF_AFIRMACIONES);
    if (exf_contar($pdo, "SELECT COUNT(*) FROM afirmaciones WHERE id IN ($ids) AND fuente_id = ?", [EXF_FUENTE_ID]) !== count(EXF_AFIRMACIONES)) {
        $p[] = 'AF-50 a AF-52 no están completas o alguna no es de la fuente 93.';
    }
    if (exf_contar($pdo, 'SELECT COUNT(*) FROM afirmaciones WHERE fuente_id = ?', [EXF_FUENTE_ID]) !== count(EXF_AFIRMACIONES)) {
        $p[] = 'La fuente 93 tiene afirmaciones distintas de AF-50 a AF-52.';
    }
    if (exf_contar($pdo, "SELECT COUNT(*) FROM validaciones WHERE afirmacion_id IN ($ids)") > 0) {
        $p[] = 'Alguna de AF-50 a AF-52 tiene validaciones.';
    }
    if (exf_contar($pdo, "SELECT COUNT(*) FROM afirmaciones WHERE anterior_id IN ($ids)") > 0) {
        $p[] = 'Alguna de AF-50 a AF-52 tiene una versión posterior.';
    }

    // Cargos: códigos esperados y ninguna referencia que no provenga de la fuente 93.
    $cargos = exf_in(array_keys(EXF_CARGOS));
    foreach (EXF_CARGOS as $id => $codigo) {
        if (exf_contar($pdo, 'SELECT COUNT(*) FROM cargos WHERE id = ? AND codigo = ? AND es_simulado = 1', [$id, $codigo]) !== 1) {
            $p[] = "El cargo $id no es el $codigo simulado.";
        }
    }
    $referencias = [
        'afirmaciones de otra fuente' => "SELECT COUNT(*) FROM afirmaciones WHERE entidad_tipo = 'cargo' AND entidad_id IN ($cargos) AND fuente_id <> " . EXF_FUENTE_ID,
        'vinculos'                    => "SELECT COUNT(*) FROM vinculos WHERE cargo_id IN ($cargos)",
        'acciones'                    => "SELECT COUNT(*) FROM acciones WHERE cargo_id IN ($cargos)",
        'planes_r01'                  => "SELECT COUNT(*) FROM planes_r01 WHERE json_plan LIKE '%DEMO-C15%' OR json_plan LIKE '%DEMO-C16%'",
        'acciones que citan AF-50 a AF-52' => "SELECT COUNT(*) FROM acciones WHERE afirmaciones_citadas REGEXP 'AF-5[0-2]([^0-9]|$)'",
        'planes_r01 que citan AF-50 a AF-52' => "SELECT COUNT(*) FROM planes_r01 WHERE json_plan REGEXP 'AF-5[0-2]([^0-9]|$)'",
    ];
    foreach ($referencias as $nombre => $sql) {
        $n = exf_contar($pdo, $sql);
        if ($n > 0) {
            $p[] = "Los cargos o afirmaciones del ensayo están referenciados por $n fila(s) de $nombre, ajenas a la fuente 93.";
        }
    }

    // Descartes, llamadas y prompts: solo del lote de la fuente 93.
    $d = exf_in(EXF_DESCARTES);
    if (exf_contar($pdo, "SELECT COUNT(*) FROM registro_descartes WHERE id IN ($d) AND fuente_id = ? AND lote_id = ?", [EXF_FUENTE_ID, EXF_LOTE]) !== count(EXF_DESCARTES)) {
        $p[] = 'Los descartes 29 a 34 no son todos del lote ' . EXF_LOTE . '.';
    }
    if (exf_contar($pdo, 'SELECT COUNT(*) FROM registro_descartes WHERE lote_id = ?', [EXF_LOTE]) !== count(EXF_DESCARTES)) {
        $p[] = 'El lote tiene descartes distintos de 29 a 34.';
    }
    foreach (['llamadas_ia' => EXF_LLAMADAS, 'prompts_usados' => EXF_PROMPTS] as $tabla => $lista) {
        $l = exf_in($lista);
        if (exf_contar($pdo, "SELECT COUNT(*) FROM $tabla WHERE id IN ($l) AND lote_id = ?", [EXF_LOTE]) !== count($lista)
            || exf_contar($pdo, "SELECT COUNT(*) FROM $tabla WHERE lote_id = ?", [EXF_LOTE]) !== count($lista)) {
            $p[] = "Las filas de $tabla del lote no son exactamente " . $l . '.';
        }
    }
    return $p;
}

/** Ejecuta un DELETE o UPDATE y exige el número exacto de filas; si no, lanza y la transacción se deshace. */
function exf_ejecutar(PDO $pdo, string $sql, array $params, int $esperado, string $que): int
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $n = $st->rowCount();
    if ($n !== $esperado) {
        throw new RuntimeException("$que: se esperaban $esperado filas y se afectaron $n.");
    }
    return $n;
}

/**
 * E43, --incluir-fuente: filas que todavía dependen de la fuente. Con
 * $excluir_ensayo se descuentan las filas del ensayo, que la misma transacción
 * borra antes; dentro de la transacción se cuenta sin descontar nada.
 *
 * @return array<string, int> Solo las dependencias con filas.
 */
function exf_dependencias_fuente(PDO $pdo, int $fuente_id, bool $excluir_ensayo): array
{
    $lote = 'F' . $fuente_id . '-%';
    $sin = static fn (array $ids): string => $excluir_ensayo ? ' AND id NOT IN (' . exf_in($ids) . ')' : '';
    $consultas = [
        'afirmaciones'         => ['SELECT COUNT(*) FROM afirmaciones WHERE fuente_id = ?' . $sin(EXF_AFIRMACIONES), [$fuente_id]],
        'registro_descartes'   => ['SELECT COUNT(*) FROM registro_descartes WHERE (fuente_id = ? OR lote_id LIKE ?)' . $sin(EXF_DESCARTES), [$fuente_id, $lote]],
        'llamadas_ia'          => ['SELECT COUNT(*) FROM llamadas_ia WHERE lote_id LIKE ?' . $sin(EXF_LLAMADAS), [$lote]],
        'prompts_usados'       => ['SELECT COUNT(*) FROM prompts_usados WHERE lote_id LIKE ?' . $sin(EXF_PROMPTS), [$lote]],
        'acciones'             => ['SELECT COUNT(*) FROM acciones WHERE fuente_id = ?', [$fuente_id]],
        'personas'             => ['SELECT COUNT(*) FROM personas WHERE fuente_oficial_id = ?', [$fuente_id]],
        'fuentes que la citan' => ['SELECT COUNT(*) FROM fuentes WHERE cita_fuente_id = ?', [$fuente_id]],
    ];
    $deps = [];
    foreach ($consultas as $nombre => [$sql, $params]) {
        $n = exf_contar($pdo, $sql, $params);
        if ($n > 0) {
            $deps[$nombre] = $n;
        }
    }
    return $deps;
}

echo "EXF-0041 · limpieza del ensayo de la fuente " . EXF_CODIGO . "\n";
echo 'Modo: ' . ($aplicar ? 'APLICAR, en una sola transacción' : 'simulación, no cambia nada')
   . ($incluir_fuente ? ', incluyendo la fuente' : '') . "\n\n";

$quedan = exf_contar($pdo, 'SELECT COUNT(*) FROM afirmaciones WHERE id IN (' . exf_in(EXF_AFIRMACIONES) . ')')
        + exf_contar($pdo, 'SELECT COUNT(*) FROM cargos WHERE id IN (' . exf_in(array_keys(EXF_CARGOS)) . ')')
        + exf_contar($pdo, 'SELECT COUNT(*) FROM registro_descartes WHERE lote_id = ?', [EXF_LOTE])
        + exf_contar($pdo, 'SELECT COUNT(*) FROM llamadas_ia WHERE lote_id = ?', [EXF_LOTE])
        + exf_contar($pdo, 'SELECT COUNT(*) FROM prompts_usados WHERE lote_id = ?', [EXF_LOTE]);
$hay_ensayo = $quedan > 0;

$st = $pdo->prepare('SELECT id, codigo, tipo, autor, es_simulado FROM fuentes WHERE codigo = ?');
$st->execute([EXF_CODIGO]);
$fuente = $st->fetch() ?: null;
$borrar_fuente = $incluir_fuente && $fuente !== null;

if (!$hay_ensayo && !$borrar_fuente) {
    echo "EXF-0041: no quedan datos del ensayo" . ($incluir_fuente ? ' y la fuente ' . EXF_CODIGO . ' no existe' : '')
       . "; no hay nada que limpiar.\n";
    exit(0);
}

$problemas = [];
if ($hay_ensayo) {
    echo "Filas del ensayo:\n";
    $st = $pdo->query('SELECT id, entidad_tipo, entidad_id, atributo, estado_evidencia FROM afirmaciones WHERE id IN (' . exf_in(EXF_AFIRMACIONES) . ') ORDER BY id');
    foreach ($st as $r) {
        echo "  afirmaciones       AF-{$r['id']} · {$r['entidad_tipo']} {$r['entidad_id']} · {$r['atributo']} · {$r['estado_evidencia']}\n";
    }
    $st = $pdo->query('SELECT id, codigo, titulo_original FROM cargos WHERE id IN (' . exf_in(array_keys(EXF_CARGOS)) . ') ORDER BY id');
    foreach ($st as $r) {
        echo "  cargos             {$r['id']} · {$r['codigo']} · {$r['titulo_original']}\n";
    }
    $st = $pdo->query('SELECT id, regla, motivo FROM registro_descartes WHERE id IN (' . exf_in(EXF_DESCARTES) . ') ORDER BY id');
    foreach ($st as $r) {
        echo "  registro_descartes {$r['id']} · {$r['regla']} · {$r['motivo']}\n";
    }
    foreach (['llamadas_ia' => EXF_LLAMADAS, 'prompts_usados' => EXF_PROMPTS] as $tabla => $lista) {
        $st = $pdo->query("SELECT id, lote_id FROM $tabla WHERE id IN (" . exf_in($lista) . ') ORDER BY id');
        foreach ($st as $r) {
            printf("  %-18s %d · %s\n", $tabla, $r['id'], $r['lote_id']);
        }
    }
    $problemas = exf_comprobar($pdo, false);
} else {
    echo "Ensayo: no quedan datos del ensayo.\n";
}

if ($borrar_fuente) {
    printf("\nFuente que se borraría:\n  fuentes            %d · %s · %s · %s\n",
        $fuente['id'], $fuente['codigo'], $fuente['tipo'], $fuente['autor']);
    $deps = exf_dependencias_fuente($pdo, (int) $fuente['id'], true);
    foreach ($deps as $nombre => $n) {
        $problemas[] = "La fuente " . EXF_CODIGO . " tiene $n fila(s) en $nombre que no son del ensayo; no se borra.";
    }
} elseif ($incluir_fuente) {
    echo "\nFuente: " . EXF_CODIGO . " no existe; no hay fuente que borrar.\n";
}

echo "\nComprobaciones previas: " . ($problemas === [] ? 'OK' : 'FALLA') . "\n";
foreach ($problemas as $x) {
    echo "  - $x\n";
}
if ($problemas !== []) {
    echo "EXF-0041: se aborta sin cambiar nada.\n";
    exit(1);
}
if (!$aplicar) {
    echo "\nEXF-0041: simulación terminada. Para aplicar: C:\\xampp\\php\\php.exe scripts\\reiniciar_exf0041.php"
       . ($incluir_fuente ? ' --incluir-fuente' : '') . " --aplicar\n";
    exit(0);
}

// Aplicar: todo o nada.
$borradas = [];
try {
    $pdo->beginTransaction();
    if ($hay_ensayo) {
        $problemas = exf_comprobar($pdo, true); // de nuevo, con la fuente bloqueada
        if ($problemas !== []) {
            throw new RuntimeException('Comprobaciones dentro de la transacción: ' . implode(' ', $problemas));
        }
        exf_ejecutar($pdo, 'UPDATE fuentes SET codigo = ? WHERE id = ? AND codigo = ?',
                     [EXF_CODIGO_TEMP, EXF_FUENTE_ID, EXF_CODIGO], 1, 'Renombre temporal de la fuente');
        $pdo->exec('SET @preverix_reiniciar_ataques = 1');

        $borradas['afirmaciones'] = exf_ejecutar($pdo,
            'DELETE FROM afirmaciones WHERE id IN (' . exf_in(EXF_AFIRMACIONES) . ') AND fuente_id = ? ORDER BY id DESC',
            [EXF_FUENTE_ID], count(EXF_AFIRMACIONES), 'afirmaciones');
        $borradas['cargos'] = exf_ejecutar($pdo,
            'DELETE FROM cargos WHERE id IN (' . exf_in(array_keys(EXF_CARGOS)) . ") AND codigo IN ('DEMO-C15', 'DEMO-C16')",
            [], count(EXF_CARGOS), 'cargos');
        $borradas['registro_descartes'] = exf_ejecutar($pdo,
            'DELETE FROM registro_descartes WHERE id IN (' . exf_in(EXF_DESCARTES) . ') AND fuente_id = ? AND lote_id = ?',
            [EXF_FUENTE_ID, EXF_LOTE], count(EXF_DESCARTES), 'registro_descartes');
        $borradas['llamadas_ia'] = exf_ejecutar($pdo,
            'DELETE FROM llamadas_ia WHERE id IN (' . exf_in(EXF_LLAMADAS) . ') AND lote_id = ?',
            [EXF_LOTE], count(EXF_LLAMADAS), 'llamadas_ia');
        $borradas['prompts_usados'] = exf_ejecutar($pdo,
            'DELETE FROM prompts_usados WHERE id IN (' . exf_in(EXF_PROMPTS) . ') AND lote_id = ?',
            [EXF_LOTE], count(EXF_PROMPTS), 'prompts_usados');

        $pdo->exec('SET @preverix_reiniciar_ataques = NULL');
        exf_ejecutar($pdo, 'UPDATE fuentes SET codigo = ? WHERE id = ? AND codigo = ?',
                     [EXF_CODIGO, EXF_FUENTE_ID, EXF_CODIGO_TEMP], 1, 'Devolver el código a la fuente');
    }
    if ($borrar_fuente) {
        // E43: la fuente, solo si ya no le queda ninguna dependencia, contada sin descuentos.
        $st = $pdo->prepare('SELECT id FROM fuentes WHERE id = ? AND codigo = ? FOR UPDATE');
        $st->execute([(int) $fuente['id'], EXF_CODIGO]);
        if ($st->fetch() === false) {
            throw new RuntimeException('La fuente ' . EXF_CODIGO . ' cambió durante la operación.');
        }
        $deps = exf_dependencias_fuente($pdo, (int) $fuente['id'], false);
        if ($deps !== []) {
            throw new RuntimeException('La fuente todavía tiene dependencias: ' . json_encode($deps, JSON_UNESCAPED_UNICODE) . '.');
        }
        $borradas['fuentes'] = exf_ejecutar($pdo, 'DELETE FROM fuentes WHERE id = ? AND codigo = ?',
                                            [(int) $fuente['id'], EXF_CODIGO], 1, 'fuentes');
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->exec('SET @preverix_reiniciar_ataques = NULL');
    echo 'EXF-0041: ROLLBACK completo, no se cambió nada. Motivo: ' . $e->getMessage() . "\n";
    exit(1);
}
$pdo->exec('SET @preverix_reiniciar_ataques = NULL');

// Verificaciones posteriores.
$fallos = 0;
echo "\nFilas borradas por tabla:\n";
foreach ($borradas as $tabla => $n) {
    printf("  %-18s %d\n", $tabla, $n);
}

echo "\nVerificaciones:\n";
$triggers = $pdo->query("SHOW TRIGGERS WHERE `Trigger` = 'trg_afirmaciones_no_borrar'")->fetchAll();
$trigger_ok = count($triggers) === 1 && str_contains((string) $triggers[0]['Statement'], "LIKE BINARY 'DEMO-ATQ-%'");
echo '  trg_afirmaciones_no_borrar sigue existiendo, con la excepción DEMO-ATQ-% sin cambios: ' . ($trigger_ok ? 'OK' : 'FALLA') . "\n";
$fallos += $trigger_ok ? 0 : 1;

$temporal = exf_contar($pdo, 'SELECT COUNT(*) FROM fuentes WHERE codigo = ?', [EXF_CODIGO_TEMP]);
if ($borrar_fuente) {
    $fuente_ok = $temporal === 0 && exf_contar($pdo, 'SELECT COUNT(*) FROM fuentes WHERE codigo = ?', [EXF_CODIGO]) === 0;
    echo '  fuente ' . EXF_CODIGO . ' borrada y ninguna con el código temporal: ' . ($fuente_ok ? 'OK' : 'FALLA') . "\n";
} else {
    $st = $pdo->prepare('SELECT codigo, SHA2(texto_fuente, 256) AS huella FROM fuentes WHERE id = ?');
    $st->execute([EXF_FUENTE_ID]);
    $f = $st->fetch();
    $fuente_ok = $f && $f['codigo'] === EXF_CODIGO && $f['huella'] === EXF_TEXTO_SHA256 && $temporal === 0;
    echo '  fuente ' . EXF_FUENTE_ID . ' con su código ' . EXF_CODIGO . ' y su texto de E39: ' . ($fuente_ok ? 'OK' : 'FALLA') . "\n";
}
$fallos += $fuente_ok ? 0 : 1;

$restos = exf_contar($pdo, 'SELECT COUNT(*) FROM afirmaciones WHERE id IN (' . exf_in(EXF_AFIRMACIONES) . ')')
        + exf_contar($pdo, 'SELECT COUNT(*) FROM cargos WHERE id IN (' . exf_in(array_keys(EXF_CARGOS)) . ')')
        + exf_contar($pdo, 'SELECT COUNT(*) FROM registro_descartes WHERE lote_id = ?', [EXF_LOTE])
        + exf_contar($pdo, 'SELECT COUNT(*) FROM llamadas_ia WHERE lote_id = ?', [EXF_LOTE])
        + exf_contar($pdo, 'SELECT COUNT(*) FROM prompts_usados WHERE lote_id = ?', [EXF_LOTE]);
echo '  sin afirmaciones, cargos, descartes, llamadas ni prompts del ensayo: ' . ($restos === 0 ? 'OK' : "FALLA ($restos)") . "\n";
$fallos += $restos === 0 ? 0 : 1;

$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($raiz . '/scripts/extraer_fuente.php')
     . ' --fuente=' . EXF_CODIGO . ' --comprobar' . ($base !== null ? ' --base=' . $base : '');
$salida = [];
exec($cmd . ' 2>&1', $salida, $rc);
if ($borrar_fuente) {
    // Sin la fuente, --comprobar debe decir que no existe, con código 2.
    $esperado = $rc === 2 && str_contains(implode("\n", $salida), 'No existe la fuente');
    echo '  extraer_fuente.php --comprobar informa que la fuente no existe: ' . ($esperado ? 'OK' : "FALLA (código $rc)") . "\n";
} else {
    $esperado = $rc === 0 && in_array('Llamadas ya registradas para este lote: 0', $salida, true);
    echo '  extraer_fuente.php --comprobar con 0 llamadas: ' . ($esperado ? 'OK' : "FALLA (código $rc)") . "\n";
}
foreach ($salida as $linea) {
    echo "    | $linea\n";
}
$fallos += $esperado ? 0 : 1;

echo "\nEXF-0041: " . ($fallos === 0 ? 'limpieza aplicada y verificada.' : "$fallos comprobación(es) fallaron.") . "\n";
exit($fallos === 0 ? 0 : 1);
