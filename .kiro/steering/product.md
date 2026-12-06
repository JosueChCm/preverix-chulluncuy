# Producto: PREVERIX

## Qué es
PREVERIX es un servicio de inteligencia comercial B2B que ayuda a una empresa proveedora a entender a un cliente corporativo y a conseguir su primera solicitud de cotización.
A partir de dos datos de entrada, lo que vende el proveedor y el cliente al que quiere venderle, construye un expediente vivo con un mapa de cargos y funciones respaldado por evidencia, una ruta de ingreso y acciones concretas.
Cada dato se registra con su fuente, su estado de evidencia y su vigencia, de modo que el usuario sabe qué está confirmado, qué está pendiente y qué es solo una sugerencia del sistema.
Lema: Mejor prever que corregir.

## Problema que resuelve
El proveedor sabe qué vende, pero no sabe quién usa su producto dentro del cliente, quién lo especifica, quién lo compra ni por qué canal debe registrarse. Buscar nombres en internet produce listas sin evidencia, sin fecha y sin un siguiente paso.

## Usuario
El responsable comercial de la empresa proveedora. Registra el expediente, carga fuentes oficiales, revisa las afirmaciones propuestas por la IA y decide las acciones del plan.

## Cómo trabaja
| Verbo | Qué hace en el producto |
|---|---|
| Descubrir | Identifica la organización, sus sedes, sus áreas y los cargos pertinentes para la oferta. |
| Verificar | Evalúa cada dato por separado: de dónde viene, quién lo afirma y si sigue vigente. |
| Auditar | Contrasta la matriz de investigación con lo registrado y declara los vacíos. |
| Orientar | Recomienda a qué cargo acudir, por qué canal y con qué mensaje, separando pertinencia de confianza. |
| Actuar | Registra acciones, respuestas e hitos hasta la primera cotización. |

## Caso del reto
| Campo | Valor |
|---|---|
| Sector | Minería |
| Cliente objetivo | Minera Las Bambas, Perú, corporativo y operaciones |
| Oferta del proveedor | Rejillas, plataformas y tuberías de plástico reforzado con fibra de vidrio FRP / PRFV |
| Relación actual | Nunca le ha vendido |
| Área de interés | Logística, compras, abastecimiento, contratos, materiales y almacenes |
| Ruta | R00 Conocer la organización y luego R01 Conseguir mi primera cotización |
| Hito R00 | Cargo o canal pertinente identificado con fuente oficial |
| Hito R01 | Primera solicitud de cotización RFQ recibida por vía oficial |
| Idiomas de búsqueda | Español e inglés |
| Profundidad | Estándar |
| Modo | Desde cero |
| Formato del reporte | Página web imprimible, exportable a PDF |

El éxito no equivale a una venta: el producto mide pasos bajo control del proveedor, como registro, categoría, respuesta, evaluación y habilitación.

## Componentes del PMV
| N° | Componente | Versión mínima |
|---|---|---|
| 1 | Ficha de expediente | Formulario de un solo expediente con cliente, oferta, ruta, objetivo y las tres decisiones del equipo, guardado en MySQL. |
| 2 | Base de evidencias | Tablas separadas para organización, sede, cargo, persona, vínculo, fuente y afirmación, con fecha del dato, fecha de consulta e historial de versiones. |
| 3 | Directorio y mapa | Tabla de cargos por familia funcional y nivel; cada dato muestra su estado de evidencia y su vigencia. |
| 4 | Extractor con IA | El usuario pega el texto de una fuente; Gemini devuelve afirmaciones en JSON validado con un esquema y el usuario aprueba cada una. |
| 5 | Auditor | Compara las nueve celdas de la matriz de investigación con lo registrado y lista vacíos con su motivo y una tarea correctiva. |
| 6 | Agente estratega | Consulta la base mediante el servidor MCP, propone el plan R01 con cargo, canal, pertinencia, confianza y fuente, y exporta el reporte. |

## Fuera de alcance
| Exclusión | Motivo |
|---|---|
| Búsqueda automática masiva en internet | Excluida por el reto |
| Extracción de datos de redes sociales | Excluida por el reto y por la Ley N.° 29733 |
| Generación de correos y envío automático de mensajes | Excluidos por el reto |
| Cuentas de varios clientes o varios usuarios | Excluidas por el reto |
| Pagos | Excluidos por el reto |
| Lectura automática de páginas web o PDF | Riesgo de inyección de instrucciones y fuera del tiempo del reto |
| Organigrama gráfico interactivo | Tiempo; el directorio en tabla cumple la función |
| Pantalla de historial de cambios | Tiempo; el historial se guarda y se consulta en la base |
