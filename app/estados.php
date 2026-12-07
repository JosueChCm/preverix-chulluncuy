<?php
declare(strict_types=1);
require_once __DIR__ . '/enum.php';

/*
 * Presentación de estados (cambio-diseno-frontend.md §6).
 * Un solo mapa de etiquetas y tonos para todas las pantallas.
 * El texto siempre acompaña al color. Solo cambia lo que se muestra:
 * los valores guardados en la base no se tocan.
 */

/** Mapa de estados: tipo => valor => [etiqueta, tono]. */
function mapa_estados(): array
{
    return [
        'evidencia' => [
            'confirmado_por_el_cliente'              => ['Confirmado por el cliente', 'verde'],
            'validado_por_el_usuario'                => ['Validado por el usuario', 'verde'],
            'corroborado_por_fuentes_independientes' => ['Corroborado por fuentes independientes', 'verde'],
            'declarado_por_el_profesional'           => ['Declarado por el profesional', 'azul'],
            'reportado_por_tercero'                  => ['Reportado por un tercero', 'azul'],
            'sugerido_por_preverix'                  => ['Sugerencia', 'violeta'],
            'pendiente_o_en_conflicto'               => ['Pendiente o en conflicto', 'ambar'],
        ],
        'vigencia' => [
            'vigente_con_evidencia' => ['Vigente con evidencia', 'verde'],
            'vigencia_pendiente'    => ['Vigencia pendiente', 'ambar'],
            'historico'             => ['Histórico', 'gris'],
        ],
    ];
}

/** Etiqueta legible de un estado; si no está en el mapa, la etiqueta genérica del ENUM. */
function etiqueta_estado(string $tipo, string $valor): string
{
    return mapa_estados()[$tipo][$valor][0] ?? etiqueta_enum($valor);
}

/** Clases CSS de la etiqueta de un estado. Sugerencia lleva además borde punteado. */
function clase_estado(string $tipo, string $valor): string
{
    $tono = mapa_estados()[$tipo][$valor][1] ?? 'gris';
    $clase = 'estado tono-' . $tono;
    if ($tipo === 'evidencia' && $valor === 'sugerido_por_preverix') {
        $clase .= ' estado-sugerencia';
    }
    return $clase;
}

/** Etiqueta HTML de un estado, ya escapada. */
function etiqueta_estado_html(string $tipo, string $valor): string
{
    return '<span class="' . e(clase_estado($tipo, $valor)) . '">' . e(etiqueta_estado($tipo, $valor)) . '</span>';
}

/**
 * Clase de la fila o bloque de una afirmación: sugerencia en violeta con borde
 * punteado; histórica atenuada.
 */
function clase_fila_afirmacion(array $afirmacion): string
{
    $clases = [];
    if (($afirmacion['estado_evidencia'] ?? '') === 'sugerido_por_preverix') {
        $clases[] = 'fila-sugerencia';
    }
    if (($afirmacion['estado_vigencia'] ?? '') === 'historico' || (int) ($afirmacion['es_historico'] ?? 0) === 1) {
        $clases[] = 'fila-historica';
    }
    return implode(' ', $clases);
}

/** Etiqueta Simulado para registros con código DEMO-. */
function etiqueta_simulado(bool $simulado): string
{
    return $simulado ? ' <span class="etiqueta etiqueta-simulado">Simulado</span>' : '';
}

/** Etiqueta del historial de versiones: Versión actual o Versión histórica. */
function etiqueta_version(bool $actual): string
{
    return $actual
        ? '<span class="etiqueta etiqueta-version-actual">Versión actual</span>'
        : '<span class="etiqueta etiqueta-version-historica">Versión histórica</span>';
}
