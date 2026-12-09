-- =====================================================================
-- PREVERIX PMV · Usuario de solo lectura para el servidor MCP (DD-10, R-17.6)
-- MariaDB 10.4 sobre XAMPP. Ejecutar como root después de schema.sql.
--
-- Antes de ejecutarlo, reemplaza CAMBIA_ESTA_CLAVE por una clave propia y
-- escríbela también en MCP_DB_PASSWORD del archivo .env. No subas la clave real.
--
-- Solo SELECT: el usuario no recibe INSERT, UPDATE, DELETE ni ningún otro
-- permiso, así que MariaDB rechaza cualquier escritura que intente.
-- Se crea para localhost y 127.0.0.1 porque el cliente puede conectarse por
-- cualquiera de los dos.
-- =====================================================================

CREATE USER IF NOT EXISTS 'preverix_ro'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_ro'@'127.0.0.1' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';

GRANT SELECT ON preverix.* TO 'preverix_ro'@'localhost';
GRANT SELECT ON preverix.* TO 'preverix_ro'@'127.0.0.1';

FLUSH PRIVILEGES;

-- Comprobación: quita el guion doble de las dos líneas siguientes y
-- ejecútalas. Cada una debe mostrar únicamente GRANT USAGE y
-- GRANT SELECT ON `preverix`.*, sin INSERT, UPDATE, DELETE ni ALL.
-- SHOW GRANTS FOR 'preverix_ro'@'localhost';
-- SHOW GRANTS FOR 'preverix_ro'@'127.0.0.1';
