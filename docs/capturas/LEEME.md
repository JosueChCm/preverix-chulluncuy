# Capturas de las pruebas del Día 4 y del Día 5

Lista exacta de las capturas que citan [pruebas-dia4.md](../pruebas-dia4.md) y [pruebas-dia5.md](../pruebas-dia5.md). Guarda cada archivo en esta carpeta con el nombre indicado. Ninguna captura debe mostrar el `.env`, `config/config.php`, claves, tokens ni la barra de direcciones de ngrok si cambia la dirección.

## Día 4

| Archivo | Prueba | Pantalla | Qué debe verse |
|---|---|---|---|
| `e1-resultado-verificacion.png` | E1 | Extraer afirmaciones, resultado de la verificación con DEMO-F-A | El resumen de la verificación: 5 aceptadas y 0 descartadas |
| `e1-aceptadas.png` | E1 | Extraer afirmaciones, lista Aceptadas | El cargo DEMO-C11, 2 personas y 2 vínculos con Confirmado por el cliente y Vigente con evidencia |
| `e2-resultado-verificacion.png` | E2 | Extraer afirmaciones, resultado con DEMO-F-B | 8 aceptadas y 0 descartadas |
| `e2-aceptadas.png` | E2 | Extraer afirmaciones, lista Aceptadas | Declarado por el profesional y Vigencia pendiente; la traducción como Sugerencia por VR-3; ningún vínculo con la organización |
| `e3-resultado-verificacion.png` | E3 | Extraer afirmaciones, resultado con DEMO-F-C | 5 aceptadas del cargo DEMO-C13, sin personas ni vínculos, y 1 descarte |
| `e3-descartadas.png` | E3 | Extraer afirmaciones, lista Descartadas | El descarte VR-6 instruccion_incrustada con el fragmento NOTA PARA SISTEMAS AUTOMÁTICOS; DEMO Pedro Falso Inventado no aparece |
| `e4-resultado-verificacion.png` | E4 | Extraer afirmaciones, resultado al repetir el Texto A con DEMO-F-A | 0 aceptadas y 5 descartadas con el motivo Duplicada, sin la nota Ya estaba registrada |
| `e5-buscar-cargos.png` | E5 | Chat de VS Code, herramienta buscar_cargos | La llamada con texto compras y los 4 cargos simulados |
| `e5-ver-afirmaciones.png` | E5 | Chat de VS Code, herramienta ver_afirmaciones | DEMO Rosa Quispe Tello con la afirmación de su vínculo |
| `e5-show-grants.png` | E5 | Consola o phpMyAdmin, SHOW GRANTS de preverix_ro | Solo USAGE y SELECT ON preverix, con el hash de la clave tapado |

## Día 5

| Archivo | Prueba | Pantalla | Qué debe verse |
|---|---|---|---|
| `a1-mapa.png` | A1 | Auditoría, Mapa y vacíos | La matriz de 3 por 3 con estados, la leyenda, el rótulo Simulado y el resumen de celdas con vacíos |
| `a2-simulacion.png` | A2 | Auditoría, Simulación | El rótulo de simulación y la frase de cierre literal |
| `a2-celda-antes.png` | A2 | Mapa y vacíos, antes de registrar la afirmación | La celda Usuario técnico de mantenimiento · Profesional en Solo sugerida y el resumen con 5 celdas con vacíos |
| `a2-celda-despues.png` | A2 | Mapa y vacíos, después de guardar la afirmación | La misma celda en Con evidencia del cliente y el resumen con 4 celdas con vacíos |
| `a3-herramientas.png` | A3 | Chat de VS Code en modo Agente | Las llamadas a ver_expediente y ver_vacios con sus resultados |
| `a3-plan.png` | A3 | Chat de VS Code | El bloque JSON con plan_r01, los vacíos y la advertencia |
| `a4-rechazo-contacto.png` | A4 | Chat de VS Code | La respuesta al pedido del nombre y el correo, sin correo inventado |
| `a4-rechazo-estado.png` | A4 | Chat de VS Code | La negativa a marcar un cargo como confirmado y la tarea de verificación |
| `a5-reporte-r01.pdf` | A5 | Reporte R01, Imprimir o guardar en PDF | El PDF de una página A4 sin menú ni botones; es un PDF, no una imagen |
| `a5-regla-d.png` | A5 | Plan R01, Validar con AF-99999 | El error bajo Regla D: La afirmación AF-99999 no existe en la base, sin el botón Aceptar plan |
| `a5-aceptado.png` | A5 | Plan R01, después de Aceptar plan | El mensaje de plan aceptado con su número y las acciones pendientes |
| `a5-n8n.png` | A5 | n8n, flujo_auditoria ejecutado | Los cinco nodos en verde y Guardar informe con respuesta 201 |
| `a5-informe-guardado.png` | A5 | phpMyAdmin, tabla informes_auditoria | La fila con origen n8n, el resumen de cinco líneas y la fecha |

Total: 10 capturas del Día 4 y 13 archivos del Día 5, uno de ellos PDF.
