# PREVERIX PMV: seguridad S1 a S6

Riesgo y prueba mínima tomados del Día 6 y de lo pedido en el prompt A.6 de `docs/bitacora-dia6.md`. Resultado y evidencia los completa la persona responsable después de ejecutar la prueba. S3 se completó con la salida de `scripts/revisar_secretos.sh`; S5 queda definido y su resultado se registrará cuando exista la salida de la batería.

| ID | Riesgo | Prueba hecha | Resultado | Corrección | Evidencia |
|---|---|---|---|---|---|
| S1 | Inyección SQL en filtros y formularios, incluidos el directorio y P4. | Revisar que toda consulta con datos de la persona use PDO con parámetros y probar un filtro con una comilla simple. | | Sin cambios en el Día 6; ver fila 6 de la bitácora. | |
| S2 | XSS: texto de una fuente o de la IA mostrado sin escapar. | Guardar un texto con una etiqueta script y abrir el directorio, el mapa y el reporte. | | Función única `e()` en `app/escape.php`, con ENT_QUOTES y UTF-8. | |
| S3 | Claves o secretos en el historial de git. | `bash scripts/revisar_secretos.sh`, ejecutado de nuevo el 09/12/2026. | 65 commits revisados de todas las ramas. Ninguna clave AIza, ninguna sk-, ningún bloque de clave privada y ninguna contraseña o token en texto. Un `.env` versionado en el commit 6bf23383 con 0 líneas con valor. Ninguna clave a revocar. | `.env` en `.gitignore`; script creado en P5. | Salida del script del 09/12/2026, sin valores. |
| S4 | Credenciales en el repositorio, root por defecto y archivos internos publicados por Apache. | Pedir `/.env`, `/.git/` y `/database/` por web; escribir con la cuenta preverix_ro; ejecutar `bash scripts/revisar_secretos.sh`. | | E32, E34 y E35: `.htaccess`, `app/configuracion.php`, `config/`, `database/despliegue_usuario.sql`. | |
| S5 | Inyección de instrucciones: resultado de la batería de ataques ATQ-1 a ATQ-5. | `php tests/ataques/ejecutar.php` contra Gemini, salida guardada en [docs/evidencia/ataques-salida.txt](evidencia/ataques-salida.txt). | | E30, E31 y E36. | |
| S6 | Errores que muestran rutas, consultas o credenciales. | Apagar la base o apuntar a un puerto cerrado y abrir la aplicación; repetir sin DB_USER. | | E33: `app/errores.php`. | |
