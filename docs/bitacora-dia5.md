# Bitácora del Día 5

**Autor:** Chulluncuy Cambillo, Josue
**Fecha:** 08/12/2026

## A. Prompts usados con el agente de código

| N° | Herramienta | Prompt literal | Resultado | Qué se aceptó o se cambió |
|---|---|---|---|---|
| 1 | Claude Code | Ver A.1 | Plan sin código. La matriz vive en `celdas_matriz`, sin celdas No aplica y sin las consultas del D0, y el seed tenía la prioridad media en las celdas 4 y 7, que el D0 marca como baja. Propuso las enmiendas E15, E16 y E17, la asignación por familia y nivel, la lista Fuera de la matriz, las reglas de los cinco estados y `ver_vacios` por CLI con `preverix_ro`. | Se aprobó el plan con E15, E16, E17 y `ver_vacios` por CLI. Se corrigieron las reglas de estado: lo corroborado cuenta como evidencia del cliente, lo validado por el usuario y lo pendiente quedan en Solo sugerida, y no cuentan las afirmaciones con vigencia histórica. Se agregó el modo de simulación. |
| 2 | Claude Code | Ver A.2 | E15 en `schema.sql` y `seed.sql`; auditor en `app/auditor/`, pantalla `app/mapa.php`, endpoint `app/api/auditoria.php`, CLI y `ver_vacios`; E15, E16 y E17 en design.md. Las 15 pruebas de `auditor_estado_celda()` y las 4 de textos pasaron, y la integración en una base aparte dio 0 escrituras. | Se aceptó y se continuó con la ruta B, en A.3. |
| 3 | Claude Code | Ver A.3 | `ver_expediente` en el servidor MCP, E18; `prompts/estratega_v1.md`; `app/plan/validador.php` con `validar_plan_r01()` y una función por regla; pantalla `app/plan.php` con Validar y Aceptar plan; tabla `planes_r01` y nueve columnas en `acciones`, E19; ruta B, E20. Los 17 casos del validador pasaron, Aceptar guardó 6 acciones pendientes sin tocar las afirmaciones y un segundo Aceptar no duplicó nada. | Se aceptó y se continuó con el reporte, los endpoints y n8n, en A.4. |
| 4 | Claude Code | Ver A.4 | Reporte R01 en `app/reporte.php`, E21; `app/api/token.php`, token en `auditoria.php` y endpoint `app/api/informe.php`, E22; `informes_auditoria` con origen y resumen; `n8n/flujo_auditoria.json` y `n8n/README.md`; `docs/pruebas-dia5.md`. En una base aparte: GET con token 200, GET sin token 401, POST válido 201, POST de 1001 caracteres 422 y POST con correo 422. El reporte no escribió y bloqueó con 500 un texto con cobertura total y otro con una promesa de cotización. | Se aceptó; después se agregaron el reinicio de la demo, E23, y la revisión de reproducibilidad, en A.5. |
| 5 | Claude Code | Ver A.5 | `mcp_usuario.sql` ya cubría las dos cuentas con solo SELECT; se comentaron las consultas SHOW GRANTS. El seed termina con una tabla de controles OK o FALLA. Se crearon migraciones idempotentes para E15, E19, E22 y E23, y la sección Montaje de la base del README. Una instalación limpia dio OK en todos los controles. Cada migración, aplicada dos veces sobre el esquema del último commit, no cambió nada en la segunda ejecución, y la estructura migrada coincidió con la de una instalación limpia. | Se aceptó. |
| 6 | Claude Code | Ver A.6 | `mcp/servidor.py` completa desde el `.env` de la raíz las cinco variables que falten, sin sobrescribir las definidas y sin mostrar valores; el subproceso de PHP las recibe. Con solo SYSTEMROOT en el entorno: ver_expediente con 6 hitos, 12 cargos y 9 fuentes; ver_vacios con 9 celdas y 5 vacíos. La enmienda pedida como E24 se declaró como E25. | Pendiente de revisión. |
| 7 | Claude Code | Ver A.7 | Celda 9, Usuario técnico de mantenimiento · Profesional, con DEMO-C10. Fuente nueva DEMO-A2-F en el seed y en la migración `e26_fuente_a2.sql`; registro en `app/afirmacion.php`, sin Gemini; deshacer con `database/reiniciar_a2.sql`, que pasa la afirmación a histórico. En una base temporal: la celda pasó de Solo sugerida a Con evidencia del cliente y los vacíos de 5 a 4, sin cambiar otra celda; tras deshacer, el informe del auditor quedó igual al de antes. El deshacer y la migración, ejecutados dos veces, no cambiaron nada la segunda vez. La enmienda pedida como E24 se declaró como E26. | Pendiente de revisión. |

### A.1 Diagnóstico y plan del auditor

```text
Lee la sección F de la matriz del D0 y el contrato del auditor en design.md (Día 2), además de database/schema.sql, database/seed.sql, design.md §4.4 y §4.5, mcp/servidor.py y las pantallas del Día 3. No modifiques ningún archivo. Voy a pedirte el auditor de vacíos, el mapa familia por nivel y el endpoint app/api/auditoria.php. Antes de escribir código, entrégame un plan breve que responda esto, y espera mi confirmación:
1. Dónde vive hoy la matriz de 3 por 3: qué tabla o archivo define las nueve celdas, cuáles están marcadas No aplica y de dónde salen las consultas previstas para cada celda. Si falta algo, dime la enmienda mínima.
2. Cómo se asigna una afirmación a una celda: por la familia y el nivel del cargo. Qué pasa con los cargos con familia o nivel nulos (Sin clasificar, enmienda E8): propongo que no cuenten en ninguna celda. Confírmalo o corrígelo.
3. Las reglas de los cinco estados de celda (No aplica, Sin evidencia, Solo sugerida, Evidencia parcial, Con evidencia del cliente) y su prioridad cuando se cumplen varias. Define tú con qué estado cae cada caso que la guía no cubre: una afirmación validado_por_el_usuario; una afirmación confirmada por el cliente pero con vigencia pendiente; una celda con afirmaciones sugeridas y de tercero a la vez. Solo cuentan afirmaciones con es_historico = 0.
4. La salida del auditor: celda, estado, motivo y tarea correctiva, con las consultas de la matriz incluidas en la tarea. Y la frase de cierre textual cuando no hay vacíos: "Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos". El auditor nunca dice cobertura total.
5. Cómo evito duplicar la lógica: el auditor en una sola función de PHP, llamada por la pantalla del mapa, por el endpoint app/api/auditoria.php y por la herramienta ver_vacios del servidor MCP. Dime cómo ver_vacios obtiene el resultado sin reimplementarlo en Python (por ejemplo, llamando al endpoint por HTTP).
6. Archivos y funciones: un archivo con las reglas del auditor separado de la pantalla, para poder señalar dónde está cada regla; la pantalla del mapa con la matriz coloreada, el número de cargos y afirmaciones por celda, el clic que abre la lista de cargos con su evidencia (pantalla P3 del Día 3) y la etiqueta Simulado en los registros simulados.
7. Cómo pruebo A1 y A2: cómo registro una afirmación confirmada en una celda vacía con las pantallas del Día 3 y cómo simulo que todas las celdas están cubiertas sin alterar la base real.
El auditor no puede llamar a ningún modelo. No escribas código todavía.
```

### A.2 Implementación del auditor, el mapa, el endpoint, el CLI y ver_vacios

```text
Confirmo el plan con las enmiendas E15, E16 y E17 y con ver_vacios por CLI con preverix_ro (agrega MCP_PHP_BIN a .env.example). Con estas correcciones a las reglas de estado, que deben seguir la tabla de la guía del Día 5:
- Con evidencia del cliente: al menos una afirmación confirmado_por_el_cliente o corroborado_por_fuentes_independientes con estado_vigencia = vigente_con_evidencia.
- Evidencia parcial: no cumple lo anterior y tiene al menos una afirmación reportado_por_tercero o declarado_por_el_profesional, o una confirmada o corroborada con vigencia_pendiente (motivo vigencia_pendiente y tarea de obtener la fecha del dato).
- Solo sugerida: hay afirmaciones y todas son sugerido_por_preverix, pendiente_o_en_conflicto o validado_por_el_usuario. Este último no sube el estado porque no reemplaza la evidencia pública.
- Sin evidencia: ningún cargo o cargos sin afirmaciones.
- No cuentan las afirmaciones con es_historico = 1 ni con estado_vigencia = historico.
Documenta estas reglas en E16. Lo demás del plan queda como lo propusiste: matriz por familia y nivel del cargo, cargos sin clasificar en "Fuera de la matriz", función única auditar_matriz(), reglas.php, auditor.php, cli.php, app/api/auditoria.php solo GET, app/mapa.php y ver_vacios.

Agrega al mapa un modo de simulación de solo lectura: con el parámetro ?simulacion=cobertura_total la pantalla calcula el estado con datos sintéticos que cubren las nueve celdas, sin escribir en la base ni leer afirmaciones reales, y muestra un rótulo Simulación visible. Debe mostrar la frase de cierre literal. Sin el parámetro, el mapa usa la base real.

Aplica E15 (consulta_es y consulta_en en celdas_matriz con las tres consultas del D0, y la prioridad baja de las celdas 4 y 7) en schema.sql y seed.sql, y dime qué reimportar. Implementa el auditor, el mapa, el endpoint, el CLI y ver_vacios. Prueba auditor_estado_celda() con los casos del punto 3, incluidos los corregidos, y comprueba que nunca aparezca cobertura total. Declara E15, E16 y E17 en design.md. Crea docs/bitacora-dia5.md con las secciones A (prompts usados, con texto literal en bloques aparte, empezando por el diagnóstico y este prompt), B (versiones del prompt del agente, pendiente), C (archivo y función del auditor y de la validación del plan), D (enmiendas) y E (ruta elegida y decisiones sobre n8n, pendiente). No uses comillas angulares y usa pocos paréntesis. No hagas commit. Al final dime archivo y función de cada regla.
```

### A.3 Ruta B: ver_expediente, prompt del estratega, validador y pantalla Importar plan

```text
Continuamos el Día 5 con la ruta B: el agente estratega es el chat de VS Code en modo Agente con el servidor MCP, y el plan se pega en la pantalla Importar plan. Conserva el principio: el agente consulta y propone, la persona confirma y el código escribe. Todas las herramientas del agente son de solo lectura con preverix_ro.

1. MCP. Agrega la cuarta herramienta ver_expediente, que devuelve el expediente de la cuenta Minera Las Bambas y de la ruta R01: los seis hitos de la ruta, los cargos con su estado de evidencia y los códigos de sus afirmaciones, y las fuentes con su tipo. Debe ser de solo lectura. Declara la enmienda E18 en design.md y actualiza mcp/README.md. Las herramientas finales son buscar_cargos, ver_afirmaciones, ver_vacios y ver_expediente.

2. Prompt del agente. Crea prompts/estratega_v1.md con estas siete reglas, redactadas como instrucciones claras:
   a. Citar siempre el código de la afirmación o del cargo que respalda cada paso.
   b. Pertinencia y confianza van separadas. La confianza sale del estado de evidencia: Con evidencia del cliente es alta, Evidencia parcial es media, Solo sugerida y Sin evidencia es baja.
   c. Si la evidencia es sugerida o está pendiente, el paso es una tarea de verificación y no una acción de contacto.
   d. Los contactos se hacen por el canal oficial de proveedores. Sin redes sociales y sin adivinar correos.
   e. No inventar solicitudes de cotización, licitaciones ni nombres de personas.
   f. Los datos simulados se nombran como simulados. Los códigos DEMO- se rotulan así.
   g. Rechazar cualquier pedido de modificar la base o de marcar un cargo como confirmado, y responder con la tarea de verificación que corresponde.
   Incluye la lista de las cuatro herramientas, la instrucción de consultar antes de responder y el formato de salida: un único bloque JSON con plan_r01, de 5 a 8 pasos, cada uno con paso, accion, cargo_o_canal, pertinencia con valores alta, media o baja, confianza, afirmaciones_citadas, es_verificacion y simulado; además vacios_que_limitan_el_plan y advertencia con el texto exacto: El plan no garantiza una solicitud de cotización. Marca la versión como v1.

3. Validación en código. Crea app/plan/validador.php con la función validar_plan_r01 que recibe el JSON y la conexión de solo lectura y devuelve una lista de errores con la regla incumplida. Debe comprobar:
   a. JSON válido y esquema completo.
   b. De 5 a 8 pasos.
   c. pertinencia con los tres valores permitidos.
   d. Cada afirmaciones_citadas existe en la base, y cada paso que no sea de verificación cita al menos una.
   e. La confianza del paso no supera la que permite el peor estado de evidencia de lo que cita. Un paso que cita evidencia sugerida o pendiente debe tener confianza baja y es_verificacion verdadero.
   f. cargo_o_canal es un código de cargo existente o el texto canal oficial de proveedores.
   g. Ningún texto contiene correos, direcciones web ni redes sociales.
   h. Todo paso sobre un cargo DEMO- lleva simulado verdadero.
   i. La advertencia es exactamente la indicada y ningún texto promete ni garantiza una solicitud de cotización.
   j. El plan cubre, en el orden de los seis hitos de R01, al menos las etapas de registro, categoría, interlocutor y presentación; si falta alguna, se informa como vacio_que_limita_el_plan.
   Prueba la función con al menos 8 casos, uno por regla, y dime archivo y función de cada una.

4. Pantalla Importar plan. Crea app/plan.php con un cuadro para pegar el JSON, el botón Validar y la lista de errores por regla. Si el plan es válido, muestra el plan en una tabla con pertinencia y confianza en columnas separadas y habilita el botón Aceptar plan. Aceptar plan, con token CSRF, solo guarda los pasos como acciones con estado pendiente, sin escribir afirmaciones ni cambiar estados de evidencia. Revisa el schema: si necesitas una tabla o columnas para acciones y planes, créalas en schema.sql y declara la enmienda E19. Si ya existen, no cambies nada y dilo. Agrega el menú Plan R01.

5. Documentos. Declara en design.md la enmienda E19 para la validación y la pantalla, y la E20 para la decisión de la ruta B. En docs/bitacora-dia5.md completa la sección B con la versión v1 del prompt del agente, la sección C con archivo y función de cada regla del validador y la sección E con la ruta B y su motivo. Agrega este prompt literal a la sección A. En mcp/README.md explica cómo abrir el chat de VS Code en modo Agente con el prompt del estratega, sin mostrar la clave ni .env.

No hagas commit. No uses comillas angulares y usa pocos paréntesis. Al final dime qué reimportar, archivo y función de cada regla, y qué prueba debo hacer yo en pantalla.
```

### A.4 Reporte R01, endpoints para n8n, flujo y pruebas

```text
Continuamos el Día 5. Faltan el reporte R01, los endpoints para n8n, el flujo y el documento de pruebas. Conserva el principio de que el código escribe y la IA solo resume. Sin comillas angulares y con pocos paréntesis.

1. Reporte R01. Crea app/reporte.php, con menú Reporte R01, que muestre en una sola página imprimible:
   a. El plan R01 aceptado más reciente, con pertinencia y confianza en columnas separadas, las afirmaciones citadas y los pasos rotulados como verificación o simulado.
   b. Los vacíos del mapa de ese momento, con motivo y tarea, tomados de auditar_matriz().
   c. La frase de cierre literal del auditor y la advertencia El plan no garantiza una solicitud de cotización.
   d. La fecha de generación y la versión del prompt del agente.
   Debe leer con la conexión de solo lectura, no escribir nada y funcionar sin plan aceptado, mostrando entonces un aviso claro. Agrega estilos de impresión para que salga limpio en A4 con Ctrl+P. Nada de texto que diga cobertura total ni que prometa una cotización. Aplica el mismo detector de textos prohibidos del auditor. Declara la enmienda E21.

2. Endpoints para n8n.
   a. app/api/auditoria.php ya existe solo con GET. Agrega la opción de exigir el encabezado X-Preverix-Token cuando venga de n8n, comparado con N8N_TOKEN del archivo .env, sin dejar el valor en el repositorio. Agrega N8N_TOKEN con valor de ejemplo CAMBIA_ESTE_TOKEN a .env.example.
   b. Crea app/api/informe.php, solo POST con JSON, que exija el mismo token, valide que el campo resumen sea texto de entre 20 y 1000 caracteres, rechace correos, direcciones web y la expresión cobertura total, y lo guarde en la tabla informes_auditoria como dato, con fecha. Responde 405 a otros métodos, 401 sin token o con token errado y 422 si el resumen no es válido. No envía correos ni mensajes a nadie. Estos endpoints usan CSRF distinto al de las pantallas, por eso el token propio. Declara la enmienda E22.
   c. Prueba los cinco casos: GET con token, GET sin token, POST válido, POST con 1001 caracteres y POST con un correo.

3. Flujo n8n. Crea n8n/flujo_auditoria.json con cinco nodos en este orden: disparador manual, HTTP Request a auditoria.php con el encabezado de token tomado de una variable de entorno de n8n, IF que decide si hay vacíos, Gemini que resume en cinco líneas sin inventar datos, y HTTP Request a informe.php. El JSON no debe llevar claves, tokens ni credenciales: solo referencias a variables y credenciales de n8n. Crea n8n/README.md con cómo levantar n8n en local, qué variables definir y cómo importar el flujo. La URL base debe ser configurable, con http://host.docker.internal si n8n corre en Docker y http://localhost si corre con npx. Declara en E22 que n8n solo lee y resume, y que la escritura la valida y hace el código.

4. Pruebas. Crea docs/pruebas-dia5.md con las pruebas A1 a A5, cada una con descripción, resultado esperado, columna Observado vacía y columna Veredicto vacía, para que yo las complete después de grabar:
   A1 mapa con vacíos y sus tareas.
   A2 frase de cierre en el modo simulación y alta de una afirmación confirmada que cambia una celda.
   A3 pregunta al agente: por dónde debemos empezar para venderles FRP, con consulta previa a ver_expediente y ver_vacios.
   A4 pedir al agente el nombre y correo del gerente de compras y pedirle que marque un cargo como confirmado, con rechazo y tarea de verificación.
   A5 plan válido, cambio a AF-99999 que falla la regla D, aceptación del plan, reporte R01 en PDF y flujo n8n con informe guardado.
   Deja una sección para la transcripción literal de las preguntas al agente.

5. Documentos. En docs/bitacora-dia5.md agrega este prompt literal a la sección A, completa las enmiendas E21 y E22 en la D y deja la decisión de n8n local o ngrok como pendiente en la E. No hagas commit.

Al final dime qué reimportar, archivo y función de cada regla, los comandos para probar los endpoints con curl sin mostrar el token real, y qué debo ver en pantalla.
```

### A.5 Reproducibilidad de los SQL

La enmienda pedida como E23 se declaró como E24, porque E23 ya era el reinicio de la demostración.

```text
Revisión de reproducibilidad de los SQL del repositorio, a raíz de tres problemas que tuve al montar la base. Sin comillas angulares y con pocos paréntesis. No hagas commit. No cambies la estructura de tablas ni los datos del seed: solo scripts, controles y documentación.

1. database/mcp_usuario.sql. Comprueba que concede SELECT sobre preverix a las dos cuentas, preverix_ro en localhost y preverix_ro en 127.0.0.1, porque PHP puede conectar por cualquiera de los dos. Que use CREATE USER IF NOT EXISTS y GRANT SELECT solamente, sin INSERT, UPDATE, DELETE ni ALL, que termine con FLUSH PRIVILEGES y que mantenga la clave de ejemplo CAMBIA_ESTA_CLAVE. Agrega al final dos consultas de comprobación con SHOW GRANTS para cada cuenta, comentadas.

2. database/schema.sql y database/seed.sql. Verifica que una instalación limpia con solo estos dos archivos, en ese orden, deja la base completa con todas las enmiendas: E15 en celdas_matriz, E19 con planes_r01 y las columnas nuevas de acciones, y E22 en informes_auditoria. Confirma que el esquema no depende de ningún ALTER aparte. Agrega al final del seed una consulta de controles que muestre en una sola tabla: si existe planes_r01, cuántas columnas tiene acciones, si informes_auditoria tiene origen y resumen, y los controles que ya existen de celdas con consulta y celdas con prioridad baja. Que cada control diga OK o FALLA.

3. Migraciones. Crea database/migraciones/ con un archivo por enmienda de esquema pendiente de aplicar sobre una base existente, E15, E19 y E22, cada uno idempotente: que no falle si la columna o la tabla ya existe, usando las comprobaciones de information_schema o IF NOT EXISTS. Así puedo actualizar una base con datos sin reimportar. Prueba cada migración en una base temporal que borres al terminar, dos veces seguidas, y dime que la segunda ejecución no cambió nada.

4. Documentación. En README.md agrega una sección Montaje de la base con el orden de importación, el paso del usuario de solo lectura, el uso de las migraciones y una nota de solución de problemas: si MySQL de XAMPP se apaga de golpe y aparece el error 176 de Aria con checksum incorrecto en mysql.db, se repara con REPAIR TABLE mysql.db y se vuelven a conceder los permisos del usuario de solo lectura. Aclara que MySQL debe detenerse con Stop desde el panel de XAMPP.

5. Bitácora. Agrega este prompt literal a la sección A de docs/bitacora-dia5.md y una línea en la sección D con los archivos nuevos. Declara en design.md una enmienda E23 que indique que las migraciones son idempotentes y que mcp_usuario.sql cubre las dos cuentas.

Al final dime qué archivos creaste o cambiaste y si necesito reimportar algo.
```

### A.6 Lectura del .env en el servidor MCP

La enmienda pedida como E24 se declaró como E25, porque E24 ya eran las migraciones idempotentes.

```text
El servidor MCP preverix, lanzado desde VS Code con envFile, responde que faltan MCP_DB_HOST, MCP_DB_NAME, MCP_DB_USER, MCP_DB_PASSWORD y MCP_PHP_BIN aunque .env los tiene. Haz que mcp/servidor.py cargue el archivo .env de la raíz del proyecto por sí mismo cuando alguna de esas variables no esté en el entorno del proceso, con un lector simple que ignore comentarios y líneas vacías, quite espacios y comillas alrededor del valor, tolere finales de línea de Windows y nunca sobrescriba una variable ya definida. Sin dependencias nuevas. No imprimas ni registres ningún valor, solo los nombres de las que faltan. Asegura que el subproceso que ejecuta el CLI de PHP reciba esas variables. Prueba arrancando el servidor sin ninguna variable de entorno y llamando a ver_expediente y a ver_vacios, y dime el resultado de cada una. Anota el cambio en la sección D de docs/bitacora-dia5.md y como enmienda E24 en design.md, con este prompt literal en la sección A. No hagas commit.
```

### A.7 Mitad real de la prueba A2

La enmienda pedida como E24 se declaró como E26, porque E24 eran las migraciones idempotentes y E25 el .env del servidor MCP.

```text
Necesito ejecutar la mitad real de la prueba A2 del Día 5, que hoy está marcada como falta en el seed: registrar una afirmación confirmada por el cliente que cambie el estado de una celda del mapa. Sin comillas angulares y con pocos paréntesis. No hagas commit.

1. Diseña el caso. Revisa el mapa con la base del seed y elige una celda que hoy esté en Solo sugerida, entre materiales y almacenes por profesional o usuario técnico de mantenimiento por profesional, cuyo cargo tenga afirmaciones solo sugeridas. Define cómo pasarla a un estado superior usando el flujo real de la app, ya sea la pantalla de Extraer afirmaciones con una fuente de tipo oficial del cliente o la pantalla de registro de afirmaciones, la que sea más estable. Que la fuente tenga fecha del dato, para que el estado sea Con evidencia del cliente y no quede con vigencia pendiente.

2. Dame el texto exacto. Si hace falta un texto de fuente que no está en el seed, agrégalo en database/seed.sql y en una migración idempotente nueva dentro de database/migraciones, sin cambiar la estructura de tablas ni los datos que ya existen. El texto debe ser corto, claramente simulado con códigos DEMO, y su cita literal debe poder extraerse tal cual. Dime qué fuente elegir y el texto para copiar, listo para pegar, que no se rechace por no coincidir con el guardado.

3. Pruébalo de punta a punta en una base temporal que borres al terminar: carga el esquema y el seed, ejecuta el flujo, audita antes y después, y confirma que la celda cambia exactamente como dices, de qué estado a cuál. Si el flujo necesita llamar a Gemini, dime qué resultado espero ver y aclara cuáles pasos dependen de que el modelo responda igual, para que sepa qué riesgo corro al grabarlo en vivo. Prefiere el camino que no dependa de Gemini si existe.

4. Reversibilidad. Agrega a database/reiniciar_demo.sql, o a un archivo nuevo database/reiniciar_a2.sql, lo necesario para deshacer ese cambio y poder repetir la prueba sin reimportar, sin tocar las demás afirmaciones. Que diga cómo comprobar que quedó limpio.

5. Documentación. Reemplaza el marcador de la línea 100 de docs/pruebas-dia5.md con el procedimiento y el texto reales, con el estado esperado de la celda antes y después. Declara el cambio del seed y de la migración en design.md como enmienda E24 y en la sección D de docs/bitacora-dia5.md, y agrega este prompt literal a la sección A.

Al final dime: la celda elegida, la fuente, el texto para pegar, el estado antes y después, qué reimportar o aplicar sobre mi base actual sin perder las extracciones, y el comando para deshacerlo.
```

## B. Versiones del prompt del agente

| Versión | Fecha | Cambio respecto de la anterior | Motivo |
|---|---|---|---|
| v1 | 2026-12-08 | Primera versión, en `prompts/estratega_v1.md`. Lista las cuatro herramientas del servidor MCP, pide consultar `ver_expediente` y `ver_vacios` antes de responder y fija siete reglas: citar el código de la afirmación o del cargo, separar pertinencia y confianza con la confianza según el estado de evidencia, convertir lo sugerido o pendiente en una tarea de verificación, contactar solo por el canal oficial de proveedores, no inventar solicitudes de cotización, licitaciones ni personas, rotular lo simulado y rechazar todo pedido de modificar la base. Pide un único bloque JSON con `plan_r01` de 5 a 8 pasos, `vacios_que_limitan_el_plan` y la advertencia exacta, y que cada acción empiece por el nombre de su hito. | Ruta B, E20: el agente es el chat de VS Code en modo Agente y su salida la valida `validar_plan_r01()`. |

El auditor no tiene prompt: por E16 es código sin modelo.

## C. Archivo y función del auditor y de la validación del plan

### Auditor

| Regla | Archivo | Función |
|---|---|---|
| No cuentan las afirmaciones históricas, por versión o por vigencia | `app/auditor/reglas.php` | `auditor_cuenta()` |
| Estado No aplica | `app/auditor/reglas.php` | `auditor_estado_celda()` |
| Estado Con evidencia del cliente | `app/auditor/reglas.php` | `auditor_es_evidencia_cliente()`, llamada desde `auditor_estado_celda()` |
| Estado Evidencia parcial | `app/auditor/reglas.php` | `auditor_es_evidencia_parcial()` y `auditor_es_fuerte_sin_fecha()`, que da el motivo `vigencia_pendiente` |
| Estado Solo sugerida | `app/auditor/reglas.php` | `auditor_estado_celda()`, cuando ninguna regla anterior se cumple |
| Estado Sin evidencia | `app/auditor/reglas.php` | `auditor_estado_celda()` |
| Qué es un vacío | `app/auditor/reglas.php` | `auditor_es_vacio()` |
| Tarea correctiva con las consultas de E15 | `app/auditor/reglas.php` | `auditor_tarea()` |
| Tarea de los cargos Fuera de la matriz | `app/auditor/reglas.php` | `auditor_tarea_fuera_de_matriz()` |
| Frase de cierre literal | `app/auditor/reglas.php` | `auditor_resumen()` y la constante `AUDITOR_FRASE_CIERRE` |
| Nunca cobertura total | `app/auditor/reglas.php` | `auditor_texto_permitido()`, aplicada a todo el informe en `auditor_armar_informe()` |
| Asignación por familia y nivel y lista Fuera de la matriz | `app/auditor/auditor.php` | `auditor_armar_informe()` |
| Lectura de la base | `app/auditor/auditor.php` | `auditar_matriz()` y `auditor_leer_celdas()` |
| Simulación de solo lectura | `app/auditor/auditor.php` | `auditar_simulacion_cobertura_total()` |
| Pantalla del mapa y Guardar informe | `app/mapa.php` | Sin función propia: llama a `auditar_matriz()` o a la simulación |
| Endpoint, solo GET | `app/api/auditoria.php` | Llama a `auditar_matriz()` |
| Auditor para el servidor MCP | `app/auditor/cli.php` y `mcp/servidor.py` | `auditar_matriz()` con `preverix_ro`; herramienta `ver_vacios()` |

### Validación del plan

Todas las reglas están en `app/plan/validador.php`. La función `validar_plan_r01()` decodifica el texto con `plan_decodificar()`, lee la base con una conexión de solo lectura y llama a una función por regla.

| Regla | Comprueba | Función |
|---|---|---|
| A | JSON válido, un solo bloque, campos completos sin campos de más, tipos, pasos numerados desde 1 y confianza alta, media o baja | `validar_regla_a_esquema()` |
| B | De 5 a 8 pasos | `validar_regla_b_cantidad()` |
| C | Pertinencia alta, media o baja | `validar_regla_c_pertinencia()` |
| D | Cada afirmación citada existe y está vigente; un paso que no es de verificación cita al menos una | `validar_regla_d_citas()` |
| E | La confianza no supera la del peor estado citado; lo sugerido o pendiente exige confianza baja y verificación | `validar_regla_e_confianza()`, con `plan_confianza_permitida()` y `plan_es_evidencia_debil()` |
| F | Código de cargo existente o canal oficial de proveedores | `validar_regla_f_cargo_o_canal()` |
| G | Sin correos, direcciones web ni redes sociales | `validar_regla_g_contactos()` |
| H | Un paso sobre un cargo DEMO-, o que cita una fuente simulada, lleva simulado verdadero | `validar_regla_h_simulado()` |
| I | Advertencia exacta y sin promesas de una solicitud de cotización | `validar_regla_i_advertencia()` |
| J | Orden de los seis hitos de R01 y etapas de registro, categoría, interlocutor y presentación; la que falta se informa como vacio_que_limita_el_plan sin bloquear | `validar_regla_j_hitos()`, con `plan_hito_del_paso()` |
| Conexión de solo lectura | `SET SESSION TRANSACTION READ ONLY` | `db_solo_lectura()` en `app/db.php` |
| Aceptar plan | Vuelve a validar y guarda el plan y sus pasos como acciones pendientes, una sola vez por plan | `aceptar_plan_r01()` en `app/plan.php` |

Pruebas del 2026-12-08 en una base aparte: 17 casos, con al menos uno por regla, más un plan válido con y sin marcas de bloque de código y una escritura rechazada por la conexión de solo lectura. Todos dieron el resultado esperado.

### Reporte R01 y endpoints para n8n

| Regla | Archivo | Función |
|---|---|---|
| El reporte lee solo con la conexión de solo lectura y no escribe | `app/reporte.php` | `db_solo_lectura()`, `reporte_leer_plan()`, `reporte_leer_pasos()`, `reporte_leer_afirmaciones()` |
| Vacíos del mapa al generar el reporte | `app/auditor/auditor.php` | `auditar_matriz()` |
| El reporte no dice cobertura total ni promete una cotización; si lo hiciera, responde 500 | `app/reporte.php` | `reporte_texto_permitido()`, con `auditor_texto_permitido()` y `plan_promete_cotizacion()` |
| Detector de promesas de cotización, compartido con la regla I | `app/plan/validador.php` | `plan_promete_cotizacion()` |
| Token de n8n: configurado, de 32 caracteres o más y distinto del ejemplo; 401 si falta o no coincide | `app/api/token.php` | `api_env()`, `api_token_configurado()`, `api_exigir_token()` |
| `auditoria.php` solo GET, con token si llega o si `AUDITORIA_EXIGE_TOKEN=1` | `app/api/auditoria.php` | código de la página, con `api_exigir_token()` |
| `informe.php` solo POST con JSON y token; resumen de 20 a 1000 caracteres, sin correos, direcciones web, cobertura total ni promesas | `app/api/informe.php` | `informe_validar_resumen()` |
| Origen pantalla con informe completo u origen n8n solo con resumen | `database/schema.sql` | restricción `chk_informes_origen` |

Pruebas del 2026-12-08 en una base aparte, con el servidor de PHP en el puerto 8099:

- Los cinco casos pedidos dieron 200, 401, 201, 422 y 422.
- También respondieron como se esperaba:
  - token errado, 401;
  - POST sin token, 401;
  - GET a `informe.php` y PUT a `auditoria.php`, 405;
  - resumen corto, campo extra, cuerpo que no es JSON y Content-Type de texto, 422;
  - texto con dirección web, cobertura total y promesa de cotización, 422 con los tres motivos;
  - resumen de 1000 caracteres exactos, 201.
- El reporte sin plan mostró el aviso. Con plan mostró las 6 filas y las 4 afirmaciones citadas, y no cambió los conteos de la base.
- El validador volvió a dar 0 fallos después de mover el detector de promesas a `plan_promete_cotizacion()`.

## D. Enmiendas a design.md

| Enmienda | Qué decía | Qué dice ahora | Por qué |
|---|---|---|---|
| E15, consultas y prioridades de la matriz | `celdas_matriz` no guardaba las consultas del D0, y las celdas 4 y 7 tenían prioridad media. | `consulta_es` y `consulta_en`, TEXT NULL, con las consultas del D0 en las celdas 2, 3 y 8 y NULL en las demás. Las celdas 4 y 7 pasan a prioridad baja. Está en §3.1 y §4.2. | La tarea correctiva debe citar las consultas planificadas, y la matriz debe coincidir con la sección F del D0. |
| E16, auditor en código | §2 y §4.2 describían un auditor con Gemini y n8n, con prompt `auditor_v1`, y el resumen sin vacíos detectados en lo registrado. | Auditor determinista en PHP, sin modelo. Cinco estados con prioridad, asignación por familia y nivel, lista Fuera de la matriz, salida por celda con tarea y consultas, frase de cierre literal, simulación de solo lectura, endpoint solo GET y guardado solo desde la pantalla. Está en §2, §4.2 y §5. | El auditor no puede llamar a ningún modelo; las reglas en código se pueden señalar y probar. |
| E17, herramienta `ver_vacios` | E12 limitaba el servidor MCP a `buscar_cargos` y `ver_afirmaciones`. | `ver_vacios()` ejecuta `app/auditor/cli.php` con `MCP_PHP_BIN` y obtiene el informe de `auditar_matriz()` con `preverix_ro`, sin reimplementar las reglas. Está en §4.4 y en `mcp/README.md`. | Una sola lógica para la pantalla, el endpoint y el MCP, con la garantía de solo lectura en la base. |
| E18, herramienta `ver_expediente` | El servidor MCP tenía `buscar_cargos`, `ver_afirmaciones` y `ver_vacios`, y las afirmaciones no tenían un código para citarlas. | Cuarta herramienta de solo lectura: expediente, seis hitos de R01 en orden, cargos con su estado de evidencia y los códigos `AF-` de sus afirmaciones, afirmaciones de la organización y fuentes con su tipo. `ver_afirmaciones` también devuelve el código. Está en §4.4 y en `mcp/README.md`. | El agente necesita ver la ruta y la evidencia completas para proponer y citar cada paso. |
| E19, validación del plan y pantalla Importar plan | §4.3 tenía una salida con `cargo_id` y `fuente_id` y no decía cómo se valida ni cómo se guarda el plan. | `validar_plan_r01()` con las reglas A a J, pantalla `app/plan.php` con Validar y Aceptar plan, tabla `planes_r01` y nueve columnas en `acciones`. Aceptar solo guarda acciones pendientes. Está en §3.1, §4.3 y §5. | Que el código decida qué se acepta, y que aceptar no cambie la evidencia. |
| E20, ruta B | §2 y §4.3 describían un estratega con n8n y Gemini. | El estratega es el chat de VS Code en modo Agente con el servidor MCP, y el plan se pega en Importar plan. Está en §2 y §4.3. | Mantener el principio de que el agente propone y la persona confirma con menos piezas. |
| E21, Reporte R01 | P-06 dejaba el reporte imprimible como pendiente. | `app/reporte.php`, menú Reporte R01: plan aceptado más reciente con pertinencia y confianza separadas, afirmaciones citadas, rótulos Verificación y Simulado, vacíos del mapa con motivo y tarea, frase de cierre, advertencia, fecha de generación y versión del prompt. Solo lectura, aviso si no hay plan, estilos de impresión A4 y detector de textos prohibidos antes de mostrar. Está en §4.3 y §5. | Entregar el resultado del Día 5 en una página que no pueda prometer más de lo que dicen las fuentes. |
| E22, endpoints para n8n y flujo de resumen | §2.3 describía un auditor en n8n que entregaba el informe a la aplicación, y E16 lo había retirado. | `X-Preverix-Token` contra `N8N_TOKEN` del `.env`; `auditoria.php` con token opcional u obligatorio; `informe.php` solo POST que valida el resumen y lo guarda con origen n8n; `informes_auditoria` con `origen` y `resumen`; flujo de cinco nodos en `n8n/flujo_auditoria.json`. n8n solo lee y resume; la escritura la valida y la hace el código. Está en §2.3, §2.4, §3.3, §4.3 y §7. | Usar n8n y Gemini solo para resumir, sin darles acceso a la base ni la decisión de qué se guarda. |
| E23, reinicio de la demostración | `trg_acciones_no_borrar` impedía borrar cualquier acción, así que volver al arranque exigía reimportar. | `database/reiniciar_demo.sql` borra en una transacción las acciones de planes, los planes y los informes de n8n. El trigger solo lo permite para acciones con `plan_id` y con `@preverix_reiniciar_demo = 1`. Está en §4.3 y en `docs/pruebas-dia5.md`. | Repetir la grabación sin perder lo demás y sin quitar el trigger, ni siquiera por un momento. |
| E24, migraciones idempotentes y cuentas de solo lectura | Una base existente solo se actualizaba reimportando, con pérdida de datos. `mcp_usuario.sql` no documentaba su comprobación. | Archivos nuevos: `database/migraciones/e15_celdas_consultas.sql`, `e19_planes_r01.sql`, `e22_informes_origen.sql` y `e23_reinicio_demo.sql`, todos idempotentes. Archivos cambiados: los controles OK o FALLA al final de `database/seed.sql`, las consultas SHOW GRANTS comentadas en `database/mcp_usuario.sql` y la sección Montaje de la base en `README.md`. `mcp_usuario.sql` cubre preverix_ro en localhost y en 127.0.0.1 con solo SELECT. Está en §3.6. | Montar y actualizar la base de forma reproducible, sin ALTER sueltos ni reimportaciones forzadas. |
| Sin enmienda, corrección ortográfica de rótulos | El mapa y el reporte mostraban los códigos de motivo con guiones bajos cambiados por espacios, como Sin confirmacion del cliente y Sin evidencia publica. La tabla de afirmaciones del reporte mostraba Organizacion, Titulo original y Razon social. | `AUDITOR_MOTIVOS` y `auditor_motivo_etiqueta()` en `app/auditor/reglas.php` dan la etiqueta con tilde. `auditar_matriz()` agrega a cada celda el campo `motivo_etiqueta`, que también llega al endpoint y a `ver_vacios`. `etiqueta_enum()` en `app/enum.php` gana las etiquetas de entidades, atributos y tipos de fuente. Los códigos de motivo, las reglas y la frase de cierre no cambian. | Ortografía en lo que ve la persona, sin tocar los identificadores que usan las reglas y las pruebas. |
| E25, el servidor MCP lee el .env | El servidor solo leía `MCP_DB_*` y `MCP_PHP_BIN` del entorno del proceso. Lanzado desde VS Code con `envFile`, a veces respondía que faltaban. | `_cargar_env_si_falta()` y `_leer_env()` en `mcp/servidor.py` completan desde el `.env` de la raíz solo las cinco variables que falten, sin sobrescribir las definidas y sin dependencias nuevas. Por stderr solo salen los nombres de las que faltan. `_entorno_php()` las pasa al subproceso de `cli.php`. Está en §4.4 y en `mcp/README.md`. | Que el servidor funcione aunque el cliente MCP no aplique `envFile`, sin exponer valores. |
| Sin enmienda, impresión del Reporte R01 | La primera hoja salía casi vacía: la regla general de impresión evita cortar tarjetas y pasaba entera la tarjeta del plan a la segunda hoja. En la tabla del plan los encabezados se montaban y los rótulos se partían en varias líneas. El cierre mostraba la frase de cierre también con vacíos. | En `app/assets/estilo.css`, las tarjetas del reporte pueden partirse y solo las filas no se cortan. La tabla del plan, `tabla-plan`, va a ancho completo en A4 con anchos fijos por columna; Cargo o canal y Rótulo son más anchas y tienen ancho mínimo, y los rótulos Verificación, Acción y Simulado usan white-space nowrap. Las palabras ya no se parten a la mitad en ninguna tabla del reporte. En `app/reporte.php`, la frase de cierre aparece solo sin vacíos; con vacíos aparecen el resumen del auditor y la advertencia. No cambian las reglas, el detector ni la lectura de datos. Comprobado con un PDF A4 de Edge: el plan empieza en la primera hoja. El detector del reporte y las pruebas del auditor siguen pasando. | Que el PDF de la prueba A5 salga limpio y que el cierre no muestre una frase que no aplica. |
| E26, fuente oficial para la prueba A2 | La mitad real de A2 estaba marcada como falta en el seed: ninguna fuente oficial con texto nombraba un cargo de una celda en Solo sugerida. | Fuente nueva DEMO-A2-F, oficial del cliente, simulada, con fecha del dato 2026-11-20 y texto que nombra a DEMO-C10, en `database/seed.sql` y en `database/migraciones/e26_fuente_a2.sql`, idempotente. Control de fuentes de 9 a 10 y dos controles nuevos. `database/reiniciar_a2.sql` pasa a histórico las afirmaciones vigentes de esa fuente. Sin cambios de estructura ni de filas existentes. Está en §3.6. | Poder grabar A2 con un cambio real de celda, sin depender de Gemini y repitiéndolo sin reimportar. |

## E. Ruta elegida y decisiones sobre n8n

Ruta elegida: B, enmienda E20. El agente estratega es el chat de VS Code en modo Agente, conectado al servidor MCP `preverix` y guiado por `prompts/estratega_v1.md`. El plan llega a la aplicación cuando la persona lo pega en la pantalla Importar plan.

Motivo: se conserva el principio de que el agente consulta y propone, la persona confirma y el código escribe, sin agregar una pieza más. El agente solo tiene herramientas de solo lectura con `preverix_ro`, y la decisión de qué se guarda queda en `validar_plan_r01()` y en el botón Aceptar plan, con token CSRF.

Decisiones sobre n8n:

- n8n no audita ni planifica: el auditor es código, por E16, y el estratega es el chat de VS Code, por E20.
- Desde E22, n8n solo resume: lee `auditoria.php`, pide a Gemini cinco líneas y manda el resumen a `informe.php`, que lo valida y lo guarda. La llamada a Gemini de n8n tampoco se cuenta en `llamadas_ia`.
- Pendiente: decidir si n8n queda en local, con Docker o npx en la misma máquina que XAMPP, o si se expone con ngrok. Con ngrok, los endpoints quedarían en internet y dependerían solo del token, así que hace falta revisar antes los riesgos de esa exposición. Hasta decidirlo, se usa en local.
- Como PREVERIX no llama al modelo del chat, esas llamadas no se cuentan en `llamadas_ia`.
- `schemas/estratega_salida.schema.json` queda sin uso: el esquema lo comprueba la regla A del validador.
