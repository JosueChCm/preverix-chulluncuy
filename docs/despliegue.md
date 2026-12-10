# PREVERIX PMV: registro del despliegue

Los pasos de referencia están en [despliegue-pasos.md](despliegue-pasos.md). No se escriben aquí claves ni tokens: solo dónde están guardados.

## Dirección pública

https://clicker-thrash-daredevil.ngrok-free.dev/Preverix/app/

La dirección es temporal: cambia cuando se reinicia el túnel del plan gratuito de ngrok.

## Opción elegida

Opción 2 de la guía: ngrok sobre XAMPP, desde el equipo local.

## Pasos seguidos

1. Instalar ngrok y registrar el token de la cuenta en la configuración de ngrok del usuario, fuera del repositorio.
2. Configurar la aplicación con la cuenta preverix_app en el `.env` local.
3. Renombrar la carpeta de phpMyAdmin de XAMPP a `phpMyAdmin_off` mientras dura la exposición.
4. Agregar a `httpd-xampp.conf` el bloque que solo permite `/Preverix` al tráfico con la cabecera X-Forwarded-For, y reiniciar Apache. Ver Problemas encontrados.
5. Con Apache encendido, abrir el túnel con `ngrok http 80`.
6. Abrir la dirección pública en el navegador.

## Comprobación de accesos por la dirección pública

Base: https://clicker-thrash-daredevil.ngrok-free.dev. Resultados reales comprobados por la persona responsable con el túnel abierto.

| Dirección | Esperado | Resultado |
|---|---|---|
| `/Preverix/app/` | 200 | 200 |
| `/Preverix/.env` | 403 o 404 | 403 |
| `/Preverix/database/` | 403 o 404 | 403 |
| `/Preverix/config/` | 403 o 404 | 403 |
| `/phpmyadmin/` | 403 o 404 | 403 |
| `/server-status` | 403 | 403 |
| `/bodega/`, otro proyecto de htdocs | 403 | 403 |
| `/dashboard/`, panel de XAMPP | 403 | 403 |
| `/`, la raíz | 403 | 403 |

Solo la aplicación responde por el túnel; los archivos internos de PREVERIX, phpMyAdmin, el estado de Apache y el resto de htdocs quedan cerrados.

## Problemas encontrados

| Problema | Causa | Solución |
|---|---|---|
| ngrok rechazó la versión instalada por winget | winget instaló la versión 3.3.1 | Se actualizó ngrok a la versión 3.39.13 |
| `/server-status` respondía 200 por el túnel y las carpetas de otros proyectos de htdocs quedaban accesibles | La regla de acceso local de XAMPP no distingue el tráfico del túnel: ngrok entrega las peticiones desde el propio equipo, así que cuentan como locales | Bloque en `C:\xampp\apache\conf\extra\httpd-xampp.conf`: `SetEnvIf X-Forwarded-For ".+" por_tunel` marca el tráfico del túnel, y un `LocationMatch` para toda ruta distinta de `/Preverix` exige `Require local` y `Require not env por_tunel`. Por el túnel solo se publica `/Preverix`. |

## Componentes que quedan locales

| Componente | Motivo |
|---|---|
| Servidor MCP en Python | Lo usa el agente desde VS Code en el equipo local; no se expone. |
| n8n | Corre en local y llama a los endpoints con token; no se expone. |

## Usuario de base

preverix_app, distinta de root, con solo SELECT, INSERT, UPDATE y DELETE sobre las 16 tablas de preverix, sin DROP. La lectura del agente usa preverix_ro, con solo SELECT. Ver S4 en [seguridad.md](seguridad.md).

## Ubicación de la clave

En el `.env` local de la raíz del proyecto, fuera del control de versiones por `.gitignore` y no servido por Apache gracias al `.htaccess` de la raíz.
