<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/auditor/auditor.php';
require_once __DIR__ . '/plan/validador.php';

/*
 * Reporte R01, enmienda E21. Una sola página imprimible con el plan R01
 * aceptado más reciente, los vacíos del mapa en este momento, la frase de
 * cierre del auditor y la advertencia del plan. Lee con la conexión de solo
 * lectura y no escribe nada. Antes de enviar la página pasa el texto por el
 * mismo detector de frases prohibidas del auditor y por el detector de
 * promesas de cotización de la regla I.
 */

/** Plan aceptado más reciente, o null si no hay ninguno. */
function reporte_leer_plan(PDO $pdo): ?array
{
    $fila = $pdo->query(
        'SELECT id, prompt_version, json_plan, creado_en FROM planes_r01 ORDER BY creado_en DESC, id DESC LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);
    if ($fila === false) {
        return null;
    }
    $json = json_decode((string) $fila['json_plan'], true);
    $fila['vacios_del_plan'] = is_array($json) && is_array($json['vacios_que_limitan_el_plan'] ?? null)
        ? array_values(array_filter($json['vacios_que_limitan_el_plan'], 'is_string'))
        : [];
    return $fila;
}

/** Pasos del plan guardados como acciones, en orden. */
function reporte_leer_pasos(PDO $pdo, int $plan_id): array
{
    $st = $pdo->prepare(
        'SELECT a.paso, a.descripcion, a.canal, a.tipo, a.estado, a.pertinencia, a.confianza,
                a.es_verificacion, a.afirmaciones_citadas, a.es_simulado, c.codigo AS cargo_codigo
           FROM acciones a
           LEFT JOIN cargos c ON c.id = a.cargo_id
          WHERE a.plan_id = ?
          ORDER BY a.paso'
    );
    $st->execute([$plan_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Ids de las afirmaciones citadas en los pasos, sin repetir y en orden. */
function reporte_ids_citados(array $pasos): array
{
    $ids = [];
    foreach ($pasos as $p) {
        foreach (preg_split('/\s*,\s*/', (string) $p['afirmaciones_citadas'], -1, PREG_SPLIT_NO_EMPTY) as $codigo) {
            $id = plan_id_afirmacion($codigo);
            if ($id !== null) {
                $ids[$id] = true;
            }
        }
    }
    $ids = array_keys($ids);
    sort($ids);
    return $ids;
}

/** Afirmaciones citadas, con su estado y su fuente, leídas de la base. */
function reporte_leer_afirmaciones(PDO $pdo, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT a.id, a.entidad_tipo, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia, a.es_historico,
                f.codigo AS fuente_codigo, f.tipo AS fuente_tipo, f.es_simulado AS fuente_simulada
           FROM afirmaciones a
           JOIN fuentes f ON f.id = a.fuente_id
          WHERE a.id IN ($marcas)
          ORDER BY a.id"
    );
    $st->execute($ids);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Detector del reporte: el texto visible no afirma cobertura total, con
 * auditor_texto_permitido(), ni promete una cotización, con
 * plan_promete_cotizacion(). Se revisa línea por línea.
 */
function reporte_texto_permitido(string $html): bool
{
    $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (!auditor_texto_permitido($texto)) {
        return false;
    }
    foreach (preg_split('/\R/u', $texto) as $linea) {
        if (trim($linea) !== '' && plan_promete_cotizacion($linea)) {
            return false;
        }
    }
    return true;
}

$ahora = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d H:i:s');
$fallo = null;
$plan = null;
$pasos = [];
$afirmaciones = [];
$informe = null;

try {
    $pdo = db_solo_lectura();
    $plan = reporte_leer_plan($pdo);
    if ($plan !== null) {
        $pasos = reporte_leer_pasos($pdo, (int) $plan['id']);
        $afirmaciones = reporte_leer_afirmaciones($pdo, reporte_ids_citados($pasos));
    }
    $informe = auditar_matriz($pdo);
} catch (Throwable $e) {
    error_log('PREVERIX reporte: ' . $e->getMessage());
    $fallo = 'No se pudo leer los datos del reporte.';
}

$vacios = array_values(array_filter($informe['celdas'] ?? [], fn ($c) => $c['es_vacio']));
$hay_simulado = false;
foreach ($pasos as $p) {
    $hay_simulado = $hay_simulado || (int) $p['es_simulado'] === 1;
}
foreach ($vacios as $c) {
    $hay_simulado = $hay_simulado || $c['simulado'];
}

ob_start();
layout_inicio('Reporte R01', 'reporte', '<button type="button" class="boton" onclick="window.print()">Imprimir o guardar en PDF</button>', [
    'ayuda' => 'Plan R01 aceptado más reciente y vacíos del mapa en este momento. Solo lectura: esta página no guarda nada.',
]);
?>
<div class="reporte">
<?php if ($fallo !== null): ?>
    <?= mensaje_error($fallo) ?>
<?php else: ?>
    <section class="tarjeta reporte-datos" aria-label="Datos del reporte">
        <dl class="reporte-ficha">
            <div><dt>Generado el</dt><dd><?= e($ahora) ?>, hora de Lima</dd></div>
            <div><dt>Versión del prompt del agente</dt>
                <dd><?= e($plan !== null ? (string) $plan['prompt_version'] : PLAN_PROMPT_VERSION) ?><?= $plan === null ? ', versión vigente; no hay plan aceptado' : '' ?></dd></div>
            <div><dt>Plan</dt>
                <dd><?= $plan !== null ? 'Número ' . e((string) $plan['id']) . ', aceptado el ' . e((string) $plan['creado_en']) : 'Sin plan aceptado' ?></dd></div>
            <div><dt>Ruta</dt><dd>R01, del registro en el canal oficial de proveedores a la solicitud de cotización</dd></div>
        </dl>
        <?php if ($hay_simulado): ?>
            <p class="nota">Las filas marcadas Simulado usan datos DEMO, no datos reales del cliente.</p>
        <?php endif; ?>
    </section>

    <section class="tarjeta" aria-labelledby="titulo-plan">
        <h2 id="titulo-plan">Plan R01</h2>
        <?php if ($plan === null): ?>
            <div class="aviso" role="status"><p><strong>Aviso:</strong> todavía no hay un plan R01 aceptado. Pega el plan del agente en Plan R01, valídalo y pulsa Aceptar plan; después vuelve a abrir este reporte. Los vacíos del mapa se muestran igual.</p></div>
        <?php elseif ($pasos === []): ?>
            <div class="aviso" role="status"><p><strong>Aviso:</strong> el plan aceptado no tiene pasos guardados.</p></div>
        <?php else: ?>
            <p class="nota">Pertinencia y confianza van en columnas separadas. La confianza sale del estado de evidencia de lo citado. Todas las acciones están en estado pendiente hasta que una persona las registre.</p>
            <table class="tabla-fichas tabla-reporte tabla-plan">
                <colgroup>
                    <col class="col-paso"><col class="col-accion"><col class="col-cargo"><col class="col-nivel">
                    <col class="col-nivel"><col class="col-citas"><col class="col-rotulo">
                </colgroup>
                <thead>
                <tr><th>Paso</th><th>Acción</th><th>Cargo o canal</th><th>Pertinencia</th><th>Confianza</th><th>Afirmaciones citadas</th><th>Rótulo</th></tr>
                </thead>
                <tbody>
                <?php foreach ($pasos as $p): ?>
                    <tr class="<?= (int) $p['es_verificacion'] === 1 ? 'fila-sugerencia' : '' ?>">
                        <td data-label="Paso"><?= e((string) $p['paso']) ?></td>
                        <td data-label="Acción"><?= e((string) $p['descripcion']) ?></td>
                        <td data-label="Cargo o canal" class="celda-cargo"><?= e((string) ($p['cargo_codigo'] ?? $p['canal'])) ?></td>
                        <td data-label="Pertinencia"><?= e(ucfirst((string) $p['pertinencia'])) ?></td>
                        <td data-label="Confianza"><?= e(ucfirst((string) $p['confianza'])) ?></td>
                        <td data-label="Afirmaciones citadas"><?= trim((string) $p['afirmaciones_citadas']) === '' ? '<span class="vacio">Sin respaldo</span>' : e((string) $p['afirmaciones_citadas']) ?></td>
                        <td data-label="Rótulo" class="celda-rotulo">
                            <span class="rotulos"><?= (int) $p['es_verificacion'] === 1 ? '<span class="etiqueta">Verificación</span>' : '<span class="etiqueta">Acción</span>' ?><?= etiqueta_simulado((int) $p['es_simulado'] === 1) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h3>Afirmaciones citadas</h3>
            <?php if ($afirmaciones === []): ?>
                <p class="vacio">El plan no cita afirmaciones.</p>
            <?php else: ?>
                <table class="tabla-fichas tabla-reporte">
                    <thead>
                    <tr><th>Código</th><th>Entidad</th><th>Atributo</th><th>Valor</th><th>Evidencia</th><th>Vigencia</th><th>Fuente</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($afirmaciones as $a): ?>
                        <tr class="<?= e(clase_fila_afirmacion($a)) ?>">
                            <td data-label="Código" class="texto-codigo">AF-<?= e((string) $a['id']) ?></td>
                            <td data-label="Entidad"><?= e(etiqueta_enum($a['entidad_tipo'])) ?></td>
                            <td data-label="Atributo"><?= e(etiqueta_enum($a['atributo'])) ?></td>
                            <td data-label="Valor"><?= e(mb_strimwidth((string) $a['valor'], 0, 160, '…', 'UTF-8')) ?></td>
                            <td data-label="Evidencia"><?= etiqueta_estado_html('evidencia', $a['estado_evidencia']) ?></td>
                            <td data-label="Vigencia"><?= etiqueta_estado_html('vigencia', $a['estado_vigencia']) ?><?= (int) $a['es_historico'] === 1 ? ' <span class="etiqueta">Versión histórica</span>' : '' ?></td>
                            <td data-label="Fuente"><?= e($a['fuente_codigo']) ?>, <?= e(etiqueta_enum($a['fuente_tipo'])) ?><?= etiqueta_simulado((int) $a['fuente_simulada'] === 1) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h3>Vacíos que limitan el plan, declarados al aceptarlo</h3>
            <?php if ($plan['vacios_del_plan'] === []): ?>
                <p class="vacio">El plan no declaró vacíos.</p>
            <?php else: ?>
                <ul><?php foreach ($plan['vacios_del_plan'] as $v): ?><li><?= e($v) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="tarjeta" aria-labelledby="titulo-vacios">
        <h2 id="titulo-vacios">Vacíos del mapa en este momento</h2>
        <p class="nota">Calculados por auditar_matriz() al generar el reporte, sobre las nueve celdas familia por nivel.</p>
        <?php if ($vacios === []): ?>
            <p class="vacio">El auditor no encontró celdas con vacíos.</p>
        <?php else: ?>
            <table class="tabla-fichas tabla-reporte">
                <thead>
                <tr><th>Celda</th><th>Estado</th><th>Motivo</th><th>Tarea</th></tr>
                </thead>
                <tbody>
                <?php foreach ($vacios as $c): ?>
                    <tr>
                        <td data-label="Celda"><?= e(auditor_etiqueta($c['familia']) . ' · ' . auditor_etiqueta($c['nivel'])) ?><?= $c['es_critica'] ? ', crítica' : '' ?><?= etiqueta_simulado($c['simulado']) ?></td>
                        <td data-label="Estado"><?= e($c['estado_etiqueta']) ?></td>
                        <td data-label="Motivo"><?= e($c['motivo_etiqueta']) ?></td>
                        <td data-label="Tarea"><?= e((string) $c['tarea_correctiva']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php $fuera = count($informe['fuera_de_la_matriz'] ?? []); ?>
        <?php if ($fuera > 0): ?>
            <p class="nota"><?= e((string) $fuera) ?> cargo<?= $fuera === 1 ? '' : 's' ?> fuera de la matriz, sin familia o nivel; no cuentan en ninguna celda. Ver Mapa y vacíos.</p>
        <?php endif; ?>
    </section>

    <section class="tarjeta reporte-cierre" aria-labelledby="titulo-cierre">
        <h2 id="titulo-cierre">Cierre</h2>
        <?php if ($vacios === []): ?>
            <p><strong>Frase de cierre del auditor:</strong> <?= e(AUDITOR_FRASE_CIERRE) ?>.</p>
        <?php else: ?>
            <p><strong>Resumen del auditor:</strong> <?= e((string) $informe['resumen']) ?></p>
        <?php endif; ?>
        <p><strong><?= e(PLAN_ADVERTENCIA) ?></strong></p>
    </section>
<?php endif; ?>
</div>
<?php
layout_fin();
$html = (string) ob_get_clean();

if (!reporte_texto_permitido($html)) {
    error_log('PREVERIX reporte: el texto del reporte contiene una frase no permitida; no se mostró.');
    http_response_code(500);
    layout_inicio('Reporte R01', 'reporte');
    echo mensaje_error('El reporte contiene una frase no permitida y no se muestra. Revisa el plan aceptado.');
    layout_fin();
    exit;
}
echo $html;
