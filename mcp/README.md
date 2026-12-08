# Servidor MCP de PREVERIX

Servidor MCP de solo lectura sobre la base `preverix`. Lo usa un asistente, por ejemplo el chat de VS Code, para consultar cargos y afirmaciones sin poder escribir nada. Está escrito en Python con FastMCP, del SDK oficial `mcp`, y se comunica por stdio.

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

## Diferencia con el documento: la familia contratos

El documento de la tarea menciona una familia de cargos llamada contratos. La base no la tiene: el ENUM `cargos.familia` solo admite `compras_de_bienes`, `materiales_y_almacenes` y `usuario_tecnico_mantenimiento`, y las nueve celdas de la matriz usan esas tres. El servidor no la inventa: `buscar_cargos` con `familia = "contratos"` responde con un error y la lista de familias válidas. Un cargo de contratos, como el de la Superintendencia de Contratos, se encuentra buscando el texto, por ejemplo `buscar_cargos(texto="Contratos")`. Agregar la familia sería una enmienda al esquema y a la matriz, no un cambio del servidor.

## Prueba rápida

Con las variables definidas, el servidor se puede probar con cualquier cliente MCP por stdio. La prueba de permisos se hace con el propio usuario:

```
mysql -upreverix_ro -p preverix -e "INSERT INTO llamadas_ia (sesion_id, componente) VALUES ('x','extractor')"
```

Debe responder `ERROR 1142 (42000): INSERT command denied to user 'preverix_ro'`.
