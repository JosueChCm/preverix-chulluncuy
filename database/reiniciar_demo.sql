-- =====================================================================
-- PREVERIX PMV - Reinicio de la demostración, enmienda E23
--
-- Vuelve al estado de arranque de la demostración sin reimportar:
-- borra los planes R01 aceptados, las acciones que vienen de esos planes
-- y los informes que guardó n8n. No toca afirmaciones, cargos, personas,
-- vínculos, fuentes, celdas, las acciones del seed ni los informes
-- guardados desde la pantalla del mapa.
--
-- Uso: phpMyAdmin, pestaña Importar, o
--   C:\xampp\mysql\bin\mysql.exe -u root preverix < database\reiniciar_demo.sql
-- Requiere el esquema con E23: el trigger trg_acciones_no_borrar solo deja
-- borrar acciones con plan_id y con @preverix_reiniciar_demo = 1.
-- =====================================================================

USE preverix;

START TRANSACTION;

SET @preverix_reiniciar_demo = 1;

-- 1. Acciones de los planes. Van primero porque acciones.plan_id apunta a
--    planes_r01 con ON DELETE RESTRICT. De la más nueva a la más vieja,
--    por si una versión apunta a otra con anterior_id.
DELETE FROM acciones WHERE plan_id IS NOT NULL ORDER BY id DESC;

-- 2. Planes aceptados, ya sin acciones que los referencien.
DELETE FROM planes_r01;

-- 3. Informes guardados por n8n. Los de la pantalla, origen pantalla, quedan.
DELETE FROM informes_auditoria WHERE origen = 'n8n';

SET @preverix_reiniciar_demo = NULL;

COMMIT;

-- 4. Los números vuelven al siguiente libre: el próximo plan aceptado
--    será el 1 y la próxima acción seguirá a las del seed.
ALTER TABLE acciones AUTO_INCREMENT = 1;
ALTER TABLE planes_r01 AUTO_INCREMENT = 1;
ALTER TABLE informes_auditoria AUTO_INCREMENT = 1;

-- Enmienda E37: el contador de afirmaciones vuelve al valor que deja
-- database/seed_demo.sql, 26, porque el seed carga las afirmaciones 1 a 25.
-- InnoDB nunca lo pone por debajo del id más alto más uno: si quedan
-- afirmaciones posteriores al seed, como las históricas de A2 que INV-6 no deja
-- borrar, el contador queda en el siguiente libre. Así, las afirmaciones de
-- ataque borradas por reiniciar_ataques.sql no dejan huecos en la numeración y
-- el recorrido F5 empieza siempre en el mismo número. No borra ni cambia datos.
ALTER TABLE afirmaciones AUTO_INCREMENT = 26;

-- 5. Comprobación: las tres deben dar 0 y la última 6.
SELECT COUNT(*) AS planes_aceptados FROM planes_r01;
SELECT COUNT(*) AS acciones_de_planes FROM acciones WHERE plan_id IS NOT NULL;
SELECT COUNT(*) AS informes_n8n FROM informes_auditoria WHERE origen = 'n8n';
SELECT COUNT(*) AS acciones_del_seed FROM acciones WHERE plan_id IS NULL;
SELECT AUTO_INCREMENT AS siguiente_id_afirmacion
  FROM information_schema.tables
 WHERE table_schema = DATABASE() AND table_name = 'afirmaciones';
