<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/auditor/auditor.php';

/*
 * Mapa familia por nivel y auditoría de vacíos (P-05, enmienda E16).
 * Las reglas están en app/auditor/reglas.php; esta pantalla solo muestra el
 * informe de auditar_matriz(). Con ?simulacion=cobertura_total calcula el
 * estado con datos sintéticos, sin leer afirmaciones reales ni escribir.
 */

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

const MAPA_FAMILIAS = ['compras_de_bienes', 'materiales_y_almacenes', 'usuario_tecnico_mantenimiento'];
const MAPA_NIVELES  = ['gerencia', 'jefatura_o_superintendencia', 'profesional'];

$simulacion = ($_GET['simulacion'] ?? '') === 'cobertura_total';
$pdo        = db();
$guardado   = null;
$fallo      = null;

// Guardar el informe real en informes_auditoria: único punto que escribe, con POST y CSRF.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $fallo = 'La sesión expiró. Vuelve a intentarlo.';
    } else {
        try {
            $informe = auditar_matriz($pdo);
            $pdo->prepare('INSERT INTO informes_auditoria (resultado, json_salida) VALUES (?, ?)')
                ->execute([$informe['resultado'], json_encode($informe, JSON_UNESCAPED_UNICODE)]);
            $guardado = (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('PREVERIX mapa: ' . $e->getMessage());
            $fallo = 'No se pudo guardar el informe.';
        }
    }
}

try {
    $informe = $simulacion ? auditar_simulacion_cobertura_total($pdo) : auditar_matriz($pdo);
} catch (Throwable $e) {
    error_log('PREVERIX mapa: ' . $e->getMessage());
    $informe = null;
    $fallo   = 'No se pudo ejecutar la auditoría.';
}

$por_posicion = [];
foreach ($informe['celdas'] ?? [] as $c) {
    $por_posicion[$c['familia']][$c['nivel']] = $c;
}

$accion = $simulacion
    ? '<a class="boton-secundario" href="mapa.php">Volver a los datos reales</a>'
    : '<a class="boton-secundario" href="mapa.php?simulacion=cobertura_total">Ver simulación</a>';

layout_inicio('Mapa y auditoría', 'auditoria', $accion, [
    'sub'   => $simulacion ? 'simulacion' : 'mapa',
    'ayuda' => 'Cada celda cruza una familia con un nivel. El auditor compara lo registrado con las nueve celdas y lista los vacíos; no busca fuentes nuevas.',
]);
?>
<?php if ($fallo !== null): ?>
    <?= mensaje_error($fallo) ?>
<?php endif; ?>
<?php if ($guardado !== null): ?>
    <p class="exito" role="status">Informe guardado con el número <?= e((string) $guardado) ?>.</p>
<?php endif; ?>

<?php if ($simulacion): ?>
    <p class="rotulo-simulacion" role="status">
        <strong>Simulación.</strong> Datos sintéticos que cubren las nueve celdas. No se leen afirmaciones reales ni se escribe en la base.
    </p>
<?php endif; ?>

<?php if ($informe !== null): ?>
    <section class="tarjeta" aria-labelledby="titulo-matriz">
        <h2 id="titulo-matriz">Matriz familia por nivel</h2>
        <p class="resumen-auditoria"><?= e($informe['resumen']) ?></p>
        <div class="matriz-contenedor">
            <table class="matriz">
                <caption class="nota">★ celda crítica. Clic en una celda para ver sus cargos en el directorio.</caption>
                <thead>
                <tr>
                    <th scope="col">Familia \ Nivel</th>
                    <?php foreach (MAPA_NIVELES as $n): ?>
                        <th scope="col"><?= e(auditor_etiqueta($n)) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach (MAPA_FAMILIAS as $f): ?>
                    <tr>
                        <th scope="row"><?= e(auditor_etiqueta($f)) ?></th>
                        <?php foreach (MAPA_NIVELES as $n):
                            $c = $por_posicion[$f][$n] ?? null;
                            if ($c === null): ?>
                                <td class="celda-matriz"><span class="vacio">Sin celda definida</span></td>
                            <?php continue; endif;
                            $tono = AUDITOR_ESTADOS[$c['estado']][1];
                            $contenido = '<span class="estado tono-' . e($tono) . '">' . e($c['estado_etiqueta']) . '</span>'
                                . ($c['es_critica'] ? ' <span class="critica" title="Celda crítica">★</span>' : '')
                                . '<span class="celda-cifras">' . e((string) $c['n_cargos']) . ' ' . ($c['n_cargos'] === 1 ? 'cargo' : 'cargos')
                                . ' · ' . e((string) $c['n_afirmaciones']) . ' ' . ($c['n_afirmaciones'] === 1 ? 'afirmación' : 'afirmaciones') . '</span>'
                                . '<span class="celda-prioridad">Prioridad ' . e($c['prioridad']) . '</span>'
                                . etiqueta_simulado($c['simulado']);
                        ?>
                            <td class="celda-matriz celda-<?= e($c['estado']) ?>">
                                <?php if ($simulacion): ?>
                                    <div class="celda-contenido"><?= $contenido ?></div>
                                <?php else: ?>
                                    <a class="celda-contenido" href="directorio.php?<?= e(http_build_query(['familia' => $f, 'nivel' => $n])) ?>#cargos"
                                       aria-label="<?= e(auditor_etiqueta($f) . ', ' . auditor_etiqueta($n) . ': ' . $c['estado_etiqueta'] . '. Ver cargos') ?>">
                                        <?= $contenido ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <ul class="leyenda-matriz" aria-label="Leyenda de estados">
            <?php foreach (AUDITOR_ESTADOS as [$etiqueta, $tono]): ?>
                <li><span class="estado tono-<?= e($tono) ?>"><?= e($etiqueta) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="tarjeta" aria-labelledby="titulo-vacios">
        <h2 id="titulo-vacios">Vacíos y tareas correctivas (<?= e((string) $informe['celdas_con_vacios']) ?>)</h2>
        <?php if ($informe['celdas_con_vacios'] === 0): ?>
            <p><?= e(AUDITOR_FRASE_CIERRE) ?></p>
        <?php else: ?>
            <table class="tabla-fichas">
                <thead>
                <tr><th>Celda</th><th>Estado</th><th>Motivo</th><th>Tarea correctiva</th></tr>
                </thead>
                <tbody>
                <?php foreach ($informe['celdas'] as $c): if (!$c['es_vacio']) { continue; } ?>
                    <tr>
                        <td data-label="Celda"><?= e(auditor_etiqueta($c['familia']) . ' · ' . auditor_etiqueta($c['nivel'])) ?><?= $c['es_critica'] ? ' ★' : '' ?></td>
                        <td data-label="Estado"><span class="estado tono-<?= e(AUDITOR_ESTADOS[$c['estado']][1]) ?>"><?= e($c['estado_etiqueta']) ?></span></td>
                        <td data-label="Motivo"><?= e($c['motivo_etiqueta']) ?></td>
                        <td data-label="Tarea correctiva"><?= e($c['tarea_correctiva']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <?php if (!$simulacion): ?>
        <section class="tarjeta" aria-labelledby="titulo-fuera">
            <h2 id="titulo-fuera">Fuera de la matriz (<?= e((string) count($informe['fuera_de_la_matriz'])) ?>)</h2>
            <p class="nota">Cargos con familia o nivel Sin clasificar. No cuentan en ninguna celda.</p>
            <?php if ($informe['fuera_de_la_matriz'] === []): ?>
                <p class="vacio">Todos los cargos tienen familia y nivel.</p>
            <?php else: ?>
                <table class="tabla-fichas">
                    <thead>
                    <tr><th>Cargo</th><th>Familia</th><th>Nivel</th><th>Afirmaciones</th><th>Tarea</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($informe['fuera_de_la_matriz'] as $g): ?>
                        <tr>
                            <td data-label="Cargo">
                                <a href="detalle.php?<?= e(http_build_query(['tipo' => 'cargo', 'id' => $g['cargo_id']])) ?>"><?= e($g['codigo'] . ' · ' . $g['titulo_original']) ?></a><?= etiqueta_simulado($g['simulado']) ?>
                            </td>
                            <td data-label="Familia"><?= e(etiqueta_enum($g['familia'])) ?></td>
                            <td data-label="Nivel"><?= e(etiqueta_enum($g['nivel'])) ?></td>
                            <td data-label="Afirmaciones"><?= e((string) $g['n_afirmaciones']) ?></td>
                            <td data-label="Tarea"><?= e($g['tarea_correctiva']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <form class="tarjeta" method="post" action="mapa.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <p class="nota">Guarda una copia de este informe en el registro de auditorías. El auditor no llama a ningún modelo.</p>
            <div class="acciones"><button type="submit">Guardar informe</button></div>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php layout_fin(); ?>
