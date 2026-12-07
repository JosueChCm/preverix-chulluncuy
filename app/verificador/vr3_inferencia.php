<?php
declare(strict_types=1);
require_once __DIR__ . '/vr2_literalidad.php';

/*
 * VR-3 Inferencia (design.md §4.5). Una propuesta marcada como inferencia, o
 * un título cuyo valor no aparece literal en la fuente, recibe solo el estado
 * sugerido_por_preverix. No se descarta.
 */

function vr3_es_sugerencia(array $propuesta, string $texto_fuente): bool
{
    if ($propuesta['es_inferencia'] === true) {
        return true;
    }
    return $propuesta['atributo'] === 'titulo'
        && !vr2_literal_en_fuente($propuesta['valor'], $texto_fuente);
}
