<?php
declare(strict_types=1);
require_once __DIR__ . '/reglas.php';

/*
 * Auditor de vacíos (design.md §4.2, enmienda E16). Código determinista:
 * no llama a ningún modelo. Una sola función, auditar_matriz(), que usan la
 * pantalla app/mapa.php, el endpoint app/api/auditoria.php y, por cli.php,
 * la herramienta ver_vacios del servidor MCP (E17).
 *
 * Solo lee: recibe el PDO de quien la llama, que puede ser el usuario de la
 * aplicación o preverix_ro.
 */

const AUDITOR_MAX_FUERA = 50;

/** Celdas de la matriz con su definición, sin evidencia. */
function auditor_leer_celdas(PDO $pdo): array
{
    return $pdo->query(
        'SELECT id, familia, nivel, aplica, prioridad, es_critica, consulta_es, consulta_en
           FROM celdas_matriz ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Audita la matriz con los datos reales de la base.
 *
 * Un cargo cuenta en la celda de su familia y nivel; con alguno nulo queda
 * fuera de la matriz. Cuentan las afirmaciones del cargo y las de sus vínculos
 * vigentes, solo con es_historico = 0.
 */
function auditar_matriz(PDO $pdo): array
{
    $celdas = auditor_leer_celdas($pdo);
    $cargos = $pdo->query(
        'SELECT id, codigo, titulo_original, familia, nivel, es_simulado FROM cargos ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);

    $afirmaciones = $pdo->query(
        "SELECT CASE WHEN a.entidad_tipo = 'cargo' THEN a.entidad_id ELSE v.cargo_id END AS cargo_id,
                a.estado_evidencia, a.estado_vigencia, a.es_historico, f.es_simulado AS fuente_simulada
           FROM afirmaciones a
           JOIN fuentes f ON f.id = a.fuente_id
           LEFT JOIN vinculos v ON a.entidad_tipo = 'vinculo' AND v.id = a.entidad_id
          WHERE a.es_historico = 0
            AND (a.entidad_tipo = 'cargo'
                 OR (a.entidad_tipo = 'vinculo' AND v.cargo_id IS NOT NULL AND v.es_historico = 0))"
    )->fetchAll(PDO::FETCH_ASSOC);

    $por_cargo = [];
    foreach ($afirmaciones as $a) {
        $por_cargo[(int) $a['cargo_id']][] = $a;
    }
    return auditor_armar_informe($celdas, $cargos, $por_cargo, false);
}

/**
 * Modo de simulación de solo lectura: lee solo la definición de las celdas y
 * les asigna un cargo y una afirmación sintéticos, confirmados y vigentes.
 * No lee cargos ni afirmaciones reales y no escribe nada.
 */
function auditar_simulacion_cobertura_total(PDO $pdo): array
{
    $celdas = auditor_leer_celdas($pdo);
    $cargos = [];
    $por_cargo = [];
    foreach ($celdas as $i => $c) {
        $id = -($i + 1);
        $cargos[] = ['id' => $id, 'codigo' => 'SIM-' . $c['id'], 'titulo_original' => 'Cargo sintético',
                     'familia' => $c['familia'], 'nivel' => $c['nivel'], 'es_simulado' => 1];
        $por_cargo[$id] = [['estado_evidencia' => 'confirmado_por_el_cliente', 'estado_vigencia' => 'vigente_con_evidencia',
                            'es_historico' => 0, 'fuente_simulada' => 1]];
    }
    return auditor_armar_informe($celdas, $cargos, $por_cargo, true);
}

/** Reúne por celda, aplica las reglas de reglas.php y arma el informe. */
function auditor_armar_informe(array $celdas, array $cargos, array $afirmaciones_por_cargo, bool $simulacion): array
{
    $por_celda = [];
    $fuera = [];
    foreach ($cargos as $cargo) {
        $propias = $afirmaciones_por_cargo[(int) $cargo['id']] ?? [];
        if ($cargo['familia'] === null || $cargo['nivel'] === null) {
            $fuera[] = [
                'cargo_id'        => (int) $cargo['id'],
                'codigo'          => $cargo['codigo'],
                'titulo_original' => $cargo['titulo_original'],
                'familia'         => $cargo['familia'],
                'nivel'           => $cargo['nivel'],
                'simulado'        => (int) $cargo['es_simulado'] === 1,
                'n_afirmaciones'  => count(array_filter($propias, 'auditor_cuenta')),
                'tarea_correctiva'=> auditor_tarea_fuera_de_matriz(),
            ];
            continue;
        }
        $clave = $cargo['familia'] . '|' . $cargo['nivel'];
        $por_celda[$clave]['cargos'][] = $cargo;
        foreach ($propias as $a) {
            $por_celda[$clave]['afirmaciones'][] = $a;
        }
    }

    $salida = [];
    $vacios = 0;
    foreach ($celdas as $c) {
        $grupo  = $por_celda[$c['familia'] . '|' . $c['nivel']] ?? [];
        $cargos_celda = $grupo['cargos'] ?? [];
        $afirm  = $grupo['afirmaciones'] ?? [];
        $estado = auditor_estado_celda(['aplica' => $c['aplica'], 'n_cargos' => count($cargos_celda)], $afirm);
        $vacio  = auditor_es_vacio($estado['estado']);
        $vacios += $vacio ? 1 : 0;

        $simulado = false;
        foreach ($cargos_celda as $cg) {
            $simulado = $simulado || (int) $cg['es_simulado'] === 1;
        }
        foreach ($afirm as $a) {
            $simulado = $simulado || (int) ($a['fuente_simulada'] ?? 0) === 1;
        }

        $salida[] = [
            'celda_id'         => (int) $c['id'],
            'familia'          => $c['familia'],
            'nivel'            => $c['nivel'],
            'prioridad'        => $c['prioridad'],
            'es_critica'       => (int) $c['es_critica'] === 1,
            'estado'           => $estado['estado'],
            'estado_etiqueta'  => AUDITOR_ESTADOS[$estado['estado']][0],
            'motivo'           => $estado['motivo'],
            'motivo_etiqueta'  => auditor_motivo_etiqueta($estado['motivo']),
            'es_vacio'         => $vacio,
            'n_cargos'         => count($cargos_celda),
            'n_afirmaciones'   => count(array_filter($afirm, 'auditor_cuenta')),
            'simulado'         => $simulado,
            'tarea_correctiva' => auditor_tarea($c, $estado['estado'], $estado['motivo']),
            'consultas'        => ['es' => $c['consulta_es'], 'en' => $c['consulta_en']],
        ];
    }

    $informe = [
        'operacion'          => 'auditar_matriz',
        'resultado'          => 'completo',
        'simulacion'         => $simulacion,
        'generado_en'        => (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d H:i:s'),
        'celdas_con_vacios'  => $vacios,
        'celdas'             => $salida,
        'fuera_de_la_matriz' => array_slice($fuera, 0, AUDITOR_MAX_FUERA),
        'fuera_recortado'    => count($fuera) > AUDITOR_MAX_FUERA,
        'resumen'            => auditor_resumen($vacios),
    ];

    // Barrera final: el informe nunca afirma cobertura total (§4.2).
    $texto = json_encode($informe, JSON_UNESCAPED_UNICODE);
    if ($texto === false || !auditor_texto_permitido($texto)) {
        throw new RuntimeException('El informe del auditor contiene una frase no permitida.');
    }
    return $informe;
}
