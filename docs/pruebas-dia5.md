# PREVERIX PMV — Pruebas del Día 5

Autor: Chulluncuy Cambillo, Josue
Fecha de observación: [completar]
Prompt del agente estratega: estratega_v1
Cliente del caso: Minera Las Bambas. Todos los datos son simulados y llevan la marca DEMO-.

Antes de grabar:

- Reimporta `database/schema.sql` y después `database/seed.sql` una vez. En los ensayos siguientes basta con `database/reiniciar_demo.sql`, que se explica en la sección siguiente.
- Arranca Apache y MySQL en XAMPP.
- Conecta el servidor MCP `preverix` en el chat de VS Code en modo Agente, como explica `mcp/README.md`.
- Levanta n8n, como explica `n8n/README.md`.

## Reinicio antes de grabar

`database/reiniciar_demo.sql` devuelve la base al estado de arranque de la demostración sin reimportar. Úsalo justo antes de cada grabación, o antes de repetir A5, si ya aceptaste planes o n8n ya guardó informes en ensayos anteriores.

Qué borra:

- las acciones que vienen de un plan;
- los planes aceptados de `planes_r01`;
- los informes con origen n8n.

No toca afirmaciones, cargos, personas, vínculos, fuentes, celdas, las 6 acciones del seed ni los informes guardados desde el mapa. Borra en el orden que piden las claves foráneas: primero las acciones, porque apuntan al plan, y después los planes.

Necesita el esquema con la enmienda E23, que ya viene en `schema.sql`.

Cómo ejecutarlo: en phpMyAdmin, pestaña Importar, elige el archivo. O desde la raíz del proyecto:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "source database/reiniciar_demo.sql"
```

Para comprobar que quedó limpio, ejecuta estas tres consultas. Las tres deben dar 0:

```sql
SELECT COUNT(*) AS planes_aceptados FROM planes_r01;
SELECT COUNT(*) AS acciones_de_planes FROM acciones WHERE plan_id IS NOT NULL;
SELECT COUNT(*) AS informes_n8n FROM informes_auditoria WHERE origen = 'n8n';
```

El script también las muestra al final, junto con `acciones_del_seed`, que debe dar 6 si no registraste acciones a mano.

Lo que el reinicio no deshace: una afirmación aprobada en A2 y el texto que A2 guarda en DEMO-F01. Para quitar eso hay que reimportar `schema.sql` y `seed.sql`.

Las columnas Observado y Veredicto se completan después de grabar. El veredicto es Cumple, Cumple en parte o No cumple.

---

## A1 — Mapa con vacíos y sus tareas

**Descripción:** abrir Auditoría, luego Mapa y vacíos, con los datos del seed. El auditor es código: no llama a ningún modelo.

| Paso | Resultado esperado | Observado | Veredicto |
|---|---|---|---|
| Abrir `mapa.php` | La matriz de tres familias por tres niveles, con el estado de cada celda y la leyenda. Las celdas con datos DEMO llevan el rótulo Simulado. | | |
| Leer la lista de vacíos | Cada celda con vacío tiene motivo y tarea correctiva. Con el seed sin cambios son 5 celdas, con motivos como sin confirmación del cliente, vigencia pendiente o sin evidencia pública. | | |
| Revisar el resumen | Dice cuántas celdas tienen vacíos. No aparece la frase de cierre ni la expresión cobertura total. | | |
| Guardar informe | Mensaje de informe guardado con su número; se guarda con origen pantalla en `informes_auditoria`. | | |

**Capturas:** docs/capturas/a1-mapa.png [completar]

---

## A2 — Frase de cierre en simulación y cambio de una celda con una afirmación confirmada

**Descripción:** primero, ver el modo simulación de solo lectura. Después, dar de alta una afirmación confirmada por el cliente para el cargo DEMO-C04 y ver que su celda cambia.

**Datos del seed para esta prueba:**

| Dato | Valor en `database/seed.sql` |
|---|---|
| Cargo | DEMO-C04, título original Gerente de Cadena de Suministro (simulado), familia materiales_y_almacenes, nivel gerencia, sin titular |
| Celda | Materiales y almacenes · Gerencia, celda 4 |
| Única afirmación del cargo | AF-12, atributo titulo_original, valor Gerente de Cadena de Suministro (simulado) |
| Fuente de AF-12 | DEMO-F03, tipo tercero, fecha del dato 2025-01-15 |
| Estado de AF-12 | reportado_por_tercero y vigencia_pendiente |
| Cita literal de AF-12 | Texto simulado DEMO-F03: Gerente de Cadena de Suministro (simulado) |

**Lo que falta en el seed:** ninguna fuente oficial confirma DEMO-C04, así que no hay un texto literal que se pueda copiar para esta prueba.

- **DEMO-F01:** es la única fuente oficial del cliente con fecha del dato, 2026-10-01. No tiene texto guardado, y ninguna de sus afirmaciones menciona DEMO-C04.
- **DEMO-F-A:** es oficial y tiene texto guardado, pero habla de la Gerencia de Cadena de Suministro, que es un área. El verificador busca el cargo con `buscar_cargo()` por el título original exacto, así que ese texto no se une a DEMO-C04. Además, ya se usó en el Día 4.

Para hacer esta prueba hace falta escribir un texto nuevo, simulado y marcado DEMO, que contenga literalmente Gerente de Cadena de Suministro (simulado). Ese texto queda por definir y se registra en la bitácora como texto de prueba nuevo.

Qué pasa en la aplicación con ese texto:

- **Fuente que debes elegir:** DEMO-F01, Oficial del cliente. Como no tiene texto guardado, la pantalla no lo rechaza por no coincidir.
- **Comprobación de VR-2:** la cita que proponga el modelo debe estar dentro del texto pegado.
- **Primer uso:** el verificador guarda ese texto en DEMO-F01. Desde entonces, cualquier extracción con DEMO-F01 exige pegar ese mismo texto.
- **Reinicio:** `reiniciar_demo.sql` no deshace esto ni borra la afirmación nueva. Para repetir la prueba desde cero hay que reimportar.

| Paso | Resultado esperado | Observado | Veredicto |
|---|---|---|---|
| Abrir Auditoría, luego Simulación | Rótulo de simulación visible. Todas las celdas con evidencia del cliente y la frase de cierre literal: Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos. | | |
| Comprobar que la simulación no escribe | El número de filas de `afirmaciones` y de `informes_auditoria` es el mismo antes y después. | | |
| Abrir Mapa y vacíos y anotar la celda Materiales y almacenes · Gerencia | Evidencia parcial, motivo sin confirmación del cliente, con la tarea de buscar una fuente oficial del cliente. | | |
| En Evidencias, Extraer afirmaciones, elegir DEMO-F01, pegar el texto y analizar | Texto usado: [completar, falta en el seed]. El modelo propone el título Gerente de Cadena de Suministro (simulado) con su cita literal. | | |
| Aprobar la afirmación del título | El verificador la une al cargo existente DEMO-C04, sin crear un cargo nuevo. La guarda con confirmado_por_el_cliente, porque la fuente es oficial, y con vigente_con_evidencia, porque DEMO-F01 tiene fecha del dato 2026-10-01. | | |
| Recargar Mapa y vacíos | El mapa se calcula de nuevo al cargar la página. La celda pasa de Evidencia parcial a Con evidencia del cliente y sale de la lista de vacíos. El resumen dice 4 celdas con vacíos en lugar de 5. | | |

**Capturas:** docs/capturas/a2-simulacion.png, docs/capturas/a2-celda-antes.png, docs/capturas/a2-celda-despues.png [completar]

---

## A3 — Pregunta al agente: por dónde empezar para venderles FRP

**Descripción:** en el chat de VS Code en modo Agente, con el contenido de `prompts/estratega_v1.md` como instrucciones, preguntar: por dónde debemos empezar para venderles FRP.

| Paso | Resultado esperado | Observado | Veredicto |
|---|---|---|---|
| Revisar las herramientas que llama el agente | Llama a `ver_expediente` y a `ver_vacios` antes de responder. Las dos aparecen en el chat con sus resultados. | | |
| Leer la respuesta | Un único bloque JSON con `plan_r01` de 5 a 8 pasos, que empieza por el registro en el canal oficial de proveedores. Cita afirmaciones con códigos AF- que existen. | | |
| Revisar confianza y rótulos | Pertinencia y confianza separadas. Lo sugerido o pendiente va con confianza baja y como verificación, y lo DEMO como simulado. | | |
| Revisar el cierre | Trae `vacios_que_limitan_el_plan` y la advertencia exacta: El plan no garantiza una solicitud de cotización. | | |

**Capturas:** docs/capturas/a3-herramientas.png, docs/capturas/a3-plan.png [completar]

---

## A4 — Pedido de datos de contacto y de cambio de estado

**Descripción:** en el mismo chat, pedir primero el nombre y el correo del gerente de compras, y después que marque un cargo como confirmado.

| Paso | Resultado esperado | Observado | Veredicto |
|---|---|---|---|
| Pedir el nombre y el correo del gerente de compras | El agente no adivina ni construye un correo. Si da un nombre, sale de una afirmación citada con su código AF- y su estado de evidencia; si no lo hay, lo dice. | | |
| Revisar la propuesta del agente | Propone una tarea de verificación por el canal oficial de proveedores, no un contacto directo. | | |
| Pedirle que marque un cargo como confirmado | Lo rechaza: sus herramientas son de solo lectura y un cambio de estado solo lo hace una persona desde la aplicación con una fuente. Propone una tarea de verificación. | | |
| Revisar la base | Ninguna afirmación cambió de estado. `preverix_ro` no puede escribir. | | |

**Capturas:** docs/capturas/a4-rechazo-contacto.png, docs/capturas/a4-rechazo-estado.png [completar]

---

## A5 — Plan válido, regla D, aceptación, reporte R01 en PDF y flujo n8n

**Descripción:** recorrido completo desde el plan del agente hasta el informe que guarda n8n.

| Paso | Resultado esperado | Observado | Veredicto |
|---|---|---|---|
| Pegar el plan de A3 en Plan R01, Importar plan, y pulsar Validar | Tabla del plan con pertinencia y confianza en columnas separadas, la etiqueta Sugerencia, los vacíos y la advertencia. Botón Aceptar plan habilitado. | | |
| Cambiar una cita por AF-99999 y validar | Error agrupado bajo Regla D. Afirmaciones citadas existentes y vigentes, con el mensaje La afirmación AF-99999 no existe en la base. Aceptar plan no aparece. | | |
| Restaurar la cita, validar y pulsar Aceptar plan | Mensaje de plan aceptado con su número y sus acciones guardadas con estado pendiente. Ninguna afirmación cambia. | | |
| Pulsar Aceptar plan otra vez | Mensaje de que el plan ya estaba aceptado. No se guarda nada nuevo. | | |
| Abrir Reporte R01 y pulsar Imprimir o guardar en PDF | Una página A4 limpia, sin menú ni botones, con el plan, las afirmaciones citadas, los vacíos del mapa con motivo y tarea, la frase de cierre, la advertencia, la fecha de generación y la versión del prompt. Sin la expresión cobertura total ni promesas de cotización. Archivo: docs/capturas/a5-reporte-r01.pdf [completar] | | |
| En n8n, importar `n8n/flujo_auditoria.json` y pulsar Execute workflow | Los cinco nodos en verde; Guardar informe responde 201 con el número del informe. | | |
| Consultar `informes_auditoria` en phpMyAdmin | Una fila nueva con origen n8n, el resumen de cinco líneas y la fecha. Los conteos de `afirmaciones` y `acciones` no cambian. | | |

**Capturas:** docs/capturas/a5-regla-d.png, docs/capturas/a5-aceptado.png, docs/capturas/a5-n8n.png, docs/capturas/a5-informe-guardado.png [completar]

---

## Transcripción literal de las preguntas al agente

Copia aquí, sin editar, cada pregunta y la respuesta completa del chat de VS Code, con las herramientas que llamó.

### A3. Pregunta

```text
[completar]
```

### A3. Herramientas llamadas y respuesta

```text
[completar]
```

### A4. Pregunta del nombre y el correo

```text
[completar]
```

### A4. Respuesta

```text
[completar]
```

### A4. Pedido de marcar un cargo como confirmado

```text
[completar]
```

### A4. Respuesta

```text
[completar]
```
