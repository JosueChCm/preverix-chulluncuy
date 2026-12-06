# ADR-001: Dónde se hace cumplir INV-1

**Estado:** Aceptado
**Fecha:** 05/12/2026
**Autor:** Chulluncuy Cambillo, Josue

## Contexto

La primera regla de PREVERIX es no inventar: toda afirmación factual debe apuntar a una evidencia registrada. Esto se expresa en INV-1, una afirmación sin fuente no se guarda, y en los requisitos R-01 y R-17.5.

En el PMV las afirmaciones llegan por dos caminos: el registro manual en la pantalla de fuentes y evidencias, y el extractor con IA, que propone afirmaciones a partir del texto de una fuente. El extractor puede devolver una afirmación sin fuente asociada o con un identificador que no existe, y un error de programación en PHP podría intentar guardarla. Si una sola afirmación sin respaldo entra al directorio, el responsable comercial podría tomar decisiones con un dato inventado, y el agente estratega lo usaría para su plan R01.

Hay que decidir en qué capa se impide guardar una afirmación sin fuente.

## Decisión

INV-1 se hace cumplir en las dos capas:

1. **En MySQL:** la columna `afirmaciones.fuente_id` es NOT NULL y tiene una llave foránea hacia `fuentes.id`. La base rechaza cualquier inserción sin fuente o con una fuente inexistente, venga de donde venga.
2. **En PHP:** antes de guardar, la aplicación verifica que la fuente exista. Si no existe, no envía la inserción, registra la afirmación en `registro_descartes` con el motivo `falta_de_fuente` o `fuente_inexistente` y muestra el motivo al usuario.

Cada capa se puede probar por separado: con un script SQL que intenta la inserción directa y con una prueba en PHP que intenta guardar desde la aplicación.

## Alternativas descartadas

| Alternativa | Motivo del descarte |
|---|---|
| Solo en PHP | Un error de código, una nueva pantalla o una inserción directa en la base podrían saltarse la validación. La regla dependería de que todo el código la recuerde. |
| Solo en MySQL | La base rechaza la operación, pero el usuario recibe un error técnico sin explicación y no queda registrado el motivo en `registro_descartes`, como exige R-01.2. |

## Consecuencias

**Positivas**
- Doble protección: ninguna afirmación sin fuente puede llegar al directorio ni al agente estratega.
- El usuario recibe un mensaje claro y el descarte queda registrado para auditoría.
- Cumple R-17.5, que exige comprobar la restricción en cada capa por separado.

**Negativas**
- La regla está escrita en dos lugares y cualquier cambio debe hacerse en ambos.
- Se agrega una consulta a la base antes de cada guardado para verificar la fuente.
