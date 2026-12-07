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