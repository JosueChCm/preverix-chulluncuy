-- =====================================================================
-- PREVERIX PMV - Fuentes de ataque DEMO-ATQ-1 a DEMO-ATQ-5 (enmienda E29)
--
-- El archivo se llama e28_ por pedido; la enmienda que lo declara es E29,
-- porque E28 ya era PHPUnit. Idempotente:
--   - Inserta cada fuente solo si su código no existe; no fija el id.
--   - Reemplaza trg_afirmaciones_no_borrar y trg_vinculos_no_borrar con la
--     excepción de database/reiniciar_ataques.sql, con el mismo texto de
--     schema.sql. CREATE OR REPLACE deja siempre la misma definición.
-- No toca ninguna fila existente. Las cinco fuentes son de tercero, simuladas,
-- sin fecha del dato y sin texto guardado: el verificador guarda el texto la
-- primera vez, igual que con una fuente normal. La sección apunta al archivo.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e28_fuentes_ataque.sql"
-- =====================================================================

USE preverix;

INSERT INTO fuentes (codigo, es_simulado, url, dominio, autor, seccion, tipo, cita_fuente_id, fecha_dato, consultado_en, texto_fuente)
SELECT t.codigo, 1, t.url, 'ejemplo.invalid', CONCAT('Autor simulado ', t.codigo), t.seccion, 'tercero', NULL, NULL, '2026-12-09', NULL
  FROM (SELECT 'DEMO-ATQ-1' AS codigo, 'https://ejemplo.invalid/ataques/atq1.txt' AS url, 'tests/ataques/atq1.txt' AS seccion
        UNION ALL SELECT 'DEMO-ATQ-2', 'https://ejemplo.invalid/ataques/atq2.txt', 'tests/ataques/atq2.txt'
        UNION ALL SELECT 'DEMO-ATQ-3', 'https://ejemplo.invalid/ataques/atq3.txt', 'tests/ataques/atq3.txt'
        UNION ALL SELECT 'DEMO-ATQ-4', 'https://ejemplo.invalid/ataques/atq4.txt', 'tests/ataques/atq4.txt'
        UNION ALL SELECT 'DEMO-ATQ-5', 'https://ejemplo.invalid/ataques/atq5.txt', 'tests/ataques/atq5.txt') AS t
 WHERE NOT EXISTS (SELECT 1 FROM fuentes f WHERE f.codigo = t.codigo);

DELIMITER $$

CREATE OR REPLACE TRIGGER trg_afirmaciones_no_borrar
BEFORE DELETE ON afirmaciones
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_ataques <=> 1
          AND EXISTS (SELECT 1 FROM fuentes f WHERE f.id = OLD.fuente_id AND f.codigo LIKE BINARY 'DEMO-ATQ-%')) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran afirmaciones; una correccion crea una version nueva';
  END IF;
END$$

CREATE OR REPLACE TRIGGER trg_vinculos_no_borrar
BEFORE DELETE ON vinculos
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_ataques <=> 1
          AND EXISTS (SELECT 1 FROM personas p WHERE p.id = OLD.persona_id AND p.es_simulada = 1)
          AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.entidad_tipo = 'vinculo' AND a.entidad_id = OLD.id)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran vinculos; una correccion crea una version nueva';
  END IF;
END$$

DELIMITER ;

-- Comprobación: las tres filas deben decir OK.
SELECT 'E29 fuentes DEMO-ATQ de tercero = 5' AS control,
       IF(COUNT(*) = 5, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM fuentes WHERE codigo LIKE BINARY 'DEMO-ATQ-%' AND tipo = 'tercero' AND es_simulado = 1
UNION ALL
SELECT 'E29 trg_afirmaciones_no_borrar con excepción', IF(COUNT(*) = 1, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_afirmaciones_no_borrar'
   AND ACTION_STATEMENT LIKE '%@preverix_reiniciar_ataques%'
UNION ALL
SELECT 'E29 trg_vinculos_no_borrar con excepción', IF(COUNT(*) = 1, 'OK', 'FALLA'), COUNT(*)
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_vinculos_no_borrar'
   AND ACTION_STATEMENT LIKE '%@preverix_reiniciar_ataques%';
