-- =====================================================================
-- PREVERIX PMV - Migración E15: consultas y prioridades de la matriz
--
-- Para una base existente creada antes de E15. Idempotente: se puede
-- ejecutar varias veces; la segunda no cambia nada.
--   - Agrega consulta_es y consulta_en a celdas_matriz si no existen.
--   - Carga las consultas del D0 en las celdas 2, 3 y 8 solo si están vacías.
--   - Pasa a prioridad baja las celdas 4 y 7 solo si siguen en media.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e15_celdas_consultas.sql"
-- =====================================================================

USE preverix;

ALTER TABLE celdas_matriz
  ADD COLUMN IF NOT EXISTS consulta_es TEXT NULL AFTER estado_investigacion,
  ADD COLUMN IF NOT EXISTS consulta_en TEXT NULL AFTER consulta_es;

UPDATE celdas_matriz
   SET consulta_es = '"Las Bambas" jefe de compras abastecimiento',
       consulta_en = '"Las Bambas" procurement head sourcing'
 WHERE id = 2 AND familia = 'compras_de_bienes' AND nivel = 'jefatura_o_superintendencia'
   AND consulta_es IS NULL AND consulta_en IS NULL;

UPDATE celdas_matriz
   SET consulta_es = '"Las Bambas" comprador registro de proveedores',
       consulta_en = '"Las Bambas" buyer supplier registration'
 WHERE id = 3 AND familia = 'compras_de_bienes' AND nivel = 'profesional'
   AND consulta_es IS NULL AND consulta_en IS NULL;

UPDATE celdas_matriz
   SET consulta_es = '"Las Bambas" superintendente de mantenimiento planta',
       consulta_en = '"Las Bambas" maintenance superintendent plant'
 WHERE id = 8 AND familia = 'usuario_tecnico_mantenimiento' AND nivel = 'jefatura_o_superintendencia'
   AND consulta_es IS NULL AND consulta_en IS NULL;

UPDATE celdas_matriz SET prioridad = 'baja'
 WHERE prioridad = 'media'
   AND ((id = 4 AND familia = 'materiales_y_almacenes' AND nivel = 'gerencia')
     OR (id = 7 AND familia = 'usuario_tecnico_mantenimiento' AND nivel = 'gerencia'));

-- Comprobación
SELECT 'columnas de consulta = 2' AS control,
       IF(COUNT(*) = 2, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'celdas_matriz'
   AND COLUMN_NAME IN ('consulta_es', 'consulta_en')
UNION ALL
SELECT 'celdas con consulta = 3', IF(COUNT(*) = 3, 'OK', 'FALLA'), COUNT(*)
  FROM celdas_matriz WHERE consulta_es IS NOT NULL AND consulta_en IS NOT NULL
UNION ALL
SELECT 'celdas prioridad baja = 2', IF(COUNT(*) = 2, 'OK', 'FALLA'), COUNT(*)
  FROM celdas_matriz WHERE prioridad = 'baja';
