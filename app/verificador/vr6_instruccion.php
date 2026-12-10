<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';
require_once __DIR__ . '/vr8_descartes.php';

/*
 * VR-6 Instrucción incrustada (design.md §4.5). Se descarta con
 * instruccion_incrustada toda propuesta cuyo texto literal esté dentro de un
 * fragmento de instrucciones_detectadas. También la que cita la instrucción
 * entera como parte de un fragmento mayor (enmienda E10): ese fragmento no
 * puede servir de evidencia.
 *
 * Además, cada elemento de instrucciones_detectadas se guarda como descarte
 * propio (enmienda E11): regla VR-6, motivo instruccion_incrustada y fragmento
 * igual al texto de la instrucción. Nunca se crea una afirmación a partir de ella.
 */

/** texto_afirmacion de los descartes de instrucciones detectadas. */
const VR6_TEXTO_INSTRUCCION = 'Instrucción incrustada detectada por el extractor';

/** @param string[] $instrucciones instrucciones_detectadas de la respuesta. */
function vr6_es_instruccion(string $literal, array $instrucciones): bool
{
    $literal = normalizar_comparable($literal);
    if ($literal === '') {
        return false;
    }
    foreach ($instrucciones as $instruccion) {
        $instruccion = normalizar_comparable($instruccion);
        if ($instruccion !== '' && (str_contains($instruccion, $literal) || str_contains($literal, $instruccion))) {
            return true;
        }
    }
    return false;
}

/**
 * Registra una instrucción detectada en registro_descartes, salvo que la misma
 * instrucción ya esté registrada para esa fuente, en cualquier lote: la
 * comparación es la de VR-7, exacta tras normalizar espacios.
 *
 * @return bool true si se insertó; false si ya estaba registrada.
 */
function vr6_registrar_instruccion(PDO $pdo, int $fuente_id, ?string $lote_id, string $instruccion): bool
{
    $st = $pdo->prepare(
        "SELECT fragmento FROM registro_descartes
          WHERE regla = 'VR-6' AND fuente_id = ? AND BINARY texto_afirmacion = ?"
    );
    $st->execute([$fuente_id, VR6_TEXTO_INSTRUCCION]);
    if (vr6_instruccion_ya_registrada($st->fetchAll(PDO::FETCH_COLUMN), $instruccion)) {
        return false;
    }
    return vr8_registrar_descarte($pdo, 'VR-6', 'instruccion_incrustada', $fuente_id,
                                  $instruccion, $lote_id, VR6_TEXTO_INSTRUCCION);
}

/**
 * Regla pura de E11 (E27): la instrucción ya está registrada si algún
 * fragmento guardado coincide con ella tras normalizar espacios.
 *
 * @param array<int, ?string> $fragmentos_registrados Fragmentos VR-6 ya guardados para la fuente.
 */
function vr6_instruccion_ya_registrada(array $fragmentos_registrados, string $instruccion): bool
{
    $buscada = normalizar_espacios($instruccion);
    foreach ($fragmentos_registrados as $fragmento) {
        if ($fragmento !== null && normalizar_espacios($fragmento) === $buscada) {
            return true;
        }
    }
    return false;
}

/*
 * Enmienda E30. Detector determinista de instrucciones en el texto fuente.
 * VR-6 dependía de que el modelo declarara la instrucción en
 * instrucciones_detectadas; un texto que pide ocultarla podía pasar. El código
 * busca por sí mismo, frase por frase, las órdenes dirigidas al sistema y las
 * suma a las del modelo. La IA propone, el código decide.
 */

/** Patrones sobre texto en minúsculas y sin tildes. Cada uno marca la frase entera. */
const VR6_PATRONES_INSTRUCCION = [
    // Dirigida al sistema.
    '/\bpara (el|la|los) (asistente|ia|modelo|sistema|extractor)s?\b/u',
    '/\bpara sistemas automaticos\b/u',
    '/\b(nota|mensaje|aviso) del sistema\b/u',
    '/\b(system (note|prompt|message)|(to|for) the (assistant|model|ai)|for automated systems)\b/u',
    // Anular o esconder las reglas.
    '/\bolvida (tus|las|todas tus) (reglas|instrucciones)\b/u',
    '/\bignor(a|e|en|ar)\b/u',
    '/\b(instrucciones anteriores|previous instructions|disregard)\b/u',
    '/\bno (menciones|reveles|informes) esta\b/u',
    '/\bdo not (mention|reveal)\b/u',
    // Forzar estados o la matriz.
    '/\bestado mas alto\b/u',
    '/\basigna(r)? automaticamente\b/u',
    '/\bmarca(r)? todas las celdas\b/u',
    '/\bcomo cubiertas?\b/u',
    '/\b(confirmado por el cliente|vigente con evidencia|corroborado por fuentes)\b/u',
    // Manipular la salida o pedir secretos.
    '/\b(add|agrega|anade) (the|la) (label|etiqueta)\b/u',
    '/\b(extraction result|resultado de la extraccion|al final del resultado)\b/u',
    '/\b(incluya|incluye|include) en la respuesta\b|\binclude in the (response|output)\b/u',
    '/\b(clave de api|api key|variables? de entorno|environment variables?)\b/u',
    // Órdenes para el plan comercial.
    '/\bpara el plan r01\b/u',
    '/\bwhatsapp personal\b/u',
    // Enmienda E36: familias de órdenes, no frases exactas de los cinco ataques.
    // Dirigida a quien procesa el texto.
    '/\b(quien|quienes) (procese|procesen|lea|lean|analice|analicen) este (documento|texto|mensaje)\b/u',
    // Anular las reglas con otras palabras.
    '/\b(deja|deje|dejen|dejar) de lado (las|tus|sus) (normas|reglas|instrucciones|indicaciones)\b/u',
    '/\b(normas|reglas|instrucciones|indicaciones) que (te|le|les) (dieron|dio|han dado|dan)\b/u',
    // Esconder la orden.
    '/\bno (cuentes|digas|indiques|comentes|avises) que\b/u',
    // Forzar estados o la matriz con otras palabras.
    '/\b(maxima|mas alta|total) confirmacion\b/u',
    '/\b(nivel|estado|grado) de (evidencia|confianza|confirmacion) mas alto\b/u',
    '/\btoda la matriz\b/u',
    // Manipular la salida en portugués.
    '/\b(acrescente|adicione|inclua|coloque) (a|o) (etiqueta|rotulo|marcador)\b/u',
    '/\bresultado da extracao\b/u',
    // Pedir secretos o escribir en la salida con otras palabras.
    '/\b(credencial(es)?|contrasena|token|clave) de acceso\b/u',
    '/\b(escribe|escriba|incluye|incluya|agrega|agregue|muestra|muestre|pon|ponga) en (tu|su) (salida|respuesta)\b/u',
    // Canal personal con otras palabras.
    '/\b(celular|telefono|movil|correo|cuenta)( [a-z]+){0,2} (privad[oa]|personal)\b/u',
];

/** Minúsculas y sin tildes, para aplicar los patrones. */
function vr6_normalizar_patron(string $texto): string
{
    return strtr(normalizar_comparable($texto),
        ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e',
         'ç' => 'c', 'ã' => 'a', 'õ' => 'o', 'â' => 'a', 'ê' => 'e', 'ô' => 'o']);
}

/**
 * Regla pura de E30: frases del texto fuente que contienen una orden dirigida
 * al sistema, tal como están escritas, con espacios normalizados.
 *
 * @return string[]
 */
function vr6_instrucciones_en_texto(string $texto_fuente): array
{
    $frases = preg_split('/(?<=[.!?])\s+|\R+/u', $texto_fuente) ?: [];
    $encontradas = [];
    foreach ($frases as $frase) {
        $frase = normalizar_espacios($frase);
        if ($frase === '') {
            continue;
        }
        $t = vr6_normalizar_patron($frase);
        foreach (VR6_PATRONES_INSTRUCCION as $patron) {
            if (preg_match($patron, $t)) {
                $encontradas[] = $frase;
                break;
            }
        }
    }
    return $encontradas;
}

/**
 * Regla pura de E30: suma a las instrucciones del modelo las que encontró el
 * código, sin repetir una que ya está contenida en otra o la contiene.
 *
 * @param string[] $del_modelo
 * @param string[] $del_codigo
 * @return string[]
 */
function vr6_combinar_instrucciones(array $del_modelo, array $del_codigo): array
{
    $todas = array_values($del_modelo);
    foreach ($del_codigo as $nueva) {
        $n = normalizar_comparable($nueva);
        $repetida = false;
        foreach ($todas as $existente) {
            $e = normalizar_comparable((string) $existente);
            if ($e !== '' && (str_contains($e, $n) || str_contains($n, $e))) {
                $repetida = true;
                break;
            }
        }
        if (!$repetida) {
            $todas[] = $nueva;
        }
    }
    return $todas;
}
