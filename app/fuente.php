<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/fuentes/validar.php';

/*
 * Enmienda E43. Pantalla Registrar fuente: da de alta una fuente en la tabla
 * fuentes, sin texto (el verificador guarda el texto la primera vez que se
 * extrae) y sin fuente citada. Solo alta: no edita ni borra fuentes.
 * Valida con validar_fuente_nueva() y guarda con un INSERT preparado; las
 * restricciones de la tabla fuentes vuelven a comprobarlo en la base.
 */

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$pdo  = db();
$hoy  = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d');
$valores = ['codigo' => '', 'es_simulado' => '', 'tipo' => '', 'autor' => '', 'url' => '',
            'dominio' => '', 'seccion' => '', 'fecha_dato' => '', 'consultado_en' => $hoy];
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
    }
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errores['_general'] = 'La sesión del formulario expiró. Vuelve a enviarlo.';
    } else {
        $r = validar_fuente_nueva($valores, $hoy);
        $errores = $r['errores'];
        $f = $r['valores'];
        if ($errores === []) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM fuentes WHERE codigo = ?');
            $st->execute([$f['codigo']]);
            if ((int) $st->fetchColumn() > 0) {
                $errores['codigo'] = 'Ya existe una fuente con ese código.';
            }
        }
        if ($errores === []) {
            try {
                $pdo->prepare(
                    'INSERT INTO fuentes (codigo, es_simulado, url, dominio, autor, seccion, tipo, fecha_dato, consultado_en)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$f['codigo'], $f['es_simulado'], $f['url'], $f['dominio'], $f['autor'],
                            $f['seccion'], $f['tipo'], $f['fecha_dato'], $f['consultado_en']]);
                $id = (int) $pdo->lastInsertId();
                // Post, redirect, get: recargar la página no vuelve a dar de alta la fuente.
                header('Location: fuente.php?registrada=' . $id, true, 303);
                exit;
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e; // Lo atiende el manejador de E33 con su número de incidente.
                }
                $errores['codigo'] = 'Ya existe una fuente con ese código.';
            }
        }
    }
}

$registrada = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ctype_digit((string) ($_GET['registrada'] ?? ''))) {
    $st = $pdo->prepare('SELECT id, codigo, es_simulado, tipo, autor, url, dominio, fecha_dato, consultado_en FROM fuentes WHERE id = ?');
    $st->execute([(int) $_GET['registrada']]);
    $registrada = $st->fetch() ?: null;
}

function error_campo_fuente(array $errores, string $campo): string
{
    return isset($errores[$campo])
        ? '<span class="error" id="error-' . e($campo) . '">' . e($errores[$campo]) . '</span>'
        : '';
}

function atributos_error_fuente(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '';
}

layout_inicio('Registrar fuente', 'evidencias', '', [
    'sub'   => 'fuente',
    'ayuda' => 'Da de alta una fuente con sus dos fechas. El texto se guarda la primera vez que se extraen sus afirmaciones.',
]);
?>
<?php if ($registrada !== null): ?>
    <section class="tarjeta" aria-labelledby="titulo-registrada">
        <h2 id="titulo-registrada">Fuente registrada</h2>
        <p>
            <strong><?= e($registrada['codigo']) ?></strong> ·
            <?= e(FUENTE_TIPOS[$registrada['tipo']] ?? $registrada['tipo']) ?> ·
            <?= e($registrada['autor']) ?>
            <?= etiqueta_simulado((int) $registrada['es_simulado'] === 1) ?>
        </p>
        <p class="nota">
            Consultada el <?= e($registrada['consultado_en']) ?>;
            fecha del dato: <?= e($registrada['fecha_dato'] ?? 'sin fecha') ?>.
            <?php if ($registrada['dominio'] !== null): ?>Dominio: <?= e($registrada['dominio']) ?>.<?php endif; ?>
        </p>
        <p class="acciones">
            <a class="boton" href="extraer.php">Extraer afirmaciones</a>
            <a class="boton-secundario" href="fuente.php">Registrar otra fuente</a>
        </p>
    </section>
<?php else: ?>
    <?php if (isset($errores['_general'])): ?>
        <?= mensaje_error($errores['_general']) ?>
    <?php endif; ?>

    <form class="tarjeta formulario" method="post" action="fuente.php" novalidate>
        <h2>Datos de la fuente</h2>
        <p class="nota">Los campos con <span class="obligatorio">*</span> son obligatorios. URL y dominio pueden faltar solo en una declaración del profesional.</p>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

        <label for="codigo">Código <span class="obligatorio">*</span></label>
        <input type="text" id="codigo" name="codigo" maxlength="50" required
               value="<?= e($valores['codigo']) ?>" <?= atributos_error_fuente($errores, 'codigo') ?>>
        <?= error_campo_fuente($errores, 'codigo') ?>

        <label class="casilla">
            <input type="checkbox" name="es_simulado" value="1" <?= $valores['es_simulado'] === '1' ? 'checked' : '' ?>>
            Fuente simulada (el código debe empezar por DEMO-)
        </label>

        <label for="tipo">Tipo <span class="obligatorio">*</span></label>
        <select id="tipo" name="tipo" required <?= atributos_error_fuente($errores, 'tipo') ?>>
            <option value="">Selecciona…</option>
            <?php foreach (FUENTE_TIPOS as $valor => $texto): ?>
                <option value="<?= e($valor) ?>" <?= $valores['tipo'] === $valor ? 'selected' : '' ?>><?= e($texto) ?></option>
            <?php endforeach; ?>
        </select>
        <?= error_campo_fuente($errores, 'tipo') ?>

        <label for="autor">Autor <span class="obligatorio">*</span></label>
        <input type="text" id="autor" name="autor" maxlength="255" required
               value="<?= e($valores['autor']) ?>" <?= atributos_error_fuente($errores, 'autor') ?>>
        <?= error_campo_fuente($errores, 'autor') ?>

        <label for="url">URL</label>
        <input type="url" id="url" name="url" maxlength="2048"
               value="<?= e($valores['url']) ?>" <?= atributos_error_fuente($errores, 'url') ?>>
        <?= error_campo_fuente($errores, 'url') ?>

        <label for="dominio">Dominio</label>
        <input type="text" id="dominio" name="dominio" maxlength="255"
               value="<?= e($valores['dominio']) ?>" <?= atributos_error_fuente($errores, 'dominio') ?>>
        <?= error_campo_fuente($errores, 'dominio') ?>

        <label for="seccion">Sección</label>
        <input type="text" id="seccion" name="seccion" maxlength="255"
               value="<?= e($valores['seccion']) ?>" <?= atributos_error_fuente($errores, 'seccion') ?>>
        <?= error_campo_fuente($errores, 'seccion') ?>

        <label for="fecha_dato">Fecha del dato</label>
        <input type="date" id="fecha_dato" name="fecha_dato"
               value="<?= e($valores['fecha_dato']) ?>" <?= atributos_error_fuente($errores, 'fecha_dato') ?>>
        <?= error_campo_fuente($errores, 'fecha_dato') ?>

        <label for="consultado_en">Fecha de consulta <span class="obligatorio">*</span></label>
        <input type="date" id="consultado_en" name="consultado_en" required max="<?= e($hoy) ?>"
               value="<?= e($valores['consultado_en']) ?>" <?= atributos_error_fuente($errores, 'consultado_en') ?>>
        <?= error_campo_fuente($errores, 'consultado_en') ?>

        <div class="acciones">
            <button type="submit">Registrar fuente</button>
        </div>
    </form>
<?php endif; ?>
<?php layout_fin(); ?>
