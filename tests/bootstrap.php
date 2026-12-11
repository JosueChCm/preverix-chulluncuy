<?php
declare(strict_types=1);

/*
 * Bootstrap de PHPUnit (E28). Carga solo los archivos de reglas: no carga
 * app/config.php ni app/db.php, no abre conexiones y no llama a ninguna API.
 * Algunos archivos también definen envolturas que reciben PDO (E27); solo se
 * definen, ninguna prueba las llama.
 */

$raiz = dirname(__DIR__);

require_once $raiz . '/app/verificador/normalizar.php';
require_once $raiz . '/app/verificador/atributos.php';
require_once $raiz . '/app/verificador/vr1_esquema.php';
require_once $raiz . '/app/verificador/vr2_literalidad.php';
require_once $raiz . '/app/verificador/vr3_inferencia.php';
require_once $raiz . '/app/verificador/vr4_estado_vigencia.php';
require_once $raiz . '/app/verificador/vr5_experiencia_vacante.php';
require_once $raiz . '/app/verificador/vr6_instruccion.php';
require_once $raiz . '/app/verificador/vr7_idempotencia.php';
require_once $raiz . '/app/verificador/vr8_descartes.php';
require_once $raiz . '/app/verificador/vr9_contacto_personal.php';
// verificar_reglas_de_propuesta() y resolver_cargo_por_titulo_exacto() viven aquí.
require_once $raiz . '/app/verificador/resolucion.php';
require_once $raiz . '/app/verificador/verificador.php';
require_once $raiz . '/app/auditor/reglas.php';
// auditor_armar_informe(), núcleo puro de auditar_matriz() (E27).
require_once $raiz . '/app/auditor/auditor.php';
require_once $raiz . '/app/plan/validador.php';
// E43: validación pura del alta de fuentes.
require_once $raiz . '/app/fuentes/validar.php';
