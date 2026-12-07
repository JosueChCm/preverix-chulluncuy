<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';

/*
 * VR-2 Literalidad (design.md §4.5). El texto literal debe encontrarse en la
 * fuente tras normalizar espacios; si no, se descarta con sin_respaldo_en_el_texto.
 * La comparación distingue mayúsculas y tildes: solo se ignoran los espacios.
 */

function vr2_literal_en_fuente(string $literal, string $texto_fuente): bool
{
    $literal = normalizar_espacios($literal);
    return $literal !== '' && str_contains(normalizar_espacios($texto_fuente), $literal);
}
