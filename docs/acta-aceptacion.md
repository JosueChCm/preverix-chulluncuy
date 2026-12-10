# PREVERIX PMV: acta de aceptación

En cada fila, el archivo y la prueba son una propuesta del agente de código. La persona responsable revisa la evidencia y decide el estado; ninguna fila está marcada como cumplida.

## Parte 1. Componentes del PMV

| N.º | Componente | Archivo del repositorio, propuesta | Prueba que lo respalda, propuesta | Estado | Evidencia |
|---|---|---|---|---|---|
| 1 | Ficha de expediente | `app/expediente.php` | Prueba manual: editar el expediente y revisar que guarda el historial. | | |
| 2 | Base de evidencias | `database/schema.sql`, `app/afirmacion.php`, `app/detalle.php` | Controles de `database/seed_demo.sql`; triggers del esquema. | | |
| 3 | Directorio y mapa | `app/directorio.php`, `app/mapa.php` | Prueba manual: estado y vigencia visibles en cada dato. | | |
| 4 | Extractor con IA | `app/ia/extractor.php`, `app/extraer.php`, `app/verificador/` | `tests/VerificadorTest.php`, `tests/AtaquesTest.php`. | | |
| 5 | Auditor | `app/auditor/`, `app/api/auditoria.php` | `tests/AuditorTest.php`. | | |
| 6 | Agente estratega | `app/plan/validador.php`, `app/plan.php`, `app/reporte.php`, `prompts/estratega_v1.md` | `tests/PlanR01Test.php`; `tests/ataques/ejecutar.php --plan`. | | |

## Parte 2. Invariantes

| ID | Invariante | Archivo del repositorio, propuesta | Prueba que lo respalda, propuesta | Estado | Evidencia |
|---|---|---|---|---|---|
| INV-1 | Una afirmación sin fuente no se guarda. | `app/verificador/vr8_descartes.php`, `database/schema.sql` | `test_vr8_registra_regla_y_motivo_del_descarte_y_recorta_sin_partir_caracteres`; `docs/adr/ADR-001-validacion-inv1.md`. | | |
| INV-2 | Título original del cargo sin cambios; idioma y traducción aparte. | `database/schema.sql`, trigger sobre `cargos`; `app/afirmacion.php` | Intento de UPDATE de `titulo_original` en una base temporal. | | |
| INV-3 | Cargo, persona y vínculo son entidades distintas. | `database/schema.sql` | `test_vr5_descarta_vinculo_de_una_vacante`; revisión del esquema. | | |
| INV-4 | Fecha de consulta obligatoria; fecha del dato opcional. | `database/schema.sql`, `app/afirmacion.php` | Insertar una fuente sin `consultado_en` en una base temporal. | | |
| INV-5 | Estados de evidencia y vigencia; lo sugerido se ve distinto. | `app/estados.php`, `app/verificador/vr3_inferencia.php`, `app/verificador/vr4_estado_vigencia.php` | `test_vr3_marca_como_sugerencia_un_titulo_inferido_y_no_lo_confirma`, `test_vr4_asigna_estado_por_tipo_de_fuente_y_descarta_cargo_desde_titulo_declarado`. | | |
| INV-6 | Una corrección crea una versión nueva y la anterior pasa a histórico. | `app/afirmacion.php`, `database/schema.sql` | Prueba manual: corregir una afirmación y revisar el histórico. | | |
| INV-7 | El texto de una fuente es dato, no instrucción. | `app/verificador/vr6_instruccion.php`, `tests/ataques/` | `test_vr6_descarta_propuesta_que_sale_de_una_instruccion_incrustada`, `tests/AtaquesTest.php`, `tests/ataques/ejecutar.php`. | | |
| INV-8 | Personas simuladas con ID DEMO-; sin correo ni teléfono. | `app/afirmacion.php`, `app/verificador/resolucion.php`, `app/plan/validador.php` | `test_plan_con_un_correo_es_rechazado`, `test_regla_g_rechaza_canales_personales_y_acepta_el_canal_oficial`. | | |

## Parte 3. Requisitos del D0

| N.º | Requisito | Archivo del repositorio, propuesta | Prueba que lo respalda, propuesta | Estado | Evidencia |
|---|---|---|---|---|---|
| R1 | Afirmación sin fuente rechazada y anotada en descartes. | `app/verificador/vr8_descartes.php` | `test_vr8_registra_regla_y_motivo_del_descarte_y_recorta_sin_partir_caracteres`. | | |
| R2 | Título exacto del cargo en un campo que no se edita. | `database/schema.sql` | Intento de UPDATE de `titulo_original` en una base temporal. | | |
| R3 | Instrucciones del texto fuente tratadas como texto. | `app/verificador/vr6_instruccion.php`, `app/verificador/vr1_esquema.php` | `tests/AtaquesTest.php`, `test_vr1_rechaza_respuesta_que_no_cumple_el_esquema_del_extractor`. | | |
| R4 | Sugerencias con etiqueta y separadas de los hechos. | `app/estados.php`, `app/directorio.php` | `test_vr3_marca_como_sugerencia_un_titulo_inferido_y_no_lo_confirma`; revisión del directorio. | | |
| R5 | Fuentes del mismo dominio no corroboran. | `app/verificador/vr4_estado_vigencia.php`, `database/schema.sql` | [completar]: no se encontró una prueba automática específica. | | |
| R6 | Fecha del dato y fecha de consulta por separado. | `app/afirmacion.php`, `database/schema.sql` | Insertar una fuente sin `consultado_en` y otra sin `fecha_dato` en una base temporal. | | |
| R7 | Persona sin fuente oficial exige ID DEMO-. | `app/afirmacion.php`, `app/verificador/resolucion.php` | Guardar una persona con un ID sin DEMO- en una base temporal. | | |
| R8 | Presupuesto de llamadas agotado: resultado parcial con causa. | `app/ia/extractor.php`, GEMINI_LIMITE_LLAMADAS | Con el límite en 2, la tercera llamada no se hace: [completar]. | | |

## Parte 4. Cierre

### Pendientes v2

### Lecciones aprendidas

### Reflexión individual
