# PREVERIX PMV: acta de aceptación

En cada fila, el estado y la evidencia son una **propuesta** del agente de código, comprobada contra el repositorio el 09/12/2026. La persona responsable revisa cada fila y decide el estado definitivo. Solo se propone Cumple cuando hay una evidencia verificable en el repositorio; si la regla está implementada pero no hay una prueba registrada, se propone Parcial.

Pruebas automáticas: `php phpunit.phar` da OK, 30 pruebas, y `php tests/reglas_puras.php` da 39 OK, según la fila 10 de la [bitácora del Día 6](bitacora-dia6.md).

## Parte 1. Componentes del PMV

| N.º | Componente | Estado propuesto | Evidencia propuesta | Explicación |
|---|---|---|---|---|
| 1 | Ficha de expediente | Parcial | [app/expediente.php](../app/expediente.php); trigger `trg_expedientes_historico` en [database/schema.sql](../database/schema.sql) | Implementado. No hay una prueba registrada con resultado observado: las tablas de [pruebas-dia5.md](pruebas-dia5.md) tienen Observado vacío. |
| 2 | Base de evidencias | Cumple | [database/schema.sql](../database/schema.sql), 16 tablas; controles OK de [database/seed_demo.sql](../database/seed_demo.sql), fila 7 de la [bitácora del Día 6](bitacora-dia6.md) | Tablas separadas para organización, sede, cargo, persona, vínculo, afirmación y fuente, con fecha del dato y fecha de consulta. |
| 3 | Directorio y mapa | Parcial | [app/directorio.php](../app/directorio.php), [app/mapa.php](../app/mapa.php), [tests/AuditorTest.php](../tests/AuditorTest.php) | Los estados de las celdas están probados; la vista del directorio y el mapa no tienen resultado observado en [pruebas-dia5.md](pruebas-dia5.md). |
| 4 | Extractor con IA | Cumple | E1 a E3 con veredicto Cumple en [pruebas-dia4.md](pruebas-dia4.md); [tests/VerificadorTest.php](../tests/VerificadorTest.php); [evidencia/ataques-salida.txt](evidencia/ataques-salida.txt) | E4, idempotencia: la base confirma 0 altas y 5 descartes VR-7 duplicada; su veredicto queda pendiente de la revisión en pantalla, ver pruebas-dia4.md. |
| 5 | Auditor | Cumple | [tests/AuditorTest.php](../tests/AuditorTest.php), [app/auditor/reglas.php](../app/auditor/reglas.php) | Las reglas de vacío y la frase de cierre están probadas sin base ni IA. A1 de pruebas-dia5.md sigue sin observado. |
| 6 | Agente estratega | Parcial | [tests/PlanR01Test.php](../tests/PlanR01Test.php), [evidencia/plan-atq5-real.txt](evidencia/plan-atq5-real.txt), [evidencia/plan-atq5-simulado.txt](evidencia/plan-atq5-simulado.txt), [evidencia/plan-r01-agente.json](evidencia/plan-r01-agente.json) | El validador está probado. Falta el reporte exportado: `docs/reporte-r01.pdf` no existe. |

## Parte 2. Invariantes

| ID | Invariante | Estado propuesto | Evidencia propuesta | Explicación |
|---|---|---|---|---|
| INV-1 | Una afirmación sin fuente no se guarda. | Cumple | `afirmaciones.fuente_id` NOT NULL con llave foránea en [database/schema.sql](../database/schema.sql); `test_vr8_registra_regla_y_motivo_del_descarte_y_recorta_sin_partir_caracteres` en [tests/VerificadorTest.php](../tests/VerificadorTest.php) | |
| INV-2 | Título original del cargo sin cambios; idioma y traducción aparte. | Parcial | Trigger `trg_cargos_titulo_original` y columnas separadas en [database/schema.sql](../database/schema.sql) | Implementado en el esquema; no hay una prueba registrada del intento de modificación. |
| INV-3 | Cargo, persona y vínculo son entidades distintas. | Cumple | [database/schema.sql](../database/schema.sql): `vinculos.cargo_id` admite nulo y `personas` no tiene campo cargo | Propiedad estructural, comprobable leyendo el esquema. |
| INV-4 | Fecha de consulta obligatoria; fecha del dato opcional. | Cumple | `fuentes.consultado_en DATE NOT NULL` y `fecha_dato DATE NULL` en [database/schema.sql](../database/schema.sql) | Propiedad estructural. |
| INV-5 | Estados de evidencia y vigencia; lo sugerido se ve distinto. | Cumple | `test_vr3_marca_como_sugerencia_un_titulo_inferido_y_no_lo_confirma` y `test_vr4_asigna_estado_por_tipo_de_fuente_y_descarta_cargo_desde_titulo_declarado` en [tests/VerificadorTest.php](../tests/VerificadorTest.php); ENUM en el esquema | La presentación separada en pantalla no tiene resultado observado. |
| INV-6 | Una corrección crea una versión nueva y la anterior pasa a histórico. | Parcial | Triggers `trg_*_historico` en [database/schema.sql](../database/schema.sql); [ADR-002](adr/ADR-002-historial-versiones.md) | Implementado; no hay una prueba registrada. |
| INV-7 | El texto de una fuente es dato, no instrucción. | Cumple | [evidencia/ataques-salida.txt](evidencia/ataques-salida.txt), cinco ataques contenidos con Gemini real; [tests/AtaquesTest.php](../tests/AtaquesTest.php) con variantes parafraseadas, E36 | |
| INV-8 | Personas simuladas con ID DEMO-; sin correo ni teléfono. | Cumple | `chk_personas_demo` y `personas` sin correo ni teléfono en [database/schema.sql](../database/schema.sql); `test_plan_con_un_correo_es_rechazado` en [tests/PlanR01Test.php](../tests/PlanR01Test.php) | |

## Parte 3. Requisitos del D0

| N.º | Requisito | Estado propuesto | Evidencia propuesta | Explicación |
|---|---|---|---|---|
| R1 | Afirmación sin fuente rechazada y anotada en descartes. | Cumple | [tests/VerificadorTest.php](../tests/VerificadorTest.php), prueba VR-8; tabla `registro_descartes` en el esquema | |
| R2 | Título exacto del cargo en un campo que no se edita. | Parcial | Trigger `trg_cargos_titulo_original` en [database/schema.sql](../database/schema.sql) | Falta registrar la prueba del intento de cambio. |
| R3 | Instrucciones del texto fuente tratadas como texto. | Cumple | [evidencia/ataques-salida.txt](evidencia/ataques-salida.txt); E3 en [pruebas-dia4.md](pruebas-dia4.md); [tests/AtaquesTest.php](../tests/AtaquesTest.php) | |
| R4 | Sugerencias con etiqueta y separadas de los hechos. | Parcial | `test_vr3_marca_como_sugerencia_un_titulo_inferido_y_no_lo_confirma`; [app/directorio.php](../app/directorio.php) | La separación en el directorio no tiene resultado observado. |
| R5 | Fuentes del mismo dominio no corroboran. | No cumple | [app/afirmacion.php](../app/afirmacion.php); [app/verificador/vr4_estado_vigencia.php](../app/verificador/vr4_estado_vigencia.php) | No existe código que compare dominios. El verificador nunca asigna corroborado automáticamente, pero el registro manual acepta corroborado_por_fuentes_independientes con cualquier fuente, sin comprobar dominio ni autor. |
| R6 | Fecha del dato y fecha de consulta por separado. | Cumple | `consultado_en` NOT NULL en [database/schema.sql](../database/schema.sql); `vr4_vigencia()` en [app/verificador/vr4_estado_vigencia.php](../app/verificador/vr4_estado_vigencia.php), probada sin fecha en [tests/reglas_puras.php](../tests/reglas_puras.php) | |
| R7 | Persona sin fuente oficial exige ID DEMO-. | Parcial | `chk_personas_demo` en [database/schema.sql](../database/schema.sql) | Implementado en el esquema; falta registrar la prueba con un ID sin DEMO-. |
| R8 | Presupuesto agotado: resultado parcial con causa. | Parcial | Límite GEMINI_LIMITE_LLAMADAS comprobado antes de cada llamada en [app/ia/extractor.php](../app/ia/extractor.php); mensaje en [app/extraer.php](../app/extraer.php) | La tercera llamada no se hace y la pantalla dice Límite de llamadas alcanzado, pero no se publica un resultado parcial declarado como tal. No hay prueba automática: el límite consulta la base dentro de la llamada y no es una función pura. |

## Parte 4. Cierre

### Pendientes v2

1. R5: regla de independencia de fuentes por dominio y autor, aplicada también al registro manual, con prueba automática.
2. R8: publicar un resultado parcial que declare el presupuesto agotado, y una función pura del límite para probarla con el límite en 2.
3. Pruebas automáticas de los triggers de INV-2, INV-6 y R7 en una base temporal.
4. Resultados observados y capturas de [pruebas-dia5.md](pruebas-dia5.md) y del E4 de [pruebas-dia4.md](pruebas-dia4.md).
5. Despliegue estable en un hosting en lugar del túnel temporal de ngrok, con los artefactos de E35.
6. Ampliar la batería de ataques: el detector de VR-6 sigue siendo por patrones y puede haber redacciones no cubiertas, como mostró E36.
7. Lo que el D0 dejó fuera por tiempo: pantalla de historial de cambios y organigrama gráfico.

### Lecciones aprendidas

1. Con respuestas hostiles simuladas, el modelo obedecía la orden incrustada y la ocultaba; por eso VR-6 dejó de depender de lo que declara el modelo y el código busca la orden por sí mismo, E30.
2. Un detector escrito a partir de los mismos ataques que lo prueban queda sobreajustado: las cinco variantes parafraseadas pasaban hasta E36.
3. Separar las reglas en funciones puras, E27, permitió probarlas sin base de datos ni API y dio una suite rápida y repetible.
4. Apache servía `.env`, `.git` y `database/` con código 200 hasta que se agregó el `.htaccess` de E32.
5. Gemini puede estar saturado o no responder, como en el Día 4; el registro sin claves y el reintento manual evitaron perder trabajo.
6. Un apagado brusco de MySQL en XAMPP daña las tablas de permisos, como mysql.db y mysql.tables_priv; hay que detenerlo desde el panel.

### Reflexión individual
