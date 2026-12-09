-- =====================================================================
-- PREVERIX PMV - Migración E23: excepción de reinicio en trg_acciones_no_borrar
--
-- Necesaria para usar database/reiniciar_demo.sql en una base creada antes
-- de E23. Aplicar después de e19_planes_r01.sql, porque usa plan_id.
-- Idempotente: MariaDB no permite crear un trigger de forma condicional;
-- CREATE OR REPLACE deja siempre la misma definición que schema.sql.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e23_reinicio_demo.sql"
-- =====================================================================

USE preverix;

DELIMITER $$

CREATE OR REPLACE TRIGGER trg_acciones_no_borrar
BEFORE DELETE ON acciones
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_demo <=> 1 AND OLD.plan_id IS NOT NULL) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran acciones; una correccion crea una version nueva';
  END IF;
END$$

DELIMITER ;

-- Comprobación
SELECT 'trigger con excepción de reinicio' AS control,
       IF(COUNT(*) = 1, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_acciones_no_borrar'
   AND ACTION_STATEMENT LIKE '%@preverix_reiniciar_demo%';
