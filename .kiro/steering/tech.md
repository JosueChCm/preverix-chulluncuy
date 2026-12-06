# Tecnología

## Stack obligatorio
| Capa | Tecnología | Uso en PREVERIX |
|---|---|---|
| Aplicación web | PHP 8 y MySQL 8 sobre XAMPP | Pantallas, reglas de negocio y base de evidencias |
| Interfaz | HTML, CSS y JavaScript sin frameworks | Formularios, directorio y reporte imprimible |
| Inteligencia artificial | API de Gemini con salida estructurada en JSON | Extractor, auditor y agente estratega |
| Acceso del agente a los datos | Servidor MCP en Python, de solo lectura | Consulta del expediente, el directorio y la matriz |
| Orquestación | n8n | Flujo del auditor y del agente estratega |
| Versiones | Git y GitHub | Repositorio público del proyecto |
| Diagramas | Mermaid dentro de los archivos .md | C4, entidad-relación y flujos |

## Reglas técnicas
- Conexión a MySQL con PDO y consultas preparadas; nunca concatenar datos del usuario en SQL.
- Codificación utf8mb4 en la base y en las páginas.
- Toda respuesta de Gemini se valida contra un esquema JSON antes de guardarse; si no cumple, se rechaza y se registra el motivo.
- Las instrucciones para Gemini se guardan como archivos versionados en la carpeta prompts.
- El servidor MCP usa un usuario de MySQL con permiso solo de lectura.
- Las restricciones críticas se aplican en la base de datos y también en PHP.

## Configuración y secretos
- La clave de Gemini, las credenciales de MySQL y la URL de n8n van en un archivo .env.
- El archivo .env nunca se sube al repositorio y está incluido en .gitignore.
- El repositorio incluye un archivo .env.example con los nombres de las variables y sin valores.

## Tecnologías no permitidas
No se proponen ni se usan otras tecnologías, por ejemplo React, Vue, Angular, Laravel, Node.js, Express, PostgreSQL, MongoDB, Firebase ni servicios de pago.
