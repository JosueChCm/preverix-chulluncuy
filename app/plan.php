<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/plan/validador.php';

/*
 * Importar plan R01 (P-06, enmiendas E19 y E20). La persona pega el JSON que
 * propuso el agente estratega en el chat de VS Code. Validar solo lee, con una
 * conexión de solo lectura. Aceptar plan, con token CSRF, vuelve a validar y
 * guarda los pasos como acciones pendientes. No escribe afirmaciones ni cambia
 * estados de evidencia.
 */

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$texto    = '';
$errores  = null;
$plan     = null;
$aceptado = null;
$fallo    = null;

/** Guarda el plan y sus pasos como acciones pendientes. Devuelve [id del plan, era nuevo]. */
function aceptar_plan_r01(PDO $pdo, array $plan): array
{
    $huella = hash('sha256', json_encode($plan, JSON_UNESCAPED_UNICODE));
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id FROM planes_r01 WHERE huella = ? FOR UPDATE');
        $st->execute([$huella]);
        $existente = $st->fetchColumn();
        if ($existente !== false) {
            $pdo->rollBack();
            return [(int) $existente, false];
        }
        // Un solo expediente: las acciones apuntan a su primera versión, como las del seed.
        $expediente = (int) $pdo->query('SELECT MIN(id) FROM expedientes')->fetchColumn();
        $pdo->prepare('INSERT INTO planes_r01 (expediente_id, prompt_version, huella, json_plan) VALUES (?, ?, ?, ?)')
            ->execute([$expediente, PLAN_PROMPT_VERSION, $huella, json_encode($plan, JSON_UNESCAPED_UNICODE)]);
        $plan_id = (int) $pdo->lastInsertId();

        $cargo = $pdo->prepare('SELECT id FROM cargos WHERE BINARY codigo = ?');
        $accion = $pdo->prepare(
            'INSERT INTO acciones (expediente_id, tipo, responsable, fecha, canal, estado, fuente_id, resultado,
                                   plan_id, paso, descripcion, cargo_id, pertinencia, confianza,
                                   es_verificacion, afirmaciones_citadas, es_simulado)
             VALUES (?, ?, ?, ?, ?, \'pendiente\', NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d');
        foreach ($plan['plan_r01'] as $p) {
            $cargo->execute([trim($p['cargo_o_canal'])]);
            $cargo_id = $cargo->fetchColumn();
            $accion->execute([
                $expediente,
                plan_hito_del_paso($p) ?? 'plan_r01',
                'Responsable comercial',
                $hoy,
                mb_substr(trim($p['cargo_o_canal']), 0, 255),
                $plan_id,
                $p['paso'],
                $p['accion'],
                $cargo_id === false ? null : (int) $cargo_id,
                $p['pertinencia'],
                $p['confianza'],
                $p['es_verificacion'] ? 1 : 0,
                implode(', ', $p['afirmaciones_citadas']),
                $p['simulado'] ? 1 : 0,
            ]);
        }
        $pdo->commit();
        return [$plan_id, true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $texto = (string) ($_POST['plan_json'] ?? '');
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $fallo = 'La sesión expiró. Vuelve a intentarlo.';
    } elseif (strlen($texto) > 200000) {
        $fallo = 'El texto es demasiado largo para un plan de 5 a 8 pasos.';
    } else {
        try {
            // Validar siempre, también al aceptar: no se confía en lo validado antes.
            $errores = validar_plan_r01($texto, db_solo_lectura());
            [$plan] = plan_decodificar($texto);
            if (($_POST['accion'] ?? '') === 'aceptar' && plan_es_aceptable($errores)) {
                [$id, $nuevo] = aceptar_plan_r01(db(), $plan);
                $aceptado = ['id' => $id, 'nuevo' => $nuevo, 'pasos' => count($plan['plan_r01'])];
            }
        } catch (Throwable $e) {
            error_log('PREVERIX plan: ' . $e->getMessage());
            $fallo = 'No se pudo procesar el plan.';
            $errores = null;
        }
    }
}

$valido = $errores !== null && plan_es_aceptable($errores);
$bloqueantes = array_filter($errores ?? [], fn ($e) => $e['bloquea']);
$avisos      = array_filter($errores ?? [], fn ($e) => !$e['bloquea']);

layout_inicio('Importar plan R01', 'plan', '', [
    'sub'   => 'importar',
    'ayuda' => 'Pega el plan que propuso el agente estratega en el chat de VS Code. El código lo valida y solo se guarda si pulsas Aceptar plan.',
]);
?>
<?php if ($fallo !== null): ?>
    <?= mensaje_error($fallo) ?>
<?php endif; ?>
<?php if ($aceptado !== null): ?>
    <p class="exito" role="status">
        <?php if ($aceptado['nuevo']): ?>
            Plan aceptado con el número <?= e((string) $aceptado['id']) ?>: se guardaron <?= e((string) $aceptado['pasos']) ?> acciones con estado pendiente. No se cambió ninguna afirmación.
        <?php else: ?>
            Este plan ya estaba aceptado con el número <?= e((string) $aceptado['id']) ?>. No se guardó nada nuevo.
        <?php endif; ?>
    </p>
<?php endif; ?>

<form class="tarjeta formulario" method="post" action="plan.php" novalidate>
    <h2>Plan propuesto por el agente</h2>
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="accion" value="validar">
    <label for="plan_json">JSON del plan <span class="obligatorio">*</span></label>
    <textarea id="plan_json" name="plan_json" rows="14" required spellcheck="false" class="texto-codigo"><?= e($texto) ?></textarea>
    <small class="nota">Un único bloque JSON con plan_r01, vacios_que_limitan_el_plan y advertencia. Puede venir con o sin las marcas de bloque de código.</small>
    <div class="acciones"><button type="submit">Validar</button></div>
</form>

<?php if ($errores !== null && !$valido): ?>
    <section class="tarjeta" aria-labelledby="titulo-errores">
        <h2 id="titulo-errores">Errores por regla (<?= e((string) count($bloqueantes)) ?>)</h2>
        <p class="nota">El plan no se puede aceptar hasta corregir estos errores. Pide al agente una versión corregida y vuelve a pegarla.</p>
        <?php
        $por_regla = [];
        foreach ($bloqueantes as $err) {
            $por_regla[$err['regla']][] = $err;
        }
        ksort($por_regla);
        ?>
        <ul class="lista-errores">
            <?php foreach ($por_regla as $regla => $lista): ?>
                <li>
                    <strong>Regla <?= e($regla) ?>. <?= e(PLAN_REGLAS[$regla]) ?></strong>
                    <ul>
                        <?php foreach ($lista as $err): ?>
                            <li><?= $err['paso'] !== null ? 'Paso ' . e((string) $err['paso']) . ': ' : '' ?><?= e($err['mensaje']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if ($valido && $plan !== null): ?>
    <section class="tarjeta" aria-labelledby="titulo-plan">
        <h2 id="titulo-plan">Plan R01 validado <span class="estado tono-violeta estado-sugerencia">Sugerencia</span></h2>
        <p class="nota">Pertinencia y confianza van en columnas separadas. La confianza sale del estado de evidencia de lo citado.</p>
        <table class="tabla-fichas">
            <thead>
            <tr><th>Paso</th><th>Acción</th><th>Cargo o canal</th><th>Pertinencia</th><th>Confianza</th><th>Afirmaciones citadas</th><th>Tipo</th></tr>
            </thead>
            <tbody>
            <?php foreach ($plan['plan_r01'] as $p): ?>
                <tr class="<?= $p['es_verificacion'] ? 'fila-sugerencia' : '' ?>">
                    <td data-label="Paso"><?= e((string) $p['paso']) ?></td>
                    <td data-label="Acción"><?= e($p['accion']) ?></td>
                    <td data-label="Cargo o canal"><?= e($p['cargo_o_canal']) ?><?= etiqueta_simulado($p['simulado']) ?></td>
                    <td data-label="Pertinencia"><?= e(ucfirst($p['pertinencia'])) ?></td>
                    <td data-label="Confianza"><?= e(ucfirst($p['confianza'])) ?></td>
                    <td data-label="Afirmaciones citadas"><?= $p['afirmaciones_citadas'] === [] ? '<span class="vacio">Sin respaldo</span>' : e(implode(', ', $p['afirmaciones_citadas'])) ?></td>
                    <td data-label="Tipo"><?= $p['es_verificacion'] ? 'Verificación' : 'Acción' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h3>Vacíos que limitan el plan</h3>
        <?php $vacios = array_merge($plan['vacios_que_limitan_el_plan'], array_map(fn ($a) => $a['mensaje'], $avisos)); ?>
        <?php if ($vacios === []): ?>
            <p class="vacio">El agente no declaró vacíos.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($vacios as $v): ?><li><?= e($v) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p><strong><?= e($plan['advertencia']) ?></strong></p>

        <?php if ($aceptado === null): ?>
            <form method="post" action="plan.php">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="accion" value="aceptar">
                <input type="hidden" name="plan_json" value="<?= e($texto) ?>">
                <p class="nota">Aceptar guarda cada paso como una acción pendiente. No escribe afirmaciones ni cambia estados de evidencia.</p>
                <div class="acciones"><button type="submit">Aceptar plan</button></div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php layout_fin(); ?>
