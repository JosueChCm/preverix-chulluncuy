# PREVERIX PMV: pasos de despliegue

Enmiendas E34 y E35. Esta guía prepara la publicación; ningún paso se ha ejecutado contra un hosting.
Lo que depende del proveedor elegido queda como [completar].

## 0. Preparar los archivos en el equipo local

1. `bash scripts/generar_sql_despliegue.sh` regenera `database/schema_completo.sql` y `database/seed_demo.sql` desde `database/schema.sql`, `database/seed.sql` y la migración e28. Hay que regenerarlos cada vez que cambie el esquema.
2. `bash scripts/empaquetar_despliegue.sh` crea `dist/preverix-despliegue.zip`. El zip contiene app/, prompts/, schemas/, `config/config.example.php`, los `.htaccess`, los tres SQL de despliegue y esta guía. No contiene `.env`, `config/config.php`, tests, phpunit ni `.git`. El script se detiene si encuentra un posible secreto.
3. `bash scripts/revisar_secretos.sh` revisa el historial antes de compartir el repositorio.

## 1. Opción A: hosting gratuito con PHP y MySQL

Proveedor: [completar]. Requisitos que hay que comprobar en su panel antes de subir nada:

- PHP 8.2 o superior, con las extensiones pdo_mysql, curl, mbstring y json.
- MySQL 8 o MariaDB 10.4 o superior, con permiso para crear triggers. El esquema usa 14 triggers y restricciones CHECK; sin triggers se pierden los bloqueos de las enmiendas E15 a E29.
- Apache con `.htaccess` y `AllowOverride` activos. Sin ellos, `config/`, `database/` y los `.md` quedarían expuestos; en ese caso no se publica.
- Conexiones salientes por HTTPS para llamar a Gemini. Algunos planes gratuitos las bloquean: [completar].

Pasos:

1. En el panel, crear la base de datos. Muchos proveedores añaden un prefijo, como `cuenta_preverix`. Anotar el nombre completo: [completar].
2. Crear el usuario de aplicación en el panel con una clave nueva y asignarle solo SELECT, INSERT, UPDATE y DELETE. Si el panel permite ejecutar SQL como administrador, se puede usar `database/despliegue_usuario.sql`: cambiar `preverix.` por el nombre real de la base y CAMBIA_ESTA_CLAVE por la clave nueva, sin guardar esa copia en el repositorio. Nunca usar root ni una cuenta con DROP.
3. En phpMyAdmin, seleccionar la base, pestaña Importar, archivo `database/schema_completo.sql` con codificación utf8mb4. El archivo no contiene `CREATE DATABASE` ni `USE`, así que se importa en la base seleccionada. Los triggers usan `DELIMITER $$`, que phpMyAdmin acepta en la importación por archivo.
4. Importar `database/seed_demo.sql` del mismo modo. Al final aparecen consultas de control; cada total debe coincidir con la cifra de su etiqueta, por ejemplo `fuentes = 15` y `fuentes DEMO-ATQ E29 = 5`.
5. Subir el contenido del zip por el administrador de archivos o por FTP. Si es posible, dejar la raíz del proyecto fuera de la carpeta pública y publicar solo `app/`. Si no lo es, la raíz pública queda protegida por el `.htaccess` raíz, que lo niega todo salvo `app/`.
6. Configuración, en este orden de búsqueda:
   1. el archivo que indique la variable de entorno `PREVERIX_CONFIG`;
   2. `preverix-config/config.php`, al lado de la carpeta del proyecto y fuera de él; es la opción recomendada en el hosting porque no es accesible por web;
   3. `config/config.php`, protegido por `config/.htaccess`;
   4. `.env` en la raíz, como último recurso.

   Copiar `config/config.example.php` a una de esas rutas y rellenar DB_HOST, DB_NAME con el prefijo, DB_USER, DB_PASS, GEMINI_API_KEY, N8N_TOKEN y PREVERIX_LOG_DIR. DB_RO_USER solo hace falta si se usa el agente MCP.
7. PREVERIX_LOG_DIR debe apuntar a una carpeta escribible y fuera de la web: [completar].
8. Comprobar en el navegador:
   - la URL pública más `/app/` muestra el expediente DEMO;
   - `/.env`, `/config/config.php`, `/database/schema.sql` y `/README.md` responden 403 o 404;
   - un error de base de datos muestra solo el mensaje genérico con número de incidente.
9. La auditoría por n8n exige el token con `AUDITORIA_EXIGE_TOKEN=1`. No desactivarlo en un servidor público.

## 2. Opción B: ngrok sobre XAMPP

Sirve para una demostración temporal desde el equipo local, sin subir nada. **El túnel es temporal:** en el plan gratuito, la dirección pública cambia cada vez que se reinicia ngrok, así que hay que volver a anotarla en `docs/despliegue.md` y en el guion de pruebas.

1. Antes de abrir el túnel:
   - crear `config/config.php` o completar `.env` con DB_USER y DB_PASS de un usuario distinto de root;
   - comprobar que `http://localhost/Preverix/.env` y `http://localhost/Preverix/database/` devuelven 403.
2. Instalar ngrok y registrar el token de la cuenta una sola vez con `ngrok config add-authtoken` seguido del token. El token queda en la configuración de ngrok del usuario, nunca en el repositorio.
3. Cerrar el resto de htdocs al tráfico del túnel. ngrok entrega las peticiones desde el propio equipo, así que la regla de acceso local de XAMPP las trata como locales: sin este paso, `/server-status`, el panel de XAMPP y las carpetas de otros proyectos responden por la dirección pública.
   1. Respaldar el archivo, desde PowerShell:

      ```powershell
      Copy-Item C:\xampp\apache\conf\extra\httpd-xampp.conf C:\xampp\apache\conf\extra\httpd-xampp.conf.bak
      ```

   2. Agregar al final de `C:\xampp\apache\conf\extra\httpd-xampp.conf` este bloque, tal como está en las líneas 111 a 118 del archivo usado en el despliegue:

      ```apache
      # PREVERIX: por el tunel solo se publica /Preverix
      SetEnvIf X-Forwarded-For ".+" por_tunel
      <LocationMatch "^/(?!Preverix(/|$))">
          <RequireAll>
              Require local
              Require not env por_tunel
          </RequireAll>
      </LocationMatch>
      ```

      ngrok añade la cabecera X-Forwarded-For a cada petición; la primera línea marca esas peticiones y el bloque les niega toda ruta que no empiece por `/Preverix`. El acceso local sin túnel no cambia.
   3. Comprobar la sintaxis antes de reiniciar:

      ```powershell
      C:\xampp\apache\bin\httpd.exe -t
      ```

      Debe responder `Syntax OK`. Si da error, no reiniciar Apache y corregir el bloque.
   4. Reiniciar Apache con Stop y Start en el panel de control de XAMPP.
4. Con Apache en marcha, ejecutar `ngrok http 80`.
5. Abrir la URL https que muestra ngrok, añadiendo `/Preverix/app/`. Comprobar por esa URL que `/Preverix/.env`, `/Preverix/database/`, `/Preverix/config/`, `/phpmyadmin/`, `/server-status`, `/dashboard/`, la raíz y las carpetas de otros proyectos responden 403.
6. Cerrar el túnel con Ctrl+C al terminar la demostración.
7. Restaurar la configuración original de XAMPP cuando ya no se use el túnel:

   ```powershell
   Copy-Item C:\xampp\apache\conf\extra\httpd-xampp.conf.bak C:\xampp\apache\conf\extra\httpd-xampp.conf -Force
   C:\xampp\apache\bin\httpd.exe -t
   ```

   Después, reiniciar Apache desde el panel de control. Si se renombró phpMyAdmin a `phpMyAdmin_off`, devolverle su nombre.

## 3. Lo que no cubre esta guía

- El servidor MCP y n8n no se despliegan en el hosting gratuito; siguen en local.
- Copias de seguridad, HTTPS propio y dominio: [completar].
