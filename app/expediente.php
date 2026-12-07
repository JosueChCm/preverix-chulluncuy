<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/**
 * Lee del schema los valores permitidos de una columna ENUM de expedientes,
 * para no repetirlos en el código.
 */
function valores_enum(string $columna): array
{
    $consulta = db()->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $consulta->execute(['expedientes', $columna]);
    $tipo = (string) $consulta->fetchColumn();
    preg_match_all("/'((?:[^']|'')*)'/", $tipo, $coincidencias);
    return array_map(static fn ($v) => str_replace("''", "'", $v), $coincidencias[1]);
}

/**
 * Etiqueta legible de un valor ENUM. Solo cambia lo que se muestra;
 * el valor que se envía y se guarda sigue siendo el del ENUM.
 * Los valores sin etiqueta propia se muestran con guiones bajos como espacios.
 */
function etiqueta_enum(string $valor): string
{
    static $etiquetas = [
        'estandar'              => 'Estándar',
        'ampliada'              => 'Ampliada',
        'desde_cero'            => 'Desde cero',
        'continuidad'           => 'Continuidad',
        'pagina_web_imprimible' => 'Página web imprimible',
    ];
    if (isset($etiquetas[$valor])) {
        return $etiquetas[$valor];
    }
    $texto = str_replace('_', ' ', $valor);
    return mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
}

/**
 * Expediente vigente: fila no histórica de mayor versión.
 */
function expediente_vigente(bool $bloquear = false): ?array
{
    $sql = 'SELECT * FROM expedientes WHERE es_historico = 0
             ORDER BY version DESC, id DESC LIMIT 1' . ($bloquear ? ' FOR UPDATE' : '');
    $fila = db()->query($sql)->fetch();
    return $fila ?: null;
}

// Campos de texto obligatorios y su longitud máxima según el schema.
$campos_texto = [
    'cliente'  => ['etiqueta' => 'Cliente',  'max' => 255],
    'pais'     => ['etiqueta' => 'País',     'max' => 100],
    'oferta'   => ['etiqueta' => 'Oferta',   'max' => 255],
    'objetivo' => ['etiqueta' => 'Objetivo', 'max' => 65535],
];
// Campos de lista obligatorios: valores tomados del ENUM.
$campos_enum = [
    'ruta'            => ['etiqueta' => 'Ruta',        'opciones' => valores_enum('ruta')],
    'profundidad'     => ['etiqueta' => 'Profundidad', 'opciones' => valores_enum('profundidad')],
    'modo'            => ['etiqueta' => 'Modo',        'opciones' => valores_enum('modo')],
    'formato_reporte' => ['etiqueta' => 'Formato',     'opciones' => valores_enum('formato_reporte')],
];

$vigente  = expediente_vigente();
$errores  = [];
$mensaje  = '';
$valores  = $vigente ?? [];
$editando = isset($_GET['editar']) || $_SERVER['REQUEST_METHOD'] === 'POST' || $vigente === null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errores['_general'] = 'La sesión del formulario expiró. Vuelve a enviarlo.';
    }

    // --- Validación en PHP: si falla, no se ejecuta ningún INSERT ---
    $valores = [];
    foreach ($campos_texto as $campo => $def) {
        $valor = trim((string) ($_POST[$campo] ?? ''));
        $valores[$campo] = $valor;
        if ($valor === '') {
            $errores[$campo] = $def['etiqueta'] . ' es obligatorio.';
        } elseif (mb_strlen($valor) > $def['max']) {
            $errores[$campo] = $def['etiqueta'] . ' admite como máximo ' . $def['max'] . ' caracteres.';
        }
    }
    foreach ($campos_enum as $campo => $def) {
        $valor = (string) ($_POST[$campo] ?? '');
        $valores[$campo] = $valor;
        if ($valor === '') {
            $errores[$campo] = $def['etiqueta'] . ' es obligatorio.';
        } elseif (!in_array($valor, $def['opciones'], true)) {
            $errores[$campo] = $def['etiqueta'] . ' tiene un valor no permitido.';
        }
    }
    $version_formulario = (int) ($_POST['version_base'] ?? 0);

    if (!$errores) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $actual = expediente_vigente(true);

            if ($actual === null) {
                // Alta del primer expediente.
                $insertar = $pdo->prepare(
                    'INSERT INTO expedientes
                       (cliente, pais, oferta, ruta, objetivo, profundidad, modo, formato_reporte,
                        version, anterior_id, es_historico)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NULL, 0)'
                );
                $insertar->execute([
                    $valores['cliente'], $valores['pais'], $valores['oferta'], $valores['ruta'],
                    $valores['objetivo'], $valores['profundidad'], $valores['modo'], $valores['formato_reporte'],
                ]);
            } elseif ((int) $actual['version'] !== $version_formulario) {
                // Otro cambio se guardó mientras se editaba: no se sobrescribe.
                $pdo->rollBack();
                $errores['_general'] = 'El expediente cambió mientras lo editabas. Revisa la versión actual.';
            } else {
                // Edición (INV-6): nueva versión con version + 1 y anterior_id.
                $insertar = $pdo->prepare(
                    'INSERT INTO expedientes
                       (cliente, pais, oferta, ruta, objetivo, profundidad, modo, formato_reporte,
                        version, anterior_id, es_historico)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)'
                );
                $insertar->execute([
                    $valores['cliente'], $valores['pais'], $valores['oferta'], $valores['ruta'],
                    $valores['objetivo'], $valores['profundidad'], $valores['modo'], $valores['formato_reporte'],
                    (int) $actual['version'] + 1, (int) $actual['id'],
                ]);
                // Único UPDATE permitido: marcar la anterior como histórica, sin tocar nada más.
                $marcar = $pdo->prepare(
                    'UPDATE expedientes SET es_historico = 1 WHERE id = ? AND es_historico = 0'
                );
                $marcar->execute([(int) $actual['id']]);
                if ($marcar->rowCount() !== 1) {
                    throw new RuntimeException('No se pudo marcar la versión anterior como histórica.');
                }
            }

            if (!$errores) {
                $pdo->commit();
                header('Location: expediente.php?guardado=1', true, 303);
                exit;
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PREVERIX expediente: ' . $ex->getMessage());
            $errores['_general'] = 'No se pudo guardar el expediente. No se modificó ningún dato.';
        }
    }
}

if (isset($_GET['guardado'])) {
    $mensaje = 'Expediente guardado.';
}

// Historial de versiones (solo lectura).
$historial = db()->query(
    'SELECT id, version, es_historico, creado_en FROM expedientes ORDER BY version DESC, id DESC'
)->fetchAll();

/** Mensaje de error de un campo, escapado. */
function error_campo(array $errores, string $campo): string
{
    return isset($errores[$campo])
        ? '<span class="error" id="error-' . e($campo) . '">' . e($errores[$campo]) . '</span>'
        : '';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Expediente - PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="cabecera">
    <h1><a href="index.php">PREVERIX</a> · Expediente</h1>
</header>

<main class="contenido">
    <?php if ($mensaje): ?>
        <p class="exito"><?= e($mensaje) ?></p>
    <?php endif; ?>
    <?php if (isset($errores['_general'])): ?>
        <p class="aviso"><?= e($errores['_general']) ?></p>
    <?php endif; ?>

    <?php if (!$editando && $vigente): ?>
        <section class="tarjeta">
            <h2><?= e($vigente['cliente']) ?> <small>versión <?= e((string) $vigente['version']) ?></small></h2>
            <dl class="ficha">
                <?php foreach ($campos_texto as $campo => $def): ?>
                    <dt><?= e($def['etiqueta']) ?></dt><dd><?= nl2br(e($vigente[$campo])) ?></dd>
                <?php endforeach; ?>
                <?php foreach ($campos_enum as $campo => $def): ?>
                    <dt><?= e($def['etiqueta']) ?></dt><dd><?= e(etiqueta_enum($vigente[$campo])) ?></dd>
                <?php endforeach; ?>
            </dl>
            <p><a class="boton" href="expediente.php?editar=1">Editar</a></p>
        </section>
    <?php else: ?>
        <form class="tarjeta formulario" method="post" action="expediente.php" novalidate>
            <h2><?= $vigente ? 'Editar expediente' : 'Crear expediente' ?></h2>
            <p class="nota">Los campos marcados con <span class="obligatorio">*</span> son obligatorios.</p>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="version_base" value="<?= e((string) ($vigente['version'] ?? 0)) ?>">

            <?php foreach ($campos_texto as $campo => $def): ?>
                <label for="<?= e($campo) ?>"><?= e($def['etiqueta']) ?> <span class="obligatorio">*</span></label>
                <?php if ($campo === 'objetivo'): ?>
                    <textarea id="<?= e($campo) ?>" name="<?= e($campo) ?>" rows="3" required
                        <?= isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '' ?>
                    ><?= e($valores[$campo] ?? '') ?></textarea>
                <?php else: ?>
                    <input type="text" id="<?= e($campo) ?>" name="<?= e($campo) ?>" required
                        maxlength="<?= e((string) $def['max']) ?>" value="<?= e($valores[$campo] ?? '') ?>"
                        <?= isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '' ?>>
                <?php endif; ?>
                <?= error_campo($errores, $campo) ?>
            <?php endforeach; ?>

            <?php foreach ($campos_enum as $campo => $def): ?>
                <label for="<?= e($campo) ?>"><?= e($def['etiqueta']) ?> <span class="obligatorio">*</span></label>
                <select id="<?= e($campo) ?>" name="<?= e($campo) ?>" required
                    <?= isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '' ?>>
                    <option value="">Selecciona…</option>
                    <?php foreach ($def['opciones'] as $opcion): ?>
                        <option value="<?= e($opcion) ?>" <?= ($valores[$campo] ?? '') === $opcion ? 'selected' : '' ?>>
                            <?= e(etiqueta_enum($opcion)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= error_campo($errores, $campo) ?>
            <?php endforeach; ?>

            <div class="acciones">
                <button type="submit">Guardar</button>
                <?php if ($vigente): ?><a href="expediente.php">Cancelar</a><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($historial): ?>
        <section class="tarjeta">
            <h2>Historial de versiones</h2>
            <table>
                <thead><tr><th>Versión</th><th>Estado</th><th>Creado</th></tr></thead>
                <tbody>
                <?php foreach ($historial as $fila): ?>
                    <tr>
                        <td><?= e((string) $fila['version']) ?></td>
                        <td><?= $fila['es_historico'] ? 'Histórico' : 'Vigente' ?></td>
                        <td><?= e($fila['creado_en']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
