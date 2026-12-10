-- =====================================================================
-- PREVERIX PMV · Usuario de la aplicación para el despliegue (enmienda E35)
-- Ejecutar como administrador después de database/schema_completo.sql.
--
-- Antes de ejecutarlo:
--   - Reemplaza CAMBIA_ESTA_CLAVE por una clave propia y escríbela en DB_PASS
--     de config.php. No subas la clave real.
--   - Si la base no se llama preverix, como en un hosting que agrega un
--     prefijo, reemplaza preverix. por el nombre real en todas las líneas.
--
-- El usuario preverix_app es distinto de root. Recibe solo SELECT, INSERT,
-- UPDATE y DELETE sobre las 16 tablas de la aplicación, una por una:
-- sin DROP, ALTER, CREATE, TRIGGER, GRANT OPTION ni permisos sobre otras bases.
-- Los triggers de INV-6 siguen impidiendo borrar afirmaciones, vínculos,
-- validaciones y expedientes aunque tenga DELETE; ese permiso lo usan solo
-- los scripts de reinicio de la demostración.
-- Se crea para localhost y 127.0.0.1 porque PHP puede conectarse por los dos.
-- Muchos hostings gratuitos no permiten CREATE USER desde phpMyAdmin: ahí se
-- crea el usuario en el panel del hosting y se le dan estos mismos permisos.
-- =====================================================================

CREATE USER IF NOT EXISTS 'preverix_app'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';
CREATE USER IF NOT EXISTS 'preverix_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';

GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.expedientes TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.organizaciones TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.sedes TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.celdas_matriz TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.fuentes TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.cargos TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.personas TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.vinculos TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.afirmaciones TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.planes_r01 TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.acciones TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.validaciones TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.registro_descartes TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.llamadas_ia TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.informes_auditoria TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.prompts_usados TO 'preverix_app'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.expedientes TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.organizaciones TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.sedes TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.celdas_matriz TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.fuentes TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.cargos TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.personas TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.vinculos TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.afirmaciones TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.planes_r01 TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.acciones TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.validaciones TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.registro_descartes TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.llamadas_ia TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.informes_auditoria TO 'preverix_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON preverix.prompts_usados TO 'preverix_app'@'127.0.0.1';
FLUSH PRIVILEGES;

-- Comprobación: quita el guion doble y ejecútala. Debe mostrar GRANT USAGE y
-- una línea por tabla con SELECT, INSERT, UPDATE, DELETE, sin DROP ni ALL.
-- SHOW GRANTS FOR 'preverix_app'@'localhost';
