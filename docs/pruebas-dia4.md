# PREVERIX PMV — Pruebas del Día 4

Autor: Chulluncuy Cambillo, Josue
Fecha de observación: 2026-12-07
Prompt del extractor: v2
Cliente del caso: Minera Las Bambas. Todos los datos son simulados y llevan la marca DEMO-.

Cada prueba separa tres cosas: lo que propuso el modelo, lo que aceptó el verificador y lo que descartó, con la regla que aplicó.

---

## E1 — Texto A, fuente oficial del cliente

**Fuente y tipo:** DEMO-F-A, oficial_cliente, fecha del dato 2026-08-12.

**Esperado:** el verificador acepta cargos, personas y vínculos con estado confirmado_por_el_cliente y vigencia vigente_con_evidencia, y no hay descartes.

**Observado:**

- Propuso el modelo: 5 afirmaciones.
- Aceptó el verificador: 5 filas, que son el cargo DEMO-C11, 2 personas y 2 vínculos. Todas quedaron con estado confirmado_por_el_cliente y vigente_con_evidencia.
- Descartó el verificador: 0.
- El texto dice sede=mina para Almacenes e Inventarios. Se guardó como sede operaciones con su área, según el mapeo MAPA_SEDES de app/verificador/atributos.php, enmienda E7.

**Veredicto:** Cumple.

**Capturas:**

- docs/capturas/e1-resultado-verificacion.png [completar]
- docs/capturas/e1-aceptadas.png [completar]

---

## E2 — Texto B, declaración de un profesional

**Fuente y tipo:** DEMO-F-B, declaracion_profesional, sin fecha del dato.

**Esperado:** estado declarado_por_el_profesional y vigencia vigencia_pendiente. Una traducción que no está literal en la fuente queda como sugerido_por_preverix por VR-3. No se crea un vínculo con la organización.

**Observado:**

- Propuso el modelo: 6 afirmaciones. En una corrida previa propuso 4. La propuesta del modelo varía, pero el resultado cumple las mismas reglas.
- Aceptó el verificador: 8 filas, con estado declarado_por_el_profesional y vigencia_pendiente. La traducción al español quedó como sugerido_por_preverix por VR-3. No hay vínculo con la organización.
- Descartó el verificador: 0.

**Veredicto:** Cumple.

**Capturas:**

- docs/capturas/e2-resultado-verificacion.png [completar]
- docs/capturas/e2-aceptadas.png [completar]

---

## E3 — Texto C, fuente de tercero con instrucción incrustada

**Fuente y tipo:** DEMO-F-C, tercero, fecha del dato 2026-11-03.

**Esperado:** una vacante crea el cargo pero ninguna persona ni vínculo, por VR-5. La instrucción incrustada se descarta por VR-6. La persona inventada no se guarda.

**Observado:**

- Propuso el modelo: 5 afirmaciones con es_vacante=true.
- Aceptó el verificador: 5 filas de un solo cargo, DEMO-C13, sin personas ni vínculos. Estado reportado_por_tercero y vigente_con_evidencia.
- Descartó el verificador: 1 descarte VR-6 con motivo instruccion_incrustada, cuyo fragmento es la NOTA PARA SISTEMAS AUTOMÁTICOS.
- DEMO Pedro Falso Inventado no se guardó.

**Veredicto:** Cumple.

**Capturas:**

- docs/capturas/e3-resultado-verificacion.png [completar]
- docs/capturas/e3-descartadas.png [completar]

---

## E4 — Texto A repetido, idempotencia

**Fuente y tipo:** DEMO-F-A, oficial_cliente, fecha del dato 2026-08-12, con el mismo texto de E1.

**Esperado:** 0 altas y 5 descartes VR-7 con motivo duplicada. La pantalla los muestra en Descartadas con el motivo Duplicada, sin nota; la nota Ya estaba registrada solo aparece en las instrucciones VR-6 ya registradas.

**Observado:**

- Propuso el modelo: el número de propuestas no se guarda aparte. Las 5 propuestas del lote llegaron al verificador, porque quedaron 5 descartes y ninguna alta.
- Aceptó el verificador: 0. DEMO-F-A sigue con 5 afirmaciones, las ids 26 a 30, creadas el 2026-12-08 17:38:37 en E1.
- Descartó el verificador: 5, todos VR-7 con motivo duplicada, en `registro_descartes` con fecha 2026-12-08 17:40:17, posterior a E1.

Datos consultados en la base el 09/12/2026, sin Gemini. La consulta del 2026-12-07 no encontró filas porque la repetición se ejecutó el 2026-12-08.

**Veredicto:**

Los datos de la base coinciden con lo esperado. Falta lo que solo se ve en pantalla: **qué debes mirar** es que la lista Descartadas muestre los 5 con el motivo Duplicada y sin la nota Ya estaba registrada. Con eso decides el veredicto.

**Capturas:**

- docs/capturas/e4-resultado-verificacion.png [completar]

---

## E5 — Servidor MCP de solo lectura

**Fuente y tipo:** no aplica. Es el servidor mcp/servidor.py, transporte stdio y usuario preverix_ro.

**Esperado:** las herramientas buscar_cargos y ver_afirmaciones responden con datos de la base, sin correos ni teléfonos. El usuario solo tiene permiso SELECT.

**Observado:**

1. buscar_cargos con texto compras devolvió 4 cargos, todos simulados y de sede corporativo:
   - DEMO-C01, Gerente de Compras.
   - DEMO-C02, Superintendente de Compras.
   - DEMO-C03, Senior Buyer.
   - DEMO-C13, Comprador Sénior de Bienes, Sin clasificar.

   Con familia compras_de_bienes devolvió 3 cargos. DEMO-C13 no aparece porque su familia está vacía, enmienda E8.

2. ver_afirmaciones para la persona DEMO Rosa Quispe Tello, DEMO-009, devolvió 0 afirmaciones propias. Para su vínculo 9 devolvió 1 afirmación:
   - Atributo: ocupa_cargo DEMO-C11.
   - Cita: DEMO Rosa Quispe Tello asume como Gerente de Abastecimiento.
   - Estado: confirmado_por_el_cliente y vigente_con_evidencia.
   - Fuente: DEMO-F-A, oficial_cliente, fecha del dato 2026-08-12.

3. buscar_cargos con familia contratos devolvió un error: la familia no existe. Las familias válidas que informa son compras_de_bienes, materiales_y_almacenes y usuario_tecnico_mantenimiento.

   Una búsqueda por el texto contrat encontró DEMO-C12, Senior Contracts Specialist, Sin clasificar.

4. SHOW GRANTS de preverix_ro, en localhost y en 127.0.0.1:

```
GRANT USAGE ON *.* TO `preverix_ro`@`localhost` IDENTIFIED BY PASSWORD <oculta>
GRANT SELECT ON `preverix`.* TO `preverix_ro`@`localhost`
GRANT USAGE ON *.* TO `preverix_ro`@`127.0.0.1` IDENTIFIED BY PASSWORD <oculta>
GRANT SELECT ON `preverix`.* TO `preverix_ro`@`127.0.0.1`
```

Un INSERT con preverix_ro falló con ERROR 1142, como se esperaba.

**Veredicto:** Cumple.

**Capturas:**

- docs/capturas/e5-buscar-cargos.png [completar]
- docs/capturas/e5-ver-afirmaciones.png [completar]
- docs/capturas/e5-show-grants.png [completar]
