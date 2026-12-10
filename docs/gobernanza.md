# Gobernanza de PREVERIX

## A. Finalidad y usuarios

PREVERIX ayuda a un proveedor de rejillas, plataformas y tuberías de fibra de vidrio a conocer cómo se organiza Minera Las Bambas y por qué canal puede presentar su oferta. El proveedor consulta los cargos relevantes, revisa las fuentes y distingue qué información está respaldada y qué falta confirmar.

La ruta R00 ayuda a identificar un cargo o un canal pertinente. La ruta R01 propone pasos para buscar una primera solicitud de cotización. El proveedor decide qué acciones seguir. PREVERIX no contacta a nadie, no envía cotizaciones y no garantiza ventas.

## B. Datos personales

En la versión 1.0, todos los registros de personas son simulados y se identifican con el prefijo `DEMO-`. Los ejemplos incluyen nombres ficticios y, cuando corresponde, cargos, vínculos laborales o experiencia simulada. Esto permite probar el directorio sin usar datos de trabajadores reales. Los datos reales del expediente se limitan a información de la organización tomada de fuentes oficiales. No se guardan números de WhatsApp personales ni correos privados.

Antes de usar datos de personas reales, el equipo tendría que definir para qué los necesita, identificar una base legal y obtener el consentimiento cuando corresponda. También tendría que recoger solo los datos necesarios, limitar quién puede acceder a ellos y ofrecer un medio para solicitar acceso, corrección o eliminación, según corresponda. [Ley 29733, Ley de Protección de Datos Personales](https://cdn.www.gob.pe/uploads/document/file/272360/Ley%20N%C2%BA%2029733.pdf.pdf?v=1618338779#page=2).

## C. Uso responsable de la IA

| Quién interviene | Qué hace en PREVERIX |
| --- | --- |
| IA | El extractor propone afirmaciones a partir del texto de una fuente. El agente propone pasos para la ruta R01. El flujo de n8n prepara un resumen con IA. |
| Código | El verificador comprueba que la cita exista en la fuente, decide qué guardar, asigna el estado y la vigencia y registra los descartes. El auditor calcula qué partes de la investigación siguen pendientes y el validador revisa que cada paso del plan tenga una cita. |
| Persona | El usuario elige las fuentes, revisa la evidencia y decide si sigue las recomendaciones por un canal oficial. |

Esta división aplica el enfoque de uso responsable de la Ley 31814 al caso de PREVERIX. El proveedor puede revisar de dónde sale una recomendación y conserva la decisión comercial. [Ley 31814, publicada en El Peruano](https://cdn.www.gob.pe/uploads/document/file/5038703/ley-que-promueve-el-uso-de-la-inteligencia-artificial-en-fav-ley-n-31814.pdf#page=2).

## D. Matriz de riesgos

La probabilidad y el impacto son estimaciones para la versión de demostración.

| Riesgo | Probabilidad | Impacto | Control del PMV y evidencia para comprobarlo |
| --- | --- | --- | --- |
| La IA propone un dato sin respaldo. | Media | Alto | El verificador exige una cita literal y registra los descartes. Revisar la prueba de la regla VR-2. |
| Una fuente antigua se interpreta como actual. | Alta | Alto | Se guardan por separado la fecha del dato y la de consulta. Si falta la fecha del dato, la vigencia queda pendiente. Revisar la prueba de la regla VR-4. |
| Un texto intenta dar órdenes al extractor. | Media | Alto | El extractor reporta las órdenes detectadas y el verificador descarta las afirmaciones que provienen de esos fragmentos. Revisar los resultados de S5 en `seguridad.md`. |
| Los cargos con más presencia pública reciben más atención. | Alta | Medio | El auditor compara las fuentes registradas con la matriz de investigación y muestra los cargos o niveles que siguen pendientes. Revisar la prueba de la celda sin evidencia. |
| El servicio de IA agota su cuota o deja de responder. | Media | Medio | La carga manual de fuentes y afirmaciones permite seguir registrando evidencia sin usar el extractor. Comprobarlo registrando una afirmación manualmente. |

## E. Límites conocidos

La cobertura depende de las fuentes registradas. Una celda vacía indica que falta evidencia y no permite afirmar que el cargo no existe. El plan R01 orienta al proveedor, pero la solicitud de cotización depende del cliente y de su proceso de compras. Si el servicio de IA no está disponible, la consulta y el registro manual pueden continuar, mientras que la extracción y la generación automática del plan quedan pendientes.
