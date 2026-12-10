<?php
declare(strict_types=1);

/*
 * VR-8 Descartes (design.md §4.5). Toda propuesta rechazada se guarda en
 * registro_descartes con regla, motivo, fuente_id, fragmento y lote_id.
 * Un mismo descarte (lote, regla, fuente, propuesta y fragmento) no se repite
 * si el lote se procesa otra vez.
 */

/** Tamaño máximo de texto_afirmacion y fragmento (columnas TEXT). */
const VR8_MAX_BYTES = 60000;

/** @return bool true si se insertó; false si ese descarte ya estaba registrado. */
function vr8_registrar_descarte(PDO $pdo, string $regla, string $motivo, ?int $fuente_id,
                                ?string $fragmento, ?string $lote_id, string $texto_afirmacion): bool
{
    ['texto_afirmacion' => $texto_afirmacion, 'fragmento' => $fragmento]
        = vr8_preparar_descarte($texto_afirmacion, $fragmento);

    $st = $pdo->prepare(
        'SELECT 1 FROM registro_descartes
          WHERE lote_id <=> ? AND regla <=> ? AND fuente_id <=> ?
            AND BINARY texto_afirmacion = ? AND fragmento <=> ?
          LIMIT 1'
    );
    $st->execute([$lote_id, $regla, $fuente_id, $texto_afirmacion, $fragmento]);
    if ($st->fetchColumn() !== false) {
        return false;
    }
    $pdo->prepare(
        'INSERT INTO registro_descartes (texto_afirmacion, motivo, regla, fuente_id, fragmento, lote_id)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$texto_afirmacion, $motivo, $regla, $fuente_id, $fragmento, $lote_id]);
    return true;
}

/**
 * Regla pura de VR-8 (E27): recorta el texto y el fragmento a VR8_MAX_BYTES
 * sin partir un carácter UTF-8. La búsqueda del duplicado queda en SQL porque
 * compara el fragmento con la intercalación de la columna.
 *
 * @return array{texto_afirmacion: string, fragmento: ?string}
 */
function vr8_preparar_descarte(string $texto_afirmacion, ?string $fragmento): array
{
    return [
        'texto_afirmacion' => mb_strcut($texto_afirmacion, 0, VR8_MAX_BYTES, 'UTF-8'),
        'fragmento'        => $fragmento === null ? null : mb_strcut($fragmento, 0, VR8_MAX_BYTES, 'UTF-8'),
    ];
}
