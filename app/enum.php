<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Valores permitidos de una columna ENUM, leídos del schema para no repetirlos en el código.
 */
function valores_enum(string $tabla, string $columna): array
{
    $consulta = db()->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $consulta->execute([$tabla, $columna]);
    $tipo = (string) $consulta->fetchColumn();
    preg_match_all("/'((?:[^']|'')*)'/", $tipo, $coincidencias);
    return array_map(static fn ($v) => str_replace("''", "'", $v), $coincidencias[1]);
}

/**
 * Etiqueta legible de un valor ENUM. Solo cambia lo que se muestra;
 * el valor que se envía y se guarda sigue siendo el del ENUM.
 * Los valores sin etiqueta propia se muestran con guiones bajos como espacios.
 * Un valor nulo (familia o nivel de un cargo sin clasificar, enmienda E8) se muestra como Sin clasificar.
 */
function etiqueta_enum(?string $valor): string
{
    if ($valor === null) {
        return 'Sin clasificar';
    }
    static $etiquetas = [
        'estandar'                      => 'Estándar',
        'pagina_web_imprimible'         => 'Página web imprimible',
        'usuario_tecnico_mantenimiento' => 'Usuario técnico de mantenimiento',
        'sugerido_por_preverix'         => 'Sugerido por PREVERIX',
        'historico'                     => 'Histórico',
        'esquema_invalido'              => 'Esquema inválido',
        'estado_invalido'               => 'Estado inválido',
        'instruccion_incrustada'        => 'Instrucción incrustada',
    ];
    if (isset($etiquetas[$valor])) {
        return $etiquetas[$valor];
    }
    $texto = str_replace('_', ' ', $valor);
    return mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
}
