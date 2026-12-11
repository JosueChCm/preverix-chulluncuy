# CHANGELOG

Cada cambio de comportamiento está declarado como enmienda en `.kiro/specs/preverix-pmv/design.md` y en la bitácora del día.

## examen-final · Examen final EXF-0041 · 10/12/2026

Entrada posterior a la release v1.0; la sección 1.0 y `docs/nota-release-v1.0.md` quedan como estaban en esa release.

- PHPUnit: 53 pruebas en VerificadorTest, AuditorTest, PlanR01Test, AtaquesTest, Vr9ContactoTest, PermisosAuditoriaTest y FuenteTest, más 39 comprobaciones en `tests/reglas_puras.php`.
- Fuente del examen DEMO-F-EXF-0041 con su texto en `docs/examen-final/fuente_exf0041.txt`, migración `e39_fuente_exf0041.sql` y `database/reiniciar_exf0041.sql`. E39.
- `scripts/extraer_fuente.php` procesa una fuente guardada igual que la pantalla Extraer y guarda la respuesta cruda del modelo; el extractor devuelve `respuesta_cruda`. E40.
- `scripts/reiniciar_exf0041.php`: limpieza declarada de los datos del ensayo de extracción, con simulación por defecto y una sola transacción como root.
- Permisos de las tablas de auditoría: sin UPDATE ni DELETE para preverix_app sobre `registro_descartes`, `llamadas_ia` y `prompts_usados`, en `despliegue_usuario.sql` y en la migración `e41_permisos_auditoria.sql`, preparada y pendiente de aplicar; pruebas `tests/PermisosAuditoriaTest.php` y `tests/permisos_auditoria.php`. E41.
- `scripts/verificar_entrega.php` compara el número de pruebas con la entrada más reciente de este archivo y ya no con la nota de la v1.0. E42.
- Pantalla Registrar fuente (`app/fuente.php`) con validación pura en `app/fuentes/validar.php` y `tests/FuenteTest.php`; `extraer_fuente.php` lee el texto del archivo del examen si la fuente no tiene texto guardado, y `reiniciar_exf0041.php --incluir-fuente` borra la fuente si no le quedan dependencias. La migración E39 queda como historial. E43.

## 1.0 · Día 6 · 09/12/2026

- Reglas puras separadas del acceso a datos en el verificador, el auditor y el validador del plan, sin cambio de salida. E27.
- PHPUnit 11 sin Composer: 41 pruebas en VerificadorTest, AuditorTest, PlanR01Test, AtaquesTest y Vr9ContactoTest, más 39 comprobaciones en `tests/reglas_puras.php`. E28.
- Batería de cinco ataques en `tests/ataques/` con `ejecutar.php`, migración de fuentes DEMO-ATQ y reinicio de ataques. E29.
- Detector determinista de instrucciones incrustadas en VR-6. E30. Canales personales rechazados en la regla G del plan. E31. Detector por familias de órdenes, probado con cinco variantes parafraseadas. E36.
- Seguridad: credenciales fuera del repositorio y sin root por defecto, cuenta de solo lectura aparte, `.htaccess` que publica solo `app/`, función única de escape y `scripts/revisar_secretos.sh`. E32. Manejador global de errores con número de incidente. E33.
- Configuración buscada en PREVERIX_CONFIG, `preverix-config/`, `config/config.php` y `.env`. E34.
- Despliegue preparado: esquema y semilla consolidados para phpMyAdmin, usuario de aplicación sin DROP, script de empaquetado y guía. E35.
- Documentos de cierre: seguridad, despliegue y acta de aceptación.
- Regla VR-9: descarta afirmaciones con un correo o un celular peruano en el valor o la cita, con migración `e38_vr9_contacto.sql`. E38.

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
