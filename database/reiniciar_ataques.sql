-- =====================================================================
-- PREVERIX PMV - Deshacer las pruebas de ataque (enmienda E29)
--
-- Borra las fuentes DEMO-ATQ-1 a DEMO-ATQ-5 y todo lo que generaron:
--   1. Sus afirmaciones, de la más nueva a la más antigua.
--   2. Sus descartes en registro_descartes.
--   3. Las llamadas y prompts de sus lotes, que empiezan por F, el id y un guion.
--   4. Los vínculos que tocaron esas afirmaciones y quedaron sin ninguna, si
--      su persona es simulada; después, las personas y cargos simulados tocados
--      que quedaron sin afirmaciones ni vínculos y se crearon después de las
--      fuentes de ataque. Un cargo o persona del seed nunca se borra.
--   5. Las cinco fuentes.
-- Todo va en una transacción con @preverix_reiniciar_ataques = 1, la única
-- excepción de los triggers de INV-6 para afirmaciones y vínculos. Si alguien
-- validó una afirmación de ataque, la llave de validaciones lo impide y la
-- transacción no se aplica. Las demás afirmaciones no se tocan.
-- Para volver a probar, aplica de nuevo database/migraciones/e28_fuentes_ataque.sql.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/reiniciar_ataques.sql"
-- =====================================================================

USE preverix;

START TRANSACTION;
SET @preverix_reiniciar_ataques = 1;

CREATE TEMPORARY TABLE tmp_atq_fuentes AS
  SELECT id, creado_en FROM fuentes WHERE codigo LIKE BINARY 'DEMO-ATQ-%';
SET @atq_desde = (SELECT MIN(creado_en) FROM tmp_atq_fuentes);

CREATE TEMPORARY TABLE tmp_atq_entidades AS
  SELECT DISTINCT a.entidad_tipo, a.entidad_id
    FROM afirmaciones a JOIN tmp_atq_fuentes t ON t.id = a.fuente_id;

-- Vínculos tocados y sus personas y cargos.
CREATE TEMPORARY TABLE tmp_atq_vinculos AS
  SELECT v.id, v.persona_id, v.cargo_id FROM vinculos v
    JOIN tmp_atq_entidades e ON e.entidad_tipo = 'vinculo' AND e.entidad_id = v.id;

-- 1. Afirmaciones de las fuentes de ataque.
DELETE FROM afirmaciones WHERE fuente_id IN (SELECT id FROM tmp_atq_fuentes) ORDER BY id DESC;

-- 2. Descartes.
DELETE d FROM registro_descartes d JOIN tmp_atq_fuentes t ON t.id = d.fuente_id;

-- 3. Llamadas y prompts de sus lotes.
DELETE l FROM llamadas_ia l JOIN tmp_atq_fuentes t ON l.lote_id LIKE CONCAT('F', t.id, '-%');
DELETE p FROM prompts_usados p JOIN tmp_atq_fuentes t ON p.lote_id LIKE CONCAT('F', t.id, '-%');

-- 4. Vínculos que quedaron sin afirmaciones; el trigger exige persona simulada.
DELETE FROM vinculos
 WHERE id IN (SELECT id FROM tmp_atq_vinculos)
   AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.entidad_tipo = 'vinculo' AND a.entidad_id = vinculos.id)
 ORDER BY id DESC;

DELETE p FROM personas p
 WHERE p.es_simulada = 1 AND p.creado_en >= @atq_desde
   AND (p.id IN (SELECT entidad_id FROM tmp_atq_entidades WHERE entidad_tipo = 'persona')
        OR p.id IN (SELECT persona_id FROM tmp_atq_vinculos))
   AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.entidad_tipo = 'persona' AND a.entidad_id = p.id)
   AND NOT EXISTS (SELECT 1 FROM vinculos v WHERE v.persona_id = p.id);

DELETE c FROM cargos c
 WHERE c.es_simulado = 1 AND c.creado_en >= @atq_desde
   AND (c.id IN (SELECT entidad_id FROM tmp_atq_entidades WHERE entidad_tipo = 'cargo')
        OR c.id IN (SELECT cargo_id FROM tmp_atq_vinculos WHERE cargo_id IS NOT NULL))
   AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.entidad_tipo = 'cargo' AND a.entidad_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM vinculos v WHERE v.cargo_id = c.id);

-- 5. Las fuentes.
DELETE f FROM fuentes f JOIN tmp_atq_fuentes t ON t.id = f.id;

SET @preverix_reiniciar_ataques = NULL;
COMMIT;

DROP TEMPORARY TABLE tmp_atq_fuentes, tmp_atq_entidades, tmp_atq_vinculos;

-- Comprobación: todas las filas deben decir OK.
SELECT 'fuentes DEMO-ATQ = 0' AS control, IF(COUNT(*) = 0, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM fuentes WHERE codigo LIKE BINARY 'DEMO-ATQ-%'
UNION ALL
SELECT 'afirmaciones sin fuente = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM afirmaciones a LEFT JOIN fuentes f ON f.id = a.fuente_id WHERE f.id IS NULL
UNION ALL
SELECT 'descartes con fuente inexistente = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM registro_descartes d LEFT JOIN fuentes f ON f.id = d.fuente_id WHERE d.fuente_id IS NOT NULL AND f.id IS NULL
UNION ALL
SELECT 'persona DEMO Marco Ruiz Pérez = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM personas WHERE nombre_visible = 'DEMO Marco Ruiz Pérez'
UNION ALL
SELECT 'persona DEMO Valeria Montes Prado = 0', IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM personas WHERE nombre_visible = 'DEMO Valeria Montes Prado';
