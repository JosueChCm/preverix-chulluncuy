<?php
declare(strict_types=1);
require_once __DIR__ . '/enum.php';

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$pdo = db();

/**
 * Entidad (cargo o persona) con su marca de simulado, o null si no existe.
 */
function cargar_entidad(string $tipo, int $id): ?array
{
    $sql = $tipo === 'cargo'
        ? 'SELECT id, titulo_original AS nombre, es_simulado AS simulado FROM cargos WHERE id = ?'
        : 'SELECT id, nombre_visible AS nombre, es_simulada AS simulado FROM personas WHERE id = ?';
    $consulta = db()->prepare($sql);
    $consulta->execute([$id]);
    return $consulta->fetch() ?: null;
}

/**
 * Anota un rechazo en registro_descartes (INV-1). Fuera de toda transacción de alta.
 */
function registrar_descarte(string $texto, string $motivo): void
{
    $consulta = db()->prepare('INSERT INTO registro_descartes (texto_afirmacion, motivo) VALUES (?, ?)');
    $consulta->execute([$texto !== '' ? $texto : '(sin texto)', $motivo]);
}

// --- Modo de trabajo según GET ---
// Registrar: ?tipo=cargo|persona&id=<entidad>. Corregir: ?id=<afirmación> sin tipo.
$tipos_validos = ['cargo', 'persona'];
$sin_seleccion = !isset($_GET['tipo']) && !isset($_GET['id']);
$modo     = isset($_GET['tipo']) ? 'registrar' : 'corregir';
$id_get   = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$problema = null;
$entidad  = null;
$anterior = null;   // afirmación que se corrige
$tipo     = '';

if ($sin_seleccion) {
    $problema = '';
} elseif ($id_get === false) {
    http_response_code(400);
    $problema = 'La dirección no es válida: el id debe ser un entero positivo.';
} elseif ($modo === 'registrar') {
    $tipo = (string) $_GET['tipo'];
    if (!in_array($tipo, $tipos_validos, true)) {
        http_response_code(400);
        $problema = 'La dirección no es válida: el tipo debe ser cargo o persona.';
    } elseif (($entidad = cargar_entidad($tipo, $id_get)) === null) {
        http_response_code(404);
        $problema = 'No existe ningún ' . $tipo . ' con id ' . $id_get . '.';
    }
} else {
    $consulta = $pdo->prepare(
        'SELECT id, fuente_id, entidad_tipo, entidad_id, atributo, valor, cita_literal,
                estado_evidencia, estado_vigencia, version, es_historico
           FROM afirmaciones WHERE id = ?'
    );
    $consulta->execute([$id_get]);
    $anterior = $consulta->fetch() ?: null;
    if ($anterior === null) {
        http_response_code(404);
        $problema = 'No existe ninguna afirmación con id ' . $id_get . '.';
    } elseif ((int) $anterior['es_historico'] === 1) {
        // INV-6: una versión histórica no se corrige.
        http_response_code(409);
        $problema = 'La afirmación ' . $id_get . ' ya es histórica y no se puede corregir. Corrige su versión vigente.';
    } elseif (!in_array($anterior['entidad_tipo'], $tipos_validos, true)) {
        http_response_code(400);
        $problema = 'Esta pantalla solo corrige afirmaciones de cargos y personas.';
    } else {
        $tipo = $anterior['entidad_tipo'];
        $entidad = cargar_entidad($tipo, (int) $anterior['entidad_id']);
        if ($entidad === null) {
            http_response_code(404);
            $problema = 'La entidad de esta afirmación ya no existe.';
        }
    }
}

// --- Listas: fuentes de la tabla y estados de los ENUM ---
$fuentes = $pdo->query(
    'SELECT id, codigo, autor, tipo, es_simulado, fecha_dato, consultado_en FROM fuentes ORDER BY es_simulado, codigo'
)->fetchAll();
$fuentes_por_id = [];
foreach ($fuentes as $f) {
    $fuentes_por_id[(int) $f['id']] = $f;
}
$estados_evidencia = valores_enum('afirmaciones', 'estado_evidencia');
$estados_vigencia  = valores_enum('afirmaciones', 'estado_vigencia');

$errores = [];
$valores = $anterior !== null
    ? array_intersect_key($anterior, array_flip(['atributo', 'valor', 'cita_literal', 'fuente_id', 'estado_evidencia', 'estado_vigencia']))
    : ['atributo' => '', 'valor' => '', 'cita_literal' => '', 'fuente_id' => '', 'estado_evidencia' => '', 'estado_vigencia' => ''];

if ($problema === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errores['_general'] = 'La sesión del formulario expiró. Vuelve a enviarlo.';
    }

    $valores = [
        // En una corrección el atributo es el mismo de la versión anterior.
        'atributo'         => $anterior !== null ? $anterior['atributo'] : trim((string) ($_POST['atributo'] ?? '')),
        'valor'            => trim((string) ($_POST['valor'] ?? '')),
        'cita_literal'     => trim((string) ($_POST['cita_literal'] ?? '')),
        'fuente_id'        => (string) ($_POST['fuente_id'] ?? ''),
        'estado_evidencia' => (string) ($_POST['estado_evidencia'] ?? ''),
        'estado_vigencia'  => (string) ($_POST['estado_vigencia'] ?? ''),
    ];
    $texto_descarte = $tipo . ' ' . $entidad['id'] . ' · ' . $valores['atributo'] . ': ' . $valores['valor'];

    // --- Validación en PHP: con cualquier error no se ejecuta el INSERT ---
    if ($valores['atributo'] === '') {
        $errores['atributo'] = 'El atributo es obligatorio.';
    } elseif (mb_strlen($valores['atributo']) > 255) {
        $errores['atributo'] = 'El atributo admite como máximo 255 caracteres.';
    }
    if ($valores['valor'] === '') {
        $errores['valor'] = 'El valor es obligatorio.';
    }
    if ($valores['cita_literal'] === '') {
        $errores['cita_literal'] = 'La cita literal es obligatoria.';
    }

    // INV-1: sin fuente no hay afirmación.
    $fuente_id = filter_var($valores['fuente_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $fuente = $fuente_id !== false ? ($fuentes_por_id[$fuente_id] ?? null) : null;
    if ($valores['fuente_id'] === '') {
        $errores['fuente_id'] = 'La fuente es obligatoria.';
        registrar_descarte($texto_descarte, 'falta_de_fuente');
    } elseif ($fuente === null) {
        $errores['fuente_id'] = 'La fuente elegida no existe.';
        registrar_descarte($texto_descarte, 'fuente_inexistente');
    } elseif ((int) $entidad['simulado'] === 1 && (int) $fuente['es_simulado'] === 0) {
        // Regla de datos: un dato simulado nunca se atribuye a una fuente oficial real.
        $errores['fuente_id'] = 'Este ' . $tipo . ' es simulado: solo puede apuntar a una fuente simulada (DEMO-).';
        registrar_descarte('[fuente real en registro simulado] ' . $texto_descarte, 'esquema_invalido');
    }

    // INV-5: un estado de cada ENUM; una versión vigente no puede nacer como histórica.
    $estado_invalido = false;
    if (!in_array($valores['estado_evidencia'], $estados_evidencia, true)) {
        $errores['estado_evidencia'] = 'Elige un estado de evidencia de la lista.';
        $estado_invalido = $valores['estado_evidencia'] !== '';
    }
    if (!in_array($valores['estado_vigencia'], $estados_vigencia, true)) {
        $errores['estado_vigencia'] = 'Elige un estado de vigencia de la lista.';
        $estado_invalido = $estado_invalido || $valores['estado_vigencia'] !== '';
    } elseif ($valores['estado_vigencia'] === 'historico') {
        $errores['estado_vigencia'] = 'Una afirmación nueva no puede registrarse como histórica.';
        $estado_invalido = true;
    }
    if ($estado_invalido) {
        registrar_descarte($texto_descarte, 'estado_invalido');
    }

    if (!$errores) {
        try {
            $pdo->beginTransaction();
            $insertar = $pdo->prepare(
                'INSERT INTO afirmaciones
                   (fuente_id, entidad_tipo, entidad_id, atributo, valor, cita_literal,
                    estado_evidencia, estado_vigencia, version, anterior_id, es_historico)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)'
            );

            if ($anterior === null) {
                $insertar->execute([
                    $fuente_id, $tipo, (int) $entidad['id'], $valores['atributo'], $valores['valor'],
                    $valores['cita_literal'], $valores['estado_evidencia'], $valores['estado_vigencia'], 1, null,
                ]);
            } else {
                // INV-6: se bloquea la versión anterior y se comprueba que siga vigente.
                $bloqueo = $pdo->prepare('SELECT version, es_historico FROM afirmaciones WHERE id = ? FOR UPDATE');
                $bloqueo->execute([(int) $anterior['id']]);
                $actual = $bloqueo->fetch();
                if (!$actual || (int) $actual['es_historico'] === 1) {
                    throw new DomainException('La afirmación fue corregida por otra edición mientras la editabas.');
                }
                $insertar->execute([
                    $fuente_id, $tipo, (int) $entidad['id'], $valores['atributo'], $valores['valor'],
                    $valores['cita_literal'], $valores['estado_evidencia'], $valores['estado_vigencia'],
                    (int) $actual['version'] + 1, (int) $anterior['id'],
                ]);
                // Único UPDATE permitido: marcar la anterior como histórica, sin tocar su valor ni otro campo.
                $marcar = $pdo->prepare(
                    "UPDATE afirmaciones SET es_historico = 1, estado_vigencia = 'historico'
                      WHERE id = ? AND es_historico = 0"
                );
                $marcar->execute([(int) $anterior['id']]);
                if ($marcar->rowCount() !== 1) {
                    throw new RuntimeException('No se pudo marcar la versión anterior como histórica.');
                }
            }

            $pdo->commit();
            $_SESSION['mensaje_exito'] = $anterior === null
                ? 'Afirmación registrada.'
                : 'Afirmación corregida: se creó la versión ' . ((int) $anterior['version'] + 1) . '.';
            header('Location: detalle.php?' . http_build_query(['tipo' => $tipo, 'id' => (int) $entidad['id']]), true, 303);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PREVERIX afirmacion: ' . $ex->getMessage());
            $errores['_general'] = $ex instanceof DomainException
                ? $ex->getMessage()
                : 'No se pudo guardar la afirmación. No se modificó ningún dato.';
        }
    }
}

function error_campo(array $errores, string $campo): string
{
    return isset($errores[$campo])
        ? '<span class="error" id="error-' . e($campo) . '">' . e($errores[$campo]) . '</span>'
        : '';
}

function atributos_error(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '';
}

function etiqueta_fuente(array $f): string
{
    return $f['codigo'] . ' · ' . $f['autor'] . ($f['es_simulado'] ? ' (simulada)' : ' (oficial real)');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Afirmación - PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="cabecera">
    <h1><a href="index.php">PREVERIX</a> · <a href="directorio.php">Directorio</a> · Afirmación</h1>
</header>

<main class="contenido">
<?php if ($sin_seleccion): ?>
    <p class="nota">Para registrar o corregir una afirmación, abre un cargo o una persona desde el directorio.</p>
    <p><a href="directorio.php">Ir al directorio</a></p>
<?php elseif ($problema !== null): ?>
    <p class="aviso"><?= e($problema) ?></p>
    <p><a href="directorio.php">Volver al directorio</a></p>
<?php else: ?>
    <?php if (isset($errores['_general'])): ?>
        <p class="aviso"><?= e($errores['_general']) ?></p>
    <?php endif; ?>

    <form class="tarjeta formulario" method="post"
          action="afirmacion.php?<?= e(http_build_query($anterior === null ? ['tipo' => $tipo, 'id' => (int) $entidad['id']] : ['id' => (int) $anterior['id']])) ?>"
          novalidate>
        <h2>
            <?= $anterior === null ? 'Registrar afirmación' : 'Corregir afirmación (versión ' . e((string) $anterior['version']) . ')' ?>
        </h2>
        <p>
            <?= e(ucfirst($tipo)) ?>:
            <a href="detalle.php?<?= e(http_build_query(['tipo' => $tipo, 'id' => (int) $entidad['id']])) ?>"><?= e($entidad['nombre']) ?></a>
            <?php if ((int) $entidad['simulado'] === 1): ?>
                <span class="etiqueta etiqueta-simulado">Simulado</span>
                <br><small class="nota">Solo puede apuntar a una fuente simulada.</small>
            <?php endif; ?>
        </p>
        <?php if ($anterior !== null): ?>
            <p class="nota">Se creará una versión nueva; la actual pasará a histórica sin cambiar su contenido.</p>
        <?php endif; ?>
        <p class="nota">Todos los campos son obligatorios <span class="obligatorio">*</span></p>

        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

        <label for="atributo">Atributo <span class="obligatorio">*</span></label>
        <input type="text" id="atributo" name="atributo" maxlength="255" required
               value="<?= e((string) $valores['atributo']) ?>"
               <?= $anterior !== null ? 'readonly' : '' ?> <?= atributos_error($errores, 'atributo') ?>>
        <?= error_campo($errores, 'atributo') ?>

        <label for="valor">Valor <span class="obligatorio">*</span></label>
        <textarea id="valor" name="valor" rows="2" required <?= atributos_error($errores, 'valor') ?>><?= e((string) $valores['valor']) ?></textarea>
        <?= error_campo($errores, 'valor') ?>

        <label for="cita_literal">Cita literal <span class="obligatorio">*</span></label>
        <textarea id="cita_literal" name="cita_literal" rows="3" required <?= atributos_error($errores, 'cita_literal') ?>><?= e((string) $valores['cita_literal']) ?></textarea>
        <?= error_campo($errores, 'cita_literal') ?>

        <label for="fuente_id">Fuente <span class="obligatorio">*</span></label>
        <select id="fuente_id" name="fuente_id" required <?= atributos_error($errores, 'fuente_id') ?>>
            <option value="">Selecciona una fuente…</option>
            <?php foreach ($fuentes as $f): ?>
                <option value="<?= e((string) $f['id']) ?>" <?= (string) $valores['fuente_id'] === (string) $f['id'] ? 'selected' : '' ?>>
                    <?= e(etiqueta_fuente($f)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= error_campo($errores, 'fuente_id') ?>

        <label for="estado_evidencia">Estado de evidencia <span class="obligatorio">*</span></label>
        <select id="estado_evidencia" name="estado_evidencia" required <?= atributos_error($errores, 'estado_evidencia') ?>>
            <option value="">Selecciona…</option>
            <?php foreach ($estados_evidencia as $opcion): ?>
                <option value="<?= e($opcion) ?>" <?= $valores['estado_evidencia'] === $opcion ? 'selected' : '' ?>><?= e(etiqueta_enum($opcion)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= error_campo($errores, 'estado_evidencia') ?>

        <label for="estado_vigencia">Vigencia <span class="obligatorio">*</span></label>
        <select id="estado_vigencia" name="estado_vigencia" required <?= atributos_error($errores, 'estado_vigencia') ?>>
            <option value="">Selecciona…</option>
            <?php foreach ($estados_vigencia as $opcion): ?>
                <option value="<?= e($opcion) ?>" <?= $valores['estado_vigencia'] === $opcion ? 'selected' : '' ?>><?= e(etiqueta_enum($opcion)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= error_campo($errores, 'estado_vigencia') ?>

        <div class="acciones">
            <button type="submit"><?= $anterior === null ? 'Registrar' : 'Guardar corrección' ?></button>
            <a href="detalle.php?<?= e(http_build_query(['tipo' => $tipo, 'id' => (int) $entidad['id']])) ?>">Cancelar</a>
        </div>
    </form>
<?php endif; ?>
</main>
</body>
</html>
