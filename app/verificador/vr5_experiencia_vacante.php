<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';

/*
 * VR-5 Experiencia y vacante (design.md §4.5). Una experiencia pasada no crea
 * ni cambia un cargo actual; una vacante crea un cargo sin titular y nunca un
 * vínculo. Lo que viola esto se descarta con experiencia_o_vacante.
 * La vacante en sí (propuestas de cargo con es_vacante) sigue su curso y crea
 * el cargo sin titular en resolucion.php.
 */

/**
 * @param array    $propuesta              Propuesta del extractor.
 * @param string[] $literales_experiencia  Literales normalizados de las propuestas de experiencia del lote.
 */
function vr5_rechaza(array $propuesta, array $literales_experiencia): bool
{
    // Una vacante no tiene titular: ni vínculo ni persona.
    if ($propuesta['es_vacante'] === true
        && ($propuesta['atributo'] === 'vinculo' || $propuesta['sujeto_tipo'] === 'persona')) {
        return true;
    }
    // La experiencia es de una persona; sobre un cargo o la organización cambiaría un cargo actual.
    if ($propuesta['atributo'] === 'experiencia') {
        return $propuesta['sujeto_tipo'] !== 'persona';
    }
    // Un cargo, un título o un vínculo respaldados por el mismo fragmento que una experiencia
    // se derivan de ella.
    if ($propuesta['sujeto_tipo'] === 'cargo' || in_array($propuesta['atributo'], ['titulo', 'vinculo'], true)) {
        $literal = normalizar_comparable($propuesta['texto_literal']);
        foreach ($literales_experiencia as $experiencia) {
            if ($literal !== '' && (str_contains($experiencia, $literal) || str_contains($literal, $experiencia))) {
                return true;
            }
        }
    }
    return false;
}
