-- =====================================================================
-- PREVERIX PMV - Deshacer la mitad real de la prueba A2 del Día 5 (E26)
--
-- La prueba registra una afirmación confirmada por el cliente con la
-- fuente DEMO-A2-F. INV-6 no deja borrar afirmaciones, así que este
-- script no borra: pasa a histórico toda afirmación vigente de esa
-- fuente, lo único que el trigger trg_afirmaciones_historico permite.
-- El auditor ignora las históricas y la celda vuelve a Solo sugerida.
--
-- No toca ninguna otra afirmación, ni la fuente DEMO-A2-F, ni el esquema.
-- Cada repetición deja una fila histórica más: es el rastro de INV-6.
-- Se puede ejecutar varias veces; si no hay nada vigente no cambia nada.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/reiniciar_a2.sql"
-- =====================================================================

USE preverix;

START TRANSACTION;

UPDATE afirmaciones
   SET es_historico = 1, estado_vigencia = 'historico'
 WHERE es_historico = 0
   AND fuente_id = (SELECT id FROM fuentes WHERE codigo = 'DEMO-A2-F');

COMMIT;

-- Comprobación: las tres filas deben decir OK.
SELECT 'A2 afirmaciones vigentes con DEMO-A2-F = 0' AS control,
       IF(COUNT(*) = 0, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id
 WHERE f.codigo = 'DEMO-A2-F' AND a.es_historico = 0
UNION ALL
SELECT 'A2 DEMO-C10 sin confirmada vigente = 0',
       IF(COUNT(*) = 0, 'OK', 'FALLA'), COUNT(*)
  FROM afirmaciones a JOIN cargos c ON c.id = a.entidad_id
 WHERE a.entidad_tipo = 'cargo' AND c.codigo = 'DEMO-C10' AND a.es_historico = 0
   AND a.estado_evidencia IN ('confirmado_por_el_cliente', 'corroborado_por_fuentes_independientes')
UNION ALL
SELECT 'A2 seed de DEMO-C09 y DEMO-C10 intacto = 2',
       IF(COUNT(*) = 2, 'OK', 'FALLA'), COUNT(*)
  FROM afirmaciones a JOIN cargos c ON c.id = a.entidad_id
 WHERE a.entidad_tipo = 'cargo' AND c.codigo IN ('DEMO-C09', 'DEMO-C10') AND a.es_historico = 0
   AND a.estado_evidencia = 'sugerido_por_preverix';
