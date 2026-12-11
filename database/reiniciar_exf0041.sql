-- =====================================================================
-- PREVERIX PMV - Deshacer lo generado por la fuente DEMO-F-EXF-0041 (E39)
--
-- Respeta los triggers de INV-6 igual que database/reiniciar_ataques.sql:
-- no cambia ningún trigger y no levanta ninguna bandera de excepción.
-- La excepción de trg_afirmaciones_no_borrar solo cubre las fuentes
-- DEMO-ATQ-%, así que las afirmaciones de esta fuente no se pueden borrar.
--
-- Qué hace, en una transacción:
--   1. Pasa a histórico las afirmaciones vigentes de la fuente, lo único que
--      trg_afirmaciones_historico permite (igual que reiniciar_a2.sql).
--   2. Borra sus descartes en registro_descartes.
--   3. Borra las llamadas y prompts de sus lotes, que empiezan por F, el id
--      de la fuente y un guion.
--   4. Si la fuente nunca tuvo afirmaciones, borra también la fuente: la base
--      queda como antes de E39 y se vuelve a aplicar la migración para repetir.
--
-- Límites, dichos claro:
--   - Si hubo afirmaciones aceptadas, quedan como filas históricas y la fuente
--     se conserva, porque la llave de afirmaciones a fuentes lo exige.
--   - Un cargo creado por la fuente (por ejemplo desde O1) se conserva: tiene
--     afirmaciones históricas y el borrado de cargos no se hace aquí.
--   - VR-7 cuenta también las afirmaciones históricas de la misma fuente y
--     entidad, así que una nueva extracción de la misma fuente descartará esas
--     propuestas como duplicadas. Para repetir desde cero hace falta otra
--     fuente con otro código.
-- Se puede ejecutar varias veces; si no hay nada que deshacer no cambia nada.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/reiniciar_exf0041.sql"
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE preverix;

START TRANSACTION;

SET @exf_id = (SELECT id FROM fuentes WHERE codigo = 'DEMO-F-EXF-0041');

-- 1. Afirmaciones vigentes a histórico.
UPDATE afirmaciones
   SET es_historico = 1, estado_vigencia = 'historico'
 WHERE es_historico = 0
   AND fuente_id = @exf_id;

-- 2. Descartes.
DELETE d FROM registro_descartes d WHERE d.fuente_id = @exf_id;

-- 3. Llamadas y prompts de sus lotes.
DELETE l FROM llamadas_ia l WHERE l.lote_id LIKE CONCAT('F', @exf_id, '-%');
DELETE p FROM prompts_usados p WHERE p.lote_id LIKE CONCAT('F', @exf_id, '-%');

-- 4. La fuente, solo si no tiene ninguna afirmación.
DELETE f FROM fuentes f
 WHERE f.id = @exf_id
   AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.fuente_id = f.id);

COMMIT;

-- Comprobación: las filas OK deben decir OK; las INFO describen lo que queda.
SELECT 'EXF afirmaciones vigentes = 0' AS control,
       IF(COUNT(*) = 0, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM afirmaciones a WHERE a.fuente_id = @exf_id AND a.es_historico = 0
UNION ALL
SELECT 'EXF descartes = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM registro_descartes d WHERE d.fuente_id = @exf_id
UNION ALL
SELECT 'EXF llamadas_ia = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM llamadas_ia l WHERE l.lote_id LIKE CONCAT('F', @exf_id, '-%')
UNION ALL
SELECT 'EXF prompts_usados = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM prompts_usados p WHERE p.lote_id LIKE CONCAT('F', @exf_id, '-%')
UNION ALL
SELECT 'EXF afirmaciones históricas que quedan', 'INFO', COUNT(*)
  FROM afirmaciones a WHERE a.fuente_id = @exf_id
UNION ALL
SELECT 'EXF fuente conservada (0 = borrada, aplicar E39 de nuevo)', 'INFO', COUNT(*)
  FROM fuentes WHERE codigo = 'DEMO-F-EXF-0041';
