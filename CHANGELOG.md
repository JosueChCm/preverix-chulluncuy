# CHANGELOG

Cada cambio de comportamiento está declarado como enmienda en `.kiro/specs/preverix-pmv/design.md` y en la bitácora del día.

## 1.0 · Día 6 · 09/12/2026

- Reglas puras separadas del acceso a datos en el verificador, el auditor y el validador del plan, sin cambio de salida. E27.
- PHPUnit 11 sin Composer: 30 pruebas en VerificadorTest, AuditorTest, PlanR01Test y AtaquesTest, más 39 comprobaciones en `tests/reglas_puras.php`. E28.
- Batería de cinco ataques en `tests/ataques/` con `ejecutar.php`, migración de fuentes DEMO-ATQ y reinicio de ataques. E29.
- Detector determinista de instrucciones incrustadas en VR-6. E30. Canales personales rechazados en la regla G del plan. E31. Detector por familias de órdenes, probado con cinco variantes parafraseadas. E36.
- Seguridad: credenciales fuera del repositorio y sin root por defecto, cuenta de solo lectura aparte, `.htaccess` que publica solo `app/`, función única de escape y `scripts/revisar_secretos.sh`. E32. Manejador global de errores con número de incidente. E33.
- Configuración buscada en PREVERIX_CONFIG, `preverix-config/`, `config/config.php` y `.env`. E34.
- Despliegue preparado: esquema y semilla consolidados para phpMyAdmin, usuario de aplicación sin DROP, script de empaquetado y guía. E35.
- Documentos de cierre: seguridad, despliegue y acta de aceptación.

## Día 5 · 08/12/2026

- Auditor de vacíos de la matriz con pantalla `app/mapa.php`, endpoint, CLI y herramienta `ver_vacios`. E15 a E17.
- `ver_expediente` en el servidor MCP. E18. Agente estratega por la ruta B, con `prompts/estratega_v1.md`. E20.
- Validador del plan R01 en `app/plan/validador.php`, pantalla Importar plan y tabla `planes_r01`. E19.
- Reporte R01 imprimible en `app/reporte.php`. E21. Endpoints con token para n8n y flujo `n8n/flujo_auditoria.json`. E22.
- Reinicio de la demostración. E23. Migraciones idempotentes, cuentas de solo lectura y controles OK o FALLA en el seed. E24.
- El servidor MCP lee el `.env` de la raíz sin mostrar valores. E25. Fuente DEMO-A2-F para la prueba A2. E26.

## Día 4 · 07/12/2026

- Esquema ampliado con fuentes, registro de descartes, llamadas a la IA y prompts usados, y CHECK contra valores vacíos. E1 a E6.
- Pantalla Extraer y cliente de Gemini con un solo reintento, límite de llamadas por sesión y registro sin claves.
- Verificador con una regla por archivo, VR-1 a VR-8, en una sola transacción. E7 a E11 y E14.
- Servidor MCP de solo lectura con `buscar_cargos` y `ver_afirmaciones` y cuenta preverix_ro. E12 y E13.
