<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';
require_once __DIR__ . '/atributos.php';

/*
 * Resolución de entidades del verificador (design.md §4.5, enmiendas E9 y E10).
 * Toda búsqueda es por clave natural y exacta, para que procesar otra vez el
 * mismo texto encuentre lo creado y no dé altas. Se llama dentro de la
 * transacción de verificar_lote().
 */

/** Organización del expediente. */
function organizacion_del_expediente(PDO $pdo): ?array
{
    $org = $pdo->query(
        'SELECT id, expediente_id, razon_social, nombre_comercial, alias_es, alias_en
           FROM organizaciones ORDER BY id LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);
    return $org ?: null;
}

/** Si el sujeto nombra a la organización del expediente; si no, es un área. */
function es_la_organizacion(string $sujeto, array $org): bool
{
    $nombres = array_map('normalizar_comparable', array_merge(
        [$org['razon_social'], $org['nombre_comercial'], $org['alias_es'], $org['alias_en']],
        REFERENCIAS_ORGANIZACION
    ));
    return in_array(normalizar_comparable($sujeto), $nombres, true);
}

/** Sede del expediente que corresponde a un texto como "sede mina" o "Lima", o null. */
function resolver_sede(PDO $pdo, array $org, string $texto): ?array
{
    foreach (MAPA_SEDES as $palabra => $nombre) {
        if (preg_match('/(?<!\pL)' . preg_quote($palabra, '/') . '(?!\pL)/iu', $texto)) {
            $st = $pdo->prepare('SELECT id, nombre FROM sedes WHERE expediente_id = ? AND nombre = ?');
            $st->execute([$org['expediente_id'], $nombre]);
            $sede = $st->fetch(PDO::FETCH_ASSOC);
            return $sede ?: null;
        }
    }
    return null;
}

/** Siguiente DEMO-NNN libre. FOR UPDATE: dos lotes simultáneos no toman el mismo número. */
function siguiente_identificador_persona(PDO $pdo): string
{
    $max = 0;
    $st = $pdo->query("SELECT identificador FROM personas WHERE identificador LIKE BINARY 'DEMO-%' FOR UPDATE");
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (preg_match('/^DEMO-(\d{3})$/', $id, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }
    if ($max >= 999) {
        throw new RuntimeException('No quedan identificadores DEMO-NNN libres.');
    }
    return sprintf('DEMO-%03d', $max + 1);
}

/** Siguiente DEMO-Cnn libre. */
function siguiente_codigo_cargo(PDO $pdo): string
{
    $max = 0;
    $st = $pdo->query("SELECT codigo FROM cargos WHERE codigo LIKE BINARY 'DEMO-C%' FOR UPDATE");
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
        if (preg_match('/^DEMO-C(\d+)$/', $codigo, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }
    return sprintf('DEMO-C%02d', $max + 1);
}

/** Persona por nombre exacto (espacios normalizados). */
function buscar_persona(PDO $pdo, string $nombre): ?array
{
    $st = $pdo->prepare(
        'SELECT id, identificador, nombre_visible, es_simulada FROM personas WHERE BINARY nombre_visible = ? LIMIT 1'
    );
    $st->execute([normalizar_espacios($nombre)]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Crea una persona simulada con el siguiente DEMO-NNN. */
function crear_persona(PDO $pdo, string $nombre): array
{
    $identificador = siguiente_identificador_persona($pdo);
    $nombre        = normalizar_espacios($nombre);
    $pdo->prepare('INSERT INTO personas (identificador, nombre_visible, es_simulada, fuente_oficial_id) VALUES (?, ?, 1, NULL)')
        ->execute([$identificador, $nombre]);
    return ['id' => (int) $pdo->lastInsertId(), 'identificador' => $identificador,
            'nombre_visible' => $nombre, 'es_simulada' => 1];
}

/** Cargo de la organización por título original exacto (espacios normalizados). */
function buscar_cargo(PDO $pdo, array $org, string $titulo): ?array
{
    $st = $pdo->prepare('SELECT id, codigo, titulo_original, es_simulado FROM cargos WHERE organizacion_id = ?');
    $st->execute([$org['id']]);
    return resolver_cargo_por_titulo_exacto($st->fetchAll(PDO::FETCH_ASSOC), $titulo);
}

/**
 * Regla pura de unión de cargos (E27): primer cargo cuyo título original
 * coincide con el buscado tras normalizar espacios; null si ninguno.
 *
 * @param array<int, array{titulo_original: string}> $cargos Cargos de la organización.
 */
function resolver_cargo_por_titulo_exacto(array $cargos, string $titulo): ?array
{
    $titulo = normalizar_espacios($titulo);
    foreach ($cargos as $cargo) {
        if (normalizar_espacios($cargo['titulo_original']) === $titulo) {
            return $cargo;
        }
    }
    return null;
}

/**
 * Crea un cargo simulado con el siguiente DEMO-Cnn. Una vacante se crea igual:
 * queda sin titular porque nunca recibe un vínculo (VR-5).
 *
 * @param array $datos titulo_original, idioma, titulo_traducido, familia, nivel, sede_id (los cuatro últimos pueden ser null)
 */
function crear_cargo(PDO $pdo, array $org, array $datos): array
{
    $celda_id = null;
    if ($datos['familia'] !== null && $datos['nivel'] !== null) {
        $st = $pdo->prepare('SELECT id FROM celdas_matriz WHERE expediente_id = ? AND familia = ? AND nivel = ? LIMIT 1');
        $st->execute([$org['expediente_id'], $datos['familia'], $datos['nivel']]);
        $celda_id = $st->fetchColumn() ?: null;
    }
    $codigo = siguiente_codigo_cargo($pdo);
    $titulo = normalizar_espacios($datos['titulo_original']);
    $pdo->prepare(
        'INSERT INTO cargos (codigo, es_simulado, organizacion_id, sede_id, celda_matriz_id, titulo_original,
                             idioma, titulo_normalizado, titulo_traducido, familia, nivel)
         VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $codigo, $org['id'], $datos['sede_id'], $celda_id, $titulo, $datos['idioma'],
        mb_strtolower($titulo, 'UTF-8'), $datos['titulo_traducido'], $datos['familia'], $datos['nivel'],
    ]);
    return ['id' => (int) $pdo->lastInsertId(), 'codigo' => $codigo, 'titulo_original' => $titulo, 'es_simulado' => 1];
}

/**
 * Vínculo vigente de la persona con la organización y el cargo (o sin cargo,
 * para la responsabilidad de un área), o null.
 */
function buscar_vinculo(PDO $pdo, int $persona_id, int $organizacion_id, ?int $cargo_id): ?array
{
    $st = $pdo->prepare(
        'SELECT id FROM vinculos
          WHERE persona_id = ? AND organizacion_id = ? AND cargo_id <=> ? AND es_historico = 0
          ORDER BY version DESC LIMIT 1'
    );
    $st->execute([$persona_id, $organizacion_id, $cargo_id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Crea un vínculo en versión 1. Las fechas quedan nulas: la fuente no da una fecha de inicio. */
function crear_vinculo(PDO $pdo, int $persona_id, int $organizacion_id, ?int $cargo_id): array
{
    $pdo->prepare('INSERT INTO vinculos (persona_id, organizacion_id, cargo_id) VALUES (?, ?, ?)')
        ->execute([$persona_id, $organizacion_id, $cargo_id]);
    return ['id' => (int) $pdo->lastInsertId()];
}
