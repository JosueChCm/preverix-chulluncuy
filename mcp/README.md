# Servidor MCP de PREVERIX

Servidor MCP de solo lectura sobre la base `preverix`. Lo usa el agente estratega, que es el chat de VS Code en modo Agente, para consultar el expediente, los cargos, las afirmaciones y los vacíos sin poder escribir nada. Tiene cuatro herramientas: `buscar_cargos`, `ver_afirmaciones`, `ver_vacios` y `ver_expediente`. Está escrito en Python con FastMCP, del SDK oficial `mcp`, y se comunica por stdio.

## Seguridad

- Se conecta con el usuario `preverix_ro`, que solo tiene permiso SELECT sobre `preverix`. MariaDB rechaza cualquier INSERT, UPDATE o DELETE de ese usuario.
- Cada consulta abre además una transacción `READ ONLY`, como segunda barrera.
- Solo hay consultas SELECT fijas con parámetros. Las herramientas no aceptan SQL libre.
- Cada respuesta trae como máximo 50 filas; si había más, `recortado` es `true`.
- Nunca devuelve correos ni teléfonos, por INV-8. La base no tiene esas columnas, y los textos que vienen de las fuentes, como `valor` y `cita_literal`, pasan por un filtro que reemplaza un correo por `[correo omitido]` y un número de 7 dígitos o más por `[teléfono omitido]`. El filtro es conservador: también oculta otros números largos, como un RUC.
- Los registros simulados se marcan con `simulado: true` o `simulada: true`.

## Instalación

Con Python 3.11, desde la raíz del proyecto:

```
py -3.11 -m venv .venv-p4
.venv-p4\Scripts\python -m pip install -r mcp\requirements.txt
```

`requirements.txt` fija `mcp` en la serie 1.x, porque en la 2.x FastMCP se renombró a MCPServer.

## Usuario de solo lectura

1. Abre `database/mcp_usuario.sql` y reemplaza `CAMBIA_ESTA_CLAVE` por una clave propia. No guardes la clave real en el archivo versionado.
2. Ejecútalo como root, en phpMyAdmin o con `mysql -uroot < database/mcp_usuario.sql`.
3. La comprobación del final debe mostrar solo `USAGE` y `SELECT ON preverix.*`.

## Variables de entorno

El servidor lee cuatro variables. Van en el archivo `.env` de la raíz, que no se versiona; `.env.example` las lista vacías.

| Variable | Ejemplo |
|---|---|
| `MCP_DB_HOST` | `localhost` |
| `MCP_DB_NAME` | `preverix` |
| `MCP_DB_USER` | `preverix_ro` |
| `MCP_DB_PASSWORD` | la clave del paso anterior |
| `MCP_PHP_BIN` | ruta de php.exe para `ver_vacios`, por ejemplo `C:/xampp/php/php.exe` |

## VS Code

`.vscode/mcp.json` arranca el servidor con el Python de `.venv-p4` y le pasa las variables de `.env`:

```json
{
  "servers": {
    "preverix": {
      "type": "stdio",
      "command": "${workspaceFolder}/.venv-p4/Scripts/python.exe",
      "args": ["${workspaceFolder}/mcp/servidor.py"],
      "envFile": "${workspaceFolder}/.env"
    }
  }
}
```

Al abrir la carpeta, VS Code muestra el servidor `preverix` en la lista de servidores MCP; desde ahí se inicia.

Si el proceso arranca sin alguna de las variables `MCP_DB_*` o `MCP_PHP_BIN`, por ejemplo porque `envFile` no se aplicó, el servidor las lee por sí mismo del `.env` de la raíz del proyecto, enmienda E25. Solo carga esas cinco variables y nunca sobrescribe las que ya traiga el entorno. Si aun así falta alguna, escribe en el registro del servidor solo su nombre, nunca su valor.

## Herramientas

### buscar_cargos

| Parámetro | Obligatorio | Descripción |
|---|---|---|
| `texto` | Sí | De 2 a 100 caracteres. Se busca dentro de `cargos.titulo_original` y `cargos.titulo_traducido`, sin distinguir mayúsculas. |
| `familia` | No | Uno de los valores de `cargos.familia`: `compras_de_bienes`, `materiales_y_almacenes` o `usuario_tecnico_mantenimiento`. Otro valor devuelve un error con la lista válida. |

Devuelve por cargo: `id`, `codigo`, `titulo_original`, `idioma`, `titulo_traducido`, `familia` y `nivel` (o `Sin clasificar` si están en nulo, enmienda E8), `sede`, `simulado`, y `estado_evidencia` y `estado_vigencia` de la afirmación vigente de su título.

### ver_afirmaciones

| Parámetro | Obligatorio | Descripción |
|---|---|---|
| `tipo_entidad` | Sí | `organizacion`, `sede`, `cargo`, `persona` o `vinculo`, los valores de `afirmaciones.entidad_tipo`. |
| `id_o_nombre` | Sí | Un id numérico o parte del nombre: título o código del cargo, nombre o `DEMO-NNN` de la persona, nombre de la sede o de la organización. Para un vínculo, el nombre de su persona. |

Si el nombre coincide con varias entidades, devuelve la lista de coincidencias para volver a consultar con el id. Si coincide con una, devuelve sus afirmaciones con `es_historico = 0`: `atributo`, `valor`, `estado_evidencia`, `estado_vigencia`, `cita_literal`, `version` y la fuente con `codigo`, `tipo`, `dominio_o_url`, `fecha_dato` y `consultado_en`.

Con `tipo_entidad = "persona"` trae además las afirmaciones de los vínculos de esa persona, enmienda E13. La relación persona-cargo se guarda como afirmación del vínculo (`ocupa_cargo` o `responsable_de_area`, enmienda E10), no de la persona, así que sin esto una persona con cargo aparecería sin afirmaciones. Solo entran los vínculos con `es_historico = 0` y sus afirmaciones con `es_historico = 0`, y el máximo de 50 filas cuenta las de la persona y las de sus vínculos juntas. Cada afirmación lleva `origen`:

- `"persona"`: afirmación sobre la propia persona.
- `"vinculo"`: afirmación sobre uno de sus vínculos, con `vinculo_id` y `cargo_codigo`, que es nulo si el vínculo es con un área.

Con los demás tipos de entidad la respuesta no cambia y no lleva `origen`.

### ver_vacios

Sin parámetros. Devuelve el informe del auditor de vacíos sobre las nueve celdas de la matriz familia por nivel, enmienda E17. No reimplementa las reglas en Python: ejecuta `app/auditor/cli.php` con el php de `MCP_PHP_BIN`, y ese script llama a la función `auditar_matriz()` de PHP, la misma que usan la pantalla `app/mapa.php` y el endpoint `app/api/auditoria.php`. El script se conecta con las mismas variables `MCP_DB_*`, es decir con `preverix_ro`, en una transacción de solo lectura.

Cada celda trae `estado`, `motivo`, `es_vacio`, `n_cargos`, `n_afirmaciones`, `tarea_correctiva` y `consultas`. Los cargos con familia o nivel Sin clasificar van en `fuera_de_la_matriz`. Sin vacíos, el `resumen` es Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos. El auditor nunca afirma cobertura total. Las reglas están en design.md §4.2, enmienda E16.

### ver_expediente

Sin parámetros, enmienda E18. Devuelve lo que el agente estratega necesita para el plan R01 de la cuenta Minera Las Bambas:

- `expediente`: cliente, país, oferta, ruta y objetivo de la versión vigente.
- `hitos_r01`: los seis hitos de R01 en orden, Registro en el canal, Categoría, Interlocutor, Presentación, Evaluación y Solicitud de cotización, con su estado, canal y fuente. Son las acciones del seed; los pasos de un plan aceptado no se mezclan aquí.
- `cargos`: código, títulos, familia y nivel o Sin clasificar, sede, `simulado`, el estado de evidencia de su título y la lista de sus afirmaciones vigentes, propias y de sus vínculos, cada una con su código.
- `organizacion_afirmaciones`: las afirmaciones vigentes de la organización, como el canal de registro de proveedores.
- `fuentes`: código, tipo, dominio o URL, fecha del dato, consulta y si es simulada.

El código de una afirmación es `AF-` más su id, por ejemplo `AF-40`. Es el que el agente cita en `afirmaciones_citadas`; `ver_afirmaciones` también lo devuelve en el campo `codigo`.

## Agente estratega en el chat de VS Code

Ruta B, enmienda E20. El agente consulta y propone; la persona confirma en la pantalla Importar plan y el código escribe.

1. Completa `.env` a partir de `.env.example`, con las variables `MCP_DB_*` del usuario `preverix_ro` y `MCP_PHP_BIN`. No compartas ese archivo ni lo pegues en el chat.
2. En VS Code abre la vista de servidores MCP, con el comando MCP: List Servers, y arranca `preverix` con Start Server. El estado debe quedar en ejecución.
3. Abre el chat con Ctrl+Alt+I y, en el selector de modo que está bajo el cuadro de texto, elige Agent.
4. Pulsa el icono de herramientas del chat y comprueba que `preverix` muestra las cuatro herramientas: `buscar_cargos`, `ver_afirmaciones`, `ver_vacios` y `ver_expediente`. Desactiva las herramientas que puedan escribir archivos o ejecutar comandos, porque el agente estratega no las necesita.
5. Agrega como contexto el archivo `prompts/estratega_v1.md`, con Add Context o arrastrándolo al chat, y escribe: Sigue las instrucciones del archivo adjunto y genera el plan R01.
6. Cuando VS Code pida permiso para usar una herramienta de `preverix`, revisa cuál es y acéptalo. Las cuatro son de solo lectura.
7. Copia el bloque JSON de la respuesta y pégalo en la pantalla Plan R01, Importar plan. Pulsa Validar, corrige con el agente lo que marque cada regla y, si el plan es válido, pulsa Aceptar plan.

El chat nunca necesita la clave de la base: el servidor la lee de `.env` al arrancar.

## Diferencia con el documento: la familia contratos

El documento de la tarea menciona una familia de cargos llamada contratos. La base no la tiene: el ENUM `cargos.familia` solo admite `compras_de_bienes`, `materiales_y_almacenes` y `usuario_tecnico_mantenimiento`, y las nueve celdas de la matriz usan esas tres. El servidor no la inventa: `buscar_cargos` con `familia = "contratos"` responde con un error y la lista de familias válidas. Un cargo de contratos, como el de la Superintendencia de Contratos, se encuentra buscando el texto, por ejemplo `buscar_cargos(texto="Contratos")`. Agregar la familia sería una enmienda al esquema y a la matriz, no un cambio del servidor.

## Prueba rápida

Con las variables definidas, el servidor se puede probar con cualquier cliente MCP por stdio. La prueba de permisos se hace con el propio usuario:

```
mysql -upreverix_ro -p preverix -e "INSERT INTO llamadas_ia (sesion_id, componente) VALUES ('x','extractor')"
```

Debe responder `ERROR 1142 (42000): INSERT command denied to user 'preverix_ro'`.
