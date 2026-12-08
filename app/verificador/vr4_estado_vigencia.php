<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';

/*
 * VR-4 Estado y vigencia (design.md §4.5). El estado de evidencia sale del
 * tipo de fuente y la vigencia solo de fuentes.fecha_dato (DD-4).
 * Si el tipo de fuente no permite asignar estado, o no permite registrar la
 * entidad (INV-8, enmienda E9), se descarta con estado_invalido.
 */

const VR4_ESTADO_POR_TIPO = [
    'oficial_cliente'         => 'confirmado_por_el_cliente',
    'declaracion_profesional' => 'declarado_por_el_profesional',
    'tercero'                 => 'reportado_por_tercero',
];

/** Estado de evidencia según el tipo de fuente, o null si el tipo no permite asignarlo. */
function vr4_estado_evidencia(string $tipo_fuente): ?string
{
    return VR4_ESTADO_POR_TIPO[$tipo_fuente] ?? null;
}

/** Con fecha del dato, vigente_con_evidencia; sin fecha, vigencia_pendiente. */
function vr4_vigencia(?string $fecha_dato): string
{
    return $fecha_dato !== null && $fecha_dato !== '' ? 'vigente_con_evidencia' : 'vigencia_pendiente';
}

/**
 * Si la fuente permite crear una entidad nueva (persona, cargo o vínculo).
 * Enmienda E9: en esta fase el verificador solo crea entidades simuladas, desde
 * una fuente simulada, y una persona simulada debe llevar la marca DEMO en el nombre.
 */
function vr4_fuente_permite_crear(array $fuente, string $tipo_entidad, string $nombre = ''): bool
{
    if ((int) $fuente['es_simulado'] !== 1) {
        return false;
    }
    return $tipo_entidad !== 'persona' || str_starts_with($nombre, 'DEMO ');
}

/**
 * Enmienda E14, complemento de E9 y E10: en una declaración del profesional,
 * el título que declara la persona solo genera sus tres afirmaciones de título
 * declarado. Una propuesta de cargo, o un vínculo, respaldada por el mismo
 * fragmento que ese título no puede crear un cargo ni un vínculo.
 *
 * @param string[] $literales_titulo  Literales normalizados de las propuestas de
 *                                    persona con atributo titulo del lote.
 */
function vr4_fuente_permite_cargo_o_vinculo(array $fuente, array $propuesta, array $literales_titulo): bool
{
    if ($fuente['tipo'] !== 'declaracion_profesional'
        || ($propuesta['sujeto_tipo'] !== 'cargo' && $propuesta['atributo'] !== 'vinculo')) {
        return true;
    }
    $literal = normalizar_comparable($propuesta['texto_literal']);
    foreach ($literales_titulo as $titulo) {
        if ($literal !== '' && (str_contains($titulo, $literal) || str_contains($literal, $titulo))) {
            return false;
        }
    }
    return true;
}

/** INV-8: una entidad simulada no puede respaldarse con una fuente real. */
function vr4_fuente_permite_entidad(array $fuente, bool $entidad_simulada): bool
{
    return !$entidad_simulada || (int) $fuente['es_simulado'] === 1;
}
