<?php
declare(strict_types=1);
require_once __DIR__ . '/enum.php';

// --- Filtros: opciones tomadas de los ENUM del schema ---
$filtros_def = [
    'familia'          => ['etiqueta' => 'Familia',            'opciones' => valores_enum('cargos', 'familia')],
    'nivel'            => ['etiqueta' => 'Nivel',              'opciones' => valores_enum('cargos', 'nivel')],
    'estado_evidencia' => ['etiqueta' => 'Estado de evidencia', 'opciones' => valores_enum('afirmaciones', 'estado_evidencia')],
    'estado_vigencia'  => ['etiqueta' => 'Vigencia',           'opciones' => valores_enum('afirmaciones', 'estado_vigencia')],
];
// Solo se aceptan valores que existen en el ENUM; cualquier otro se ignora.
$filtro = [];
foreach ($filtros_def as $clave => $def) {
    $valor = (string) ($_GET[$clave] ?? '');
    $filtro[$clave] = in_array($valor, $def['opciones'], true) ? $valor : '';
}
$filtra_afirmaciones = $filtro['estado_evidencia'] !== '' || $filtro['estado_vigencia'] !== '';

$pdo = db();

// --- Afirmaciones vigentes (es_historico = 0) de cargos y personas ---
$sql = "SELECT a.id, a.entidad_tipo, a.entidad_id, a.atributo, a.valor,
               a.estado_evidencia, a.estado_vigencia,
               f.codigo AS fuente_codigo, f.es_simulado AS fuente_simulada
          FROM afirmaciones a
          JOIN fuentes f ON f.id = a.fuente_id
         WHERE a.es_historico = 0
           AND a.entidad_tipo IN ('cargo', 'persona')";
$parametros = [];
if ($filtro['estado_evidencia'] !== '') {
    $sql .= ' AND a.estado_evidencia = ?';
    $parametros[] = $filtro['estado_evidencia'];
}
if ($filtro['estado_vigencia'] !== '') {
    $sql .= ' AND a.estado_vigencia = ?';
    $parametros[] = $filtro['estado_vigencia'];
}
$sql .= ' ORDER BY a.entidad_tipo, a.entidad_id, a.atributo, a.version DESC';
$consulta = $pdo->prepare($sql);
$consulta->execute($parametros);
$afirmaciones = ['cargo' => [], 'persona' => []];
foreach ($consulta->fetchAll() as $fila) {
    $afirmaciones[$fila['entidad_tipo']][(int) $fila['entidad_id']][] = $fila;
}

// --- Cargos ---
$sql = 'SELECT c.id, c.codigo, c.es_simulado, c.titulo_original, c.idioma, c.titulo_traducido,
               c.familia, c.nivel, s.nombre AS sede
          FROM cargos c
          LEFT JOIN sedes s ON s.id = c.sede_id
         WHERE 1 = 1';
$parametros = [];
if ($filtro['familia'] !== '') {
    $sql .= ' AND c.familia = ?';
    $parametros[] = $filtro['familia'];
}
if ($filtro['nivel'] !== '') {
    $sql .= ' AND c.nivel = ?';
    $parametros[] = $filtro['nivel'];
}
$sql .= ' ORDER BY c.familia, c.nivel, c.codigo';
$consulta = $pdo->prepare($sql);
$consulta->execute($parametros);
$cargos = $consulta->fetchAll();

// --- Vínculos vigentes con cargo: titulares por cargo y cargos por persona ---
$vinculos = $pdo->query(
    'SELECT v.cargo_id, v.persona_id, p.nombre_visible, p.es_simulada,
            c.titulo_original, c.es_simulado, c.familia, c.nivel
       FROM vinculos v
       JOIN personas p ON p.id = v.persona_id
       JOIN cargos c   ON c.id = v.cargo_id
      WHERE v.es_historico = 0 AND v.cargo_id IS NOT NULL
      ORDER BY p.nombre_visible'
)->fetchAll();
$titulares = [];
$cargos_de_persona = [];
foreach ($vinculos as $v) {
    $titulares[(int) $v['cargo_id']][] = $v;
    $cargos_de_persona[(int) $v['persona_id']][] = $v;
}

// --- Personas: sin campo cargo (INV-3); con filtro de familia o nivel,
//     solo las que ocupan un cargo que cumple el filtro ---
$personas = $pdo->query(
    'SELECT id, identificador, nombre_visible, es_simulada FROM personas ORDER BY identificador'
)->fetchAll();
if ($filtro['familia'] !== '' || $filtro['nivel'] !== '') {
    $personas = array_values(array_filter($personas, static function (array $p) use ($cargos_de_persona, $filtro): bool {
        foreach ($cargos_de_persona[(int) $p['id']] ?? [] as $c) {
            if (($filtro['familia'] === '' || $c['familia'] === $filtro['familia'])
                && ($filtro['nivel'] === '' || $c['nivel'] === $filtro['nivel'])) {
                return true;
            }
        }
        return false;
    }));
}

// Con filtro de evidencia o vigencia, solo se listan registros con alguna afirmación que lo cumpla.
if ($filtra_afirmaciones) {
    $cargos   = array_values(array_filter($cargos,   static fn ($c) => isset($afirmaciones['cargo'][(int) $c['id']])));
    $personas = array_values(array_filter($personas, static fn ($p) => isset($afirmaciones['persona'][(int) $p['id']])));
}

function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? ' <span class="etiqueta etiqueta-simulado">Simulado</span>' : '';
}

/** Lista de afirmaciones de un registro; lo sugerido se marca aparte (INV-5). */
function lista_afirmaciones(array $filas): string
{
    if (!$filas) {
        // Vacío no es inexistencia: solo se informa que no hay registros.
        return '<span class="vacio">Sin afirmaciones registradas</span>';
    }
    $html = '<ul class="afirmaciones">';
    foreach ($filas as $a) {
        $sugerida = $a['estado_evidencia'] === 'sugerido_por_preverix';
        $html .= '<li class="' . ($sugerida ? 'sugerencia' : 'hecho') . '">'
            . ($sugerida ? '<span class="etiqueta etiqueta-sugerencia">Sugerencia</span> ' : '')
            . '<strong>' . e(etiqueta_enum($a['atributo'])) . ':</strong> ' . e($a['valor'])
            . '<br><span class="estado">' . e(etiqueta_enum($a['estado_evidencia'])) . '</span>'
            . ' · <span class="vigencia vigencia-' . e($a['estado_vigencia']) . '">' . e(etiqueta_enum($a['estado_vigencia'])) . '</span>'
            . ' · <span class="fuente">' . e($a['fuente_codigo']) . '</span>'
            . etiqueta_simulado((bool) $a['fuente_simulada'])
            . '</li>';
    }
    return $html . '</ul>';
}

function enlace_detalle(string $tipo, int $id, string $texto): string
{
    return '<a href="detalle.php?' . e(http_build_query(['tipo' => $tipo, 'id' => $id])) . '">' . e($texto) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Directorio - PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="cabecera">
    <h1><a href="index.php">PREVERIX</a> · Directorio</h1>
</header>

<main class="contenido contenido-ancho">
    <form class="tarjeta filtros" method="get" action="directorio.php">
        <?php foreach ($filtros_def as $clave => $def): ?>
            <label>
                <?= e($def['etiqueta']) ?>
                <select name="<?= e($clave) ?>">
                    <option value="">Todos</option>
                    <?php foreach ($def['opciones'] as $opcion): ?>
                        <option value="<?= e($opcion) ?>" <?= $filtro[$clave] === $opcion ? 'selected' : '' ?>>
                            <?= e(etiqueta_enum($opcion)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <div class="acciones">
            <button type="submit">Filtrar</button>
            <a href="directorio.php">Quitar filtros</a>
        </div>
    </form>

    <section class="tarjeta">
        <h2>Cargos <small>(<?= e((string) count($cargos)) ?>)</small></h2>
        <?php if (!$cargos): ?>
            <p class="vacio">No hay cargos registrados que cumplan los filtros.</p>
        <?php else: ?>
            <table>
                <thead>
                <tr><th>Cargo</th><th>Familia y nivel</th><th>Sede</th><th>Titular</th><th>Evidencia y vigencia</th></tr>
                </thead>
                <tbody>
                <?php foreach ($cargos as $c): $id = (int) $c['id']; ?>
                    <tr>
                        <td>
                            <?= enlace_detalle('cargo', $id, $c['titulo_original']) ?>
                            <?= etiqueta_simulado((bool) $c['es_simulado']) ?>
                            <br><small><?= e($c['codigo']) ?> · <?= e(strtoupper($c['idioma'])) ?>
                            <?php if ($c['titulo_traducido'] !== null): ?>
                                · Traducción: <?= e($c['titulo_traducido']) ?>
                            <?php endif; ?></small>
                        </td>
                        <td><?= e(etiqueta_enum($c['familia'])) ?><br><small><?= e(etiqueta_enum($c['nivel'])) ?></small></td>
                        <td><?= $c['sede'] !== null ? e(etiqueta_enum($c['sede'])) : '<span class="vacio">Sin sede registrada</span>' ?></td>
                        <td>
                            <?php if (empty($titulares[$id])): ?>
                                <span class="vacio">Titular no identificado</span>
                            <?php else: foreach ($titulares[$id] as $t): ?>
                                <?= enlace_detalle('persona', (int) $t['persona_id'], $t['nombre_visible']) ?>
                                <?= etiqueta_simulado((bool) $t['es_simulada']) ?><br>
                            <?php endforeach; endif; ?>
                        </td>
                        <td><?= lista_afirmaciones($afirmaciones['cargo'][$id] ?? []) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <h2>Personas <small>(<?= e((string) count($personas)) ?>)</small></h2>
        <?php if (!$personas): ?>
            <p class="vacio">No hay personas registradas que cumplan los filtros.</p>
        <?php else: ?>
            <table>
                <thead>
                <tr><th>Persona</th><th>Cargo</th><th>Evidencia y vigencia</th></tr>
                </thead>
                <tbody>
                <?php foreach ($personas as $p): $id = (int) $p['id']; ?>
                    <tr>
                        <td>
                            <?= enlace_detalle('persona', $id, $p['nombre_visible']) ?>
                            <?= etiqueta_simulado((bool) $p['es_simulada']) ?>
                            <br><small><?= e($p['identificador']) ?></small>
                        </td>
                        <td>
                            <?php if (empty($cargos_de_persona[$id])): ?>
                                <span class="vacio">Sin cargo conocido</span>
                            <?php else: foreach ($cargos_de_persona[$id] as $v): ?>
                                <?= enlace_detalle('cargo', (int) $v['cargo_id'], $v['titulo_original']) ?>
                                <?= etiqueta_simulado((bool) $v['es_simulado']) ?><br>
                            <?php endforeach; endif; ?>
                        </td>
                        <td><?= lista_afirmaciones($afirmaciones['persona'][$id] ?? []) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
