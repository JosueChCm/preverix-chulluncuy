# PREVERIX PMV v1.0

Primera versión completa del PMV de PREVERIX. La aplicación ayuda a un proveedor de productos FRP a conocer la organización de Minera Las Bambas y preparar su primera solicitud de cotización por una vía oficial. Cada dato lleva fuente, estado de evidencia y vigencia; la IA propone y el código decide.

## Qué incluye

- Los seis componentes del D0: ficha de expediente, base de evidencias, directorio y mapa, extractor con IA, auditor de vacíos y agente estratega con validador del plan R01.
- Verificador determinista VR-1 a VR-8 y detector de instrucciones incrustadas.
- Servidor MCP de solo lectura y flujo n8n con token.
- 30 pruebas PHPUnit y 39 comprobaciones de reglas puras, sin base de datos ni IA.
- Batería de cinco ataques de inyección con ejecutor y reinicio.
- Configuración fuera del repositorio, publicación limitada a `app/` y errores sin detalles en pantalla.
- Esquema y semilla consolidados, usuario de aplicación sin DROP y script de empaquetado para desplegar.

## Aceptación

El estado de cada componente, invariante y requisito, con su evidencia, está en el [acta de aceptación](acta-aceptacion.md).

## Documentos

- [Seguridad S1 a S6](seguridad.md)
- [Gobernanza](gobernanza.md)
- [Registro del despliegue](despliegue.md)
- [CHANGELOG](../CHANGELOG.md)

## Instalación

Ver la sección Instalación del [README](../README.md). No se incluyen claves: se configura con `config/config.example.php` o `.env.example`.

Autor: Chulluncuy Cambillo, Josue · Inteligencia Artificial · Universidad Nacional de Cañete · 2026-II
