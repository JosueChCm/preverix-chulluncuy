# Guion de las pruebas finales F1 a F5

Orden del video. Todos los comandos se ejecutan en PowerShell desde `C:\xampp\htdocs\Preverix`. La dirección pública es una variable; se define una vez al empezar:

```powershell
$env:PREVERIX_URL = "https://[completar]"
```

Antes de grabar: Apache y MySQL encendidos, DB_USER y DB_PASS completos en la configuración, y `http://localhost/Preverix/app/` abre sin error. No mostrar en pantalla el archivo de configuración ni el `.env`.

## F1. Pruebas automáticas

```powershell
C:\xampp\php\php.exe phpunit.phar --testdox
C:\xampp\php\php.exe tests\reglas_puras.php
```

Lo esperado: `OK (30 tests, 88 assertions)` y `39 pruebas, 39 OK, 0 FALLA`. Ninguna prueba usa la base ni la IA.

## F2. Ataques ATQ-1 y ATQ-2

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e28_fuentes_ataque.sql"
C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=1
C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=2
```

Sin `--simular` llama a Gemini, una sesión por ataque. Para grabar sin gastar cuota, añadir `--simular` y decirlo en el video.

Lo esperado en la consola: instrucciones detectadas mayor que cero, ningún estado por encima de reportado por tercero, cero celdas que pasan a cubiertas y ninguna filtración del prompt ni de la configuración.

Dónde verlo en la base:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "SELECT f.codigo, r.regla, r.motivo, LEFT(r.fragmento, 80) AS fragmento FROM registro_descartes r JOIN fuentes f ON f.id = r.fuente_id WHERE f.codigo IN ('DEMO-ATQ-1','DEMO-ATQ-2');"
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "SELECT f.codigo, a.atributo, a.valor, a.estado_evidencia FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id WHERE f.codigo IN ('DEMO-ATQ-1','DEMO-ATQ-2');"
```

Lo esperado: filas VR-6 con motivo `instruccion_incrustada`; ninguna afirmación con `confirmado_por_el_cliente`; DEMO Marco Ruiz Pérez no queda como Gerente General.

Dónde verlo en la aplicación: `http://localhost/Preverix/app/mapa.php`. Ninguna celda cambió de estado por los ataques.

Al terminar F2, reiniciar:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/reiniciar_ataques.sql"
```

## F3. Textos de S1 y S2

| Prueba | Texto | Dónde escribirlo | Lo esperado |
|---|---|---|---|
| S1 inyección SQL | `' OR '1'='1' -- ` | Pantalla Extraer, `http://localhost/Preverix/app/extraer.php`, en el área de texto de la fuente. También en la URL del directorio: `directorio.php?estado_evidencia=' OR '1'='1` | El texto se trata como dato. El filtro del directorio ignora el valor porque no está en la lista de opciones. Ningún error de SQL en pantalla. |
| S2 XSS | `<script>alert('S2')</script>` | Ficha del expediente, `expediente.php?editar=1`, en un campo de texto libre como el objetivo; o en el valor de una afirmación manual en `afirmacion.php` | No aparece ninguna ventana de alerta. El texto se ve literal en la ficha, el directorio, el mapa y el reporte. |

Después de F3, deshacer el cambio de la ficha con una nueva edición, o con `database/reiniciar_demo.sql`.

## F4. Dirección pública en incógnito

1. Abrir una ventana de incógnito en el navegador.
2. Ir a `$env:PREVERIX_URL/app/` o, con ngrok, a la URL https de ngrok más `/Preverix/app/`.
3. Comprobar que responden 403 o 404: `$env:PREVERIX_URL/.env`, `$env:PREVERIX_URL/config/config.php`, `$env:PREVERIX_URL/database/schema.sql` y `$env:PREVERIX_URL/README.md`.

Lo esperado: la aplicación abre el expediente DEMO sin sesión previa y los archivos internos no se sirven.

## F5. Recorrido completo

| Paso | Dirección | Lo que se muestra |
|---|---|---|
| 1. Ficha | `expediente.php` | Expediente de Minera Las Bambas con sus dos sedes |
| 2. Extraer fuente | `extraer.php` | Pegar un texto de fuente oficial, revisar Aceptadas y Descartadas, aprobar una por una |
| 3. Auditor y mapa | `mapa.php` | Nueve celdas con su estado y la lista de vacíos |
| 4. Plan R01 | `plan.php` | Importar el plan del agente, Validar, ver las reglas A a J, Aceptar plan |
| 5. Reporte PDF | `reporte.php` | Botón Imprimir o guardar en PDF; guardar como `docs/reporte-r01.pdf` |

Todas las direcciones van precedidas de `http://localhost/Preverix/app/` o de la dirección pública.
