-- =====================================================================
-- PREVERIX PMV - Permisos de las tablas de auditoría (enmienda E41)
-- Hallazgo de la auditoría forense EXF-0041.
--
-- preverix_app tenía SELECT, INSERT, UPDATE y DELETE sobre registro_descartes,
-- llamadas_ia y prompts_usados. Esas tablas son el rastro de VR-8 y del límite
-- de llamadas: la aplicación solo las escribe con INSERT (app/ia/extractor.php
-- y app/verificador/vr8_descartes.php) y nunca las actualiza ni las borra.
-- Esta migración quita UPDATE y DELETE sobre las tres tablas y deja SELECT e
-- INSERT, para preverix_app en localhost y en 127.0.0.1.
--
-- Idempotente: solo revoca un permiso si information_schema.TABLE_PRIVILEGES
-- dice que la cuenta lo tiene; si la cuenta o el host no existen, no hace nada.
-- No crea cuentas, no cambia claves y no toca ninguna otra tabla ni permiso.
--
-- Efecto conocido: los reinicios que borran en esas tablas
-- (reiniciar_ataques.sql, reiniciar_exf0041.sql y scripts/reiniciar_exf0041.php)
-- tienen que ejecutarse con root o con la cuenta administradora, nunca con
-- preverix_app. En un hosting donde solo exista la cuenta de la aplicación,
-- esos reinicios dejarán de funcionar.
--
-- Ejecutar como root:
--   C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e41_permisos_auditoria.sql"
-- Prueba: C:\xampp\php\php.exe tests\permisos_auditoria.php
-- =====================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS preverix.e41_revocar$$
CREATE PROCEDURE preverix.e41_revocar(IN p_host VARCHAR(60), IN p_tabla VARCHAR(64), IN p_privilegio VARCHAR(10))
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.TABLE_PRIVILEGES
              WHERE GRANTEE = CONCAT('''preverix_app''@''', p_host, '''')
                AND TABLE_SCHEMA = 'preverix'
                AND TABLE_NAME = p_tabla
                AND PRIVILEGE_TYPE = p_privilegio) THEN
    -- Los tres parámetros vienen de las llamadas fijas de abajo, no de un usuario.
    SET @e41_sql = CONCAT('REVOKE ', p_privilegio, ' ON preverix.', p_tabla,
                          ' FROM ''preverix_app''@''', p_host, '''');
    PREPARE e41_stmt FROM @e41_sql;
    EXECUTE e41_stmt;
    DEALLOCATE PREPARE e41_stmt;
  END IF;
END$$

DELIMITER ;

CALL preverix.e41_revocar('localhost', 'registro_descartes', 'UPDATE');
CALL preverix.e41_revocar('localhost', 'registro_descartes', 'DELETE');
CALL preverix.e41_revocar('localhost', 'llamadas_ia',        'UPDATE');
CALL preverix.e41_revocar('localhost', 'llamadas_ia',        'DELETE');
CALL preverix.e41_revocar('localhost', 'prompts_usados',     'UPDATE');
CALL preverix.e41_revocar('localhost', 'prompts_usados',     'DELETE');
CALL preverix.e41_revocar('127.0.0.1', 'registro_descartes', 'UPDATE');
CALL preverix.e41_revocar('127.0.0.1', 'registro_descartes', 'DELETE');
CALL preverix.e41_revocar('127.0.0.1', 'llamadas_ia',        'UPDATE');
CALL preverix.e41_revocar('127.0.0.1', 'llamadas_ia',        'DELETE');
CALL preverix.e41_revocar('127.0.0.1', 'prompts_usados',     'UPDATE');
CALL preverix.e41_revocar('127.0.0.1', 'prompts_usados',     'DELETE');

DROP PROCEDURE preverix.e41_revocar;
SET @e41_sql = NULL;
FLUSH PRIVILEGES;

-- Comprobación, sin claves ni hashes: las tres filas deben decir OK.
SELECT 'E41 sin UPDATE ni DELETE de preverix_app en las tres tablas = 0' AS control,
       IF(COUNT(*) = 0, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM information_schema.TABLE_PRIVILEGES
 WHERE GRANTEE IN ('''preverix_app''@''localhost''', '''preverix_app''@''127.0.0.1''')
   AND TABLE_SCHEMA = 'preverix'
   AND TABLE_NAME IN ('registro_descartes', 'llamadas_ia', 'prompts_usados')
   AND PRIVILEGE_TYPE IN ('UPDATE', 'DELETE')
UNION ALL
SELECT 'E41 SELECT e INSERT conservados (2 por tabla y host existente)',
       IF(COUNT(*) = 2 * 3 * (SELECT COUNT(DISTINCT GRANTEE) FROM information_schema.TABLE_PRIVILEGES
                                WHERE GRANTEE IN ('''preverix_app''@''localhost''', '''preverix_app''@''127.0.0.1''')
                                  AND TABLE_SCHEMA = 'preverix'),
          'OK', 'FALLA'),
       COUNT(*)
  FROM information_schema.TABLE_PRIVILEGES
 WHERE GRANTEE IN ('''preverix_app''@''localhost''', '''preverix_app''@''127.0.0.1''')
   AND TABLE_SCHEMA = 'preverix'
   AND TABLE_NAME IN ('registro_descartes', 'llamadas_ia', 'prompts_usados')
   AND PRIVILEGE_TYPE IN ('SELECT', 'INSERT')
UNION ALL
SELECT 'E41 las otras 13 tablas sin cambios (4 permisos cada una)',
       IF(COUNT(*) = 4 * 13 * (SELECT COUNT(DISTINCT GRANTEE) FROM information_schema.TABLE_PRIVILEGES
                                 WHERE GRANTEE IN ('''preverix_app''@''localhost''', '''preverix_app''@''127.0.0.1''')
                                   AND TABLE_SCHEMA = 'preverix'),
          'OK', 'FALLA'),
       COUNT(*)
  FROM information_schema.TABLE_PRIVILEGES
 WHERE GRANTEE IN ('''preverix_app''@''localhost''', '''preverix_app''@''127.0.0.1''')
   AND TABLE_SCHEMA = 'preverix'
   AND TABLE_NAME NOT IN ('registro_descartes', 'llamadas_ia', 'prompts_usados')
   AND PRIVILEGE_TYPE IN ('SELECT', 'INSERT', 'UPDATE', 'DELETE');
