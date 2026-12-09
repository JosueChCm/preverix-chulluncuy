<?php
declare(strict_types=1);

/*
 * Reglas del auditor de vacíos (design.md §4.2, enmienda E16).
 *
 * Funciones puras: no leen la base ni llaman a ningún modelo. Reciben la celda
 * y sus afirmaciones ya reunidas por auditor.php y devuelven estado, motivo y
 * tarea. Así cada regla se puede señalar y probar sin base de datos.
 *
 * Prioridad de los estados, gana el primero que se cumple:
 *   1. No aplica                   aplica = 0
 *   2. Con evidencia del cliente   confirmada o corroborada, vigente con evidencia
 *   3. Evidencia parcial           de tercero, del profesional, o confirmada o corroborada con vigencia pendiente
 *   4. Solo sugerida               hay afirmaciones y todas son sugeridas, pendientes o validadas por el usuario
 *   5. Sin evidencia               ningún cargo, o cargos sin afirmaciones que cuenten
 */

const AUDITOR_NO_APLICA       = 'no_aplica';
const AUDITOR_CON_EVIDENCIA   = 'con_evidencia_del_cliente';
const AUDITOR_PARCIAL         = 'evidencia_parcial';
const AUDITOR_SOLO_SUGERIDA   = 'solo_sugerida';
const AUDITOR_SIN_EVIDENCIA   = 'sin_evidencia';

/** Estado => [etiqueta, tono de estilo.css]. */
const AUDITOR_ESTADOS = [
    AUDITOR_NO_APLICA     => ['No aplica', 'gris'],
    AUDITOR_CON_EVIDENCIA => ['Con evidencia del cliente', 'verde'],
    AUDITOR_PARCIAL       => ['Evidencia parcial', 'azul'],
    AUDITOR_SOLO_SUGERIDA => ['Solo sugerida', 'violeta'],
    AUDITOR_SIN_EVIDENCIA => ['Sin evidencia', 'ambar'],
];

/** Frase de cierre literal cuando ninguna celda tiene vacíos. */
const AUDITOR_FRASE_CIERRE = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';

/** Frases que el auditor nunca puede emitir (§4.2). */
const AUDITOR_FRASES_PROHIBIDAS = ['cobertura total', 'cobertura completa', 'investigación completa'];

/** Evidencia del cliente o equivalente pública (regla 2). */
const AUDITOR_EVIDENCIA_FUERTE = ['confirmado_por_el_cliente', 'corroborado_por_fuentes_independientes'];

/** Evidencia pública que no es del cliente (regla 3). */
const AUDITOR_EVIDENCIA_PARCIAL = ['reportado_por_tercero', 'declarado_por_el_profesional'];

/** Etiquetas de familia y nivel, sin depender de la base. */
const AUDITOR_ETIQUETAS = [
    'compras_de_bienes'             => 'Compras de bienes',
    'materiales_y_almacenes'        => 'Materiales y almacenes',
    'usuario_tecnico_mantenimiento' => 'Usuario técnico de mantenimiento',
    'gerencia'                      => 'Gerencia',
    'jefatura_o_superintendencia'   => 'Jefatura o superintendencia',
    'profesional'                   => 'Profesional',
];

function auditor_etiqueta(string $valor): string
{
    return AUDITOR_ETIQUETAS[$valor] ?? str_replace('_', ' ', $valor);
}

/**
 * Etiquetas con tilde de los motivos. El código del motivo no cambia: es el
 * identificador que devuelven auditor_estado_celda() y auditor_tarea(); la
 * etiqueta solo se muestra en el mapa, el reporte y el campo motivo_etiqueta.
 */
const AUDITOR_MOTIVOS = [
    'celda_marcada_no_aplica'         => 'Celda marcada como no aplica',
    'sin_cargos_registrados'          => 'Sin cargos registrados',
    'sin_afirmaciones_registradas'    => 'Sin afirmaciones registradas',
    'confirmada_o_corroborada_vigente'=> 'Confirmada o corroborada y vigente',
    'vigencia_pendiente'              => 'Vigencia pendiente',
    'sin_confirmacion_del_cliente'    => 'Sin confirmación del cliente',
    'sin_evidencia_publica'           => 'Sin evidencia pública',
];

function auditor_motivo_etiqueta(string $motivo): string
{
    return AUDITOR_MOTIVOS[$motivo] ?? str_replace('_', ' ', $motivo);
}

/** Regla 0: una afirmación histórica, por versión o por vigencia, no cuenta. */
function auditor_cuenta(array $afirmacion): bool
{
    return (int) ($afirmacion['es_historico'] ?? 0) === 0
        && ($afirmacion['estado_vigencia'] ?? '') !== 'historico';
}

/** Regla 2: confirmada por el cliente o corroborada, con vigente_con_evidencia. */
function auditor_es_evidencia_cliente(array $afirmacion): bool
{
    return in_array($afirmacion['estado_evidencia'], AUDITOR_EVIDENCIA_FUERTE, true)
        && $afirmacion['estado_vigencia'] === 'vigente_con_evidencia';
}

/** Regla 3, segunda parte: confirmada o corroborada a la que solo le falta la fecha del dato. */
function auditor_es_fuerte_sin_fecha(array $afirmacion): bool
{
    return in_array($afirmacion['estado_evidencia'], AUDITOR_EVIDENCIA_FUERTE, true)
        && $afirmacion['estado_vigencia'] === 'vigencia_pendiente';
}

/** Regla 3: de tercero o del profesional, o confirmada o corroborada con vigencia pendiente. */
function auditor_es_evidencia_parcial(array $afirmacion): bool
{
    return in_array($afirmacion['estado_evidencia'], AUDITOR_EVIDENCIA_PARCIAL, true)
        || auditor_es_fuerte_sin_fecha($afirmacion);
}

/**
 * Estado y motivo de una celda. Las afirmaciones sugerido_por_preverix,
 * pendiente_o_en_conflicto y validado_por_el_usuario no suben el estado:
 * la validación del usuario no reemplaza la evidencia pública (D0, pregunta 7).
 *
 * @param array $celda         Con 'aplica' y 'n_cargos'.
 * @param array $afirmaciones  Cada una con estado_evidencia, estado_vigencia y es_historico.
 * @return array{estado: string, motivo: string}
 */
function auditor_estado_celda(array $celda, array $afirmaciones): array
{
    if ((int) $celda['aplica'] === 0) {
        return ['estado' => AUDITOR_NO_APLICA, 'motivo' => 'celda_marcada_no_aplica'];
    }
    if ((int) $celda['n_cargos'] === 0) {
        return ['estado' => AUDITOR_SIN_EVIDENCIA, 'motivo' => 'sin_cargos_registrados'];
    }
    $cuentan = array_values(array_filter($afirmaciones, 'auditor_cuenta'));
    if ($cuentan === []) {
        return ['estado' => AUDITOR_SIN_EVIDENCIA, 'motivo' => 'sin_afirmaciones_registradas'];
    }
    foreach ($cuentan as $a) {
        if (auditor_es_evidencia_cliente($a)) {
            return ['estado' => AUDITOR_CON_EVIDENCIA, 'motivo' => 'confirmada_o_corroborada_vigente'];
        }
    }
    $parcial = false;
    foreach ($cuentan as $a) {
        if (auditor_es_fuerte_sin_fecha($a)) {
            return ['estado' => AUDITOR_PARCIAL, 'motivo' => 'vigencia_pendiente'];
        }
        $parcial = $parcial || auditor_es_evidencia_parcial($a);
    }
    if ($parcial) {
        return ['estado' => AUDITOR_PARCIAL, 'motivo' => 'sin_confirmacion_del_cliente'];
    }
    return ['estado' => AUDITOR_SOLO_SUGERIDA, 'motivo' => 'sin_evidencia_publica'];
}

/** Un vacío es cualquier estado salvo No aplica y Con evidencia del cliente. */
function auditor_es_vacio(string $estado): bool
{
    return $estado !== AUDITOR_NO_APLICA && $estado !== AUDITOR_CON_EVIDENCIA;
}

/**
 * Tarea correctiva de una celda con vacío, con las consultas de la matriz (E15).
 * Devuelve null si la celda no tiene vacío.
 *
 * @param array $celda Con familia, nivel, consulta_es y consulta_en.
 */
function auditor_tarea(array $celda, string $estado, string $motivo): ?string
{
    if (!auditor_es_vacio($estado)) {
        return null;
    }
    $donde = auditor_etiqueta($celda['familia']) . ', nivel ' . mb_strtolower(auditor_etiqueta($celda['nivel']));
    $tarea = match ($motivo) {
        'sin_cargos_registrados'       => "Buscar en fuentes oficiales del cliente un cargo de $donde y registrarlo con su fuente.",
        'sin_afirmaciones_registradas' => "Registrar con su fuente al menos una afirmación sobre los cargos de $donde.",
        'vigencia_pendiente'           => "Obtener la fecha del dato de la fuente que confirma los cargos de $donde.",
        'sin_confirmacion_del_cliente' => "Buscar una fuente oficial del cliente que confirme lo reportado por terceros o declarado por profesionales en $donde.",
        default                        => "Confirmar con una fuente oficial del cliente las sugerencias, pendientes o validaciones de $donde.",
    };
    $es = $celda['consulta_es'] ?? null;
    $en = $celda['consulta_en'] ?? null;
    if ($es !== null || $en !== null) {
        $tarea .= ' Consultas planificadas: en español ' . ($es ?? 'sin consulta')
                . '; en inglés ' . ($en ?? 'sin consulta') . '.';
    } else {
        $tarea .= ' Sin consulta planificada en el D0.';
    }
    return $tarea;
}

/** Tarea de un cargo fuera de la matriz por familia o nivel nulos (E8). */
function auditor_tarea_fuera_de_matriz(): string
{
    return 'Clasificar la familia y el nivel del cargo con una fuente que los escriba; mientras tanto no cuenta en ninguna celda.';
}

/** Resumen: la frase de cierre literal si no hay vacíos; si los hay, cuántos. */
function auditor_resumen(int $vacios): string
{
    if ($vacios === 0) {
        return AUDITOR_FRASE_CIERRE;
    }
    return $vacios === 1
        ? 'Se detectó 1 celda con vacíos en las fuentes registradas.'
        : "Se detectaron $vacios celdas con vacíos en las fuentes registradas.";
}

/** Comprueba que un texto no contiene ninguna frase prohibida. */
function auditor_texto_permitido(string $texto): bool
{
    $texto = mb_strtolower($texto, 'UTF-8');
    foreach (AUDITOR_FRASES_PROHIBIDAS as $frase) {
        if (str_contains($texto, $frase)) {
            return false;
        }
    }
    return true;
}
