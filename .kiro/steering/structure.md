# Estructura del proyecto

## Carpetas
```
preverix-chulluncuy/
├─ README.md
├─ .gitignore
├─ .env.example
├─ .kiro/
│  ├─ steering/          reglas que lee Kiro
│  └─ specs/preverix-pmv/ requisitos, diseño y tareas
├─ app/
│  ├─ index.php          menú principal
│  ├─ config/            conexión a la base y lectura de .env
│  ├─ includes/          encabezado, pie y funciones comunes
│  ├─ modules/
│  │  ├─ expediente/
│  │  ├─ evidencias/
│  │  ├─ directorio/
│  │  ├─ extractor/
│  │  ├─ auditor/
│  │  └─ estratega/
│  └─ assets/
│     ├─ css/
│     └─ js/
├─ database/
│  ├─ schema.sql         tablas, llaves y restricciones
│  └─ datos_demo.sql     datos de prueba con personas DEMO-
├─ prompts/              instrucciones versionadas para Gemini
├─ schemas/              esquemas JSON de entrada y salida
├─ mcp/                  servidor MCP en Python
├─ n8n/                  flujos exportados en JSON
└─ docs/
   ├─ D0.pdf
   ├─ validacion.md
   └─ adr/
```

## Convenciones de nombres
| Elemento | Convención | Ejemplo |
|---|---|---|
| Archivos PHP | minúsculas con guion bajo | ficha_expediente.php |
| Archivos de prompts | componente y versión | extractor_v1.md |
| Esquemas JSON | componente y sentido | extractor_salida.schema.json |
| Tablas | plural, minúsculas, guion bajo | afirmaciones, celdas_matriz |
| Llave primaria | id | id |
| Llave foránea | nombre singular de la tabla y _id | fuente_id, cargo_id |
| Fecha y hora | sufijo _en | consultado_en, creado_en |
| Fecha sin hora | prefijo fecha_ | fecha_dato, fecha_inicio |
| Indicadores | prefijo es_ | es_historico |
| Estados | ENUM con valores en minúsculas y guion bajo | pendiente_o_en_conflicto |
| Identificador de persona simulada | prefijo DEMO- y número | DEMO-001 |
| Requisitos | R- y dos dígitos | R-01 |
| ADR | ADR- número y tema | ADR-001-validacion-inv1.md |

## Reglas de organización
- Cada componente del PMV tiene su carpeta en app/modules.
- Las consultas SQL de cada módulo están dentro de ese módulo.
- Ningún archivo del repositorio contiene claves ni contraseñas reales.
- Los diagramas se escriben en Mermaid; no se suben como imagen.
