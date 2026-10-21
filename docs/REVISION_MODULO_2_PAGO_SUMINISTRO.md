# Revisión del módulo 2: Pago Suministro

Fecha: 20 de octubre de 2026. Proyecto: PIPAS Tlalpan.

## Dictamen

El paquete describe un módulo nuevo de caja y comprobantes que debe integrarse al Padrón existente. Sirve para identificar las pantallas y gran parte del flujo del sistema anterior; todavía no constituye una especificación cerrada para operar cobros reales. Hay contradicciones sobre cancelación, reutilización de folios, estados y cardinalidades. También faltan las reglas del QR, el consumo de extraordinarios y la conexión entre pago y entrega.

Esta revisión no modifica la aplicación, no ejecuta cobros y no aplica migraciones. Las recomendaciones siguientes son propuestas técnicas, no políticas institucionales aprobadas. Las instrucciones y los nombres de scripts que aparecen en los documentos se interpretan como evidencia del sistema legado.

## 1. Material revisado y trazabilidad

Se extrajo el texto de las 12 páginas de los seis PDF, se revisaron sus páginas renderizadas y se inspeccionaron las imágenes de las seis diapositivas del PowerPoint. La presentación contiene 20 imágenes distintas, con una imagen de recibo reutilizada. No se abrió la presentación en PowerPoint; se examinaron el contenido OOXML y las capturas originales incorporadas. La foto adicional se examinó y su QR se decodificó localmente, sin enviar el recibo a servicios externos ni navegar a destinos obtenidos del código.

Todas las fuentes documentales están en `C:/Users/C_Leo/Downloads/pipas/`:

| Clave | Archivo | Qué aporta y límites |
|---|---|---|
| P | modulo 2.pptx | 6 diapositivas: inicialización, pago (dos), reimpresión, reportes y alta de recibos. La tercera muestra cancelación aunque su título es “Pago pipas”. Evidencia visual del sistema anterior, no código ejecutable. |
| A | entregables_pago_suministro_Flujo_de_archivos.pdf | 2 páginas. Formularios, endpoints, variables de sesión y tablas. Describe filtro por garza y actualización del teléfono al cobrar. |
| C | entregables_pago_suministro_Casos_de_Uso_Modulo.pdf | 2 páginas. CU-PS-001 cobro, CU-PS-002 bloques de recibos, CU-PS-003 cancelación/reimpresión. No desarrolla casos independientes de inicialización ni reportes. |
| F | entregables_pago_suministro_Diagrama_Flujo_de_Procesos.pdf | 2 páginas. Flujo operativo y decisiones. Contiene una bifurcación con dos salidas “SÍ” para el límite de consumo. |
| D | entregables_pago_suministro_Especificacion_Base_de_Datos.pdf | 2 páginas. Diccionario parcial de recibo, historico_recibos, cobro_caja y caja; matriz CRUD. No incluye DDL, índices reales ni restricciones completas. |
| N | entregables_pago_suministro_Flujo_de_pantallas.pdf | 2 páginas. Navegación, supuestas referencias 01–21, formato del PDF y Excel. La numeración no debe tratarse como equivalencia automática a las seis diapositivas. |
| U | entregables_pago_suministro_modelo_uml.pdf | 2 páginas. Entidades, relaciones y arquitectura antigua. Declara histórico inmutable y una relación recibo/cobro 1:N que requiere aclaración. |
| R | Foto codex-clipboard-ff3321ab-5fd5-45c9-9601-b16fcb8e8844.jpg | Recibo adicional en vista de impresión, fecha visible 2026-10-15, con QR. Ubicación original en `C:/Users/C_Leo/AppData/Local/Temp/`. |

## 2. Flujo funcional documentado

1. **Preparar folios:** ROOT registra serie, año, rango inicial/final y caja de destino. El legado rellena a seis dígitos e inserta recibos disponibles. Los conflictos con otra caja ofrecen cambiar caja u omitir. [C p.1; A p.1; P diapo.6]
2. **Inicializar recibo:** operador captura serie y número; el sistema consulta existencia, garza y disponibilidad y guarda serie/número inicial en sesión. No se define si eso reserva el folio contra otros cajeros. [A p.1; F p.1; P diapo.1]
3. **Buscar beneficiario:** por folio o titular; A describe filtro por garza del operador. El resultado contiene datos del titular, teléfono, tipo de padrón y caja. [A p.1; P diapo.2]
4. **Preparar cobro:** se muestran domicilio, dotación, consumo, habitantes, importe, serie y recibo. La captura de teléfono y habitantes necesita una regla expresa sobre qué datos del padrón puede cambiar el cajero. A solo documenta el UPDATE del teléfono. [A p.1; P diapo.2]
5. **Validar y cobrar:** consumo mensual frente a dotación; serie/número disponible y de la caja; cálculo de importe con el 16% descrito en el paquete; inserción en histórico y cobro_caja. Los documentos no detallan la transacción ni la actualización del estado de recibo tras cobrar. [C p.1; D pp.1–2]
6. **Emitir y reimprimir:** comprobante PDF y consulta por serie/número. N y C indican 215 × 140 mm; U y A mencionan FPDF. [C p.2; N p.2; P diapos.2 y 4]
7. **Cancelar:** consulta por serie/número, revisión y confirmación. La documentación propone borrar histórico y liberar el folio; requiere resolver los problemas descritos abajo. [C pp.1–2; A p.1; F p.2]
8. **Reportar:** consulta por día o intervalo y exportación a Excel. La captura diaria lista recibos/importes; la de periodo muestra padrón, recibo, pago, fecha, colonia, calle y zona. [P diapo.5; N pp.1–2]

El menú de las capturas también muestra Validación Viajes, Facturación y otras secciones. Su presencia no documenta sus reglas ni autoriza incorporarlas automáticamente al alcance de este módulo.

## 3. Recibo y QR: lo confirmado

**El QR de R decodifica exactamente el texto `2268825`.** Es una cadena numérica de siete dígitos, no una URL. El resultado coincide con el identificador impreso bajo el código. Esto prueba el contenido de este ejemplo, no el contrato de todos los QR del sistema.

No se puede determinar solo con la foto si corresponde a `historico_recibos.id`, `cobro_caja.id_cobro_caja`, un identificador de entrega u otra tabla. La foto presenta otros números en la cabecera; no deben confundirse con el contenido del QR. Es necesario obtener el código que lo genera y el que lo consume, o una consulta autorizada que relacione ese ejemplo con su registro.

El recibo de la presentación (imagen compartida en diapositivas 2 y 4) no muestra QR; la foto reciente sí. Los seis PDF no especifican el campo QR, su lectura, una ruta de verificación ni la transición que produciría escanearlo. Es un requisito adicional descubierto en la evidencia visual.

La foto y el recibo de la presentación muestran:

- Vigencia de 60 días naturales.
- Servicio de transporte de 8 m³ de agua.
- Leyenda “NO ES VÁLIDO COMO COMPROBANTE DE DOMICILIO”.
- Caja, titular, domicilio, teléfono, fecha/hora y responsable.
- Importes de ejemplo: base 77.59, impuesto 12.41 y total 90.00. La presentación etiqueta IVA 16% y total; la foto reciente muestra los importes con menos etiquetas visibles.

Los importes son aritméticamente consistentes con redondear 77.59 × 16% a 12.41 y sumar 90.00. Esto no verifica la tarifa oficial ni el tratamiento fiscal aplicable: son los valores del material recibido. El reporte diario presenta importes de 70 y 90; no se debe fijar 90 para todos los cobros.

La pantalla de impresión muestra tres copias. No prueba que el sistema genere tres páginas diferentes ni establece quién recibe cada copia. El tamaño físico de la foto tampoco verifica por sí solo los 215 × 140 mm indicados por los PDF.

**Propuesta QR:** si debe conservar compatibilidad con el lector existente, respetar su identificador y establecer una correspondencia inequívoca entre IDs heredados y nuevos. Si se acuerda una verificación nueva, definir token no predecible o firma y versión. En ambos casos, el QR identifica; la autorización, el estado y cualquier consumo de viaje se validan en servidor. Escanear para consultar no debe confirmar entrega automáticamente. No exponer datos personales en una consulta pública ni tratar el número como una credencial.

## 4. Hallazgos que deben resolverse antes de operar cobros

| ID / prioridad | Evidencia | Riesgo o discrepancia | Resolución propuesta / decisión pendiente |
|---|---|---|---|
| H01 Crítica | C p.2 y A p.1: DELETE; U p.1: histórico inmutable | Cancelar borrando destruye evidencia y puede cambiar reimpresiones y reportes. | Cancelación lógica con motivo, operador y fecha; conservar importe/documento emitido. Ratificar reversos y devolución de efectivo. |
| H02 Crítica | C p.2: liberar folio; D p.1: estado cancelado | No queda claro si un folio cancelado se reutiliza o queda anulado. Afecta originales impresos y QR antiguos. | No reutilizar como opción propuesta; si la institución exige hacerlo, definir versiones/documentos y cómo invalidar inequívocamente los anteriores. |
| H03 Crítica | U p.1: Recibo 1 a 1..N CobroCaja, texto habla de una transacción | Permite interpretar varios cobros por un folio; tampoco representa bien un recibo aún disponible con cero cobros. | Propuesta: un folio puede no tener cobro o tener un cobro emitido. Intentos, reimpresiones y cancelaciones son eventos separados. Definir primero reutilización. |
| H04 Crítica | C/F: consumo mensual desde histórico | Cuenta cobros, pero el módulo usa lenguaje de suministro. Un recibo puede seguir vigente al mes siguiente. | Confirmar si cuota se consume al cobrar, solicitar o entregar; mes aplicable, cancelación, vencimiento y restitución. |
| H05 Crítica | R tiene QR; D y U no lo modelan | Se desconoce qué valida el lector y cómo impedir el segundo uso. | Confirmar ID y lector, compatibilidad, estados, permisos, validación en línea y tratamiento de copias/reimpresiones. |
| H06 Alta | `extraordinaria.php` vs permiso existente `venta_extraordinaria` | Nombre de archivo no prueba que el cobro consuma una autorización extra. | Especificar vigencia, saldo, autoridad, relación con cobro, consumo atómico y devolución por cancelación. |
| H07 Alta | C/F: disabled y AJAX | Son ayudas de interfaz; el texto no demuestra validación final ni control de simultaneidad. | Volver a validar en backend, transacción, bloqueo de filas, claves únicas e idempotencia. Dos cajeros no deben consumir el mismo folio ni el último viaje. |
| H08 Alta | D: enum recibo 0..4, define 1/2/3; cobro 0..2, define 1/2 | Estados 0/4 de recibo y 0 de cobro sin significado; matriz omite cambio de recibo en cobro/cancelación. | Obtener catálogo real de estados y transiciones; no inventar una equivalencia en la migración. |
| H09 Alta | D: importes/fechas varchar; U: pago float | Operaciones monetarias, orden temporal y conciliación ambiguas. | Usar DECIMAL o centavos enteros, DATE/DATETIME y regla de redondeo. Guardar base, tasa, impuesto y total del momento del cobro. |
| H10 Alta | P/R: 77.59 + 12.41 = 90; app actual: “Tarifa por viaje” | No está establecido si la tarifa ya capturada en PIPAS incluye impuesto. Agregar 16% a 90 produciría 104.40. | Confirmar significado de tarifas actuales y precios diferenciados antes de migrar o cobrar. |
| H11 Alta | D: serie/número/años sin índice único definido; P contiene TLPPA-AUT y TLPAYP-AUT | Duplicados y búsqueda ambigua entre años/series. No se debe corregir una serie como si fuera un error tipográfico. | Definir clave de negocio, alcance del año, normalización y longitud de folios; conservar ceros. |
| H12 Alta | C: cambiar caja ante conflicto | No impide explícitamente mover un folio utilizado. | Reasignar solo folios permitidos por estado, con previsualización y auditoría de caja origen/destino. |
| H13 Alta | A: filtro u_garza; C: cajero/admin; P: JUDPIPAS | Falta correspondencia con perfiles nuevos ROOT/ALTAS y permisos por operación. | Matriz por acción y garza en servidor; no convertir ALTAS en cajero por inferencia. Turno sigue informativo según instrucción del usuario. |
| H14 Alta | Reimpresión consulta tablas actuales; D histórico no lista domicilio completo ni firma | Cambios posteriores del padrón o responsable podrían alterar un comprobante antiguo. | Captura histórica de los datos impresos, versión de plantilla y huella/archivo PDF. |
| H15 Media | F p.1 | La decisión consumo >= dotación tiene salida SÍ al bloqueo y otra SÍ hacia cobrar. | La continuación ordinaria debe ser NO; extraordinarios requieren una rama explícita aprobada. |
| H16 Media | N: referencias 01–21; P: 6 diapositivas / 20 imágenes únicas | No existe una correspondencia entregada y consistente de pantallas a diapositivas. | Crear matriz por archivo, diapositiva y captura; no pedir una supuesta “diapositiva 21”. |
| H17 Media | P diapo.5: zona y reportes diferentes | Zona no está en el catálogo actual; no se especifica filtro de garza, cancelados, netos ni corte. | Definir datos de origen y reglas del reporte, rango inclusivo y conciliación; precisar reporte de ventas vs cierre formal de caja. |
| H18 Media | P/R: caracteres dañados y texto superpuesto | Riesgo de reproducir “MÃ©XICO” y domicilio montado sobre colonia/leyendas. | UTF-8 coherente, fuentes y prueba de impresión con nombres/domicilios extensos y QR legible. |

Estos son defectos o vacíos del material entregado; sin los scripts originales no se puede afirmar que todos existan también en el programa legado.

## 5. Contraste con el código actual de PIPAS

Inspección estática del repositorio local, no verificación del servidor dedicado:

| Componente actual | Qué podemos reutilizar | Qué falta para caja |
|---|---|---|
| `padron`, `domicilio`, `dotacion`, `Padron.php` | Identidad, dirección, cuota vigente, tarifa y control de versión. | Operación de cobro y consumo mensual con regla aprobada; revisión de la semántica de tarifa. |
| `padron_bloqueado` y operaciones | Estado del beneficiario y bitácora. | Política para cobrar, reimprimir o entregar a beneficiarios bloqueados después de pagar. |
| `venta_extraordinaria` | Autorizaciones separadas de dotación ordinaria. | Relación con ventas, saldo consumido, vigencia y reversión. |
| `usuario_asignacion`, `UserAssignment.php` | Garza y turno semanal, sin bloqueo de acceso por horario. | Exigir garza operativa al cobrar y permisos específicos de caja. No asumir la asignación actual como autorización de cobro. |
| `caja` | Catálogo con nombre y activo. | Responsable/firma y versiones históricas; determinar si caja y garza siempre representan la misma entidad. |
| `servicio_historial`, `import-history.php` | Consulta de historial importado. | No sustituye `recibo`, `cobro_caja` ni el histórico de cobros. Su campo recibo único tampoco representa todavía año, serie y número por separado. |
| `auditoria`, PDO, transacciones, CSRF y sesión | Infraestructura disponible. | Eventos de caja y pruebas específicas de concurrencia, importes y cancelaciones. |
| `helpers.php` y CHECK de usuario en SQL | ROOT y ALTAS definidos. | Un perfil nuevo requiere acuerdo y migración; no basta agregar una opción visual. |
| Interfaz institucional existente | Navegación, controles, formularios, colores y mensajes. | Sección Pago Suministro, comprobante y reportes. |

No existen en este esquema actual las tablas de folios/cobros descritas para el módulo 2. El QR y la generación del recibo de caja tampoco están implementados. La propuesta es agregar un módulo integrado, no copiar la base `pipas_2017`, los nombres `Fml*` ni sustituir el Padrón ya desarrollado.

## 6. Propuesta de diseño y operación

### Pantallas

- **Resumen de caja:** garza y operador visibles; serie/año y siguiente folio; advertencias si falta asignación. No presentarlo como cierre contable si todavía no hay apertura, arqueo y cierre definidos.
- **Nuevo cobro:** buscar beneficiario, seleccionar, revisar resumen y confirmar. Mostrar dotación, consumo y disponible como valores diferentes; separar autorización extraordinaria. Dirección compacta y teléfono editable con permiso. El total debe indicar claramente base e impuesto.
- **Confirmación:** garza, serie/número, titular, importe y tipo de consumo antes de registrar. Botón con estado de envío y protección del servidor contra duplicados. Si falla la impresión después de guardar, ofrecer reimpresión del mismo cobro.
- **Consulta de recibos:** búsqueda por clave inequívoca, estados con texto e icono, detalle, impresión y eventos. Evitar iconos sin etiqueta o acciones destructivas por un solo clic.
- **Cancelación:** mostrar el cobro y su estado de entrega, exigir motivo y permiso; explicar el efecto acordado sobre saldo, dinero, folio y QR.
- **Bloques de recibos:** previsualizar disponibles, existentes, de otra caja y no reasignables; confirmar la operación y mostrar resultado por folio. Rango acotado y procesamiento controlado, no un bucle ilimitado sin resultado verificable.
- **Reportes:** día o intervalo, garza según permisos, totales conciliables y exportación; aclarar si el reporte usa fecha de cobro, cancelación o entrega. Neutralizar fórmulas al exportar texto controlado por usuarios.

### Modelo propuesto, sujeto a ratificación

Separar inventario de folios, cobro, documento emitido, cancelación y eventos. Un pago y una entrega son entidades/estados distintos. Si se necesita validación de viajes, agregar su operación explícita y enlazarla al cobro; no inferir “entregado” cuando se genera el PDF.

Guardar importes y datos del comprobante como una captura histórica. Registrar caja y operador efectivos al cobrar; cambiar después la garza del operador no cambia los reportes históricos. Versionar datos de firma, tarifas y plantilla. Mantener los IDs antiguos en campos de correspondencia para recibos/QR migrados.

En una transacción de cobro: validar permisos y garza, bloquear los registros necesarios en orden estable, verificar beneficiario/cuota/extraordinario, reservar y consumir el folio, guardar cobro y datos impresos, actualizar el consumo y escribir auditoría. Generar o recuperar el PDF después de confirmar la transacción, sin crear un segundo cobro ante reintentos.

La elección de librerías PDF, QR y Excel se realizará al implementar y verificar compatibilidad con el PHP del servidor. FPDF, PHPExcel y Bootstrap 3 en los documentos describen la solución anterior; no son una obligación de reemplazar la arquitectura actual.

## 7. Aclaraciones para Adán / operación

Preguntas prioritarias, con evidencia concreta:

1. El QR de la foto devuelve `2268825`: ¿qué tabla/campo es y qué pantalla o lector lo recibe? ¿Solo consulta o confirma suministro? Solicitar también un recibo original PDF y el código generador/lector.
2. ¿El recibo cancelado queda anulado definitivamente o vuelve a estar disponible? ¿Se devuelve dinero y cuota? ¿Qué sucede si ya fue entregado o el periodo de caja ya cerró?
3. ¿El consumo mensual se calcula por pago o por entrega? ¿Cómo se aplica la vigencia de 60 días y qué pasa al cambiar de mes?
4. ¿La tarifa del padrón se captura con IVA incluido? ¿De dónde salen los importes 70/90 y qué reglas tienen los diferentes tipos de padrón?
5. ¿Quién cobra, cancela, reimprime, reasigna folios y ve reportes de otras garzas? ¿Existe un perfil de cajero distinto de ROOT/ALTAS?
6. ¿Cómo se consumen los viajes extraordinarios y cuál es su vigencia? ¿Se permite pagar sin saldo ordinario si hay una autorización vigente?
7. ¿Serie + número es único globalmente o necesita año? ¿Qué significan los estados no descritos? ¿Se puede cambiar de caja un recibo usado?
8. ¿Un recibo siempre ampara una pipa de 8 m³? ¿Las tres copias son obligatorias y para quién? ¿La firma es texto, facsímil o firma física?
9. ¿La validación de viajes pertenece a este entregable o a un módulo posterior? ¿Qué campos y totales exactos debe contener cada reporte y de dónde sale zona?

Conviene solicitar además: `SHOW CREATE TABLE` o DDL real, scripts de guardar/cancelar/imprimir, catálogo de perfiles/estados y muestras anonimizadas de recibo disponible, cobrado, cancelado, entregado y reimpreso. No hace falta compartir credenciales de producción.

## 8. Orden de implementación y aceptación

1. Resolver las decisiones de cancelación, importe, cuota, identidad del recibo, permisos y QR.
2. Diseñar migración aditiva y correspondencia con legado; preservar Padrón y datos de los otros proyectos.
3. Implementar inventario e inicialización de folios, asignación por caja y permisos.
4. Implementar cobro atómico y reglas de consumo, seguido de PDF/reimpresión/QR.
5. Implementar cancelación, reportes y conciliación; incorporar validación de entrega solo con alcance acordado.
6. Probar en base aislada, validar impresión física y lectura del QR, conciliar muestras con operación y después preparar despliegue.

Casos mínimos de aceptación: dos cajeros intentando el mismo folio; dos cobros del último viaje disponible; doble clic/reintento por red; límite de mes y turnos nocturnos; extras agotados/cancelados; usuario de otra garza; beneficiario bloqueado; serie similar y años distintos; cambio posterior de domicilio/tarifa/firma; folio cancelado; QR desconocido, antiguo, repetido y de recibo vencido; caída al generar PDF; importes de distinta tarifa y redondeo; reportes con cancelaciones; exportación sin fórmulas ejecutables; impresión al tamaño acordado y lectura desde papel.

**Resultado de esta revisión:** alcance identificado, diferencias con el código actual documentadas y decisiones pendientes localizadas. No se han aprobado reglas faltantes ni implementado cobros a partir de suposiciones.
