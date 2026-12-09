# PREVERIX PMV

**Autor:** Chulluncuy Cambillo, Josue
**Curso:** Inteligencia Artificial · Escuela Profesional de Ingeniería de Sistemas · Universidad Nacional de Cañete · VI ciclo 2026-II
**Docente:** Dra. Amanda Durán Carhuamaca
**Entrega:** Reto PREVERIX · Día 2 · Especificar y diseñar

## Descripción del PMV

PREVERIX es un servicio de inteligencia comercial B2B que ayuda a un proveedor de productos FRP a entender a Minera Las Bambas y conseguir su primera solicitud de cotización.
Construye un expediente con un mapa de cargos y funciones donde cada dato tiene fuente, estado de evidencia y vigencia.
Un extractor con IA convierte el texto de fuentes oficiales en afirmaciones que el usuario aprueba una por una.
Un auditor detecta los vacíos de la matriz de investigación y un agente estratega propone el plan R01 como sugerencia.
Se construye con PHP y MySQL sobre XAMPP, API de Gemini, un servidor MCP en Python de solo lectura y n8n.

## Documentos del repositorio

### Steering
- [product.md](.kiro/steering/product.md) · qué es PREVERIX, usuario, componentes y alcance
- [tech.md](.kiro/steering/tech.md) · stack obligatorio y reglas técnicas
- [structure.md](.kiro/steering/structure.md) · carpetas y convenciones de nombres
- [reglas-preverix.md](.kiro/steering/reglas-preverix.md) · reglas no negociables, regla de datos e invariantes

### Especificación
- [requirements.md](.kiro/specs/preverix-pmv/requirements.md) · 18 requisitos con criterios de aceptación
- [design.md](.kiro/specs/preverix-pmv/design.md) · arquitectura C4, modelo de datos, contratos de IA y pantallas
- [tasks.md](.kiro/specs/preverix-pmv/tasks.md) · plan de implementación para el Día 3

### Decisiones de arquitectura
- [ADR-001 · Dónde se hace cumplir INV-1](docs/adr/ADR-001-validacion-inv1.md)
- [ADR-002 · Historial que no sobrescribe](docs/adr/ADR-002-historial-versiones.md)

### Validación y documento base
- [validacion.md](docs/validacion.md) · trazabilidad del D0 y de los invariantes, correcciones a Kiro y registro de uso de IA
- [D0.pdf](docs/D0.pdf) · documento base del Día 1, versión corregida

## Estructura

```
preverix-chulluncuy/
├─ README.md
├─ .gitignore
├─ .env.example
├─ .kiro/
│  ├─ steering/
│  │  ├─ product.md
│  │  ├─ tech.md
│  │  ├─ structure.md
│  │  └─ reglas-preverix.md
│  └─ specs/preverix-pmv/
│     ├─ requirements.md
│     ├─ design.md
│     └─ tasks.md
└─ docs/
   ├─ D0.pdf
   ├─ validacion.md
   └─ adr/
      ├─ ADR-001-validacion-inv1.md
      └─ ADR-002-historial-versiones.md
```

## Seguridad

El repositorio no contiene claves de API. Las credenciales van en un archivo `.env`, excluido por `.gitignore`; el archivo `.env.example` lista los nombres de las variables sin valores.

## Instalación

Requisitos: XAMPP con Apache, PHP 8 y MySQL o MariaDB.

1. Instalar XAMPP y encender Apache y MySQL.
2. Clonar el repositorio dentro de C:\xampp\htdocs\.
3. Abrir phpMyAdmin e importar database/schema.sql. El script crea la base preverix.
4. Importar database/seed.sql.
5. Copiar app/config.example.php como app/config.php y completar las credenciales de MySQL. En XAMPP suelen ser root y una contraseña vacía.
6. Abrir http://localhost/preverix-chulluncuy/app/

El archivo app/config.php no se sube al repositorio.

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

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e15_celdas_consultas.sql"
```

Cada migración es idempotente: si la columna, la tabla o la restricción ya existe, la salta, así que ejecutarla dos veces no cambia nada. Al terminar muestra sus controles con OK o FALLA. Una base ya al día no cambia al ejecutarlas.

Para volver al estado de arranque de la demostración sin reimportar, usa database/reiniciar_demo.sql, como se explica en docs/pruebas-dia5.md.

### Solución de problemas: error 176 de Aria en mysql.db

Si MySQL de XAMPP se apaga de golpe, por ejemplo al cerrar el panel o la sesión de Windows con MySQL encendido, la tabla de permisos mysql.db puede quedar dañada. El síntoma es un error 176 de Aria con checksum incorrecto, Read page with wrong checksum, al conectar o al conceder permisos.

Para repararla:

1. Abre el cliente como root: `C:\xampp\mysql\bin\mysql.exe -u root`.
2. Ejecuta `REPAIR TABLE mysql.db;` y comprueba que la columna Msg_text diga OK.
3. Ejecuta `FLUSH PRIVILEGES;`.
4. Vuelve a ejecutar database/mcp_usuario.sql con tu clave para conceder otra vez los permisos de preverix_ro.
5. Compruébalo con las dos consultas SHOW GRANTS.

Para evitarlo, detén siempre MySQL con el botón Stop del panel de control de XAMPP antes de cerrar el panel o apagar el equipo.