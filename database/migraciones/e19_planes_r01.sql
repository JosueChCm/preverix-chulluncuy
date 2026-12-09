-- =====================================================================
-- PREVERIX PMV - Migración E19: plan R01 aceptado como acciones
--
-- Para una base existente creada antes de E19. Idempotente: se puede
-- ejecutar varias veces; la segunda no cambia nada.
--   - Crea planes_r01 si no existe.
--   - Agrega a acciones las nueve columnas del plan, su índice, sus dos
--     claves foráneas y sus restricciones, solo las que falten.
--   - Vuelve a crear trg_acciones_historico con el texto de schema.sql,
--     que también protege las columnas nuevas. MariaDB no permite crear
--     un trigger de forma condicional; CREATE OR REPLACE deja siempre la
--     misma definición.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e19_planes_r01.sql"
-- =====================================================================

USE preverix;

CREATE TABLE IF NOT EXISTS planes_r01 (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id  INT UNSIGNED NOT NULL,
  prompt_version VARCHAR(50) NOT NULL,
  huella         CHAR(64) NOT NULL,
  json_plan      LONGTEXT NOT NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_planes_huella (huella),
  CONSTRAINT fk_planes_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_planes_version CHECK (prompt_version <> ''),
  CONSTRAINT chk_planes_huella CHECK (CHAR_LENGTH(huella) = 64)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE acciones
  ADD COLUMN IF NOT EXISTS plan_id              INT UNSIGNED NULL AFTER es_historico,
  ADD COLUMN IF NOT EXISTS paso                 TINYINT UNSIGNED NULL AFTER plan_id,
  ADD COLUMN IF NOT EXISTS descripcion          TEXT NULL AFTER paso,
  ADD COLUMN IF NOT EXISTS cargo_id             INT UNSIGNED NULL AFTER descripcion,
  ADD COLUMN IF NOT EXISTS pertinencia          ENUM('alta','media','baja') NULL AFTER cargo_id,
  ADD COLUMN IF NOT EXISTS confianza            ENUM('alta','media','baja') NULL AFTER pertinencia,
  ADD COLUMN IF NOT EXISTS es_verificacion      TINYINT(1) NULL AFTER confianza,
  ADD COLUMN IF NOT EXISTS afirmaciones_citadas TEXT NULL AFTER es_verificacion,
  ADD COLUMN IF NOT EXISTS es_simulado          TINYINT(1) NOT NULL DEFAULT 0 AFTER afirmaciones_citadas;

ALTER TABLE acciones ADD KEY IF NOT EXISTS idx_acciones_plan (plan_id);

ALTER TABLE acciones
  ADD CONSTRAINT fk_acciones_plan FOREIGN KEY IF NOT EXISTS (plan_id)
    REFERENCES planes_r01 (id) ON DELETE RESTRICT;

ALTER TABLE acciones
  ADD CONSTRAINT fk_acciones_cargo FOREIGN KEY IF NOT EXISTS (cargo_id)
    REFERENCES cargos (id) ON DELETE RESTRICT;

ALTER TABLE acciones
  ADD CONSTRAINT IF NOT EXISTS chk_acciones_pertinencia CHECK (pertinencia IS NULL OR pertinencia <> ''),
  ADD CONSTRAINT IF NOT EXISTS chk_acciones_confianza CHECK (confianza IS NULL OR confianza <> ''),
  ADD CONSTRAINT IF NOT EXISTS chk_acciones_verificacion CHECK (es_verificacion IS NULL OR es_verificacion IN (0,1)),
  ADD CONSTRAINT IF NOT EXISTS chk_acciones_simulado CHECK (es_simulado IN (0,1)),
  ADD CONSTRAINT IF NOT EXISTS chk_acciones_paso_plan CHECK (plan_id IS NULL OR (paso IS NOT NULL AND descripcion IS NOT NULL
    AND pertinencia IS NOT NULL AND confianza IS NOT NULL AND es_verificacion IS NOT NULL));

DELIMITER $$

CREATE OR REPLACE TRIGGER trg_acciones_historico
BEFORE UPDATE ON acciones
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de acciones';
  END IF;
  IF NOT (NEW.id <=> OLD.id AND NEW.expediente_id <=> OLD.expediente_id
          AND NEW.tipo <=> OLD.tipo AND NEW.responsable <=> OLD.responsable
          AND NEW.fecha <=> OLD.fecha AND NEW.canal <=> OLD.canal AND NEW.estado <=> OLD.estado
          AND NEW.fuente_id <=> OLD.fuente_id AND NEW.resultado <=> OLD.resultado
          AND NEW.version <=> OLD.version AND NEW.anterior_id <=> OLD.anterior_id
          AND NEW.plan_id <=> OLD.plan_id AND NEW.paso <=> OLD.paso AND NEW.descripcion <=> OLD.descripcion
          AND NEW.cargo_id <=> OLD.cargo_id AND NEW.pertinencia <=> OLD.pertinencia
          AND NEW.confianza <=> OLD.confianza AND NEW.es_verificacion <=> OLD.es_verificacion
          AND NEW.afirmaciones_citadas <=> OLD.afirmaciones_citadas AND NEW.es_simulado <=> OLD.es_simulado
          AND NEW.es_historico IN (0, 1)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: una accion vigente solo admite marcarse historica; corrige con una version nueva';
  END IF;
END$$

DELIMITER ;

-- Comprobación
SELECT 'existe planes_r01' AS control,
       IF(COUNT(*) = 1, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planes_r01'
UNION ALL
SELECT 'columnas de acciones = 21', IF(COUNT(*) = 21, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'acciones'
UNION ALL
SELECT 'claves foráneas del plan = 2', IF(COUNT(*) = 2, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'acciones'
   AND CONSTRAINT_NAME IN ('fk_acciones_plan', 'fk_acciones_cargo')
UNION ALL
SELECT 'trigger protege columnas del plan', IF(COUNT(*) = 1, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_acciones_historico'
   AND ACTION_STATEMENT LIKE '%NEW.es_simulado <=> OLD.es_simulado%';
