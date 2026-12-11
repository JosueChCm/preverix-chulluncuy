-- =====================================================================
-- PREVERIX PMV - Migración E38: regla VR-9, contacto personal
--
-- Para una base existente creada antes de E38. Agrega a registro_descartes
-- el motivo contacto_personal y la regla VR-9, que usa el verificador para
-- descartar afirmaciones con un correo o un celular peruano.
-- Idempotente: MODIFY deja la columna igual si ya tiene esos valores. No
-- borra datos: los valores existentes del ENUM se conservan en el mismo orden.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e38_vr9_contacto.sql"
-- =====================================================================

USE preverix;

ALTER TABLE registro_descartes
  MODIFY motivo ENUM(
    'falta_de_fuente',
    'fuente_inexistente',
    'sin_respaldo_en_el_texto',
    'esquema_invalido',
    'rechazada_por_usuario',
    'estado_invalido',
    'instruccion_incrustada',
    'experiencia_o_vacante',
    'duplicada',
    'contacto_personal'
  ) NOT NULL,
  MODIFY regla ENUM('VR-1','VR-2','VR-3','VR-4','VR-5','VR-6','VR-7','VR-8','VR-9') NULL;

-- Comprobación: las dos filas deben decir OK.
SELECT 'E38 motivo contacto_personal' AS control,
       IF(COLUMN_TYPE LIKE '%''contacto_personal''%', 'OK', 'FALLA') AS resultado
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'registro_descartes' AND COLUMN_NAME = 'motivo'
UNION ALL
SELECT 'E38 regla VR-9',
       IF(COLUMN_TYPE LIKE '%''VR-9''%', 'OK', 'FALLA')
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'registro_descartes' AND COLUMN_NAME = 'regla';
