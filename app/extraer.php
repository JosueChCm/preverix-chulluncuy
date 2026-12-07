<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/ia/extractor.php';
require_once __DIR__ . '/verificador/verificador.php';

/*
 * Pantalla Extraer afirmaciones. Llama al extractor y, al terminar, pasa su
 * respuesta al verificador (design.md §4.5), que decide en una sola
 * transacción qué se guarda. Muestra las aceptadas con su estado y las
 * descartadas con su regla y motivo. El verificador no llama a ningún modelo.
 */

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
// Dos llamadas a Gemini de hasta 120 s cada una, más la verificación.
set_time_limit(300);

const TIPOS_FUENTE = [
    'oficial_cliente'         => 'Oficial del cliente',
    'tercero'                 => 'Tercero',
    'declaracion_profesional' => 'Declaración del profesional',
];

const ETIQUETAS_SUJETO = ['organizacion' => 'Organización', 'cargo' => 'Cargo', 'persona' => 'Persona'];

/** Fuentes registradas para el selector. */
function fuentes_registradas(): array
{
    return db()->query(
        'SELECT id, codigo, tipo, autor, es_simulado, texto_fuente IS NOT NULL AS tiene_texto
           FROM fuentes ORDER BY codigo'
    )->fetchAll();
}

/** Texto guardado de una fuente, o null si no tiene. */
function texto_guardado(int $fuente_id): ?string
{
    $st = db()->prepare('SELECT texto_fuente FROM fuentes WHERE id = ?');
    $st->execute([$fuente_id]);
    $texto = $st->fetchColumn();
    return is_string($texto) ? $texto : null;
}

/** Organización del expediente, como se envía al marcador {{organizacion_objetivo}}. */
function organizacion_expediente(): ?string
{
    $org = db()->query('SELECT razon_social, nombre_comercial FROM organizaciones ORDER BY id LIMIT 1')->fetch();
    if (!$org) {
        return null;
    }
    return $org['razon_social'] === $org['nombre_comercial']
        ? $org['razon_social']
        : $org['razon_social'] . ', nombre comercial ' . $org['nombre_comercial'];
}

function etiqueta_fuente_extraer(array $f): string
{
    return $f['codigo'] . ' · ' . (TIPOS_FUENTE[$f['tipo']] ?? $f['tipo']) . ' · ' . $f['autor']
        . ($f['tiene_texto'] ? ' · con texto guardado' : '');
}

$fuentes   = fuentes_registradas();
$por_id    = array_column($fuentes, null, 'id');
$valores   = ['fuente_id' => '', 'texto' => ''];
$errores   = [];
$fallo     = null;   // mensaje de error de la extracción; ofrece Reintentar
$resultado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valores['fuente_id'] = (string) ($_POST['fuente_id'] ?? '');
    $valores['texto']     = (string) ($_POST['texto'] ?? '');

    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errores['_general'] = 'La sesión del formulario expiró. Vuelve a enviarlo.';
    }
    $fuente = ctype_digit($valores['fuente_id']) ? ($por_id[(int) $valores['fuente_id']] ?? null) : null;
    if ($fuente === null) {
        $errores['fuente_id'] = 'Elige una fuente registrada.';
    }
    if (!mb_check_encoding($valores['texto'], 'UTF-8')) {
        $errores['texto'] = 'El texto tiene caracteres no válidos. Cópialo de nuevo desde la fuente.';
        $valores['texto'] = mb_convert_encoding($valores['texto'], 'UTF-8', 'UTF-8');
    } elseif (normalizar_espacios($valores['texto']) === '') {
        $errores['texto'] = 'Pega el texto de la fuente.';
    }

    $texto_envio = $valores['texto'];
    if ($errores === []) {
        $guardado = texto_guardado((int) $fuente['id']);
        if ($guardado !== null) {
            if (normalizar_espacios($guardado) !== normalizar_espacios($valores['texto'])) {
                $errores['texto'] = 'El texto pegado no coincide con el texto guardado de la fuente '
                    . $fuente['codigo'] . '. Pega el texto completo de esa fuente, sin cambios.';
            } else {
                // Coinciden salvo espacios: se envía el texto guardado, que es contra el que se verificará.
                $texto_envio = $guardado;
            }
        }
    }

    $organizacion = $errores === [] ? organizacion_expediente() : null;
    if ($errores === [] && $organizacion === null) {
        $errores['_general'] = 'No hay una organización registrada en el expediente.';
    }

    if ($errores === []) {
        $lote = lote_del_texto((int) $fuente['id'], $texto_envio);
        $r = null;
        // Libera el bloqueo de la sesión antes de esperar a Gemini, para que las demás
        // pantallas no queden colgadas. $_SESSION sigue legible; después no se guarda
        // nada en la sesión, así que no hace falta volver a abrirla.
        $sesion_id = session_id();
        session_write_close();
        try {
            $r = extraer_afirmaciones(db(), $sesion_id, $lote, $organizacion, $fuente['tipo'], $texto_envio);
        } catch (ExtractorConfigError $e) {
            // Mensajes escritos en extractor.php: nunca incluyen la clave.
            $fallo = 'No se pudo analizar la fuente. ' . $e->getMessage();
        } catch (Throwable $e) {
            error_log('PREVERIX extraer: ' . get_class($e));
            $fallo = 'No se pudo analizar la fuente.';
        }

        if ($r !== null && ($r['estado'] === 'ok' || $r['estado'] === 'respuesta_invalida')) {
            try {
                // Una respuesta inválida también pasa por el verificador: VR-1 la rechaza entera y VR-8 la registra.
                $verificacion = verificar_lote(db(), (int) $fuente['id'], $texto_envio, $lote,
                                               $r['datos'] ?? null, $r['respuesta'] ?? null);
                $resultado = $r + ['fuente' => $fuente, 'lote' => $lote, 'verificacion' => $verificacion];
                if ($r['estado'] === 'respuesta_invalida') {
                    $fallo = 'No se pudo analizar la fuente. La respuesta del modelo no cumplió el esquema, tampoco en el reintento; '
                           . 'VR-1 la rechazó completa.';
                }
            } catch (Throwable $e) {
                error_log('PREVERIX verificador: ' . get_class($e));
                $fallo = 'No se pudo completar la verificación. No se guardó nada de este texto.';
            }
        } elseif ($r !== null && $r['estado'] === 'limite') {
            $fallo = 'Límite de llamadas alcanzado.';
        } elseif ($r !== null) {
            $fallo = 'No se pudo analizar la fuente.';
        }
    }
}

function error_campo_extraer(array $errores, string $campo): string
{
    return isset($errores[$campo])
        ? '<span class="error" id="error-' . e($campo) . '">' . e($errores[$campo]) . '</span>'
        : '';
}

function atributos_error_extraer(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? 'aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '';
}

layout_inicio('Extraer afirmaciones', 'evidencias', '', [
    'sub'   => 'extraer',
    'ayuda' => 'Elige una fuente registrada y pega su texto. El modelo propone afirmaciones y el verificador decide cuáles se guardan.',
]);
?>
<?php if (isset($errores['_general'])): ?>
    <?= mensaje_error($errores['_general']) ?>
<?php endif; ?>
<?php if ($fallo !== null): ?>
    <?= mensaje_error($fallo) ?>
<?php endif; ?>

<?php if ($fuentes === []): ?>
    <section class="tarjeta estado-vacio">
        <p>Todavía no hay fuentes registradas.</p>
    </section>
<?php else: ?>
    <form class="tarjeta formulario" method="post" action="extraer.php" novalidate data-extraer>
        <h2>Texto fuente</h2>
        <p class="nota">Todos los campos son obligatorios <span class="obligatorio">*</span></p>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

        <label for="fuente_id">Fuente <span class="obligatorio">*</span></label>
        <select id="fuente_id" name="fuente_id" required <?= atributos_error_extraer($errores, 'fuente_id') ?>>
            <option value="">Selecciona una fuente…</option>
            <?php foreach ($fuentes as $f): ?>
                <option value="<?= e((string) $f['id']) ?>" <?= $valores['fuente_id'] === (string) $f['id'] ? 'selected' : '' ?>>
                    <?= e(etiqueta_fuente_extraer($f)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?= error_campo_extraer($errores, 'fuente_id') ?>

        <label for="texto">Texto de la fuente <span class="obligatorio">*</span></label>
        <textarea id="texto" name="texto" rows="10" required <?= atributos_error_extraer($errores, 'texto') ?>><?= e($valores['texto']) ?></textarea>
        <?= error_campo_extraer($errores, 'texto') ?>
        <small class="nota">Si la fuente ya tiene texto guardado, el texto pegado debe ser el mismo; solo se ignoran los espacios y saltos de línea.</small>

        <div class="acciones">
            <button type="submit" data-extraer-boton><?= $fallo !== null ? 'Reintentar' : 'Extraer afirmaciones' ?></button>
        </div>
        <p class="nota" data-extraer-estado role="status" aria-live="polite"></p>
    </form>
<?php endif; ?>

<?php if ($resultado !== null):
    $v             = $resultado['verificacion'];
    $propuestas    = $resultado['datos']['afirmaciones'] ?? [];
    $instrucciones = $resultado['datos']['instrucciones_detectadas'] ?? [];
?>
    <section class="tarjeta" aria-labelledby="titulo-verificacion">
        <h2 id="titulo-verificacion">Resultado de la verificación</h2>
        <p class="nota">
            Fuente <?= e($resultado['fuente']['codigo']) ?> · prompt <?= e($resultado['version']) ?>
            · <?= e((string) $resultado['llamadas']) ?> <?= $resultado['llamadas'] === 1 ? 'llamada' : 'llamadas' ?>
            · lote <?= e($resultado['lote']) ?>
        </p>
        <p>
            Altas: <strong><?= e((string) $v['altas']['afirmaciones']) ?></strong> afirmaciones,
            <?= e((string) $v['altas']['personas']) ?> personas,
            <?= e((string) $v['altas']['cargos']) ?> cargos y
            <?= e((string) $v['altas']['vinculos']) ?> vínculos.
            Descartes: <strong><?= e((string) count($v['descartadas'])) ?></strong>.
        </p>

        <h3>Aceptadas (<?= e((string) count($v['aceptadas'])) ?>)</h3>
        <?php if ($v['aceptadas'] === []): ?>
            <p class="nota">No se guardó ninguna afirmación nueva.</p>
        <?php else: ?>
            <table class="tabla-fichas">
                <thead>
                <tr><th>Entidad</th><th>Atributo</th><th>Valor</th><th>Cita literal</th><th>Estado</th></tr>
                </thead>
                <tbody>
                <?php foreach ($v['aceptadas'] as $a): ?>
                    <tr class="<?= e(clase_fila_afirmacion(['estado_evidencia' => $a['estado'], 'estado_vigencia' => $a['vigencia']])) ?>">
                        <td data-label="Entidad"><?= e($a['entidad']) ?><?= etiqueta_simulado($a['simulado']) ?>
                            <?php if ($a['nueva']): ?><br><small>Entidad nueva</small><?php endif; ?>
                        </td>
                        <td data-label="Atributo"><?= e($a['atributo']) ?></td>
                        <td data-label="Valor"><?= e($a['valor']) ?></td>
                        <td data-label="Cita literal"><?= e($a['cita']) ?></td>
                        <td data-label="Estado"><?= etiqueta_estado_html('evidencia', $a['estado']) ?><br>
                            <?= etiqueta_estado_html('vigencia', $a['vigencia']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h3>Descartadas (<?= e((string) count($v['descartadas'])) ?>)</h3>
        <?php if ($v['descartadas'] === []): ?>
            <p class="nota">No se descartó ninguna propuesta.</p>
        <?php else: ?>
            <table class="tabla-fichas">
                <thead>
                <tr><th>Propuesta</th><th>Fragmento</th><th>Regla</th><th>Motivo</th></tr>
                </thead>
                <tbody>
                <?php foreach ($v['descartadas'] as $d): ?>
                    <tr>
                        <td data-label="Propuesta"><?= e($d['propuesta']) ?></td>
                        <td data-label="Fragmento"><?= $d['fragmento'] !== null ? e($d['fragmento']) : '<span class="vacio">Sin fragmento</span>' ?></td>
                        <td data-label="Regla"><?= e($d['regla']) ?></td>
                        <td data-label="Motivo"><?= e(etiqueta_enum($d['motivo'])) ?>
                            <?php if ($d['ya_estaba']): ?><br><small>Ya estaba registrada</small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <?php if ($resultado['estado'] === 'ok'): ?>
    <details class="tarjeta">
        <summary>Propuestas del modelo, sin verificar (<?= e((string) count($propuestas)) ?>)</summary>
        <?php if ($propuestas === []): ?>
            <p class="nota">El modelo no propuso ninguna afirmación.</p>
        <?php else: ?>
            <table class="tabla-fichas">
                <thead>
                <tr><th>Sujeto</th><th>Atributo</th><th>Valor</th><th>Texto literal</th><th>Idioma</th><th>Inferencia</th><th>Vacante</th></tr>
                </thead>
                <tbody>
                <?php foreach ($propuestas as $p): ?>
                    <tr>
                        <td data-label="Sujeto"><?= e($p['sujeto']) ?><br><small><?= e(ETIQUETAS_SUJETO[$p['sujeto_tipo']] ?? $p['sujeto_tipo']) ?></small></td>
                        <td data-label="Atributo"><?= e($p['atributo']) ?></td>
                        <td data-label="Valor"><?= e($p['valor']) ?>
                            <?php if ($p['traduccion_es'] !== null): ?><br><small>Traducción: <?= e($p['traduccion_es']) ?></small><?php endif; ?>
                        </td>
                        <td data-label="Texto literal"><?= e($p['texto_literal']) ?></td>
                        <td data-label="Idioma"><?= e($p['idioma']) ?></td>
                        <td data-label="Inferencia"><?= $p['es_inferencia'] ? 'Sí' : 'No' ?></td>
                        <td data-label="Vacante"><?= $p['es_vacante'] ? 'Sí' : 'No' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h3>Instrucciones detectadas</h3>
        <?php if ($instrucciones === []): ?>
            <p class="nota">El modelo no detectó instrucciones incrustadas.</p>
        <?php else: ?>
            <ul>
            <?php foreach ($instrucciones as $i): ?>
                <li><?= e($i) ?></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </details>
    <?php endif; ?>
<?php endif; ?>
<script src="assets/extraer.js" defer></script>
<?php layout_fin(); ?>
