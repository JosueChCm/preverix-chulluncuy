<?php
declare(strict_types=1);

/*
 * Enmienda E43. Alta de una fuente desde la aplicación: validación pura, sin
 * base de datos (E27), que usa app/fuente.php y prueba tests/FuenteTest.php.
 * Repite en PHP las restricciones de la tabla fuentes (database/schema.sql)
 * para dar un mensaje claro antes del INSERT; la base las vuelve a exigir.
 */

const FUENTE_TIPOS = [
    'oficial_cliente'         => 'Oficial del cliente',
    'tercero'                 => 'Tercero',
    'declaracion_profesional' => 'Declaración del profesional',
];

/** Fecha Y-m-d válida en el calendario, o null. */
function fuente_fecha(string $texto): ?string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
    return ($d !== false && $d->format('Y-m-d') === $texto) ? $texto : null;
}

/**
 * Valida los datos del formulario de alta de fuente.
 *
 * @param array  $datos Campos del formulario: codigo, es_simulado, tipo, autor,
 *                      url, dominio, seccion, fecha_dato y consultado_en.
 * @param string $hoy   Fecha de hoy en Y-m-d; consultado_en no puede ser posterior.
 * @return array{valores: array, errores: array<string, string>}
 *   valores: listos para el INSERT, con null en los campos opcionales vacíos.
 */
function validar_fuente_nueva(array $datos, string $hoy): array
{
    $texto = static function (string $campo) use ($datos): string {
        $v = $datos[$campo] ?? '';
        return is_string($v) ? trim($v) : '';
    };
    $errores = [];

    $v = [
        'codigo'        => $texto('codigo'),
        'es_simulado'   => in_array($datos['es_simulado'] ?? '', ['1', 1, true, 'on'], true) ? 1 : 0,
        'tipo'          => $texto('tipo'),
        'autor'         => $texto('autor'),
        'url'           => $texto('url'),
        'dominio'       => mb_strtolower($texto('dominio'), 'UTF-8'),
        'seccion'       => $texto('seccion'),
        'fecha_dato'    => $texto('fecha_dato'),
        'consultado_en' => $texto('consultado_en'),
    ];

    foreach ($v as $campo => $valor) {
        if (is_string($valor) && !mb_check_encoding($valor, 'UTF-8')) {
            $errores[$campo] = 'Tiene caracteres no válidos.';
        }
    }

    // Código: único en la base (uq_fuentes_codigo); aquí, forma y prefijo.
    if ($v['codigo'] === '') {
        $errores['codigo'] = 'El código es obligatorio.';
    } elseif (strlen($v['codigo']) > 50 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9-]*$/', $v['codigo'])) {
        $errores['codigo'] = 'Usa hasta 50 letras sin tilde, números o guiones, sin espacios.';
    } elseif ($v['es_simulado'] === 1 && !str_starts_with($v['codigo'], 'DEMO-')) {
        // chk_fuentes_codigo_demo: una fuente simulada lleva el prefijo DEMO-, en mayúsculas.
        $errores['codigo'] = 'Una fuente simulada debe tener un código que empiece por DEMO-.';
    }

    if (!isset(FUENTE_TIPOS[$v['tipo']])) {
        $errores['tipo'] = 'Elige el tipo de fuente.';
    }

    if ($v['autor'] === '') {
        $errores['autor'] = 'El autor es obligatorio.';
    } elseif (mb_strlen($v['autor'], 'UTF-8') > 255) {
        $errores['autor'] = 'Usa como máximo 255 caracteres.';
    }

    // URL y dominio (chk_fuentes_url_dominio): obligatorios salvo en una declaración del profesional.
    $declaracion = $v['tipo'] === 'declaracion_profesional';
    $host = null;
    if ($v['url'] === '') {
        if (!$declaracion) {
            $errores['url'] = 'La URL es obligatoria salvo en una declaración del profesional.';
        }
    } elseif (strlen($v['url']) > 2048 || filter_var($v['url'], FILTER_VALIDATE_URL) === false
              || !in_array(strtolower((string) parse_url($v['url'], PHP_URL_SCHEME)), ['http', 'https'], true)) {
        $errores['url'] = 'Escribe una URL completa que empiece por http:// o https://.';
    } else {
        $host = strtolower((string) parse_url($v['url'], PHP_URL_HOST));
    }

    if ($v['dominio'] === '') {
        if (!$declaracion || $v['url'] !== '') {
            $errores['dominio'] = 'El dominio es obligatorio si hay URL o si la fuente no es una declaración del profesional.';
        }
    } elseif (mb_strlen($v['dominio'], 'UTF-8') > 255 || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $v['dominio'])) {
        $errores['dominio'] = 'Escribe solo el dominio, por ejemplo empleos.demo, sin http ni rutas.';
    } elseif ($v['url'] === '') {
        $errores['url'] = 'Si indicas el dominio, indica también la URL.';
    } elseif ($host !== null && $host !== $v['dominio'] && !str_ends_with($host, '.' . $v['dominio'])) {
        $errores['dominio'] = 'El dominio debe ser el de la URL (' . $host . ') o una parte final de él.';
    }

    if (mb_strlen($v['seccion'], 'UTF-8') > 255) {
        $errores['seccion'] = 'Usa como máximo 255 caracteres.';
    }

    // Fechas (INV-4): consultado_en obligatoria, no futura y desde 1900; fecha_dato opcional.
    $consultado = fuente_fecha($v['consultado_en']);
    if ($v['consultado_en'] === '') {
        $errores['consultado_en'] = 'La fecha de consulta es obligatoria.';
    } elseif ($consultado === null) {
        $errores['consultado_en'] = 'Escribe una fecha válida con el formato AAAA-MM-DD.';
    } elseif ($consultado < '1900-01-01') {
        $errores['consultado_en'] = 'La fecha de consulta no puede ser anterior a 1900.';
    } elseif ($consultado > $hoy) {
        $errores['consultado_en'] = 'La fecha de consulta no puede ser posterior a hoy.';
    }
    if ($v['fecha_dato'] !== '') {
        $dato = fuente_fecha($v['fecha_dato']);
        if ($dato === null) {
            $errores['fecha_dato'] = 'Escribe una fecha válida con el formato AAAA-MM-DD, o déjala vacía.';
        } elseif ($consultado !== null && $dato > $consultado) {
            $errores['fecha_dato'] = 'La fecha del dato no puede ser posterior a la fecha de consulta.';
        }
    }

    foreach (['url', 'dominio', 'seccion', 'fecha_dato'] as $opcional) {
        if ($v[$opcional] === '') {
            $v[$opcional] = null;
        }
    }
    return ['valores' => $v, 'errores' => $errores];
}
