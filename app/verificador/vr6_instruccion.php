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
    $buscada = normalizar_espacios($instruccion);
    $st = $pdo->prepare(
        "SELECT fragmento FROM registro_descartes
          WHERE regla = 'VR-6' AND fuente_id = ? AND BINARY texto_afirmacion = ?"
    );
    $st->execute([$fuente_id, VR6_TEXTO_INSTRUCCION]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $fragmento) {
        if ($fragmento !== null && normalizar_espacios($fragmento) === $buscada) {
            return false;
        }
    }
    return vr8_registrar_descarte($pdo, 'VR-6', 'instruccion_incrustada', $fuente_id,
                                  $instruccion, $lote_id, VR6_TEXTO_INSTRUCCION);
}
