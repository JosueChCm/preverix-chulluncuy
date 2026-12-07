<?php
declare(strict_types=1);
require_once __DIR__ . '/enum.php';

session_start();
$mensaje_exito = (string) ($_SESSION['mensaje_exito'] ?? '');
unset($_SESSION['mensaje_exito']);

// --- Validación de la entrada ---
$tipos_validos = ['cargo', 'persona'];
$tipo = (string) ($_GET['tipo'] ?? '');
$id   = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$problema = null;
$registro = null;
// Sin tipo ni id: no es un error, solo falta elegir un registro en el directorio.
$sin_seleccion = !isset($_GET['tipo']) && !isset($_GET['id']);
if ($sin_seleccion) {
    $problema = '';
} elseif (!in_array($tipo, $tipos_validos, true) || $id === false) {
    http_response_code(400);
    $problema = 'La dirección no es válida: se espera tipo cargo o persona y un id entero positivo.';
}

$pdo = db();

if ($problema === null) {
    if ($tipo === 'cargo') {
        $consulta = $pdo->prepare(
            'SELECT c.id, c.codigo, c.es_simulado, c.titulo_original, c.idioma, c.titulo_normalizado,
                    c.titulo_traducido, c.familia, c.nivel, s.nombre AS sede
               FROM cargos c
               LEFT JOIN sedes s ON s.id = c.sede_id
              WHERE c.id = ?'
        );
    } else {
        // Persona: sin campo de cargo ni de contacto (INV-3, INV-8).
        $consulta = $pdo->prepare(
            'SELECT p.id, p.identificador, p.nombre_visible, p.es_simulada,
                    f.codigo AS fuente_oficial_codigo, f.url AS fuente_oficial_url
               FROM personas p
               LEFT JOIN fuentes f ON f.id = p.fuente_oficial_id
              WHERE p.id = ?'
        );
    }
    $consulta->execute([$id]);
    $registro = $consulta->fetch() ?: null;
    if ($registro === null) {
        http_response_code(404);
        $problema = 'No existe ningún ' . $tipo . ' con id ' . $id . '.';
    }
}

$relacionados = [];
$cadenas = [];
if ($registro !== null) {
    // --- Titular del cargo o cargo de la persona: vínculos vigentes (INV-3) ---
    if ($tipo === 'cargo') {
        $consulta = $pdo->prepare(
            'SELECT p.id, p.nombre_visible AS texto, p.es_simulada AS simulado
               FROM vinculos v JOIN personas p ON p.id = v.persona_id
              WHERE v.cargo_id = ? AND v.es_historico = 0
              ORDER BY p.nombre_visible'
        );
    } else {
        $consulta = $pdo->prepare(
            'SELECT c.id, c.titulo_original AS texto, c.es_simulado AS simulado
               FROM vinculos v JOIN cargos c ON c.id = v.cargo_id
              WHERE v.persona_id = ? AND v.cargo_id IS NOT NULL AND v.es_historico = 0
              ORDER BY c.titulo_original'
        );
    }
    $consulta->execute([$id]);
    $relacionados = $consulta->fetchAll();

    // --- Todas las versiones de sus afirmaciones, con su fuente (INV-1, INV-4) ---
    $consulta = $pdo->prepare(
        'SELECT a.id, a.atributo, a.valor, a.cita_literal, a.estado_evidencia, a.estado_vigencia,
                a.version, a.anterior_id, a.es_historico, a.creado_en,
                f.codigo AS fuente_codigo, f.url AS fuente_url, f.autor AS fuente_autor,
                f.es_simulado AS fuente_simulada, f.fecha_dato, f.consultado_en
           FROM afirmaciones a
           JOIN fuentes f ON f.id = a.fuente_id
          WHERE a.entidad_tipo = ? AND a.entidad_id = ?
          ORDER BY a.atributo, a.version DESC, a.id DESC'
    );
    $consulta->execute([$tipo, $id]);
    $por_id = [];
    foreach ($consulta->fetchAll() as $fila) {
        $por_id[(int) $fila['id']] = $fila;
    }

    // --- Cadenas de versiones (INV-6): desde cada fila vigente hacia atrás por anterior_id ---
    $usadas = [];
    foreach ($por_id as $fila_id => $fila) {
        if ((int) $fila['es_historico'] !== 0) {
            continue;
        }
        $cadena = [];
        $actual = $fila;
        while ($actual !== null && !isset($usadas[(int) $actual['id']])) {
            $usadas[(int) $actual['id']] = true;
            $cadena[] = $actual;
            $anterior = $actual['anterior_id'];
            $actual = $anterior !== null ? ($por_id[(int) $anterior] ?? null) : null;
        }
        $cadenas[] = $cadena;
    }
    // Históricas sin versión vigente que las reemplace: se muestran aparte, sin botón Corregir.
    foreach ($por_id as $fila_id => $fila) {
        if (!isset($usadas[$fila_id])) {
            $cadenas[] = [$fila];
        }
    }
    usort($cadenas, static fn ($a, $b) => strcmp($a[0]['atributo'], $b[0]['atributo']));
}

function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? ' <span class="etiqueta etiqueta-simulado">Simulado</span>' : '';
}

/** Enlace externo solo si la URL es http o https; si no, texto plano. */
function enlace_fuente(string $url, string $texto): string
{
    $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($esquema, ['http', 'https'], true)) {
        return e($texto);
    }
    return '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($texto) . '</a>';
}

$titulo_pagina = $registro === null ? 'Detalle'
    : ($tipo === 'cargo' ? $registro['titulo_original'] : $registro['nombre_visible']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo_pagina) ?> - PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="cabecera">
    <h1><a href="index.php">PREVERIX</a> · <a href="directorio.php">Directorio</a> · Detalle</h1>
</header>

<main class="contenido contenido-ancho">
<?php if ($sin_seleccion): ?>
    <p class="nota">Elige un cargo o una persona en el directorio para ver su detalle.</p>
    <p><a href="directorio.php">Volver al directorio</a></p>
<?php elseif ($problema !== null): ?>
    <p class="aviso"><?= e($problema) ?></p>
    <p><a href="directorio.php">Volver al directorio</a></p>
<?php else: ?>
    <?php if ($mensaje_exito !== ''): ?>
        <p class="exito"><?= e($mensaje_exito) ?></p>
    <?php endif; ?>

    <section class="tarjeta">
        <?php if ($tipo === 'cargo'): ?>
            <h2>Cargo <?= etiqueta_simulado((bool) $registro['es_simulado']) ?></h2>
            <dl class="ficha">
                <dt>Código</dt>          <dd><?= e($registro['codigo']) ?></dd>
                <dt>Título original</dt> <dd><?= e($registro['titulo_original']) ?></dd>
                <dt>Idioma</dt>          <dd><?= e(strtoupper($registro['idioma'])) ?></dd>
                <dt>Título traducido</dt>
                <dd><?= $registro['titulo_traducido'] !== null && $registro['titulo_traducido'] !== ''
                        ? e($registro['titulo_traducido'])
                        : '<span class="vacio">Sin traducción</span>' ?></dd>
                <dt>Familia</dt>         <dd><?= e(etiqueta_enum($registro['familia'])) ?></dd>
                <dt>Nivel</dt>           <dd><?= e(etiqueta_enum($registro['nivel'])) ?></dd>
                <dt>Sede</dt>
                <dd><?= $registro['sede'] !== null ? e(etiqueta_enum($registro['sede'])) : '<span class="vacio">Sin sede registrada</span>' ?></dd>
                <dt>Titular</dt>
                <dd>
                    <?php if (!$relacionados): ?>
                        <span class="vacio">Titular no identificado</span>
                    <?php else: foreach ($relacionados as $r): ?>
                        <a href="detalle.php?<?= e(http_build_query(['tipo' => 'persona', 'id' => (int) $r['id']])) ?>"><?= e($r['texto']) ?></a>
                        <?= etiqueta_simulado((bool) $r['simulado']) ?><br>
                    <?php endforeach; endif; ?>
                </dd>
            </dl>
        <?php else: ?>
            <h2>Persona <?= etiqueta_simulado((bool) $registro['es_simulada']) ?></h2>
            <dl class="ficha">
                <dt>Identificador</dt>  <dd><?= e($registro['identificador']) ?></dd>
                <dt>Nombre visible</dt> <dd><?= e($registro['nombre_visible']) ?></dd>
                <?php if ($registro['fuente_oficial_codigo'] !== null): ?>
                    <dt>Fuente oficial del nombre</dt>
                    <dd><?= enlace_fuente($registro['fuente_oficial_url'], $registro['fuente_oficial_codigo']) ?></dd>
                <?php endif; ?>
                <dt>Cargo</dt>
                <dd>
                    <?php if (!$relacionados): ?>
                        <span class="vacio">Sin cargo conocido</span>
                    <?php else: foreach ($relacionados as $r): ?>
                        <a href="detalle.php?<?= e(http_build_query(['tipo' => 'cargo', 'id' => (int) $r['id']])) ?>"><?= e($r['texto']) ?></a>
                        <?= etiqueta_simulado((bool) $r['simulado']) ?><br>
                    <?php endforeach; endif; ?>
                </dd>
            </dl>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <div class="encabezado-seccion">
            <h2>Afirmaciones</h2>
            <a class="boton" href="afirmacion.php?<?= e(http_build_query(['tipo' => $tipo, 'id' => $id])) ?>">Registrar afirmación nueva</a>
        </div>

        <?php if (!$cadenas): ?>
            <p class="vacio">Sin afirmaciones registradas.</p>
        <?php endif; ?>

        <?php foreach ($cadenas as $cadena): $vigente = $cadena[0]; ?>
            <article class="atributo">
                <h3><?= e(etiqueta_enum($vigente['atributo'])) ?></h3>
                <?php foreach ($cadena as $a):
                    $es_vigente = (int) $a['es_historico'] === 0;
                    $sugerida   = $a['estado_evidencia'] === 'sugerido_por_preverix';
                    $clases = ['version', $es_vigente ? 'version-vigente' : 'version-historica'];
                    if ($sugerida) { $clases[] = 'sugerencia'; }
                ?>
                    <div class="<?= e(implode(' ', $clases)) ?>">
                        <p class="version-cabecera">
                            <strong>Versión <?= e((string) $a['version']) ?></strong>
                            <?php if ($es_vigente): ?>
                                <span class="etiqueta etiqueta-vigente">Vigente</span>
                            <?php else: ?>
                                <span class="etiqueta etiqueta-historica">Histórica</span>
                            <?php endif; ?>
                            <?php if ($sugerida): ?>
                                <span class="etiqueta etiqueta-sugerencia">Sugerencia</span>
                            <?php endif; ?>
                        </p>
                        <dl class="ficha">
                            <dt>Valor</dt>               <dd><?= nl2br(e($a['valor'])) ?></dd>
                            <dt>Cita literal</dt>        <dd><q><?= e($a['cita_literal']) ?></q></dd>
                            <dt>Estado de evidencia</dt> <dd><?= e(etiqueta_enum($a['estado_evidencia'])) ?></dd>
                            <dt>Vigencia</dt>            <dd><?= e(etiqueta_enum($a['estado_vigencia'])) ?></dd>
                            <dt>Fuente</dt>
                            <dd><?= enlace_fuente($a['fuente_url'], $a['fuente_codigo']) ?>
                                · <?= e($a['fuente_autor']) ?><?= etiqueta_simulado((bool) $a['fuente_simulada']) ?></dd>
                            <dt>Fecha del dato</dt>
                            <dd><?= $a['fecha_dato'] !== null ? e($a['fecha_dato']) : '<span class="vacio">Fecha desconocida</span>' ?></dd>
                            <dt>Fecha de consulta</dt>   <dd><?= e($a['consultado_en']) ?></dd>
                        </dl>
                        <?php if ($es_vigente): ?>
                            <p><a class="boton" href="afirmacion.php?<?= e(http_build_query(['id' => (int) $a['id']])) ?>">Corregir</a></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    </section>

<?php endif; ?>
</main>
</body>
</html>
