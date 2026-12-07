<?php
declare(strict_types=1);

/*
 * VR-7 Idempotencia (design.md §4.5). Mismo sujeto, atributo, valor y fuente
 * no se inserta dos veces: se descarta con duplicada. Se compara contra todas
 * las versiones, también las históricas, para que un valor ya corregido no
 * vuelva a entrar. BINARY: la comparación es exacta.
 */

function vr7_ya_existe(PDO $pdo, int $fuente_id, string $entidad_tipo, int $entidad_id,
                       string $atributo, string $valor): bool
{
    $st = $pdo->prepare(
        'SELECT 1 FROM afirmaciones
          WHERE fuente_id = ? AND entidad_tipo = ? AND entidad_id = ?
            AND BINARY atributo = ? AND BINARY valor = ?
          LIMIT 1'
    );
    $st->execute([$fuente_id, $entidad_tipo, $entidad_id, $atributo, $valor]);
    return $st->fetchColumn() !== false;
}
