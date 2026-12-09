-- =====================================================================
-- PREVERIX PMV - Migración E26: fuente oficial simulada DEMO-A2-F
--
-- Para una base existente creada antes de E26. Idempotente: solo inserta
-- la fuente si no existe una con el código DEMO-A2-F; la segunda vez no
-- cambia nada. No cambia la estructura de tablas ni toca filas que ya
-- existen, y no fija el id, para no chocar con fuentes creadas después
-- del seed. Las extracciones del Día 4 quedan intactas.
-- Uso: C:\xampp\mysql\bin\mysql.exe -u root -e "source database/migraciones/e26_fuente_a2.sql"
-- =====================================================================

USE preverix;

INSERT INTO fuentes
  (codigo, es_simulado, url, dominio, autor, seccion, tipo, cita_fuente_id, fecha_dato, consultado_en, texto_fuente)
SELECT 'DEMO-A2-F', 1, 'https://ejemplo.invalid/demo-a2-f', 'ejemplo.invalid', 'Autor simulado DEMO-A2-F', 'Comunicado interno simulado',
       'oficial_cliente', NULL, '2026-11-20', '2026-12-08',
       'Comunicado interno simulado DEMO-A2-F del área de Mantenimiento, sede mina. El cargo Planificador de Mantenimiento (simulado), código DEMO-C10, programa las paradas de planta y los trabajos de los equipos críticos. Dato vigente al 20 de noviembre de 2026.'
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM fuentes WHERE codigo = 'DEMO-A2-F');

SELECT 'E26 fuente DEMO-A2-F = 1' AS control,
       IF(COUNT(*) = 1, 'OK', 'FALLA') AS resultado, COUNT(*) AS valor
  FROM fuentes
 WHERE codigo = 'DEMO-A2-F' AND tipo = 'oficial_cliente'
   AND fecha_dato = '2026-11-20' AND texto_fuente IS NOT NULL;
