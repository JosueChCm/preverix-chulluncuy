<?php
declare(strict_types=1);

/*
 * VR-1 Esquema (design.md §4.5). Si la respuesta del extractor no cumple
 * schemas/extractor.json se rechaza completa. El único reintento lo hace el
 * cliente (app/ia/extractor.php); el verificador no vuelve a llamar.
 */

const VR1_ESQUEMA = __DIR__ . '/../../schemas/extractor.json';

/** Lee schemas/extractor.json. */
function vr1_cargar_esquema(): array
{
    $json    = is_file(VR1_ESQUEMA) ? file_get_contents(VR1_ESQUEMA) : false;
    $esquema = $json === false ? null : json_decode($json, true);
    if (!is_array($esquema)) {
        throw new RuntimeException('No se pudo leer schemas/extractor.json.');
    }
    return $esquema;
}

/**
 * Regla pura de VR-1 sobre la respuesta completa (E27): null si cumple; si no,
 * la descripción del incumplimiento. Una respuesta que no fue JSON llega como null.
 */
function vr1_validar_respuesta(?array $datos, array $esquema): ?string
{
    return $datos === null ? 'la respuesta no es JSON válido' : vr1_validar_esquema($datos, $esquema);
}

/**
 * Comprueba un valor contra el subconjunto de esquema que usa extractor.json:
 * type, properties, required, items, enum y nullable.
 *
 * @return string|null Descripción del primer incumplimiento, o null si cumple.
 */
function vr1_validar_esquema(mixed $valor, array $esquema, string $ruta = 'raíz'): ?string
{
    if ($valor === null) {
        return !empty($esquema['nullable']) ? null : "$ruta no admite null";
    }
    switch ($esquema['type'] ?? null) {
        case 'object':
            if (!is_array($valor) || ($valor !== [] && array_is_list($valor))) {
                return "$ruta debe ser un objeto";
            }
            foreach ($esquema['required'] ?? [] as $campo) {
                if (!array_key_exists($campo, $valor)) {
                    return "$ruta no tiene el campo $campo";
                }
            }
            foreach ($esquema['properties'] ?? [] as $campo => $sub) {
                if (array_key_exists($campo, $valor)) {
                    $error = vr1_validar_esquema($valor[$campo], $sub, "$ruta.$campo");
                    if ($error !== null) {
                        return $error;
                    }
                }
            }
            return null;
        case 'array':
            if (!is_array($valor) || !array_is_list($valor)) {
                return "$ruta debe ser un arreglo";
            }
            foreach ($valor as $i => $elemento) {
                $error = vr1_validar_esquema($elemento, $esquema['items'] ?? [], "{$ruta}[$i]");
                if ($error !== null) {
                    return $error;
                }
            }
            return null;
        case 'string':
            if (!is_string($valor)) {
                return "$ruta debe ser una cadena";
            }
            if (isset($esquema['enum']) && !in_array($valor, $esquema['enum'], true)) {
                return "$ruta tiene un valor no admitido";
            }
            return null;
        case 'boolean':
            return is_bool($valor) ? null : "$ruta debe ser true o false";
        default:
            return "$ruta tiene un tipo de esquema no previsto";
    }
}
