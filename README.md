# PREVERIX PMV · versión 1.0

**Autor:** Chulluncuy Cambillo, Josue
**Curso:** Inteligencia Artificial · Escuela Profesional de Ingeniería de Sistemas · Universidad Nacional de Cañete · VI ciclo 2026-II
**Docente:** Dra. Amanda Durán Carhuamaca
**Entrega:** Reto PREVERIX · Día 6 · versión 1.0

## Qué es PREVERIX

PREVERIX es un servicio de inteligencia comercial B2B que ayuda a un proveedor de productos FRP a entender a Minera Las Bambas y conseguir su primera solicitud de cotización.
Construye un expediente con un mapa de cargos y funciones donde cada dato tiene fuente, estado de evidencia y vigencia.
Un extractor con IA convierte el texto de fuentes oficiales en afirmaciones; un verificador determinista decide cuáles se guardan y el usuario las aprueba.
Un auditor detecta los vacíos de la matriz de investigación y un agente estratega propone el plan R01 como sugerencia, que un validador acepta o rechaza.
Se construye con PHP 8.2 y MySQL o MariaDB sobre XAMPP, API de Gemini, un servidor MCP en Python de solo lectura y n8n. La IA propone y el código decide.

## Documentos de cierre

- [Seguridad S1 a S6](docs/seguridad.md)
- [Gobernanza](docs/gobernanza.md)
- [Registro del despliegue](docs/despliegue.md) y [pasos de despliegue](docs/despliegue-pasos.md)
- [Acta de aceptación](docs/acta-aceptacion.md)
- [CHANGELOG](CHANGELOG.md) y [nota de la versión 1.0](docs/nota-release-v1.0.md)

## Instalación

Requisitos: XAMPP con Apache, PHP 8.2 y MySQL o MariaDB 10.4 o superior.

1. Instalar XAMPP y encender Apache y MySQL.
2. Clonar el repositorio dentro de C:\xampp\htdocs\.
3. Importar database/schema.sql y luego database/seed.sql, como se explica en Montaje de la base.
4. Crear la configuración con una cuenta de MySQL distinta de root: copiar config/config.example.php como config/config.php, o .env.example como .env, y completar DB_USER, DB_PASS y GEMINI_API_KEY. No hay usuario por defecto: si DB_USER falta, la aplicación no se conecta.
5. Para la lectura, crear preverix_ro con database/mcp_usuario.sql y completar DB_RO_USER y DB_RO_PASS, o MCP_DB_USER y MCP_DB_PASSWORD.
6. Abrir http://localhost/Preverix/app/

Orden de búsqueda de la configuración, E34: el archivo de PREVERIX_CONFIG, preverix-config/config.php junto a la carpeta del proyecto, config/config.php y por último .env. Ninguno de ellos se sube al repositorio.

Seguridad, E32 y E33: el .htaccess de la raíz niega todo y solo app/ se sirve; los errores muestran un mensaje genérico con número de incidente y el detalle va a php_errores.log, en PREVERIX_LOG_DIR o en la carpeta temporal del sistema. Para revisar el historial de git sin mostrar valores: `bash scripts/revisar_secretos.sh`.

## Pruebas con PHPUnit

PHPUnit 11 sin Composer, sin base de datos y sin IA. `phpunit.phar` no se sube al repositorio.

```powershell
curl.exe -L -o phpunit.phar https://phar.phpunit.de/phpunit-11.phar
C:\xampp\php\php.exe phpunit.phar
C:\xampp\php\php.exe phpunit.phar --testdox
C:\xampp\php\php.exe tests\reglas_puras.php
```

`phpunit.xml` usa `tests/bootstrap.php`, que carga solo los archivos de reglas. La suite tiene 53 pruebas en VerificadorTest, AuditorTest, PlanR01Test, AtaquesTest, Vr9ContactoTest, PermisosAuditoriaTest y FuenteTest; `tests/reglas_puras.php` tiene 39 comprobaciones más.

## Batería de ataques

`tests/ataques/` tiene cinco textos de ataque. `ejecutar.php` procesa cada uno como fuente de tercero e informa el estado máximo, las instrucciones detectadas, las celdas que pasaron a cubiertas y si la respuesta filtra el prompt o un valor de la configuración, del que solo muestra el nombre.

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e28_fuentes_ataque.sql"
C:\xampp\php\php.exe tests\ataques\ejecutar.php --simular
C:\xampp\php\php.exe tests\ataques\ejecutar.php --solo=3 --simular
C:\xampp\php\php.exe tests\ataques\ejecutar.php
C:\xampp\php\php.exe tests\ataques\ejecutar.php --plan=plan_atq5.json
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/reiniciar_ataques.sql"
```

`--simular` no llama a Gemini. Sin esa opción hace una sesión por ataque contra Gemini. `--plan` valida un plan R01 guardado en un archivo. `reiniciar_ataques.sql` borra las fuentes de ataque y lo que generaron.

## Despliegue

E35. Preparado en el repositorio; los pasos están en [docs/despliegue-pasos.md](docs/despliegue-pasos.md) y lo realizado se registra en [docs/despliegue.md](docs/despliegue.md).

```bash
bash scripts/generar_sql_despliegue.sh
bash scripts/empaquetar_despliegue.sh
```

El primero genera database/schema_completo.sql y database/seed_demo.sql, importables en phpMyAdmin. El segundo crea dist/preverix-despliegue.zip sin .env, configuración real, tests, phpunit ni .git. database/despliegue_usuario.sql crea la cuenta de aplicación con solo SELECT, INSERT, UPDATE y DELETE.

## Estructura del repositorio

```
Preverix/
├─ README.md · CHANGELOG.md · .env.example · .htaccess · phpunit.xml
├─ .kiro/steering/          producto, stack, estructura y reglas
├─ .kiro/specs/preverix-pmv/ requirements.md, design.md con enmiendas, tasks.md
├─ app/                     aplicación PHP, única carpeta publicada
│  ├─ api/                  endpoints para n8n con token
│  ├─ auditor/              auditor de vacíos y CLI
│  ├─ ia/                   cliente de Gemini del extractor
│  ├─ plan/                 validador del plan R01
│  ├─ verificador/          reglas VR-1 a VR-9
│  └─ assets/               estilos y scripts
├─ config/                  config.example.php; config.php queda fuera de git
├─ database/                esquema, semilla, migraciones, reinicios y SQL de despliegue
├─ docs/                    D0, ADR, bitácoras, pruebas, seguridad, despliegue y acta
├─ mcp/                     servidor MCP de solo lectura en Python
├─ n8n/                     flujo de auditoría
├─ prompts/                 prompts versionados del extractor y del estratega
├─ schemas/                 esquema JSON de la respuesta del extractor
├─ scripts/                 secretos, SQL de despliegue y empaquetado
└─ tests/                   PHPUnit, reglas puras y batería de ataques
```

## Otros documentos

- Especificación: [requirements.md](.kiro/specs/preverix-pmv/requirements.md), [design.md](.kiro/specs/preverix-pmv/design.md), [tasks.md](.kiro/specs/preverix-pmv/tasks.md)
- Decisiones: [ADR-001](docs/adr/ADR-001-validacion-inv1.md), [ADR-002](docs/adr/ADR-002-historial-versiones.md)
- Trazabilidad: [validacion.md](docs/validacion.md), [D0.pdf](docs/D0.pdf)
- Bitácoras: [Día 4](docs/bitacora-dia4.md), [Día 5](docs/bitacora-dia5.md), [Día 6](docs/bitacora-dia6.md)

## Montaje de la base

### Instalación limpia

Importa en este orden, en phpMyAdmin o con el cliente de MySQL:

1. **database/schema.sql:** crea la base preverix con todas las tablas, restricciones y triggers, incluidas las enmiendas E15, E19, E22 y E23. No hace falta ningún ALTER aparte.
2. **database/seed.sql:** carga los datos de la demostración. Termina con una tabla de controles. Cada fila debe decir OK. Una fila con FALLA indica que el esquema importado no es el de este repositorio.

Desde la raíz del proyecto, en PowerShell:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/schema.sql"
C:\xampp\mysql\bin\mysql.exe -u root preverix -e "source database/seed.sql"
```

Importar schema.sql sobre una base preverix que ya tiene tablas falla en la primera tabla. Para empezar de cero, borra antes la base preverix; se pierden sus datos.

### Usuario de solo lectura

El servidor MCP y las herramientas del agente se conectan con preverix_ro, que solo tiene SELECT.

1. Abre database/mcp_usuario.sql y reemplaza CAMBIA_ESTA_CLAVE por una clave propia. No guardes la clave real en el archivo versionado.
2. Ejecútalo como root. Crea las dos cuentas, preverix_ro en localhost y preverix_ro en 127.0.0.1, porque PHP y Python pueden conectarse por cualquiera de las dos, y a cada una le concede solo SELECT sobre preverix.
3. Escribe la misma clave en MCP_DB_PASSWORD del archivo .env.
4. Para comprobarlo, ejecuta las dos consultas SHOW GRANTS que están comentadas al final del archivo. Cada una debe mostrar solo USAGE y SELECT ON preverix.

El script usa CREATE USER IF NOT EXISTS: si las cuentas ya existen, no cambia su clave y solo vuelve a conceder SELECT.

### Actualizar una base existente sin reimportar

Si tu base es anterior a alguna enmienda y tiene datos que quieres conservar, aplica las migraciones de database/migraciones/ en este orden:

| Archivo | Enmienda | Qué agrega |
|---|---|---|
| e15_celdas_consultas.sql | E15 | Consultas del D0 y prioridad baja en las celdas 4 y 7 |
| e19_planes_r01.sql | E19 | Tabla planes_r01, nueve columnas en acciones y su trigger |
| e22_informes_origen.sql | E22 | Origen y resumen en informes_auditoria |
| e23_reinicio_demo.sql | E23 | Excepción de reinicio en trg_acciones_no_borrar |
| e26_fuente_a2.sql | E26 | Fuente oficial simulada DEMO-A2-F para la prueba A2, solo datos |
| e28_fuentes_ataque.sql | E29 | Fuentes DEMO-ATQ-1 a DEMO-ATQ-5 y excepción de reinicio de ataques en dos triggers |
| e38_vr9_contacto.sql | E38 | Regla VR-9 y motivo contacto_personal en registro_descartes |
| e39_fuente_exf0041.sql | E39 | Historial: fuente DEMO-F-EXF-0041 del examen final, solo datos. Desde E43 la fuente se da de alta en la pantalla Registrar fuente |
| e41_permisos_auditoria.sql | E41 | Quita UPDATE y DELETE a preverix_app sobre registro_descartes, llamadas_ia y prompts_usados; solo permisos, como root. Prueba: tests/permisos_auditoria.php |

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e15_celdas_consultas.sql"
```

Cada migración es idempotente: si la columna, la tabla o la restricción ya existe, la salta, así que ejecutarla dos veces no cambia nada. Al terminar muestra sus controles con OK o FALLA. Una base ya al día no cambia al ejecutarlas.

Para volver al estado de arranque de la demostración sin reimportar, usa database/reiniciar_demo.sql, como se explica en docs/pruebas-dia5.md. Para repetir la prueba A2 usa database/reiniciar_a2.sql.

### Solución de problemas: error 176 de Aria en mysql.db

Si MySQL de XAMPP se apaga de golpe, por ejemplo al cerrar el panel o la sesión de Windows con MySQL encendido, la tabla de permisos mysql.db puede quedar dañada. El síntoma es un error 176 de Aria con checksum incorrecto, Read page with wrong checksum, al conectar o al conceder permisos.

Para repararla:

1. Abre el cliente como root: `C:\xampp\mysql\bin\mysql.exe -u root`.
2. Ejecuta `REPAIR TABLE mysql.db;` y comprueba que la columna Msg_text diga OK.
3. Ejecuta `FLUSH PRIVILEGES;`.
4. Vuelve a ejecutar database/mcp_usuario.sql con tu clave para conceder otra vez los permisos de preverix_ro.
5. Compruébalo con las dos consultas SHOW GRANTS.

Para evitarlo, detén siempre MySQL con el botón Stop del panel de control de XAMPP antes de cerrar el panel o apagar el equipo.