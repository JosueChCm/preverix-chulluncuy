<?php
declare(strict_types=1);
require_once __DIR__ . '/estados.php';
require_once __DIR__ . '/icons.php';

/*
 * Estructura común (rediseno-interfaz-preverix.md §6 y §7): barra lateral
 * con grupos y submenús, barra superior con la ruta de navegación, título
 * con una línea de ayuda y acciones, y área de contenido.
 */

/** Grupos del menú lateral. Solo opciones que funcionan (sin desactivadas). */
function menu_grupos(): array
{
    return [
        'inicio' => ['texto' => 'Inicio', 'icono' => 'inicio', 'href' => 'index.php', 'sub' => []],
        'expediente' => [
            'texto' => 'Expediente', 'icono' => 'expediente', 'href' => 'expediente.php',
            'sub' => [
                'ficha'  => ['texto' => 'Ver ficha', 'icono' => 'ficha',  'href' => 'expediente.php'],
                'editar' => ['texto' => 'Editar',    'icono' => 'editar', 'href' => 'expediente.php?editar=1'],
            ],
        ],
        'directorio' => [
            'texto' => 'Directorio', 'icono' => 'directorio', 'href' => 'directorio.php',
            'sub' => [
                'cargos'   => ['texto' => 'Cargos',   'icono' => 'cargos',   'href' => 'directorio.php#cargos'],
                'personas' => ['texto' => 'Personas', 'icono' => 'personas', 'href' => 'directorio.php#personas'],
            ],
        ],
        'evidencias' => [
            'texto' => 'Evidencias', 'icono' => 'evidencias', 'href' => 'extraer.php',
            'sub' => [
                'extraer' => ['texto' => 'Extraer afirmaciones', 'icono' => 'registrar', 'href' => 'extraer.php'],
                // E43: alta de fuentes.
                'fuente'  => ['texto' => 'Registrar fuente', 'icono' => 'registrar', 'href' => 'fuente.php'],
            ],
        ],
        'auditoria' => [
            'texto' => 'Auditoría', 'icono' => 'auditoria', 'href' => 'mapa.php',
            'sub' => [
                'mapa'       => ['texto' => 'Mapa y vacíos', 'icono' => 'mapa',      'href' => 'mapa.php'],
                'simulacion' => ['texto' => 'Simulación',    'icono' => 'auditoria', 'href' => 'mapa.php?simulacion=cobertura_total'],
            ],
        ],
        'plan' => [
            'texto' => 'Plan R01', 'icono' => 'plan', 'href' => 'plan.php',
            'sub' => [
                'importar' => ['texto' => 'Importar plan', 'icono' => 'registrar', 'href' => 'plan.php'],
            ],
        ],
        'reporte' => ['texto' => 'Reporte R01', 'icono' => 'reporte', 'href' => 'reporte.php', 'sub' => []],
    ];
}

/** Logo de Las Bambas si el archivo existe; si no, un recuadro con texto. */
function logo_las_bambas(string $variante, string $clase): string
{
    $ruta = 'assets/img/las-bambas-' . $variante . '.png';
    if (is_file(__DIR__ . '/' . $ruta)) {
        return '<img class="' . e($clase) . '" src="' . e($ruta) . '" alt="Las Bambas">';
    }
    return '<span class="' . e($clase) . ' logo-provisional" role="img" aria-label="Las Bambas">LB</span>';
}

/** Fecha del día en español, hora de Lima. */
function fecha_de_hoy(): string
{
    $dias  = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
              'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $hoy = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
    return ucfirst($dias[(int) $hoy->format('w')]) . ', ' . $hoy->format('j') . ' de '
        . $meses[(int) $hoy->format('n') - 1] . ' de ' . $hoy->format('Y');
}

/**
 * Abre la página.
 *
 * @param string $titulo   Título de la pantalla.
 * @param string $activo   Grupo resaltado: inicio, expediente, directorio, evidencias, auditoria, plan o reporte.
 * @param string $accion   HTML ya escapado de las acciones principales, o vacío.
 * @param array  $opciones 'ayuda' => línea que explica la pantalla;
 *                         'sub'   => subopción resaltada;
 *                         'ruta'  => [[texto, href|null], ...] para la ruta de navegación.
 */
function layout_inicio(string $titulo, string $activo, string $accion = '', array $opciones = []): void
{
    // Compatibilidad: las pantallas aún no ajustadas usan 'resumen' para el expediente.
    if ($activo === 'resumen') {
        $activo = 'expediente';
    }
    $grupos = menu_grupos();
    $sub    = (string) ($opciones['sub'] ?? '');
    $ayuda  = (string) ($opciones['ayuda'] ?? '');
    $ruta   = $opciones['ruta'] ?? (isset($grupos[$activo]) && $activo !== 'inicio' && $grupos[$activo]['texto'] !== $titulo
        ? [[$grupos[$activo]['texto'], $grupos[$activo]['href']], [$titulo, null]]
        : [[$titulo, null]]);
    ?>
<!DOCTYPE html>
<html lang="es" class="sin-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> - PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
    <script>document.documentElement.classList.replace('sin-js', 'con-js');</script>
    <script src="assets/app.js" defer></script>
</head>
<body>
<a class="saltar" href="#contenido">Saltar al contenido</a>
<div class="app">
    <aside class="lateral" id="lateral" aria-label="Menú principal">
        <div class="lateral-cabecera">
            <a class="marca" href="index.php">
                <span class="marca-logo"><?= logo_las_bambas('blanco', 'marca-img') ?></span>
                <span class="marca-texto">
                    <span class="marca-nombre">PREVERIX</span>
                    <span class="marca-lema">Inteligencia comercial</span>
                </span>
            </a>
            <button type="button" class="boton-icono lateral-cerrar" data-menu-cerrar aria-label="Cerrar menú">
                <?= icono('cerrar') ?>
            </button>
        </div>

        <nav class="menu-lateral">
            <ul class="menu-lista">
            <?php foreach ($grupos as $clave => $g):
                $es_activo = $clave === $activo;
                $tiene_sub = $g['sub'] !== [];
                $id_sub = 'submenu-' . $clave;
            ?>
                <li class="grupo<?= $es_activo ? ' activo' : '' ?><?= $es_activo && $tiene_sub ? ' abierto' : '' ?>">
                    <div class="grupo-cabecera">
                        <a class="menu-opcion<?= $es_activo ? ' activa' : '' ?>" href="<?= e($g['href']) ?>"
                           <?= $es_activo && $sub === '' ? 'aria-current="page"' : '' ?>>
                            <?= icono($g['icono']) ?><span><?= e($g['texto']) ?></span>
                        </a>
                        <?php if ($tiene_sub): ?>
                            <button type="button" class="grupo-alternar" data-submenu="<?= e($id_sub) ?>"
                                    aria-controls="<?= e($id_sub) ?>" aria-expanded="<?= $es_activo ? 'true' : 'false' ?>"
                                    aria-label="Mostrar opciones de <?= e($g['texto']) ?>">
                                <?= icono('chevron', 'icono chevron') ?>
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php if ($tiene_sub): ?>
                        <div class="submenu" id="<?= e($id_sub) ?>">
                            <ul class="submenu-lista">
                            <?php foreach ($g['sub'] as $clave_sub => $s): $sub_activa = $es_activo && $clave_sub === $sub; ?>
                                <li><a class="submenu-opcion<?= $sub_activa ? ' activa' : '' ?>" href="<?= e($s['href']) ?>"
                                       <?= $sub_activa ? 'aria-current="page"' : '' ?>>
                                    <?= icono($s['icono']) ?><span><?= e($s['texto']) ?></span>
                                </a></li>
                            <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
        </nav>

        <footer class="lateral-pie">
            <span>PREVERIX PMV</span>
            <span><?= e(fecha_de_hoy()) ?></span>
        </footer>
    </aside>
    <div class="capa" data-menu-cerrar></div>

    <div class="principal">
        <header class="barra-superior">
            <button type="button" class="boton-menu" data-menu-abrir aria-controls="lateral" aria-expanded="false">
                <?= icono('menu') ?><span>Menú</span>
            </button>
            <nav class="ruta" aria-label="Ruta de navegación">
                <ol>
                <?php foreach ($ruta as $i => $paso): ?>
                    <li>
                        <?php if (!empty($paso[1]) && $i < count($ruta) - 1): ?>
                            <a href="<?= e($paso[1]) ?>"><?= e($paso[0]) ?></a>
                        <?php else: ?>
                            <span aria-current="page"><?= e($paso[0]) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ol>
            </nav>
        </header>

        <div class="cabecera-impresion">
            <?= logo_las_bambas('color', 'impresion-logo') ?>
            <span>PREVERIX · Inteligencia comercial</span>
        </div>

        <main class="contenido" id="contenido" tabindex="-1">
            <div class="encabezado">
                <div class="encabezado-texto">
                    <h1><?= e($titulo) ?></h1>
                    <?php if ($ayuda !== ''): ?><p class="ayuda"><?= e($ayuda) ?></p><?php endif; ?>
                </div>
                <?php if ($accion !== ''): ?>
                    <div class="encabezado-accion"><?= $accion ?></div>
                <?php endif; ?>
            </div>
    <?php
}

/** Cierra la página. */
function layout_fin(): void
{
    ?>
        </main>
    </div>
</div>
</body>
</html>
    <?php
}

/** Mensaje de error con icono de advertencia y el prefijo Error en negrita (§5). */
function mensaje_error(string $texto): string
{
    return '<div class="aviso" role="alert">' . icono('advertencia') . '<p><strong>Error.</strong> ' . e($texto) . '</p></div>';
}
