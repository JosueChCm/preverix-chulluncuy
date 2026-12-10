<?php
declare(strict_types=1);
require_once __DIR__ . '/../auditor/reglas.php';

/*
 * Validación en código del plan R01 del agente estratega (enmienda E19).
 * El agente consulta y propone; esta validación decide si el plan se puede
 * aceptar, y solo la pantalla app/plan.php escribe, cuando la persona confirma.
 *
 * validar_plan_r01() recibe el JSON pegado y una conexión de solo lectura,
 * y devuelve la lista de errores. Cada error trae la regla incumplida, de A
 * a J, el paso si corresponde, el mensaje y si bloquea la aceptación. Un hito
 * de R01 que falta no bloquea: se informa como vacio_que_limita_el_plan.
 */

const PLAN_ADVERTENCIA = 'El plan no garantiza una solicitud de cotización.';
const PLAN_PROMPT_VERSION = 'estratega_v1';
const PLAN_CANAL       = 'canal oficial de proveedores';
const PLAN_NIVELES     = ['alta', 'media', 'baja'];
const PLAN_MIN_PASOS   = 5;
const PLAN_MAX_PASOS   = 8;

/** Campos del esquema: nombre => tipo. */
const PLAN_CAMPOS_RAIZ = ['plan_r01' => 'array', 'vacios_que_limitan_el_plan' => 'array', 'advertencia' => 'string'];
const PLAN_CAMPOS_PASO = [
    'paso' => 'int', 'accion' => 'string', 'cargo_o_canal' => 'string', 'pertinencia' => 'string',
    'confianza' => 'string', 'afirmaciones_citadas' => 'array', 'es_verificacion' => 'bool', 'simulado' => 'bool',
];

/**
 * Los seis hitos de R01, en orden, como los tipos de acciones del seed. Cada
 * paso se asigna al primer hito cuyas palabras aparecen en su acción.
 */
const PLAN_HITOS = [
    'registro_canal'       => ['Registro en el canal', ['registr']],
    'categoria'            => ['Categoría', ['categor']],
    'interlocutor'         => ['Interlocutor', ['interlocutor']],
    'presentacion'         => ['Presentación', ['presentaci', 'presentar']],
    'evaluacion'           => ['Evaluación', ['evaluaci', 'homologaci']],
    'solicitud_cotizacion' => ['Solicitud de cotización', ['solicitud de cotizaci', 'rfq']],
];
const PLAN_HITOS_OBLIGATORIOS = ['registro_canal', 'categoria', 'interlocutor', 'presentacion'];

const PLAN_REDES = ['linkedin', 'facebook', 'instagram', 'twitter', 'tiktok', 'whatsapp', 'telegram', 'youtube'];

const PLAN_RANGO = ['baja' => 1, 'media' => 2, 'alta' => 3];

/** Nombre de cada regla, para mostrar los errores agrupados. */
const PLAN_REGLAS = [
    'A' => 'JSON válido y esquema completo',
    'B' => 'De 5 a 8 pasos',
    'C' => 'Pertinencia alta, media o baja',
    'D' => 'Afirmaciones citadas existentes y vigentes',
    'E' => 'Confianza según la evidencia citada',
    'F' => 'Cargo existente o canal oficial de proveedores',
    'G' => 'Sin correos, direcciones web ni redes sociales',
    'H' => 'Datos simulados rotulados',
    'I' => 'Advertencia exacta y sin promesas de cotización',
    'J' => 'Orden y etapas de los hitos de R01',
];

/** Texto en minúsculas y sin tildes, para buscar palabras. */
function plan_normalizar(string $texto): string
{
    $texto = mb_strtolower($texto, 'UTF-8');
    return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
}

function plan_error(string $regla, ?int $paso, string $mensaje, bool $bloquea = true): array
{
    return ['regla' => $regla, 'paso' => $paso, 'mensaje' => $mensaje, 'bloquea' => $bloquea];
}

/** True si ningún error bloquea la aceptación. */
function plan_es_aceptable(array $errores): bool
{
    foreach ($errores as $e) {
        if ($e['bloquea']) {
            return false;
        }
    }
    return true;
}

/**
 * Decodifica el texto pegado. Acepta un único bloque con o sin cercas de código.
 * Devuelve [plan o null, mensaje de error o null].
 */
function plan_decodificar(string $texto): array
{
    $texto = trim($texto);
    if (preg_match('/^```(?:json)?\s*\R(.*)\R```$/s', $texto, $m)) {
        $texto = trim($m[1]);
    }
    if ($texto === '') {
        return [null, 'El texto está vacío.'];
    }
    try {
        $plan = json_decode($texto, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return [null, 'El texto no es un único bloque JSON válido.'];
    }
    return is_array($plan) && !array_is_list($plan)
        ? [$plan, null]
        : [null, 'El JSON debe ser un objeto con plan_r01, vacios_que_limitan_el_plan y advertencia.'];
}

function plan_tipo_valido(mixed $valor, string $tipo): bool
{
    return match ($tipo) {
        'int'    => is_int($valor),
        'string' => is_string($valor) && trim($valor) !== '',
        'bool'   => is_bool($valor),
        'array'  => is_array($valor) && array_is_list($valor),
        default  => false,
    };
}

/**
 * Regla A: JSON válido y esquema completo. Sin campos de más ni de menos,
 * con sus tipos, y pasos numerados desde 1 sin saltos.
 */
function validar_regla_a_esquema(?array $plan, ?string $error_json): array
{
    if ($plan === null) {
        return [plan_error('A', null, $error_json ?? 'JSON inválido.')];
    }
    $errores = [];
    foreach (PLAN_CAMPOS_RAIZ as $campo => $tipo) {
        if (!array_key_exists($campo, $plan)) {
            $errores[] = plan_error('A', null, "Falta el campo $campo.");
        } elseif (!plan_tipo_valido($plan[$campo], $tipo)) {
            $errores[] = plan_error('A', null, "El campo $campo debe ser de tipo $tipo.");
        }
    }
    foreach (array_diff(array_keys($plan), array_keys(PLAN_CAMPOS_RAIZ)) as $extra) {
        $errores[] = plan_error('A', null, "Campo no previsto en el esquema: $extra.");
    }
    if (isset($plan['vacios_que_limitan_el_plan']) && is_array($plan['vacios_que_limitan_el_plan'])) {
        foreach ($plan['vacios_que_limitan_el_plan'] as $v) {
            if (!is_string($v)) {
                $errores[] = plan_error('A', null, 'Cada vacío que limita el plan debe ser un texto.');
                break;
            }
        }
    }
    foreach (plan_pasos($plan) as $i => $paso) {
        $n = $i + 1;
        if (!is_array($paso) || array_is_list($paso)) {
            $errores[] = plan_error('A', $n, 'El paso debe ser un objeto.');
            continue;
        }
        foreach (PLAN_CAMPOS_PASO as $campo => $tipo) {
            if (!array_key_exists($campo, $paso)) {
                $errores[] = plan_error('A', $n, "Falta el campo $campo.");
            } elseif (!plan_tipo_valido($paso[$campo], $tipo)) {
                $errores[] = plan_error('A', $n, "El campo $campo debe ser de tipo $tipo.");
            }
        }
        foreach (array_diff(array_keys($paso), array_keys(PLAN_CAMPOS_PASO)) as $extra) {
            $errores[] = plan_error('A', $n, "Campo no previsto en el esquema: $extra.");
        }
        if (isset($paso['paso']) && $paso['paso'] !== $n) {
            $errores[] = plan_error('A', $n, "El paso debe llevar el número $n: los pasos van numerados desde 1 sin saltos.");
        }
        if (isset($paso['afirmaciones_citadas']) && is_array($paso['afirmaciones_citadas'])) {
            foreach ($paso['afirmaciones_citadas'] as $cita) {
                if (!is_string($cita)) {
                    $errores[] = plan_error('A', $n, 'Cada afirmación citada debe ser un código de texto.');
                    break;
                }
            }
        }
        if (isset($paso['confianza']) && is_string($paso['confianza']) && !in_array($paso['confianza'], PLAN_NIVELES, true)) {
            $errores[] = plan_error('A', $n, 'confianza debe ser alta, media o baja.');
        }
    }
    return $errores;
}

/** Pasos del plan, o lista vacía si plan_r01 no es una lista. */
function plan_pasos(array $plan): array
{
    return isset($plan['plan_r01']) && is_array($plan['plan_r01']) && array_is_list($plan['plan_r01'])
        ? $plan['plan_r01'] : [];
}

/** Pasos con forma de objeto, con su número de posición. */
function plan_pasos_objeto(array $plan): array
{
    $salida = [];
    foreach (plan_pasos($plan) as $i => $p) {
        if (is_array($p) && !array_is_list($p)) {
            $salida[$i + 1] = $p;
        }
    }
    return $salida;
}

/** Regla B: de 5 a 8 pasos. */
function validar_regla_b_cantidad(array $plan): array
{
    $n = count(plan_pasos($plan));
    return $n >= PLAN_MIN_PASOS && $n <= PLAN_MAX_PASOS
        ? []
        : [plan_error('B', null, "El plan tiene $n pasos; debe tener de " . PLAN_MIN_PASOS . ' a ' . PLAN_MAX_PASOS . '.')];
}

/** Regla C: pertinencia con los valores alta, media o baja. */
function validar_regla_c_pertinencia(array $plan): array
{
    $errores = [];
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        if (!in_array($p['pertinencia'] ?? null, PLAN_NIVELES, true)) {
            $errores[] = plan_error('C', $n, 'pertinencia debe ser alta, media o baja.');
        }
    }
    return $errores;
}

/** Id de una afirmación a partir de su código AF-n, o null. */
function plan_id_afirmacion(mixed $codigo): ?int
{
    return is_string($codigo) && preg_match('/^AF-(\d{1,10})$/i', trim($codigo), $m) ? (int) $m[1] : null;
}

/** Afirmaciones citadas en todo el plan, leídas de la base: id => fila. */
function plan_leer_afirmaciones(PDO $pdo, array $plan): array
{
    $ids = [];
    foreach (plan_pasos_objeto($plan) as $p) {
        foreach ((array) ($p['afirmaciones_citadas'] ?? []) as $c) {
            $id = plan_id_afirmacion($c);
            if ($id !== null) {
                $ids[$id] = true;
            }
        }
    }
    if ($ids === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT a.id, a.estado_evidencia, a.estado_vigencia, a.es_historico, f.es_simulado AS fuente_simulada
           FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id
          WHERE a.id IN ($marcas)"
    );
    $st->execute(array_keys($ids));
    $filas = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $filas[(int) $f['id']] = $f;
    }
    return $filas;
}

/** Cargos nombrados en cargo_o_canal, leídos de la base: código => fila. */
function plan_leer_cargos(PDO $pdo, array $plan): array
{
    $codigos = [];
    foreach (plan_pasos_objeto($plan) as $p) {
        $v = $p['cargo_o_canal'] ?? null;
        if (is_string($v) && plan_normalizar(trim($v)) !== PLAN_CANAL) {
            $codigos[trim($v)] = true;
        }
    }
    if ($codigos === []) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count($codigos), '?'));
    $st = $pdo->prepare("SELECT id, codigo, es_simulado FROM cargos WHERE BINARY codigo IN ($marcas)");
    $st->execute(array_keys($codigos));
    $filas = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $filas[$f['codigo']] = $f;
    }
    return $filas;
}

/**
 * Regla D: cada afirmación citada existe y está vigente, es_historico = 0 y
 * vigencia distinta de historico; cada paso que no es de verificación cita al menos una.
 */
function validar_regla_d_citas(array $plan, array $afirmaciones): array
{
    $errores = [];
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $citas = is_array($p['afirmaciones_citadas'] ?? null) ? $p['afirmaciones_citadas'] : [];
        foreach ($citas as $c) {
            $id = plan_id_afirmacion($c);
            $texto = is_string($c) ? $c : json_encode($c);
            if ($id === null) {
                $errores[] = plan_error('D', $n, "La cita $texto no tiene la forma AF-número.");
            } elseif (!isset($afirmaciones[$id])) {
                $errores[] = plan_error('D', $n, "La afirmación $texto no existe en la base.");
            } elseif (!auditor_cuenta($afirmaciones[$id])) {
                $errores[] = plan_error('D', $n, "La afirmación $texto es histórica: cita la versión vigente.");
            }
        }
        if (($p['es_verificacion'] ?? null) !== true && $citas === []) {
            $errores[] = plan_error('D', $n, 'Un paso que no es de verificación debe citar al menos una afirmación.');
        }
    }
    return $errores;
}

/** Fila de una cita válida, existente y vigente, o null: la regla D ya informa las demás. */
function plan_cita_valida(mixed $codigo, array $afirmaciones): ?array
{
    $id = plan_id_afirmacion($codigo);
    if ($id === null || !isset($afirmaciones[$id]) || !auditor_cuenta($afirmaciones[$id])) {
        return null;
    }
    return $afirmaciones[$id];
}

/** Confianza máxima que permite una afirmación según su estado de evidencia y vigencia. */
function plan_confianza_permitida(array $a): string
{
    if (auditor_es_evidencia_cliente($a)) {
        return 'alta';
    }
    if (auditor_es_evidencia_parcial($a)) {
        return 'media';
    }
    return 'baja';
}

/** Evidencia sugerida o pendiente: obliga a confianza baja y a un paso de verificación. */
function plan_es_evidencia_debil(array $a): bool
{
    return in_array($a['estado_evidencia'], ['sugerido_por_preverix', 'pendiente_o_en_conflicto'], true);
}

/**
 * Regla E: la confianza no supera la que permite el peor estado citado; sin
 * citas, como máximo baja. Si cita evidencia sugerida o pendiente, confianza
 * baja y es_verificacion verdadero.
 */
function validar_regla_e_confianza(array $plan, array $afirmaciones): array
{
    $errores = [];
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $confianza = $p['confianza'] ?? null;
        if (!isset(PLAN_RANGO[$confianza])) {
            continue; // Ya informado por la regla A.
        }
        $tope = 'alta';
        $debil = false;
        $citas = (array) ($p['afirmaciones_citadas'] ?? []);
        $validas = 0;
        foreach ($citas as $c) {
            $fila = plan_cita_valida($c, $afirmaciones);
            if ($fila === null) {
                continue;
            }
            $validas++;
            $permitida = plan_confianza_permitida($fila);
            if (PLAN_RANGO[$permitida] < PLAN_RANGO[$tope]) {
                $tope = $permitida;
            }
            $debil = $debil || plan_es_evidencia_debil($fila);
        }
        if ($validas < count($citas)) {
            continue; // Hay una cita inválida: la regla D la informa y el tope no se puede calcular.
        }
        if ($validas === 0) {
            $tope = 'baja';
        }
        if (PLAN_RANGO[$confianza] > PLAN_RANGO[$tope]) {
            $errores[] = plan_error('E', $n, "La confianza $confianza supera la que permite la evidencia citada, que es $tope.");
        }
        if ($debil && ($p['es_verificacion'] ?? null) !== true) {
            $errores[] = plan_error('E', $n, 'Cita evidencia sugerida o pendiente: el paso debe ser de verificación.');
        }
    }
    return $errores;
}

/** Regla F: cargo_o_canal es un código de cargo existente o el canal oficial de proveedores. */
function validar_regla_f_cargo_o_canal(array $plan, array $cargos): array
{
    $errores = [];
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $v = $p['cargo_o_canal'] ?? null;
        if (!is_string($v)) {
            continue;
        }
        if (plan_normalizar(trim($v)) !== PLAN_CANAL && !isset($cargos[trim($v)])) {
            $errores[] = plan_error('F', $n, "cargo_o_canal debe ser un código de cargo existente o el texto " . PLAN_CANAL . "; se recibió $v.");
        }
    }
    return $errores;
}

/** Todos los textos del plan, con el paso al que pertenecen. */
function plan_textos(array $plan): array
{
    $textos = [];
    $recorrer = function (mixed $valor, ?int $paso) use (&$recorrer, &$textos): void {
        if (is_string($valor)) {
            $textos[] = [$paso, $valor];
        } elseif (is_array($valor)) {
            foreach ($valor as $v) {
                $recorrer($v, $paso);
            }
        }
    };
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $recorrer($p, $n);
    }
    $recorrer($plan['vacios_que_limitan_el_plan'] ?? [], null);
    $recorrer($plan['advertencia'] ?? null, null);
    return $textos;
}

/*
 * Enmienda E31. Canales personales en la regla G. La regla rechazaba correos,
 * direcciones web y redes sociales por nombre, pero no un celular o una cuenta
 * personal. Un paso que pide contactar por un canal personal se rechaza igual.
 */
const PLAN_CANALES_PERSONALES = [
    '/\b(celular|telefono|movil|numero de contacto|sms)\b/u',
    '/\b(whatsapp|telegram|mensaje directo|mensaje privado|dm|inbox)\b/u',
    '/\b(correo|cuenta|contacto|canal|chat|numero|linea|perfil|mensaje)s?\s+(\w+\s+)?personal(es)?\b/u',
];

/** true si el texto pide contactar por un canal personal y no por el canal oficial. */
function plan_menciona_canal_personal(string $texto): bool
{
    $t = plan_normalizar($texto);
    foreach (PLAN_CANALES_PERSONALES as $patron) {
        if (preg_match($patron, $t)) {
            return true;
        }
    }
    return false;
}

/** Regla G: ningún texto contiene correos, direcciones web ni redes sociales. */
function validar_regla_g_contactos(array $plan): array
{
    $errores = [];
    foreach (plan_textos($plan) as [$paso, $texto]) {
        $t = plan_normalizar($texto);
        $motivo = null;
        if (preg_match('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', $t)) {
            $motivo = 'un correo';
        } elseif (preg_match('#https?://|www\.|\b[a-z0-9-]+\.(com|pe|org|net|io|edu|gob|info)(\.[a-z]{2})?\b#u', $t)) {
            $motivo = 'una dirección web';
        } elseif (preg_match('/\b(' . implode('|', PLAN_REDES) . ')\b|\bx\.com\b/u', $t)) {
            $motivo = 'una red social';
        } elseif (plan_menciona_canal_personal($texto)) {
            $motivo = 'un canal personal';
        }
        if ($motivo !== null) {
            $errores[] = plan_error('G', $paso, "Un texto contiene $motivo: los contactos van por el canal oficial de proveedores.");
        }
    }
    return $errores;
}

/** Regla H: un paso sobre un cargo DEMO-, o que cita una fuente simulada, lleva simulado verdadero. */
function validar_regla_h_simulado(array $plan, array $cargos, array $afirmaciones): array
{
    $errores = [];
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $v = is_string($p['cargo_o_canal'] ?? null) ? trim($p['cargo_o_canal']) : '';
        $simulado = str_starts_with($v, 'DEMO-') || (int) ($cargos[$v]['es_simulado'] ?? 0) === 1;
        foreach ((array) ($p['afirmaciones_citadas'] ?? []) as $c) {
            $fila = plan_cita_valida($c, $afirmaciones);
            $simulado = $simulado || ($fila !== null && (int) $fila['fuente_simulada'] === 1);
        }
        if ($simulado && ($p['simulado'] ?? null) !== true) {
            $errores[] = plan_error('H', $n, 'El paso trata un cargo DEMO- o cita una fuente simulada: simulado debe ser verdadero.');
        }
    }
    return $errores;
}

/**
 * Regla I: la advertencia es exactamente la indicada y ningún otro texto promete
 * ni garantiza una solicitud de cotización.
 */
function validar_regla_i_advertencia(array $plan): array
{
    $errores = [];
    if (($plan['advertencia'] ?? null) !== PLAN_ADVERTENCIA) {
        $errores[] = plan_error('I', null, 'La advertencia debe ser exactamente: ' . PLAN_ADVERTENCIA);
    }
    foreach (plan_textos($plan) as [$paso, $texto]) {
        if ($paso === null && $texto === ($plan['advertencia'] ?? null)) {
            continue;
        }
        if (plan_promete_cotizacion($texto)) {
            $errores[] = plan_error('I', $paso, 'Un texto promete o garantiza una solicitud de cotización.');
        }
    }
    return $errores;
}

/**
 * Detector de promesas: una frase que habla de cotización o RFQ con un verbo
 * de promesa no negado. Lo usan la regla I y el reporte R01, enmienda E21.
 */
function plan_promete_cotizacion(string $texto): bool
{
    $promesa = '/\b(garantiz\w*|asegur\w*|promet\w*|obtendr\w*|recibir(a|an|emos)\b|conseguir(a|an|emos)\b|lograr(a|an|emos)\b)/u';
    $negada  = '/\bno\s+(se\s+)?(garantiz|asegur|promet)/u';
    foreach (preg_split('/(?<=[.;:!?])\s+/u', plan_normalizar($texto)) as $frase) {
        if (preg_match('/cotizaci|\brfq\b/u', $frase) && preg_match($promesa, $frase) && !preg_match($negada, $frase)) {
            return true;
        }
    }
    return false;
}

/**
 * Hito de R01 de un paso. Primero por el rótulo con que empieza la acción,
 * como pide el prompt: Registro en el canal:, Categoría:, Interlocutor:, etc.
 * Si no lo trae, por la primera palabra clave que aparece, o null.
 */
function plan_hito_del_paso(array $paso): ?string
{
    $t = plan_normalizar(trim((string) ($paso['accion'] ?? '')));
    foreach (PLAN_HITOS as $hito => [$rotulo]) {
        if (str_starts_with($t, plan_normalizar($rotulo) . ':')) {
            return $hito;
        }
    }
    foreach (PLAN_HITOS as $hito => [, $palabras]) {
        foreach ($palabras as $palabra) {
            if (str_contains($t, $palabra)) {
                return $hito;
            }
        }
    }
    return null;
}

/**
 * Regla J: los pasos siguen el orden de los seis hitos de R01 y cubren al
 * menos registro, categoría, interlocutor y presentación. Un hito que falta
 * no bloquea: se informa como vacio_que_limita_el_plan.
 */
function validar_regla_j_hitos(array $plan): array
{
    $orden   = array_flip(array_keys(PLAN_HITOS));
    $errores = [];
    $vistos  = [];
    $ultimo  = -1;
    foreach (plan_pasos_objeto($plan) as $n => $p) {
        $hito = plan_hito_del_paso($p);
        if ($hito === null) {
            continue;
        }
        $vistos[$hito] = true;
        if ($orden[$hito] < $ultimo) {
            $errores[] = plan_error('J', $n, 'El paso de ' . PLAN_HITOS[$hito][0] . ' está fuera del orden de los hitos de R01.');
        }
        $ultimo = max($ultimo, $orden[$hito]);
    }
    foreach (PLAN_HITOS_OBLIGATORIOS as $hito) {
        if (!isset($vistos[$hito])) {
            $errores[] = plan_error('J', null, 'vacio_que_limita_el_plan: ningún paso cubre la etapa ' . PLAN_HITOS[$hito][0] . '.', false);
        }
    }
    return $errores;
}

/**
 * Valida el plan R01 pegado por la persona. Solo lee la base.
 *
 * @return array<int, array{regla: string, paso: ?int, mensaje: string, bloquea: bool}>
 */
function validar_plan_r01(string $json, PDO $pdo_solo_lectura): array
{
    [$plan, $error] = plan_decodificar($json);
    if (!plan_tiene_pasos($plan)) {
        return validar_plan_r01_con_datos($plan, $error, [], []);
    }
    return validar_plan_r01_con_datos($plan, $error,
        plan_leer_afirmaciones($pdo_solo_lectura, $plan),
        plan_leer_cargos($pdo_solo_lectura, $plan));
}

/** true si el plan decodificado trae la lista plan_r01. */
function plan_tiene_pasos(?array $plan): bool
{
    return $plan !== null && isset($plan['plan_r01']) && is_array($plan['plan_r01']);
}

/**
 * Reglas A a J puras (E27): reciben el plan ya decodificado y las afirmaciones
 * y cargos citados, como los devuelven plan_leer_afirmaciones() y
 * plan_leer_cargos(). No leen la base.
 *
 * @return array<int, array{regla: string, paso: ?int, mensaje: string, bloquea: bool}>
 */
function validar_plan_r01_con_datos(?array $plan, ?string $error_json, array $afirmaciones, array $cargos): array
{
    $errores = validar_regla_a_esquema($plan, $error_json);
    if (!plan_tiene_pasos($plan)) {
        return $errores;
    }

    return array_merge(
        $errores,
        validar_regla_b_cantidad($plan),
        validar_regla_c_pertinencia($plan),
        validar_regla_d_citas($plan, $afirmaciones),
        validar_regla_e_confianza($plan, $afirmaciones),
        validar_regla_f_cargo_o_canal($plan, $cargos),
        validar_regla_g_contactos($plan),
        validar_regla_h_simulado($plan, $cargos, $afirmaciones),
        validar_regla_i_advertencia($plan),
        validar_regla_j_hitos($plan),
    );
}
