# Validación de la especificación

Autor: Chulluncuy Cambillo, Josue · Fecha: 05/12/2026

## A. Del D0 a la especificación

| Requisito del D0 | Identificador en requirements.md | Cambio realizado |
|---|---|---|
| R1 Afirmación sin fuente se rechaza | R-01 | Se agregó el caso de fuente inexistente y el rechazo dentro de un lote |
| R2 Título original no editable | R-02 | Se agregaron idioma, título normalizado y traducción; bloqueo en PHP y en MySQL |
| R3 Instrucciones en la fuente como texto | R-03 | Se agregó la validación contra el esquema JSON |
| R4 Sugerencias con etiqueta | R-04 | Se agregó la sección separada en el directorio |
| R5 Mismo dominio no corrobora | R-05 | Se agregó el caso de mismo autor con distinto dominio |
| R6 Fecha del dato y fecha de consulta | R-06 | Se agregó el cálculo de doce meses desde la fecha del dato |
| R7 Persona simulada con DEMO- | R-07 | Se fijó el formato DEMO- con tres dígitos y la casilla persona simulada |
| R8 Presupuesto agotado da resultado parcial | R-08 | El límite se lee de una variable de entorno |

## B. Trazabilidad de invariantes

| Invariante | Requisito que lo cubre | Elemento de design.md que lo hace cumplir |
|---|---|---|
| INV-1 | R-01 | `afirmaciones.fuente_id` NOT NULL con llave foránea a `fuentes`; tabla `registro_descartes` |
| INV-2 | R-02 | `cargos.titulo_original`, `idioma`, `titulo_normalizado`, `titulo_traducido`; trigger `trg_cargos_titulo_original` |
| INV-3 | R-10 | Tablas `cargos`, `personas` y `vinculos`; `vinculos.cargo_id` nullable; `personas` sin campo cargo |
| INV-4 | R-06 | `fuentes.consultado_en` NOT NULL y `fuentes.fecha_dato` nullable |
| INV-5 | R-04, R-11 | ENUM `afirmaciones.estado_evidencia` y `afirmaciones.estado_vigencia`; etiqueta Sugerencia en las pantallas P-03 y P-06 |
| INV-6 | R-10, R-16 | Columnas `version`, `anterior_id` y `es_historico`; trigger que impide modificar filas históricas |
| INV-7 | R-03, R-12 | Contrato del extractor, sección 4.1, con delimitadores y `cita_literal`; validación con `schemas/extractor_salida.schema.json` |
| INV-8 | R-07 | `personas.identificador` con CHECK de formato DEMO-; `personas.es_simulada`; sin columnas de correo ni teléfono |

## C. Cinco correcciones a Kiro

### Corrección 1: requisito fuera de alcance
- **Qué generó:** el criterio R-15.3 controlaba el caso de un usuario distinto del dueño del expediente que intentaba editar una validación.
- **Por qué era incorrecto:** supone varios usuarios, y el reto excluye las cuentas de varios clientes o usuarios.
- **Cómo quedó:** se eliminó el criterio; el glosario define un solo usuario y R-15 habla solo del usuario.

### Corrección 2: componentes con un solo requisito
- **Qué generó:** la ficha de expediente tenía solo R-09 y el auditor solo R-13.
- **Por qué era insuficiente:** se exigen al menos dos requisitos por cada componente.
- **Cómo quedó:** se agregó R-16, edición del expediente con historial, y R-18, auditor sin declaración de cobertura total. Cada requisito lleva ahora la línea Componente y hay una tabla de distribución.

### Corrección 3: notación en inglés
- **Qué generó:** criterios en formato WHEN, THEN, SHALL y títulos en inglés, como Requirements Document y Glossary.
- **Por qué era incorrecto:** el documento del día exige la notación en español: Cuando condición, el sistema debe respuesta.
- **Cómo quedó:** todos los criterios y títulos se tradujeron al español sin cambiar los identificadores.

### Corrección 4: requisito que no describe al sistema y criterios no comprobables
- **Qué generó:** R-16 Cobertura de invariantes, que pedía al sistema registrar no conformidades sobre el propio documento, y criterios como conservar inalteradas las reglas del mandato, nombre evidentemente ficticio o dos probadores ven lo mismo.
- **Por qué era incorrecto:** no son funciones del software y no tienen un resultado observable.
- **Cómo quedó:** la cobertura pasó a ser una sección de trazabilidad al final; los criterios se eliminaron o se reescribieron, por ejemplo la casilla persona simulada obligatoria y el campo autor obligatorio.

### Corrección 5: contradicciones con el modelo de datos
- **Qué generó:** el estado de evidencia se asignaba al cargo, ambos títulos en conflicto se guardaban en un solo campo y la validación del usuario se sumaba como un estado extra sin reemplazar el existente.
- **Por qué era incorrecto:** según INV-5 los estados pertenecen a las afirmaciones y cada una tiene un solo estado de evidencia.
- **Cómo quedó:** cada título es una afirmación con su fuente ligada al mismo cargo, el conflicto se marca en esas afirmaciones y la validación se guarda en una tabla aparte con su nota.

### Corrección 6: tecnologías fuera del stack en design.md
- **Qué generó:** una sección de propiedades de corrección con pruebas basadas en propiedades usando Eris sobre PHPUnit.
- **Por qué era incorrecto:** Eris y PHPUnit no están en tech.md y contradicen R-17.1.
- **Cómo quedó:** se eliminó esa sección y la estrategia de pruebas usa scripts SQL y PHP, pruebas de integración con n8n y revisión estática.

### Corrección 7: restricciones del modelo de datos incompletas
- **Qué generó:** organización sin alias en español e inglés, vínculo sin organización, celda de matriz sin aplicabilidad, prioridad ni estado de investigación, y acción sin responsable ni canal, con estado de texto libre.
- **Por qué era incorrecto:** el documento del día exige esas restricciones para las nueve entidades.
- **Cómo quedó:** se agregaron `alias_es`, `alias_en`, `nombre_comercial`, `vinculos.organizacion_id`, `aplica`, `prioridad`, `estado_investigacion`, `responsable`, `canal` y el ENUM de cinco estados de acción. También se corrigieron los ejemplos JSON del extractor, que tenían un valor ausente en la cita literal, y del auditor, que tenía un resumen contradictorio, y se reemplazó el campo sede del cargo por `sede_id`.

### Corrección 8: dependencia de la matriz en tasks.md
- **Qué generó:** la tarea 1.4 sembraba las nueve celdas de `celdas_matriz` en `schema.sql`, y los títulos del archivo estaban en inglés.
- **Por qué era incorrecto:** `celdas_matriz` depende de `expediente_id` y en ese momento no existe ningún expediente, por lo que el script fallaría; además el idioma del proyecto es español.
- **Cómo quedó:** la siembra pasó a `datos_demo.sql` después de crear el expediente, y los títulos se tradujeron.

### Corrección 9: inconsistencias entre requirements, design y tasks
- **Qué generó:** tasks y ADR-002 decían nunca UPDATE aunque marcar una fila como histórica lo requiere; la entrada del estratega no incluía la matriz que exige R-14.1; no se definía quién registra las llamadas a Gemini hechas por n8n; la vigencia `historico` no se usaba en el versionado; faltaba el CHECK de la nota de validación y la prueba de afirmación sin estados.
- **Por qué era incorrecto:** los tres archivos debían describir lo mismo, y esas diferencias habrían provocado errores al construir el Día 3.
- **Cómo quedó:** se definió que el único UPDATE permitido es marcar la fila como histórica, se agregó la matriz a la entrada del estratega y a `consultar_matriz`, la aplicación registra en `llamadas_ia` las llamadas de los flujos, la fila reemplazada pasa a vigencia `historico`, se agregó el CHECK de la nota y la prueba en `pruebas.sql`.

## D. Registro de uso de IA

| Herramienta | Prompt literal | Archivo generado o corregido |
|---|---|---|
| Kiro | Crea la especificación preverix-pmv siguiendo los archivos de steering. El producto es un servicio que ayuda a un proveedor de productos FRP a entender a Minera Las Bambas: registra cargos, personas simuladas, fuentes y afirmaciones con su estado de evidencia y vigencia, detecta vacíos y propone el plan para conseguir la primera cotización. Alcance: únicamente estos seis componentes: ficha de expediente, base de evidencias, directorio y mapa, extractor con IA, auditor y agente estratega. Fuera de alcance: búsqueda automática masiva, redes sociales, correos, envío de mensajes, varios clientes, pagos, organigrama gráfico y lectura automática de webs. Requisitos de partida, que deben conservarse con su identificador: R-01 a R-08 del D0. Los ocho invariantes de reglas-preverix.md son obligatorios: cada uno debe quedar cubierto por al menos un criterio de aceptación. Redacta en español. No propongas tecnologías distintas de las de tech.md. | requirements.md |
| Claude de Anthropic | Revisa según la rúbrica el requirements.md que recién acabo de generar | Lista de observaciones de las correcciones 1 a 5 |
| Claude de Anthropic | Añade esas observaciones en validacion.md y genera el requirements.md con todo corregido | requirements.md corregido y este archivo |
| Claude de Anthropic | Revisa el design segun la rubrica también | Observaciones de las correcciones 6 y 7 |
| Claude de Anthropic | Corrige el design.md y actualiza validacion.md | design.md corregido y este archivo |
| Kiro | Genera tasks.md para la especificación preverix-pmv a partir de requirements.md y design.md actuales, sin modificar esos dos archivos. Usa solo las tecnologías de tech.md. Cada tarea debe indicar los requisitos R-XX que atiende. Redacta en español. No ejecutes ninguna tarea. | tasks.md |
| Kiro | En tasks.md: mueve la siembra de las nueve celdas de la tarea 1.4 a database/datos_demo.sql después de crear el expediente; traduce al español los títulos; y en la tarea 2.3 indica que el enlace de acciones apunta a app/modules/estratega/acciones.php. | tasks.md corregido |
| Claude de Anthropic | Si te paso los 3 documentos puedes hacer los adr | ADR-001 y ADR-002 |
| Claude de Anthropic | Primero validemos la consistencia y relación entre los tres md principales con respecto a la rúbrica | Observaciones de la corrección 9 |
| Claude de Anthropic | Corrige los 3 archivos md y también entrégame los ADR corregidos y el validacion.md con todo lo recopilado | requirements.md, design.md, tasks.md, ADR-002 y este archivo |
