<?php
declare(strict_types=1);

/*
 * Utilidades de texto comunes al cliente del extractor y al verificador.
 */

/** Colapsa todo bloque de espacios, tabulaciones y saltos de línea en un espacio. */
function normalizar_espacios(string $texto): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $texto));
}

/** Espacios normalizados y minúsculas, para comparar nombres sin distinguir mayúsculas. */
function normalizar_comparable(string $texto): string
{
    return mb_strtolower(normalizar_espacios($texto), 'UTF-8');
}
