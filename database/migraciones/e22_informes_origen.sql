-- =====================================================================
-- PREVERIX PMV - Migración E22: origen y resumen en informes_auditoria
--
-- Para una base existente creada antes de E22. Idempotente: se puede
-- ejecutar varias veces; la segunda no cambia nada.
--   - Agrega origen, por defecto pantalla, y resumen si no existen.
--   - Deja resultado y json_salida como nulos solo si todavía no lo son.
--   - Agrega el índice idx_informes_origen y la restricción
--     chk_informes_origen si faltan. Los informes ya guardados quedan con
--     origen pantalla y cumplen la restricción.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e22_informes_origen.sql"
-- =====================================================================

USE preverix;

ALTER TABLE informes_auditoria
  ADD COLUMN IF NOT EXISTS origen ENUM('pantalla','n8n') NOT NULL DEFAULT 'pantalla' AFTER id;

-- resultado y json_salida pasan a nulos solo si siguen como NOT NULL.
SET @sql := IF((SELECT IS_NULLABLE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'informes_auditoria'
                   AND COLUMN_NAME = 'resultado') = 'NO',
               'ALTER TABLE informes_auditoria MODIFY resultado ENUM(''completo'',''parcial'') NULL',
               'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

SET @sql := IF((SELECT IS_NULLABLE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'informes_auditoria'
                   AND COLUMN_NAME = 'json_salida') = 'NO',
               'ALTER TABLE informes_auditoria MODIFY json_salida LONGTEXT NULL',
               'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;
SET @sql := NULL;

ALTER TABLE informes_auditoria
  ADD COLUMN IF NOT EXISTS resumen TEXT NULL AFTER json_salida;

ALTER TABLE informes_auditoria
  ADD KEY IF NOT EXISTS idx_informes_origen (origen, creado_en);

ALTER TABLE informes_auditoria
  ADD CONSTRAINT IF NOT EXISTS chk_informes_origen CHECK (
    (origen = 'pantalla' AND resultado IS NOT NULL AND json_salida IS NOT NULL AND resumen IS NULL)
    OR (origen = 'n8n' AND resultado IS NULL AND json_salida IS NULL
        AND CHAR_LENGTH(resumen) BETWEEN 20 AND 1000)
  );

-- Comprobación
SELECT 'origen y resumen = 2' AS control,
       IF(COUNT(*) = 2, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'informes_auditoria'
   AND COLUMN_NAME IN ('origen', 'resumen')
UNION ALL
SELECT 'resultado y json_salida nulos = 2', IF(COUNT(*) = 2, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'informes_auditoria'
   AND COLUMN_NAME IN ('resultado', 'json_salida') AND IS_NULLABLE = 'YES'
UNION ALL
SELECT 'restricción chk_informes_origen', IF(COUNT(*) = 1, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.CHECK_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'informes_auditoria'
   AND CONSTRAINT_NAME = 'chk_informes_origen';
