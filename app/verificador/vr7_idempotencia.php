<?php
declare(strict_types=1);

/*
 * VR-7 Idempotencia (design.md §4.5). Mismo sujeto, atributo, valor y fuente
 * no se inserta dos veces: se descarta con duplicada. Se compara contra todas
 * las versiones, también las históricas, para que un valor ya corregido no
 * vuelva a entrar. BINARY: la comparación es exacta.
 */

/** Envoltura (E27): lee las afirmaciones de esa fuente y entidad, todas las versiones, y aplica la regla. */
function vr7_ya_existe(PDO $pdo, int $fuente_id, string $entidad_tipo, int $entidad_id,
                       string $atributo, string $valor): bool
{
    $st = $pdo->prepare(
        'SELECT atributo, valor FROM afirmaciones
          WHERE fuente_id = ? AND entidad_tipo = ? AND entidad_id = ?'
    );
    $st->execute([$fuente_id, $entidad_tipo, $entidad_id]);
    return vr7_afirmacion_duplicada($st->fetchAll(PDO::FETCH_ASSOC), $atributo, $valor);
}

/**
 * Regla pura de VR-7 (E27): duplicada si alguna afirmación existente de la
 * misma fuente y entidad tiene el mismo atributo y el mismo valor, byte a
 * byte, como hacía la comparación BINARY.
 *
 * @param array<int, array{atributo: string, valor: string}> $existentes
 */
function vr7_afirmacion_duplicada(array $existentes, string $atributo, string $valor): bool
{
    foreach ($existentes as $fila) {
        if ((string) $fila['atributo'] === $atributo && (string) $fila['valor'] === $valor) {
            return true;
        }
    }
    return false;
}
