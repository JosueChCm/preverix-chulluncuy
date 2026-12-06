# ADR-002: Cómo se implementa el historial que no sobrescribe

**Estado:** Aceptado
**Fecha:** 05/12/2026
**Autor:** Chulluncuy Cambillo, Josue

## Contexto

PREVERIX debe registrar qué se sabía y cuándo. INV-6 exige que una corrección no sobrescriba: crea una nueva versión y la anterior pasa a histórico. Los requisitos R-10 y R-16 lo aplican a las afirmaciones y al expediente, y R-15.4 a las validaciones del usuario.

En el caso Las Bambas los datos cambian: un cargo puede cambiar de título, una fuente nueva puede contradecir a otra o el usuario puede corregir el objetivo del expediente. Si se sobrescribe el valor, se pierde la evidencia anterior y no se puede explicar por qué el plan R01 recomendó algo en una fecha determinada. El D0 dejó fuera la pantalla de historial por tiempo, pero el historial sí debe guardarse en la base.

Hay que decidir cómo se guarda ese historial.

## Decisión

Los valores de un dato versionado nunca se corrigen con UPDATE. Cada corrección se hace en una sola transacción:

1. Inserta una fila nueva con `version` igual a la versión anterior más uno.
2. Guarda en `anterior_id` el identificador de la fila reemplazada.
3. Marca la fila anterior con `es_historico = 1`; en las afirmaciones, su `estado_vigencia` pasa a `historico`. Este es el único UPDATE permitido y no cambia ningún otro valor de la fila.

Un trigger BEFORE UPDATE rechaza cualquier cambio cuando `OLD.es_historico = 1`, es decir, sobre filas que ya son históricas. El valor actual de un dato es la fila no histórica de mayor versión.

Se aplica a las tablas `expedientes`, `afirmaciones`, `vinculos`, `acciones` y `validaciones`.

## Alternativas descartadas

| Alternativa | Motivo del descarte |
|---|---|
| Tabla de auditoría con triggers que copian cada cambio | Duplica la estructura de cada tabla, es más compleja de mantener y de probar en seis días, y el valor histórico queda separado del dato al que pertenece. |
| Sobrescribir el valor y guardar solo la fecha de modificación | Pierde el valor anterior y su fuente, lo que contradice INV-6 y la regla de no inventar, porque ya no se puede demostrar qué se sabía antes. |

## Consecuencias

**Positivas**
- Ningún dato ni su evidencia se pierde; se puede reconstruir la historia de cada dato con una consulta.
- El historial está en la misma tabla, por lo que el servidor MCP y el auditor lo consultan sin tablas extra.
- La protección queda en la base con el trigger, no solo en el código.

**Negativas**
- Las tablas crecen con cada corrección.
- Todas las consultas del valor actual deben filtrar `es_historico = 0`; si se olvida el filtro, se mostrarían versiones antiguas.
- Corregir un dato requiere una transacción con dos operaciones: insertar la nueva fila y marcar la anterior; si una falla, se deshacen ambas.
