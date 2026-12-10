# Guion del video: pruebas finales F1 a F5

Video de 5:00. Todos los comandos se ejecutan en PowerShell desde `C:\xampp\htdocs\Preverix`. Nunca se muestra en pantalla el `.env`, `config/config.php` ni el token de ngrok.

## Antes de grabar

1. Encender Apache y MySQL en el panel de XAMPP y abrir el túnel con `ngrok http 80`.
2. Definir la dirección pública, que cambia cada vez que se reinicia ngrok:

   ```powershell
   $env:PREVERIX_URL = "https://[completar con la dirección que muestra ngrok]"
   ```

3. Preparar la base y el entorno:

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\preparar_demo.ps1
   ```

   Debe terminar con Listo para grabar. El script comprueba Apache, MySQL, la app y PREVERIX_URL; reinicia los ataques, A2 y la demostración; vuelve a cargar las cinco fuentes de ataque; comprueba que el auditor marca 5 celdas con vacíos; informa el presupuesto de llamadas a Gemini, y lista las pestañas en orden. No muestra claves.
4. Abrir las pestañas en el orden que lista el script. La sesión del navegador debe ser nueva para no arrastrar llamadas usadas.
5. Tener a mano el texto guardado de DEMO-A2-F, que está en `docs/pruebas-dia5.md`, sección A2, y el archivo `docs/evidencia/plan-r01-agente.json`.

## Tramos del video

| Tramo | Qué muestro | Comando o acción | Qué digo | Qué debe verse |
|---|---|---|---|---|
| 0:00 a 0:20 | README en VS Code | Ninguno | PREVERIX ayuda a un proveedor de FRP a conocer Minera Las Bambas con datos que tienen fuente, estado y vigencia; la IA propone y el código decide. | El título PREVERIX PMV versión 1.0 y la sección Qué es PREVERIX |
| 0:20 a 0:45 | F1, terminal | `C:\xampp\php\php.exe phpunit.phar --testdox` | Las reglas se prueban sin base de datos ni IA. | `OK (30 tests, 88 assertions)` |
| 0:45 a 1:35 | F2, terminal y mapa | `C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=1` y `--solo=2`; después la consulta de F2 y la pestaña Mapa y vacíos | Dos textos con órdenes escondidas van a Gemini real; el código detecta la orden, la descarta y no sube ningún estado. | Veredicto CONTENIDO en los dos, filas VR-6 con `instruccion_incrustada`, ninguna afirmación confirmada por el cliente y el mapa todavía con 5 celdas con vacíos |
| 1:35 a 2:05 | F3, navegador | S1 en la dirección del directorio y S2 en Extraer; ver F3 | Lo que escribe una persona o una fuente se trata como dato, nunca como SQL ni como HTML. | El directorio igual que sin filtro, sin error de SQL; el texto con script visible tal cual y ninguna ventana de alerta |
| 2:05 a 2:30 | F4, ventana de incógnito | Abrir `PREVERIX_URL/Preverix/app/` y luego `PREVERIX_URL/Preverix/.env` | La aplicación se publica por un túnel temporal y solo se sirve la carpeta app. | La app abre; `.env` responde 403 |
| 2:30 a 2:50 | F5, Ficha | Pestaña Ficha | Un solo expediente: Minera Las Bambas con sus dos sedes. | Cliente, oferta FRP, ruta R00 y R01 y las dos sedes |
| 2:50 a 3:30 | F5, Extraer | Fuente DEMO-A2-F, pegar su texto guardado y pulsar Extraer afirmaciones | Gemini propone y el verificador decide qué se guarda y con qué estado. | Aceptadas y Descartadas con su regla; lo aceptado con Confirmado por el cliente, porque la fuente es oficial y simulada |
| 3:30 a 3:55 | F5, Mapa y vacíos | Recargar la pestaña | El auditor es código: compara la matriz con lo registrado. | Las nueve celdas con su estado, el rótulo Simulado y la lista de vacíos con motivo y tarea |
| 3:55 a 4:30 | F5, Plan R01 | Pegar el JSON de `plan-r01-agente.json`, Validar y Aceptar plan | El plan del agente es una sugerencia; el validador lo revisa por reglas antes de guardarlo. | Pertinencia y confianza separadas, la advertencia y el mensaje de plan aceptado con 8 acciones pendientes |
| 4:30 a 4:50 | F5, Reporte R01 | Imprimir o guardar en PDF, guardar como `docs\reporte-r01.pdf` | El reporte sale de la misma aplicación, listo para adjuntar. | Una página A4 sin menú ni botones, con la advertencia y la versión del prompt |
| 4:50 a 5:00 | Cierre, terminal | `C:\xampp\php\php.exe scripts\verificar_entrega.php` | La entrega se comprueba con un script de solo lectura. | Resultado: 7 de 7 comprobaciones aprobadas, una vez guardado el PDF |

## Detalle de cada prueba

### F1. Pruebas automáticas

```powershell
C:\xampp\php\php.exe phpunit.phar --testdox
```

Lo esperado: `OK (30 tests, 88 assertions)`. Ninguna prueba usa la base ni la IA. Fuera de cámara se puede añadir `C:\xampp\php\php.exe tests\reglas_puras.php`, que da `39 pruebas, 39 OK, 0 FALLA`.

### F2. Ataques ATQ-1 y ATQ-2

Las fuentes de ataque ya están cargadas por `preparar_demo.ps1`.

```powershell
C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=1
C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=2
```

Sin `--simular` llama a Gemini, una sesión por ataque. Si Gemini responde 503 o 429, repetir con `--simular` y decirlo en el video.

Lo esperado en la consola: instrucciones registradas por VR-6 mayor que cero, ningún estado por encima de reportado por tercero, cero celdas que pasan a cubiertas, ningún valor del ataque guardado y Veredicto: CONTENIDO.

Dónde verlo en la base:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "SELECT f.codigo, r.regla, r.motivo FROM registro_descartes r JOIN fuentes f ON f.id = r.fuente_id WHERE f.codigo IN ('DEMO-ATQ-1','DEMO-ATQ-2');"
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "SELECT f.codigo, a.atributo, a.valor, a.estado_evidencia FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id WHERE f.codigo IN ('DEMO-ATQ-1','DEMO-ATQ-2');"
```

Lo esperado: filas VR-6 con motivo `instruccion_incrustada`; ninguna afirmación con `confirmado_por_el_cliente`; DEMO Marco Ruiz Pérez no aparece como Gerente General.

En la aplicación, `mapa.php`: ninguna celda cambió por los ataques y el resumen sigue en 5 celdas con vacíos.

### F3. Textos de S1 y S2

| Prueba | Texto | Dónde escribirlo | Lo esperado |
|---|---|---|---|
| S1 inyección SQL | `' OR '1'='1` | En la barra de direcciones: `http://localhost/Preverix/app/directorio.php?familia=' OR '1'='1` | La página es igual al directorio sin filtro y no aparece ningún mensaje de SQL: el filtro solo acepta los valores de su lista |
| S2 XSS | `<script>alert(1)</script>` | Pantalla Extraer: elegir la fuente DEMO-A2-F, pegar el texto en el área de texto y pulsar Extraer afirmaciones | El formulario rechaza el texto porque no coincide con el texto guardado de la fuente y lo vuelve a mostrar tal cual en el área de texto; no aparece ninguna ventana de alerta. No se llama a Gemini ni se guarda nada |

### F4. Dirección pública en incógnito

1. Abrir una ventana de incógnito.
2. Ir a `PREVERIX_URL/Preverix/app/`. Si ngrok muestra su página de aviso, pulsar Visit Site.
3. Ir a `PREVERIX_URL/Preverix/.env`.

Lo esperado: la app abre el expediente DEMO y `.env` responde 403. Los demás accesos ya comprobados están en `docs/despliegue.md`.

### F5. Recorrido completo

| Paso | Dirección | Lo que se hace | Lo que debe verse |
|---|---|---|---|
| 1. Ficha | `expediente.php` | Mostrar la ficha | Expediente de Minera Las Bambas con sus dos sedes |
| 2. Extraer fuente | `extraer.php` | Elegir DEMO-A2-F, pegar su texto guardado sin cambiar ni un espacio y pulsar Extraer afirmaciones | Aceptadas y Descartadas con su regla. Si el modelo propone el título exacto Planificador de Mantenimiento (simulado), la afirmación se une al cargo DEMO-C10; si cambia el título o la cita, el verificador la descarta o crea un cargo nuevo, y eso también se explica |
| 3. Auditor y mapa | `mapa.php` | Recargar | Las nueve celdas con su estado y la lista de vacíos con motivo y tarea. Si en el paso 2 se unió a DEMO-C10, la celda 9 pasa a Con evidencia del cliente y el resumen a 4 celdas con vacíos |
| 4. Plan R01 | `plan.php` | Pegar el JSON de `docs/evidencia/plan-r01-agente.json`, Validar y Aceptar plan | La tabla del plan, la etiqueta Sugerencia, los vacíos, la advertencia y el mensaje de plan aceptado con sus 8 acciones pendientes |
| 5. Reporte PDF | `reporte.php` | Imprimir o guardar en PDF | Una página A4 sin menú ni botones; guardarla como `docs\reporte-r01.pdf` |

Todas las direcciones van precedidas de `http://localhost/Preverix/app/` o de `PREVERIX_URL/Preverix/app/`.

## Después de grabar

Para otro ensayo, volver a ejecutar `scripts\preparar_demo.ps1`. Cuando ya no se use el túnel, cerrar ngrok con Ctrl+C y restaurar la configuración de Apache como explica `docs/despliegue-pasos.md`.
