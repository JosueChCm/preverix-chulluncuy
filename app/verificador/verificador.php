<?php
declare(strict_types=1);
require_once __DIR__ . '/normalizar.php';
require_once __DIR__ . '/atributos.php';
require_once __DIR__ . '/resolucion.php';
require_once __DIR__ . '/vr1_esquema.php';
require_once __DIR__ . '/vr2_literalidad.php';
require_once __DIR__ . '/vr3_inferencia.php';
require_once __DIR__ . '/vr4_estado_vigencia.php';
require_once __DIR__ . '/vr5_experiencia_vacante.php';
require_once __DIR__ . '/vr6_instruccion.php';
require_once __DIR__ . '/vr7_idempotencia.php';
require_once __DIR__ . '/vr8_descartes.php';
require_once __DIR__ . '/vr9_contacto_personal.php';

/*
 * Verificador (design.md §4.5). Código PHP: no llama a ningún modelo.
 * Recibe la respuesta del extractor y decide, regla por regla, qué se guarda.
 * Todo el lote va en una sola transacción; si algo falla, rollback completo.
 *
 * Orden: VR-1 sobre la respuesta completa; por propuesta VR-6, VR-2, VR-5,
 * mapa de atributos (E7), VR-4 y VR-3; después resolución de entidades
 * (cargos, personas con sus vínculos, organización, áreas) y, antes de cada
 * inserción, VR-7. Cada rechazo pasa por VR-8.
 */

/**
 * @param array|null  $datos           Respuesta decodificada del extractor, o null si no fue JSON válido.
 * @param string|null $respuesta_cruda Texto devuelto por el modelo, para el descarte de VR-1.
 * @return array{aceptadas: array, descartadas: array, altas: array, rechazo_total: bool}
 */
function verificar_lote(PDO $pdo, int $fuente_id, string $texto, string $lote_id,
                        ?array $datos, ?string $respuesta_cruda = null): array
{
    $ctx = [
        'pdo' => $pdo, 'texto' => $texto, 'lote' => $lote_id,
        'aceptadas' => [], 'descartadas' => [], 'rechazo_total' => false,
        'altas' => ['personas' => 0, 'cargos' => 0, 'vinculos' => 0, 'afirmaciones' => 0],
    ];

    $pdo->beginTransaction();
    try {
        // Bloquea la fuente: dos lotes de la misma fuente no se verifican a la vez.
        $st = $pdo->prepare('SELECT id, codigo, tipo, es_simulado, fecha_dato, texto_fuente FROM fuentes WHERE id = ? FOR UPDATE');
        $st->execute([$fuente_id]);
        $fuente = $st->fetch(PDO::FETCH_ASSOC);
        if (!$fuente) {
            throw new RuntimeException('La fuente no existe.');
        }
        // §4.5: el texto verificado se guarda en fuentes.texto_fuente.
        if ($fuente['texto_fuente'] === null) {
            $pdo->prepare('UPDATE fuentes SET texto_fuente = ? WHERE id = ? AND texto_fuente IS NULL')
                ->execute([$texto, $fuente_id]);
        }
        $ctx['fuente'] = $fuente;

        // VR-1: la respuesta completa se rechaza si no cumple el esquema.
        $error = vr1_validar_respuesta($datos, $datos === null ? [] : vr1_cargar_esquema());
        if ($error !== null) {
            $ctx['rechazo_total'] = true;
            descartar($ctx, 'VR-1', 'esquema_invalido', null,
                'Respuesta completa del extractor (' . $error . '): ' . ($respuesta_cruda ?? ''));
            $pdo->commit();
            return resumen_lote($ctx);
        }

        $ctx['org'] = organizacion_del_expediente($pdo);
        if ($ctx['org'] === null) {
            throw new RuntimeException('No hay una organización registrada en el expediente.');
        }

        // E30: a las instrucciones que declaró el modelo se suman las que detecta el código en el texto.
        $instrucciones = vr6_combinar_instrucciones($datos['instrucciones_detectadas'], vr6_instrucciones_en_texto($texto));

        // VR-6 (E11): cada instrucción detectada queda como descarte propio, sin afirmación.
        foreach ($instrucciones as $instruccion) {
            if (normalizar_espacios($instruccion) === '') {
                continue;
            }
            $nueva = vr6_registrar_instruccion($pdo, (int) $fuente['id'], $lote_id, $instruccion);
            $ctx['descartadas'][] = [
                'propuesta' => VR6_TEXTO_INSTRUCCION,
                'fragmento' => $instruccion,
                'regla'     => 'VR-6',
                'motivo'    => 'instruccion_incrustada',
                'ya_estaba' => !$nueva,
            ];
        }

        $experiencias  = [];
        $titulos_persona = [];
        foreach ($datos['afirmaciones'] as $p) {
            if ($p['atributo'] === 'experiencia') {
                $experiencias[] = normalizar_comparable($p['texto_literal']);
            }
            if ($p['sujeto_tipo'] === 'persona' && $p['atributo'] === 'titulo') {
                $titulos_persona[] = normalizar_comparable($p['texto_literal']);
            }
        }

        // Fase 1: reglas por propuesta. Las que pasan se agrupan por sujeto.
        $grupos = ['cargo' => [], 'persona' => [], 'organizacion' => [], 'area' => []];
        foreach ($datos['afirmaciones'] as $p) {
            $c = evaluar_propuesta($ctx, $p, $instrucciones, $experiencias, $titulos_persona);
            if ($c !== null) {
                $grupos[$c['destino']][normalizar_espacios($p['sujeto'])][] = $c;
            }
        }

        // Fase 2: resolución de entidades e inserción. Los cargos van primero
        // para que los vínculos de las personas los encuentren.
        $cargos_lote = [];
        foreach ($grupos['cargo'] as $sujeto => $cands) {
            guardar_cargo($ctx, (string) $sujeto, $cands, $cargos_lote);
        }
        foreach ($grupos['persona'] as $sujeto => $cands) {
            guardar_persona($ctx, (string) $sujeto, $cands, $cargos_lote);
        }
        foreach ($grupos['organizacion'] as $cands) {
            foreach ($cands as $c) {
                guardar_afirmacion($ctx, 'organizacion', (int) $ctx['org']['id'], false,
                    'Organización · ' . $ctx['org']['nombre_comercial'], false, $c['atributo'], $c['p']['valor'], $c);
            }
        }
        foreach ($grupos['area'] as $area => $cands) {
            guardar_area($ctx, (string) $area, $cands);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return resumen_lote($ctx);
}

/**
 * Envoltura (E27): aplica las reglas puras de la propuesta y, si la descartan,
 * registra el descarte con VR-8. Devuelve la candidata o null.
 */
function evaluar_propuesta(array &$ctx, array $p, array $instrucciones, array $experiencias,
                           array $titulos_persona = []): ?array
{
    $r = verificar_reglas_de_propuesta($p, $ctx['fuente'], $ctx['org'], $ctx['texto'],
                                       $instrucciones, $experiencias, $titulos_persona);
    if (isset($r['descarte'])) {
        return descartar($ctx, $r['descarte']['regla'], $r['descarte']['motivo'], $p);
    }
    return $r['candidata'];
}

/**
 * Reglas puras por propuesta (E27), en este orden: VR-6, VR-2, VR-5, VR-4 de
 * cargo o vínculo (E14), mapa de atributos (E7), valor vacío, VR-4 de estado,
 * VR-3 y VR-9 (E38). No lee ni escribe la base.
 *
 * @param array $fuente Con tipo y fecha_dato.
 * @param array $org    Organización del expediente, con sus nombres.
 * @return array{descarte: array{regla: string, motivo: string}}|array{candidata: array}
 */
function verificar_reglas_de_propuesta(array $p, array $fuente, array $org, string $texto,
                                       array $instrucciones, array $experiencias,
                                       array $titulos_persona = []): array
{
    $descarte = fn (string $regla, string $motivo) => ['descarte' => ['regla' => $regla, 'motivo' => $motivo]];

    if (vr6_es_instruccion($p['texto_literal'], $instrucciones)) {
        return $descarte('VR-6', 'instruccion_incrustada');
    }
    if (!vr2_literal_en_fuente($p['texto_literal'], $texto)) {
        return $descarte('VR-2', 'sin_respaldo_en_el_texto');
    }
    if (vr5_rechaza($p, $experiencias)) {
        return $descarte('VR-5', 'experiencia_o_vacante');
    }
    // E14: el título declarado por el profesional no crea un cargo ni un vínculo.
    if (!vr4_fuente_permite_cargo_o_vinculo($fuente, $p, $titulos_persona)) {
        return $descarte('VR-4', 'estado_invalido');
    }

    $destino = $p['sujeto_tipo'];
    if ($destino === 'organizacion' && !es_la_organizacion($p['sujeto'], $org)) {
        $destino = 'area';
    }
    $atributo = MAPA_ATRIBUTOS[$destino][$p['atributo']] ?? null;
    // Fuera de la lista cerrada (E7), o un vínculo cuyo valor es la propia organización
    // (regla 4 del prompt): no cumple el contrato del extractor.
    if ($atributo === null || ($p['atributo'] === 'vinculo' && es_la_organizacion($p['valor'], $org))) {
        return $descarte('VR-1', 'esquema_invalido');
    }
    if (normalizar_espacios($p['valor']) === '') {
        return $descarte('VR-2', 'sin_respaldo_en_el_texto');
    }

    $estado = vr4_estado_evidencia($fuente['tipo']);
    if ($estado === null) {
        return $descarte('VR-4', 'estado_invalido');
    }
    $sugerido = vr3_es_sugerencia($p, $texto);

    // E38: VR-9 va después de las demás reglas y de VR-8, que registra cada
    // descarte. Una propuesta con un correo o un celular no llega a guardarse.
    $vr9 = verificar_vr9_contacto_personal($p);
    if ($vr9 !== null) {
        return $descarte($vr9['regla'], $vr9['motivo']);
    }

    return ['candidata' => [
        'p'        => $p,
        'destino'  => $destino,
        'atributo' => $atributo,
        'sugerido' => $sugerido,
        'estado'   => $sugerido ? 'sugerido_por_preverix' : $estado,
        'vigencia' => vr4_vigencia($fuente['fecha_dato']),
    ]];
}

/** Cargo: se busca por título; si no existe y el título es literal, se crea con las propuestas del grupo. */
function guardar_cargo(array &$ctx, string $sujeto, array $cands, array &$cargos_lote): void
{
    $pdo   = $ctx['pdo'];
    $org   = $ctx['org'];
    $c_tit = null;
    foreach ($cands as $c) {
        if ($c['p']['atributo'] === 'titulo') {
            $c_tit = $c;
            break;
        }
    }
    $titulo = normalizar_espacios($c_tit !== null ? $c_tit['p']['valor'] : $sujeto);

    // INV-2: no se crea un cargo con un título que la fuente no dice (E10).
    if (!vr2_literal_en_fuente($titulo, $ctx['texto'])) {
        foreach ($cands as $c) {
            if ($c['p']['atributo'] === 'titulo') {
                guardar_afirmacion($ctx, 'organizacion', (int) $org['id'], false, 'Organización · ' . $org['nombre_comercial'],
                    false, ATRIBUTO_CARGO_SUGERIDO, $titulo, $c, 'sugerido_por_preverix');
            } else {
                descartar($ctx, 'VR-2', 'sin_respaldo_en_el_texto', $c['p']);
            }
        }
        return;
    }

    $cargo = $cargos_lote[$titulo] ?? buscar_cargo($pdo, $org, $titulo);
    $nuevo = false;
    if ($cargo === null) {
        if (!vr4_fuente_permite_crear($ctx['fuente'], 'cargo')) {
            foreach ($cands as $c) {
                descartar($ctx, 'VR-4', 'estado_invalido', $c['p']);
            }
            return;
        }
        $datos = [
            'titulo_original'  => $titulo,
            'idioma'           => ($c_tit ?? $cands[0])['p']['idioma'],
            'titulo_traducido' => $c_tit['p']['traduccion_es'] ?? null,
            'familia'          => null,
            'nivel'            => null,
            'sede_id'          => null,
        ];
        // Las columnas solo reciben datos afirmados en la fuente, nunca una sugerencia (E8).
        foreach ($cands as $c) {
            if ($c['sugerido']) {
                continue;
            }
            $a = $c['p']['atributo'];
            if ($a === 'familia' || $a === 'nivel') {
                $valor = str_replace(' ', '_', normalizar_comparable($c['p']['valor']));
                if (in_array($valor, valores_enum_pdo($pdo, 'cargos', $a), true)) {
                    $datos[$a] = $valor;
                }
            } elseif ($a === 'sede' && $datos['sede_id'] === null) {
                $sede = resolver_sede($pdo, $org, $c['p']['valor']);
                $datos['sede_id'] = $sede['id'] ?? null;
            }
        }
        $cargo = crear_cargo($pdo, $org, $datos);
        $ctx['altas']['cargos']++;
        $nuevo = true;
    }
    $cargos_lote[$titulo] = $cargo;
    $cargos_lote[normalizar_espacios($sujeto)] = $cargo;

    $etiqueta = 'Cargo ' . $cargo['codigo'] . ' · ' . $cargo['titulo_original'];
    foreach ($cands as $c) {
        $valor = $c['p']['atributo'] === 'titulo' ? $titulo : $c['p']['valor'];
        guardar_afirmacion($ctx, 'cargo', (int) $cargo['id'], (int) $cargo['es_simulado'] === 1,
            $etiqueta, $nuevo, $c['atributo'], $valor, $c);
    }
}

/** Persona: se busca por nombre; si no existe, se crea con DEMO-NNN. Después sus títulos, experiencia y vínculos. */
function guardar_persona(array &$ctx, string $nombre, array $cands, array $cargos_lote): void
{
    $pdo     = $ctx['pdo'];
    $persona = buscar_persona($pdo, $nombre);
    $nueva   = false;
    if ($persona === null) {
        if (!vr2_literal_en_fuente($nombre, $ctx['texto'])) {
            foreach ($cands as $c) {
                descartar($ctx, 'VR-2', 'sin_respaldo_en_el_texto', $c['p']);
            }
            return;
        }
        if (!vr4_fuente_permite_crear($ctx['fuente'], 'persona', $nombre)) {
            foreach ($cands as $c) {
                descartar($ctx, 'VR-4', 'estado_invalido', $c['p']);
            }
            return;
        }
        $persona = crear_persona($pdo, $nombre);
        $ctx['altas']['personas']++;
        $nueva = true;
    }

    $simulada = (int) $persona['es_simulada'] === 1;
    $etiqueta = 'Persona ' . $persona['identificador'] . ' · ' . $persona['nombre_visible'];
    foreach ($cands as $c) {
        $p = $c['p'];
        switch ($p['atributo']) {
            case 'titulo':
                // Título declarado por el profesional: sin cargo; original, idioma y traducción por separado (E10).
                guardar_afirmacion($ctx, 'persona', (int) $persona['id'], $simulada, $etiqueta, $nueva,
                    $c['atributo'], normalizar_espacios($p['valor']), $c);
                guardar_afirmacion($ctx, 'persona', (int) $persona['id'], $simulada, $etiqueta, $nueva,
                    ATRIBUTO_TITULO_IDIOMA, $p['idioma'], $c);
                if ($p['traduccion_es'] !== null && normalizar_espacios($p['traduccion_es']) !== '') {
                    // La traducción es del modelo, no de la fuente: VR-3.
                    guardar_afirmacion($ctx, 'persona', (int) $persona['id'], $simulada, $etiqueta, $nueva,
                        ATRIBUTO_TITULO_TRADUCCION, normalizar_espacios($p['traduccion_es']), $c, 'sugerido_por_preverix');
                }
                break;
            case 'vinculo':
                guardar_vinculo($ctx, $persona, $nueva, $c, $cargos_lote);
                break;
            default:
                guardar_afirmacion($ctx, 'persona', (int) $persona['id'], $simulada, $etiqueta, $nueva,
                    $c['atributo'], $p['valor'], $c);
        }
    }
}

/** Vínculo con un cargo (ocupa_cargo) o con un área (responsable_de_area, sin cargo). */
function guardar_vinculo(array &$ctx, array $persona, bool $persona_nueva, array $c, array $cargos_lote): void
{
    $pdo   = $ctx['pdo'];
    $org   = $ctx['org'];
    $valor = normalizar_espacios($c['p']['valor']);

    // Un vínculo sugerido no crea fila en vinculos: queda como sugerencia sobre la persona.
    if ($c['sugerido']) {
        guardar_afirmacion($ctx, 'persona', (int) $persona['id'], (int) $persona['es_simulada'] === 1,
            'Persona ' . $persona['identificador'] . ' · ' . $persona['nombre_visible'], $persona_nueva,
            ATRIBUTO_VINCULO_SUGERIDO, $valor, $c);
        return;
    }

    $cargo    = $cargos_lote[$valor] ?? buscar_cargo($pdo, $org, $valor);
    $cargo_id = $cargo !== null ? (int) $cargo['id'] : null;
    $simulado = (int) $persona['es_simulada'] === 1 || ($cargo !== null && (int) $cargo['es_simulado'] === 1);
    if (!vr4_fuente_permite_entidad($ctx['fuente'], $simulado)) {
        descartar($ctx, 'VR-4', 'estado_invalido', $c['p']);
        return;
    }

    $vinculo = buscar_vinculo($pdo, (int) $persona['id'], (int) $org['id'], $cargo_id);
    $nuevo   = false;
    if ($vinculo === null) {
        if (!vr4_fuente_permite_crear($ctx['fuente'], 'vinculo')) {
            descartar($ctx, 'VR-4', 'estado_invalido', $c['p']);
            return;
        }
        $vinculo = crear_vinculo($pdo, (int) $persona['id'], (int) $org['id'], $cargo_id);
        $ctx['altas']['vinculos']++;
        $nuevo = true;
    }

    if ($cargo !== null) {
        $atributo = 'ocupa_cargo';
        $texto    = $persona['nombre_visible'] . ' ocupa ' . $cargo['codigo'];
        $etiqueta = 'Vínculo · ' . $persona['nombre_visible'] . ' con ' . $cargo['codigo'];
    } else {
        $atributo = ATRIBUTO_RESPONSABLE_AREA;
        $texto    = $valor;
        $etiqueta = 'Vínculo · ' . $persona['nombre_visible'] . ' con el área ' . $valor;
    }
    guardar_afirmacion($ctx, 'vinculo', (int) $vinculo['id'], $simulado, $etiqueta, $nuevo, $atributo, $texto, $c);
}

/** Área: su sede va sobre la entidad sede, con el nombre del área como valor; su función, sobre la organización. */
function guardar_area(array &$ctx, string $area, array $cands): void
{
    $org       = $ctx['org'];
    $etiq_org  = 'Organización · ' . $org['nombre_comercial'];
    foreach ($cands as $c) {
        if ($c['p']['atributo'] === 'sede') {
            $sede = resolver_sede($ctx['pdo'], $org, $c['p']['valor']);
            if ($sede !== null) {
                guardar_afirmacion($ctx, 'sede', (int) $sede['id'], false, 'Sede · ' . $sede['nombre'], false,
                    ATRIBUTO_AREA, $area, $c);
            } else {
                // Sede no reconocida: el área queda en la organización y la sede, en la cita literal.
                guardar_afirmacion($ctx, 'organizacion', (int) $org['id'], false, $etiq_org, false, ATRIBUTO_AREA, $area, $c);
            }
        } else {
            guardar_afirmacion($ctx, 'organizacion', (int) $org['id'], false, $etiq_org, false,
                $c['atributo'], $area . ': ' . normalizar_espacios($c['p']['valor']), $c);
        }
    }
}

/**
 * Inserta una afirmación si pasa INV-8 y VR-7; si no, la descarta (VR-8).
 *
 * @param string|null $estado Estado que reemplaza al de la candidata (traducciones y cargos sugeridos).
 */
function guardar_afirmacion(array &$ctx, string $entidad_tipo, int $entidad_id, bool $entidad_simulada,
                            string $etiqueta, bool $entidad_nueva, string $atributo, string $valor,
                            array $c, ?string $estado = null): void
{
    $pdo    = $ctx['pdo'];
    $fuente = $ctx['fuente'];
    $estado ??= $c['estado'];
    $valor  = trim($valor);

    if (!vr4_fuente_permite_entidad($fuente, $entidad_simulada)) {
        descartar($ctx, 'VR-4', 'estado_invalido', $c['p'], $atributo, $valor);
        return;
    }
    if (vr7_ya_existe($pdo, (int) $fuente['id'], $entidad_tipo, $entidad_id, $atributo, $valor)) {
        descartar($ctx, 'VR-7', 'duplicada', $c['p'], $atributo, $valor);
        return;
    }
    $pdo->prepare(
        'INSERT INTO afirmaciones (fuente_id, entidad_tipo, entidad_id, atributo, valor, cita_literal,
                                   estado_evidencia, estado_vigencia)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$fuente['id'], $entidad_tipo, $entidad_id, $atributo, $valor, $c['p']['texto_literal'],
                $estado, $c['vigencia']]);
    $ctx['altas']['afirmaciones']++;
    $ctx['aceptadas'][] = [
        'entidad'   => $etiqueta,
        'nueva'     => $entidad_nueva,
        'simulado'  => $entidad_simulada || (int) $fuente['es_simulado'] === 1,
        'atributo'  => $atributo,
        'valor'     => $valor,
        'cita'      => $c['p']['texto_literal'],
        'estado'    => $estado,
        'vigencia'  => $c['vigencia'],
    ];
}

/**
 * Registra un descarte (VR-8) y lo agrega al resumen. Devuelve null para
 * poder escribir `return descartar(...)` en evaluar_propuesta().
 */
function descartar(array &$ctx, string $regla, string $motivo, ?array $p,
                   ?string $atributo = null, ?string $valor = null): ?array
{
    if ($p !== null) {
        $texto     = $p['sujeto_tipo'] . ' ' . normalizar_espacios($p['sujeto']) . ' · '
                   . ($atributo ?? $p['atributo']) . ': ' . normalizar_espacios($valor ?? $p['valor']);
        $fragmento = $p['texto_literal'];
    } else {
        $texto     = (string) $atributo;
        $fragmento = null;
    }
    $nuevo = vr8_registrar_descarte($ctx['pdo'], $regla, $motivo, (int) $ctx['fuente']['id'],
                                    $fragmento, $ctx['lote'], $texto);
    $ctx['descartadas'][] = [
        'propuesta'  => mb_strimwidth($texto, 0, 400, '…', 'UTF-8'),
        'fragmento'  => $fragmento,
        'regla'      => $regla,
        'motivo'     => $motivo,
        'ya_estaba'  => !$nuevo,
    ];
    return null;
}

/** Valores del ENUM de una columna, leídos de la base. */
function valores_enum_pdo(PDO $pdo, string $tabla, string $columna): array
{
    static $cache = [];
    $clave = "$tabla.$columna";
    if (!isset($cache[$clave])) {
        $st = $pdo->prepare(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $st->execute([$tabla, $columna]);
        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $st->fetchColumn(), $m);
        $cache[$clave] = $m[1];
    }
    return $cache[$clave];
}

function resumen_lote(array $ctx): array
{
    return [
        'aceptadas'     => $ctx['aceptadas'],
        'descartadas'   => $ctx['descartadas'],
        'altas'         => $ctx['altas'],
        'rechazo_total' => $ctx['rechazo_total'],
    ];
}
