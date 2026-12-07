<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

/*
 * Inicio: resumen de la organización y de los registros (rediseno-interfaz-preverix.md §8).
 * Solo lectura: únicamente consultas SELECT con sentencias preparadas.
 */

$pdo = db();

/** Ejecuta un SELECT preparado y devuelve todas las filas. */
function consultar(string $sql, array $parametros = []): array
{
    $consulta = db()->prepare($sql);
    $consulta->execute($parametros);
    return $consulta->fetchAll();
}

/** Ejecuta un SELECT preparado y devuelve el primer valor. */
function contar(string $sql, array $parametros = []): int
{
    $consulta = db()->prepare($sql);
    $consulta->execute($parametros);
    return (int) $consulta->fetchColumn();
}

// --- Expediente vigente: fila no histórica de mayor versión ---
$expediente = consultar(
    'SELECT id, cliente, pais, oferta, objetivo, ruta, modo, version
       FROM expedientes WHERE es_historico = 0
      ORDER BY version DESC, id DESC LIMIT 1'
)[0] ?? null;

if ($expediente !== null) {
    // --- Organización. Las organizaciones y sedes quedan ligadas al expediente
    //     original de la cadena de versiones, por eso se toma la primera registrada.
    $organizacion = consultar(
        'SELECT id, expediente_id, razon_social, nombre_comercial, alias_es, alias_en, dominio_oficial
           FROM organizaciones ORDER BY id LIMIT 1'
    )[0] ?? null;
    $sedes = $organizacion
        ? array_column(consultar('SELECT nombre FROM sedes WHERE expediente_id = ? ORDER BY id', [$organizacion['expediente_id']]), 'nombre')
        : [];
    $fuentes_oficiales = array_column(
        consultar('SELECT codigo FROM fuentes WHERE es_simulado = 0 ORDER BY codigo'), 'codigo'
    );

    // --- Indicadores ---
    $indicadores = [
        ['Cargos',                 'cargos',     contar('SELECT COUNT(*) FROM cargos')],
        ['Personas',               'personas',   contar('SELECT COUNT(*) FROM personas')],
        ['Vínculos vigentes',      'directorio', contar('SELECT COUNT(*) FROM vinculos WHERE es_historico = 0')],
        ['Afirmaciones vigentes',  'evidencias', contar('SELECT COUNT(*) FROM afirmaciones WHERE es_historico = 0')],
        ['Fuentes oficiales',      'fuentes',    contar('SELECT COUNT(*) FROM fuentes WHERE es_simulado = ?', [0])],
        ['Fuentes simuladas',      'fuentes',    contar('SELECT COUNT(*) FROM fuentes WHERE es_simulado = ?', [1])],
    ];

    // --- Distribución por estado (afirmaciones vigentes), con los valores del ENUM ---
    $por_evidencia = array_fill_keys(valores_enum('afirmaciones', 'estado_evidencia'), 0);
    foreach (consultar('SELECT estado_evidencia, COUNT(*) AS total FROM afirmaciones
                         WHERE es_historico = 0 GROUP BY estado_evidencia') as $f) {
        $por_evidencia[$f['estado_evidencia']] = (int) $f['total'];
    }
    $por_vigencia = array_fill_keys(valores_enum('afirmaciones', 'estado_vigencia'), 0);
    foreach (consultar('SELECT estado_vigencia, COUNT(*) AS total FROM afirmaciones
                         WHERE es_historico = 0 GROUP BY estado_vigencia') as $f) {
        $por_vigencia[$f['estado_vigencia']] = (int) $f['total'];
    }
    $max_evidencia = max(1, max($por_evidencia));
    $total_vigencia = array_sum($por_vigencia);

    // --- Requiere atención: cada línea enlaza al directorio con un filtro que ya acepta ---
    $atencion = [
        ['Cargos sin titular identificado', contar(
            'SELECT COUNT(*) FROM cargos c
              WHERE NOT EXISTS (SELECT 1 FROM vinculos v WHERE v.cargo_id = c.id AND v.es_historico = 0)'
        ), 'directorio.php#cargos'],
        ['Personas sin cargo conocido', contar(
            'SELECT COUNT(*) FROM personas p
              WHERE NOT EXISTS (SELECT 1 FROM vinculos v
                                 WHERE v.persona_id = p.id AND v.cargo_id IS NOT NULL AND v.es_historico = 0)'
        ), 'directorio.php#personas'],
        ['Afirmaciones con vigencia pendiente', contar(
            'SELECT COUNT(*) FROM afirmaciones WHERE es_historico = 0 AND estado_vigencia = ?', ['vigencia_pendiente']
        ), 'directorio.php?' . http_build_query(['estado_vigencia' => 'vigencia_pendiente'])],
        ['Sugerencias por validar', contar(
            'SELECT COUNT(*) FROM afirmaciones WHERE es_historico = 0 AND estado_evidencia = ?', ['sugerido_por_preverix']
        ), 'directorio.php?' . http_build_query(['estado_evidencia' => 'sugerido_por_preverix'])],
    ];

    // --- Actividad reciente: las 5 afirmaciones más recientes ---
    $actividad = consultar(
        "SELECT a.id, a.entidad_tipo, a.entidad_id, a.atributo, a.estado_evidencia, a.estado_vigencia,
                a.version, a.es_historico, a.creado_en,
                CASE a.entidad_tipo
                  WHEN 'cargo'        THEN (SELECT titulo_original  FROM cargos         WHERE id = a.entidad_id)
                  WHEN 'persona'      THEN (SELECT nombre_visible   FROM personas       WHERE id = a.entidad_id)
                  WHEN 'organizacion' THEN (SELECT nombre_comercial FROM organizaciones WHERE id = a.entidad_id)
                  WHEN 'sede'         THEN (SELECT nombre           FROM sedes          WHERE id = a.entidad_id)
                  WHEN 'vinculo'      THEN (SELECT p.nombre_visible FROM vinculos v JOIN personas p ON p.id = v.persona_id
                                             WHERE v.id = a.entidad_id)
                END AS entidad_nombre,
                CASE a.entidad_tipo
                  WHEN 'cargo'   THEN (SELECT es_simulado FROM cargos   WHERE id = a.entidad_id)
                  WHEN 'persona' THEN (SELECT es_simulada FROM personas WHERE id = a.entidad_id)
                  ELSE 0
                END AS entidad_simulada
           FROM afirmaciones a
          ORDER BY a.creado_en DESC, a.id DESC
          LIMIT 5"
    );
}

/** Nombre legible de la entidad de una afirmación. */
function nombre_entidad(array $a): string
{
    $nombre = (string) ($a['entidad_nombre'] ?? '');
    return match ($a['entidad_tipo']) {
        'sede'    => 'Sede ' . etiqueta_enum($nombre),
        'vinculo' => 'Vínculo de ' . $nombre,
        default   => $nombre !== '' ? $nombre : 'Registro sin nombre',
    };
}
?>
<?php layout_inicio('Inicio', 'inicio', '', [
    'ayuda' => 'Resumen de la organización estudiada y del estado de los registros.',
]); ?>

<?php if ($expediente === null): ?>
    <section class="tarjeta estado-vacio">
        <p>Todavía no hay un expediente registrado.</p>
        <a class="boton" href="expediente.php">Crear expediente</a>
    </section>
<?php else: ?>

    <div class="rejilla rejilla-dos">
        <!-- Organización -->
        <section class="tarjeta">
            <h2>Organización</h2>
            <?php if ($organizacion === null): ?>
                <p class="vacio">Todavía no hay una organización registrada.</p>
            <?php else: ?>
                <div class="organizacion">
                    <div class="organizacion-logo"><?= logo_las_bambas('color', 'organizacion-img') ?></div>
                    <dl class="ficha">
                        <dt>Razón social</dt>      <dd><?= e($organizacion['razon_social']) ?></dd>
                        <dt>Nombre comercial</dt>  <dd><?= e($organizacion['nombre_comercial']) ?></dd>
                        <dt>Alias</dt>
                        <dd><?= e($organizacion['alias_es']) ?> <small>(es)</small> · <?= e($organizacion['alias_en']) ?> <small>(en)</small></dd>
                        <dt>Dominio oficial</dt>
                        <dd><a href="<?= e('https://' . $organizacion['dominio_oficial']) ?>" target="_blank" rel="noopener noreferrer"><?= e($organizacion['dominio_oficial']) ?></a></dd>
                        <dt>Sedes</dt>
                        <dd><?= $sedes ? e(implode(', ', array_map('etiqueta_enum', $sedes))) : '<span class="vacio">Sin sedes registradas</span>' ?></dd>
                        <dt>Fuentes oficiales</dt>
                        <dd><?= $fuentes_oficiales ? e(implode(', ', $fuentes_oficiales)) : '<span class="vacio">Sin fuentes oficiales</span>' ?></dd>
                    </dl>
                </div>
            <?php endif; ?>
        </section>

        <!-- Expediente -->
        <section class="tarjeta">
            <h2>Expediente <small>versión <?= e((string) $expediente['version']) ?></small></h2>
            <dl class="ficha">
                <dt>Cliente</dt>  <dd><?= e($expediente['cliente']) ?></dd>
                <dt>País</dt>     <dd><?= e($expediente['pais']) ?></dd>
                <dt>Oferta</dt>   <dd><?= e($expediente['oferta']) ?></dd>
                <dt>Objetivo</dt> <dd><?= e($expediente['objetivo']) ?></dd>
                <dt>Ruta</dt>     <dd><?= e(etiqueta_enum($expediente['ruta'])) ?></dd>
                <dt>Modo</dt>     <dd><?= e(etiqueta_enum($expediente['modo'])) ?></dd>
            </dl>
            <div class="acciones">
                <a class="boton" href="expediente.php"><?= icono('ficha') ?>Ver ficha</a>
                <a class="boton-secundario" href="expediente.php?editar=1"><?= icono('editar') ?>Editar</a>
            </div>
        </section>
    </div>

    <!-- Indicadores -->
    <section aria-label="Indicadores" class="rejilla rejilla-indicadores">
        <?php foreach ($indicadores as [$texto, $icono, $numero]): ?>
            <div class="tarjeta indicador">
                <span class="indicador-icono"><?= icono($icono) ?></span>
                <span>
                    <span class="indicador-numero"><?= e((string) $numero) ?></span>
                    <span class="indicador-texto"><?= e($texto) ?></span>
                </span>
            </div>
        <?php endforeach; ?>
    </section>

    <div class="rejilla rejilla-dos">
        <!-- Distribución por estado -->
        <section class="tarjeta">
            <h2>Evidencia</h2>
            <p class="nota">Afirmaciones vigentes por estado de evidencia.</p>
            <ul class="barras">
                <?php foreach ($por_evidencia as $estado => $total): ?>
                    <li class="barra-fila">
                        <span class="barra-etiqueta"><?= etiqueta_estado_html('evidencia', $estado) ?></span>
                        <span class="barra-pista" aria-hidden="true">
                            <span class="barra-relleno <?= e(clase_estado('evidencia', $estado)) ?>"
                                  style="width: <?= e((string) round($total / $max_evidencia * 100, 1)) ?>%"></span>
                        </span>
                        <span class="barra-total"><?= e((string) $total) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <h3 class="subtitulo">Vigencia</h3>
            <?php if ($total_vigencia === 0): ?>
                <p class="vacio">Sin afirmaciones vigentes.</p>
            <?php else: ?>
                <div class="segmentos" aria-hidden="true">
                    <?php foreach ($por_vigencia as $estado => $total): if ($total === 0) { continue; } ?>
                        <span class="segmento <?= e(clase_estado('vigencia', $estado)) ?>"
                              style="width: <?= e((string) round($total / $total_vigencia * 100, 1)) ?>%"></span>
                    <?php endforeach; ?>
                </div>
                <ul class="leyenda">
                    <?php foreach ($por_vigencia as $estado => $total): ?>
                        <li><?= etiqueta_estado_html('vigencia', $estado) ?> <strong><?= e((string) $total) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- Requiere atención -->
        <section class="tarjeta">
            <h2>Requiere atención</h2>
            <ul class="lista-atencion">
                <?php foreach ($atencion as [$texto, $total, $enlace]): ?>
                    <li class="<?= $total > 0 ? 'con-pendientes' : '' ?>">
                        <span class="atencion-total"><?= e((string) $total) ?></span>
                        <span class="atencion-texto"><?= e($texto) ?></span>
                        <a href="<?= e($enlace) ?>">Ver en el directorio</a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="nota">Un vacío no prueba que el dato no exista: indica que aún no está registrado.</p>
        </section>
    </div>

    <!-- Actividad reciente -->
    <section class="tarjeta">
        <h2>Actividad reciente</h2>
        <?php if (!$actividad): ?>
            <p class="vacio">Todavía no hay afirmaciones registradas.</p>
        <?php else: ?>
            <table class="tabla-fichas">
                <thead><tr><th>Entidad</th><th>Atributo</th><th>Estado</th><th>Fecha</th></tr></thead>
                <tbody>
                <?php foreach ($actividad as $a): $con_detalle = in_array($a['entidad_tipo'], ['cargo', 'persona'], true); ?>
                    <tr class="<?= e(clase_fila_afirmacion($a)) ?>">
                        <td data-label="Entidad">
                            <?php if ($con_detalle): ?>
                                <a href="detalle.php?<?= e(http_build_query(['tipo' => $a['entidad_tipo'], 'id' => (int) $a['entidad_id']])) ?>"><?= e(nombre_entidad($a)) ?></a>
                            <?php else: ?>
                                <?= e(nombre_entidad($a)) ?>
                            <?php endif; ?>
                            <?= etiqueta_simulado((bool) $a['entidad_simulada']) ?>
                            <br><small><?= e(etiqueta_enum($a['entidad_tipo'])) ?></small>
                        </td>
                        <td data-label="Atributo">
                            <?= e(etiqueta_enum($a['atributo'])) ?>
                            <br><small>Versión <?= e((string) $a['version']) ?></small>
                        </td>
                        <td data-label="Estado">
                            <div class="afirmacion-estados">
                                <?= etiqueta_estado_html('evidencia', $a['estado_evidencia']) ?>
                                <?= etiqueta_estado_html('vigencia', $a['estado_vigencia']) ?>
                            </div>
                        </td>
                        <td data-label="Fecha"><?= e($a['creado_en']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <!-- Accesos rápidos -->
    <section class="tarjeta">
        <h2>Accesos rápidos</h2>
        <div class="accesos">
            <a class="acceso" href="directorio.php"><?= icono('directorio') ?><span>Ir al directorio</span></a>
            <a class="acceso" href="expediente.php"><?= icono('ficha') ?><span>Ver ficha del expediente</span></a>
            <a class="acceso" href="expediente.php?editar=1"><?= icono('editar') ?><span>Editar expediente</span></a>
        </div>
    </section>

<?php endif; ?>
<?php layout_fin(); ?>
