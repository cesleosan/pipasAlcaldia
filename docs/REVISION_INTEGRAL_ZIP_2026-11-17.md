# Revisión integral de documentación PIPAS

Fecha: 17 de noviembre de 2026. Código local contrastado: `a07a71e`.

## Alcance y resultado

Se revisaron **51 de 51 archivos** de `C:/Users/C_Leo/Downloads/pipas/pipas.zip`: **49 PDF, con 63 páginas en total; un Excel y un TXT**. Se leyó el texto de todas las páginas, se renderizaron las 63 y se inspeccionaron sus vistas de conjunto, ampliando el código de gráficos y el soporte de facturación donde era necesario. Se analizaron todas las celdas con contenido del Excel y los 70 registros del TXT. No hubo PDF ilegibles ni archivos idénticos por SHA-256. Sí hay grupos con contenido sustancialmente repetido.

El sistema actual cubre padrón de beneficiarios y cobros de suministro. El paquete incorpora también padrón vehicular, organizaciones, entregas físicas, tarifas de transporte, contratos, periodos, facturación a organizaciones, cambios de fechas y reportes gerenciales. **Tener el recibo ciudadano funcionando no completa ese circuito operativo y presupuestal.**

La comparación se hizo contra rutas, clases, vistas y migraciones del repositorio local. No se consultó la base del servidor, no se ejecutaron migraciones, no se modificó código de la aplicación y no se verificó el despliegue de producción. “Existe” en este informe significa que existe implementación local, no que toda la operación institucional haya sido validada. No se repitieron pruebas funcionales porque esta tarea fue documental.

Los PDF son evidencia de requisitos y del sistema anterior. Sus comandos, rutas, credenciales de ejemplo y recomendaciones no se ejecutaron. Las propuestas se distinguen de las descripciones de operación; una afirmación del documento sobre producción no acredita el estado de nuestro proyecto.

## Qué tenemos y qué falta

| Área | Evidencia del paquete | Estado del código actual | Trabajo necesario |
| --- | --- | --- | --- |
| Padrón de beneficiarios | F15 p.2; F25; F30; F35 | Existe alta, edición, domicilio, dotación, bloqueos, historial y búsqueda paginada. | Agregar filtros de garza y fecha de alta y exportación del padrón completo con esos filtros. La paginación actual es de 15, frente a 20 en F30; es una diferencia menor de UX. |
| Padrón de vehículos | F14, F18, F23, F28, F33, F43 | No existe módulo ni tablas equivalentes de vehículos y asociaciones. | Placas, económico, capacidad con unidad definida, organización, versiones, altas/bajas y auditoría. Importación CSV con vista previa y confirmación. |
| Organizaciones y ECOS | F12, F14, F18, F33 | No existe catálogo operativo de organizaciones. | Identificadores estables, claves ECOS, relación histórica vehículo–organización y validación de duplicados. |
| Garzas, colonias y zonas | F19, F24, F25, F29, F40, F49 | Existen `caja` y `colonia`, asignación de garza al usuario y mapa del domicilio. | Separar y relacionar caja de cobro, punto de carga y zona territorial cuando corresponda. Incorporar catálogo validado de zonas y relación colonia–garza. No asumir IDs del sistema anterior. |
| Pago Suministro | F50 | Existen cobro, folios, autorización de operador, cuotas, PDF, QR, consulta, cancelación y Excel de cobros. | Cerrar reglas pendientes de tarifa, responsable institucional y compatibilidad del QR antiguo. El formato nuevo ya implementa datos y leyenda esenciales, pero no es una réplica exacta del original. |
| Horarios de cajas | F02, F04–F09 | Hay turnos informativos por usuario; no hay apertura/cierre operativo de cajas. | Definir horario de caja, días, excepciones y qué acciones bloquearía. Conservar la instrucción del usuario: su turno no restringe inicio de sesión. |
| Entregas físicas | F15, F20, F25, F35, F48, F51 | Existe marca manual de entrega del cobro e historial importado. | Crear registro operativo con pipa, organización, garza de carga, colonia/zona, volumen real, fecha del viaje, papelería y folio SACMEX. Una marca `entregado_en` no contiene esos datos. |
| Tarifas de transporte | F13, F19, F24, F29, F34, F39, F44, F45, F51 | Existe tarifa de la dotación del beneficiario y copia de importes al cobrar. | Nueva estructura de precios por las dimensiones autorizadas, vigencias y costo histórico del viaje. No reutilizar la cuota ciudadana como precio pagado al transportista. |
| Contratos y periodos | F12, F17, F22, F27, F32, F37, F42 | No existen entidades, rutas ni pantallas equivalentes. | Alta/edición con historial, organización, número, vigencias, techo, ejercido, saldo, periodos y recepción documental. |
| Facturación a organizaciones | F01, F03, F51 | No existe. El PDF de `PaymentDocuments` es un recibo ciudadano. | Seleccionar viajes elegibles, vincular contrato y periodo, evitar doble facturación, validar saldo, emitir relación/soporte PDF, guardar detalle y cancelar conservando trazabilidad. |
| Cambio de fechas | F11, F16, F21, F26, F31, F36, F41, F46 | No existe. | Resolver primero contradicción entre reprogramación de solicitud y modificación de viajes ya documentados por factura cancelada. |
| Reportes de operación | F10, F15, F20, F25, F30, F35, F40, F45, F47 | Hay reportes de cobros por fecha y garza; no concentrados de entregas/organizaciones. | Viajes, m³ por colonia/garza/organización, SACMEX, financiero por periodo y padrón filtrado. |
| Gráficos y mapa gerencial | F48, F49 | El tablero actual muestra indicadores del padrón y actividad reciente. | KPIs de ventas, cancelaciones, entregas, pendientes, contratos y distribución territorial, sustentados en las nuevas entidades. |
| Permisos | F02, F03, F16, F17 | Perfiles 1/11 y permiso adicional de cobrar. | Matriz explícita para JUD, caja, captura de entregas, facturación, auditoría y administración. No convertir todos esos actores en ROOT. |

Referencias verificadas del código, relativas a la raíz del proyecto:

- `app/lib/Padron.php:33`, `:65`, `:80`, `:90`: guardado, filtros actuales, indicadores y operaciones del padrón.
- `sql/001_padron.sql:15`, `:25`, `:34`, `:64`: beneficiario, domicilio, dotación e historial. No contiene padrón vehicular ni contratos.
- `sql/002_usuario_asignacion.sql:1`: garza, días y horas del operador.
- `app/lib/Payments.php:9`, `:47`, `:135`, `:178`, `:192`, `:205`, `:214`: permisos, importes, cobro, QR, cancelación, entrega y reportes.
- `app/lib/PaymentDocuments.php:33`, `:89`: PDF ciudadano y Excel de cobros.
- `scripts/import-history.php:2`: importador de historial de servicios; no es importador de vehículos.
- `public/index.php:37`, `:116` y `app/lib/helpers.php:8`: acceso y perfiles admitidos.
- `app/views/dashboard.php:1`: tablero actual de padrón.

## Hallazgos que cambian el diseño

### 1. Son tres documentos con propósitos y datos distintos

**Recibo ciudadano, F50:** ampara un viaje de 8 m³, vigencia de 60 días, domicilio, titular, teléfono y una persona identificada al pie. Muestra 77.59, 12.41 y 90. La suma cuadra. El QR se decodificó como `2195451`, pero el archivo no explica qué tabla o entidad representa ese número. No contiene una URL.

El código nuevo genera `PIPAS1:` seguido de un token aleatorio y consulta el recibo dentro de una sesión autorizada. Su lector rechaza expresamente los identificadores anteriores. Necesitamos una correspondencia verificable de IDs para interoperar, no sustituir el QR por un número supuesto. La persona impresa al pie del documento antiguo tampoco está identificada como cajero, jefe o responsable: nuestro PDF usa el operador que atendió. Su función debe confirmarse.

**Soporte de facturación, F51:** es una relación de servicios de una organización bajo un contrato, con vehículo, zona, garza, precio unitario, m³ facturados, importe y firmas de revisión/autorización. No se observan los elementos necesarios para afirmar que sea un CFDI; tratarlo como soporte administrativo en este alcance.

El QR se decodificó como `UMAPE-1902-2022/107380.8288`: folio e importe sin redondear a dos decimales. El total impreso es 107,380.83. Esto es una diferencia de representación y redondeo, no un descuadre del total impreso. Debe definirse el contrato del QR antes de generar uno compatible. El folio termina en 2022 aunque el periodo y el contrato corresponden a 2026: conservarlo como identificador histórico y confirmar su regla, sin deducir el año fiscal a partir del sufijo.

**Respaldo de cancelación, F46:** contiene encabezado de cancelación y 70 asociaciones de `factura_servicios`. No es un recibo ni una factura nueva, ni un respaldo íntegro de toda la base. Todos los renglones conservan `status_facturacion=1`, compatible con una copia previa a la cancelación; el TXT por sí solo no demuestra el estado final de la BD.

### 2. Validación aritmética del soporte F51

Se comprobaron los 96 renglones: consecutivos completos 1–96, ningún folio de recibo repetido dentro de la muestra y ningún error en precio × m³ = importe.

| Zona | Renglones/viajes en el soporte | m³ facturados | Precio por m³ de la muestra | Subtotal |
| --- | ---: | ---: | ---: | ---: |
| 2 | 22 | 176 | 91.31 | 16,070.56 |
| 3 | 11 | 88 | 107.18 | 9,431.84 |
| 5 | 63 | 504 | 133.07 | 67,067.28 |
| Total | 96 | 768 | — | 92,569.68 |

IVA calculado al 16% y redondeado a centavos: 14,811.15. Total: 107,380.83, coincidente con la impresión. Las zonas 1 y 4 aparecen con cero en su resumen.

Hay unidades con capacidad de 16 m³ y renglones facturados de 8 m³. **Capacidad del vehículo, volumen de una entrega y volumen facturado deben ser campos distintos.** Queda por determinar si dos recibos pueden pertenecer a una misma salida física de la pipa: el documento llama “viajes” a sus renglones, pero no aporta un identificador de salida para comprobarlo. Estos precios pertenecen a esta muestra, no constituyen un catálogo de tarifas vigente.

El ejemplo de IVA de la facturación a proveedores no resuelve automáticamente si la “Tarifa por viaje” capturada en nuestro Padrón incluye IVA. La configuración pendiente del módulo de cobros debe mantenerse hasta confirmar esa regla.

### 3. Cambio de fechas contiene dos procesos incompatibles

- F16 y F26 describen búsqueda individual y cambio de `solicitudes_viajes.fecha_programada`; F21 prohíbe fechas anteriores al día actual y exige autorización extraordinaria después de 30 días, sin aclarar entre qué fechas se mide esa diferencia.
- F31, F36 y F41 describen localizar una factura cancelada, leer IDs del TXT y modificar masivamente `entrega_servicio.fecha_viaje`, distribuyendo por rango o fecha única.
- F46 respalda el segundo contexto porque contiene IDs de entregas asociadas a una factura, pero no incluye las fechas originales de los viajes.

No puede darse por definido un único proceso. Una fecha programada y la fecha real de entrega tienen consecuencias diferentes en reportes y costos. Si se autoriza corregir datos históricos, conservar original, corrección, motivo, soporte y responsable. No aplicar una distribución de fechas por módulo (`index % total_dias`) a entregas reales sin una regla operativa validada.

La afirmación de consistencia por `LOCK_EX` en F21 cubre exclusión de escritores del archivo; no garantiza atomicidad entre archivo y base de datos. Para el diseño nuevo se propone transacción de datos/auditoría y exportación de respaldo recuperable, con control de fallos. Un timeout tampoco demuestra por sí solo que una transacción se haya revertido.

### 4. Catorce PDF repiten contenido sin desarrollar lo que prometen sus títulos

Los siete documentos de cajas (F02, F04–F09) repiten apertura/cierre `TIME`, perfil JUDD y colores. No entregan siete especificaciones diferentes: faltan horarios concretos, excepciones, permisos por acción, comportamiento al cierre y esquema completo.

Los siete de precios (F13, F19, F24, F29, F34, F39, F44) repiten zonas 1–5, cuatro garzas y paleta. No contienen importes, vigencias, fórmulas completas, diccionario por campo ni una bitácora real. F39 se llama “Normativa”, pero no aporta instrumento, publicación, artículo ni tabla oficial de cuotas: no basta para validar una tarifa o una obligación jurídica.

F01 y F03 tienen pies “Page 1 of 7” y “Page 2 of 7”. En el ZIP solo se identificaron esas dos páginas de la serie específica de Facturación. Los documentos de otros módulos no sustituyen sus cinco partes restantes. Se cuenta cada PDF como recibido y revisado, pero no se declara completo ese expediente técnico.

### 5. El código del documento de gráficos no se puede copiar como implementación completa

F48 p.4 tiene un fragmento roto visible en el propio PDF (`WHERE fecha_finquery(...)`), no solo en la extracción. No incluye todo el renderizado JavaScript que anuncia. Además:

- Añade una constante `6143` tanto a vendidos como a entregados (p.5), sin justificar origen ni conciliación. No incorporarla como dato real.
- Usa `America/Guatemala` (p.3) frente a `America/Mexico_City` en otros entregables. Conservar la zona de la operación mexicana configurada en el proyecto.
- Llama “días hábiles” a fechas con movimientos: no equivale a un calendario institucional de trabajo.
- Los promedios requieren manejo del caso sin registros; los cruces pueden multiplicar resultados si un recibo admite varias entregas.
- Obtiene garza de captura a través de la asignación del usuario (p.5). Si esa asignación cambia, podría alterar la clasificación histórica; guardar el origen real en la entrega.
- Usa `contrato` y cruces por prefijo de folio, mientras otros documentos usan `new_contrato` y relaciones por ID. Necesitamos una sola relación contractual verificable.

F49 es una propuesta, con organizaciones Alfa/Beta/Gamma y zonas de ejemplo. No importar sus montos ni su distribución territorial como catálogo oficial. El saldo y porcentaje deben calcularse sobre el mismo alcance contractual y fiscal. Pendientes debe reconciliar vendidos, cancelados, entregados y sus relaciones, no restar conteos incompatibles.

### 6. Estados, tarifas y contratos necesitan reglas comunes

F25/F40 llaman al estado 1 “Facturado”, F48 lo llama “Entregado satisfactoriamente”, y F03 exige entregas exitosas para seleccionar viajes aún pendientes de facturación. Separar estado operativo, validación documental y estado de facturación para no mezclar esos conceptos.

El modelo de contratos documenta `monto_ejercido` como `FLOAT` y multiplicación por 1.16. Se propone dinero decimal o centavos con política explícita de redondeo. Debe acordarse si monto autorizado y ejercido incluyen IVA, si las cancelaciones liberan presupuesto y cómo se evitan dobles sumas entre triggers y aplicación.

Los umbrales 80%, 90%, 95% aparecen en F22. El congelamiento al 95% se presenta como acción recomendada; confirmar si será aviso o prohibición efectiva. Proteger además el límite de presupuesto con validación transaccional y concurrencia. No permitir baja física de un contrato con servicios relacionados aunque F17 mencione baja “lógica/física”.

F45 propone tarifas históricas por organización, pero F24 y F51 implican zona/garza y precio por m³. Las dimensiones y vigencias deben definirse juntas antes de crear esa tabla. El costo histórico debe quedar fijado en la operación y no recalcularse con el catálogo actual.

### 7. El Excel fue revisado íntegramente y tiene una anomalía de estilo

F47 contiene una hoja visible `Concentrado_Gral`, encabezado del 10 de noviembre de 2026, 24 agrupaciones en A9:C32 y total en C33. Todas las cifras son cero y el total coincide. No hay fórmulas, errores de celda almacenados, gráficos ni enlaces externos detectados. Incluye una imagen de logotipo.

La librería de lectura rechazó el estilo porque `xl/styles.xml` contiene el color `FFFFFFF` de siete caracteres. Se recuperaron todas las celdas, fórmulas y estructura mediante lectura directa del XML interno, sin modificar el archivo. No se verificó su apertura o reparación automática en Excel. Para una prueba real del futuro reporte hace falta una muestra con movimientos y totales conocidos.

### 8. UI/UX: conservar identidad y mejorar los flujos completos

F38 solicita guinda `#773357`, madera `#D8B587`, gris `#4A4A4A` y fondo `#FAF8F5`. El guinda coincide con el CSS actual; los tonos secundarios efectivos difieren (`--gold:#ac8955`, `--ink:#253044`, `--bg:#f7f6f3`). Es una diferencia de identidad por conciliar, no evidencia de que todo el diseño deba rehacerse.

La siguiente interfaz debería organizarse por tareas: beneficiarios, caja, entregas, vehículos/organizaciones, contratos/facturación y reportes. Para importaciones, cancelaciones, tarifas masivas y cambios de fechas: mostrar antes/después, registros afectados, motivos y resultado. Mantener filtros al volver, errores junto al campo, estados vacíos y acciones según permisos. Los gráficos requieren etiquetas y tablas accesibles, no comunicar alertas solo por color. El mapa del domicilio existente no reemplaza el mapa gerencial de zonas.

Las recomendaciones antiguas de PHP 5.x, PHPExcel, descargas HTML disfrazadas de Excel, límites de memoria de 1 GB y tiempo ilimitado describen otro sistema. No es necesario adoptarlas para reproducir su operación. El proyecto actual ya genera XLSX real y limita la exportación de cobros a 10,000 filas por consulta; reportes mayores deberán usar procesamiento por lotes y límites controlados.

## Orden propuesto de implementación

1. **Cerrar definiciones y correspondencias:** estados, roles, caja/garza, unidades, catálogo territorial, significado de ambos QR, tarifa ciudadana y tarifa de transporte. Conservar turnos informativos sin bloquear login.
2. **Completar el recibo ciudadano:** responsable/leyenda aprobados, validación de impresión y flujo de QR. Separar explícitamente recibo de cobro y soporte de proveedor en menús y permisos.
3. **Crear base operativa:** organizaciones, vehículos con historial, zonas, relación colonia–garza y tarifas con vigencias. Importador vehicular con vista previa que no dé de baja todo un padrón ante un archivo parcial.
4. **Registrar y validar entregas:** asociar recibos, vehículos, volumen real, fechas, destino y documentos. Definir cómo representar una salida de 16 m³ y sus recibos de 8 m³.
5. **Contratos, periodos y facturación:** presupuesto concurrente, viajes elegibles, soporte PDF de varias páginas, firmas configurables, QR y cancelación auditable que libere vínculos según regla autorizada.
6. **Corrección de fechas y horarios de caja:** implementar cuando estén resueltas sus reglas, con simulación y auditoría. El cierre de caja es independiente del turno del usuario.
7. **Reportes y tablero:** concentrado como F47, volumetría, SACMEX, gastos y mapa. Habilitar métricas solo cuando existan datos suficientes para sostenerlas.

Cada etapa requiere migración propia para PIPAS, respaldo, validación y prueba antes de desplegar. No necesita modificar los proyectos vecinos ni sus configuraciones del servidor.

## Definiciones pendientes para revisar con Adán

| Tema | Definición o evidencia que falta |
| --- | --- |
| Recibo ciudadano | Función de la persona al pie, regla oficial de tarifa/IVA y correspondencia del QR numérico con su tabla. |
| Facturación | Cinco partes faltantes de la serie, reglas de elegibilidad, folio, presupuesto, cancelación y contenido/formato del QR. |
| Cambio de fechas | Si reprograma solicitudes o corrige entregas históricas por factura cancelada; límites, autorizaciones y efecto en costo/periodo. |
| Horarios | Si aplica por caja o globalmente, días y festivos, operaciones afectadas y excepción autorizada. |
| Catálogos | Organizaciones y ECOS, padrón vehicular, unidad de capacidad, zonas y garzas vigentes con correspondencia de IDs antiguos. |
| Precios | Tabla autorizada por zona/garza/organización/fecha según corresponda, unidad e IVA; el PDF “Normativa” no la contiene. |
| Entregas | Relación salida física–recibo, folio SACMEX, documentos y significado exacto de cada estado. |
| Reportes | Ejemplo no vacío, reglas de conteo/deduplicación y fecha de corte; definir edad al momento de entrega o al corte para demografía. |

No se necesita resolver todos los temas para diseñar las pantallas y modelos independientes, pero sí antes de activar cobros, ajustes históricos o reglas presupuestales que dependan de ellos. No se cambió ninguna configuración pendiente a “confirmada” en esta revisión.

## Cobertura archivo por archivo

Los identificadores F01–F51 corresponden al orden del inventario del ZIP. “Lectura completa” cubre todas las páginas indicadas, también cuando el documento es repetitivo, incompleto como especificación o contiene ejemplos. Se omiten datos personales del recibo en este informe.

| ID | Archivo | Cobertura | Área | Resultado de la revisión |
| --- | --- | --- | --- | --- |
| F01 | 01 Flujo de Archivos y Arquitectura Tecnica.pdf | 1 pág. completas | Facturación | Mapa de selección de viajes, presupuesto, emisión y cancelación; solo página 1 de una serie anunciada de 7. Falta módulo equivalente. |
| F02 | 01_flujo_archivos_cajas.pdf | 1 pág. completas | Cajas | Apertura/cierre TIME, perfil JUDD y colores. Texto base repetido; no contiene horarios ni reglas suficientes. |
| F03 | 02 Casos de Uso del Modulo.pdf | 1 pág. completas | Facturación | Emisión con viajes entregados, papelería y contrato; historial por organización/año. Solo página 2 de la serie anunciada. |
| F04 | 02_casos_uso_cajas.pdf | 1 pág. completas | Cajas | Se anuncia casos de uso, pero repite descripción general de horarios y seguridad, sin flujos detallados. |
| F05 | 03_diagrama_flujo_cajas.pdf | 1 pág. completas | Cajas | Se anuncia diagrama de procesos, pero no incorpora el diagrama ni decisiones operativas de cierre. |
| F06 | 04_especificaciones_bd_cajas.pdf | 1 pág. completas | Cajas | Menciona configuracion_horario y dos campos TIME; no desarrolla llaves, ámbito ni diccionario completo. |
| F07 | 05_flujo_pantallas_ui_ux_cajas.pdf | 1 pág. completas | Cajas | Se anuncia flujo UI/UX; solo aporta descripción común y paleta, sin pantallas ni navegación. |
| F08 | 06_modelo_clases_uml_cajas.pdf | 1 pág. completas | Cajas | Se anuncia UML; no incluye clases ni relaciones específicas, repite texto base. |
| F09 | 07_documentacion_tecnica_completa_cajas.pdf | 1 pág. completas | Cajas | Se anuncia documentación completa; no añade integración ni código respecto al texto común. |
| F10 | 1. Flujo de Archivos y Arquitectura.pdf | 1 pág. completas | Reportes | Arquitectura de exportación PHP/MySQLi/PHPExcel; descripción del legado, no dependencias que debamos adoptar. |
| F11 | 1.- Flujo de Archivos y Arquitectura T‚cnica.pdf | 2 pág. completas | Cambio de fechas | Rutas antiguas, sesión JUD, POST y respaldo TXT. Promesas de transacción/consistencia requieren implementación verificable. |
| F12 | 1.-Flujo de Archivos y Arquitectura T‚cnica - Contratos y Precios.pdf | 1 pág. completas | Contratos | Captura masiva, consulta, periodos y tablas organizacion/new_contrato; falta todo el módulo en el proyecto actual. |
| F13 | 1_Manual_Tecnico_Precios_Unitarios.pdf | 1 pág. completas | Precios | Manual nominal; solo lista zonas, cuatro garzas y colores. No incluye tarifas ni algoritmo. |
| F14 | 1_manual_usuario_padron_pipas.pdf | 1 pág. completas | Vehículos | Alta de placas, capacidad, económico y organización; importación con vista previa y versionado. No es padrón de beneficiarios. |
| F15 | 2. Casos de Uso del M¢dulo.pdf | 2 pág. completas | Reportes | Concentrado, m³ por colonia, SACMEX y padrón filtrado/exportado. Solo la consulta básica del padrón tiene cobertura actual. |
| F16 | 2.- Casos de Uso del M¢dulo de Cambio de Fechas.pdf | 1 pág. completas | Cambio de fechas | Consulta individual y reprogramación con autorización; contradice enfoque de factura cancelada en F31/F36/F41. |
| F17 | 2.-Casos de Uso - M¢dulo de Contratos y Precios.pdf | 1 pág. completas | Contratos | Ocho casos, captura trimestral, edición, baja, periodos y recálculo con IVA. Falta detallar cancelaciones y eliminación con referencias. |
| F18 | 2_arquitectura_sistema.pdf | 1 pág. completas | Vehículos | Tablas pipas, organizacion, pivote histórico y bitácora. PHP 5.4 es descripción del entorno anterior. |
| F19 | 2_Diccionario_Datos_Pipas_Precios.pdf | 1 pág. completas | Precios | Título de diccionario colonia_garza/colonia/garza; el cuerpo no define sus campos y repite texto común. |
| F20 | 3. Flujo de Procesos.pdf | 1 pág. completas | Reportes | Agregaciones y exclusión de cancelados; reglas útiles, pero no copiar consultas repetidas ni límites de recursos ilimitados. |
| F21 | 3.- Diagrama de Flujo y L¢gica Anal¡tica del Cambio de Fechas.pdf | 1 pág. completas | Cambio de fechas | No retroactividad y autorización después de 30 días; origen de diferencia no definido. LOCK_EX no hace atómica BD+archivo. |
| F22 | 3.-Diagrama de Flujo de Procesos y L¢gica Anal¡tica - Contratos.pdf | 1 pág. completas | Contratos | Monto ejercido con IVA y alertas 80/90/95%; confirmar congelamiento, redondeo y tratamiento de facturas canceladas. |
| F23 | 3_diccionario_datos.pdf | 1 pág. completas | Vehículos | Campos clave, estatus y ECOS. Capacidad dice litros o m³: resolver unidad antes de importar. |
| F24 | 3_Especificacion_Actualizacion_Garzas.pdf | 1 pág. completas | Precios | Título de actualización masiva por zona/garza; no aporta procedimiento, importes ni controles de vigencia. |
| F25 | 4. Especificaciones BD.pdf | 1 pág. completas | Reportes/entregas | Diccionario resumido de entrega_servicio y catálogos; estado 1 Facturado difiere de Entregado en F48. |
| F26 | 4.- Especificaciones de Base de Datos y Diccionario de Datos.pdf | 1 pág. completas | Cambio de fechas | Modelo solicitudes_viajes/usuarios_sistema/bitácora; SQL usa ultima_actualizacion no descrita en diccionario. Contradice F41. |
| F27 | 4.-Especificaciones de Base de Datos y Diccionario de Datos - Contratos.pdf | 1 pág. completas | Contratos | Diccionario new_contrato/periodo y vista de saldo. Sustituir FLOAT monetario y concretar restricciones/vigencias. |
| F28 | 4_reporte_operativo_pipas.pdf | 1 pág. completas | Vehículos | Objetivos de control y reportes, sin muestra numérica ni definición completa de indicadores. |
| F29 | 4_Reporte_Vigente_Colonias_Garza.pdf | 1 pág. completas | Precios | Título de reporte de colonias por carga; no contiene listado de colonias ni vínculos reales. |
| F30 | 5. Flujo de Pantallas UX.pdf | 1 pág. completas | Reportes/UI | Panel de reportes y padrón con filtro caja/alta, 20 filas y exportación completa. Esos filtros/exportación faltan en padrón actual. |
| F31 | 5.- Flujo de Pantallas Navegacional (Mapa de Red UI_UX).pdf | 1 pág. completas | Cambio de fechas/UI | Factura cancelada y elección rango/fecha única; evidencia del segundo proceso, distinto de reprogramar una solicitud. |
| F32 | 5.-Flujo de Pantallas Navegacional UI_UX - Contratos.pdf | 1 pág. completas | Contratos/UI | Captura por filas, filtros, modal y periodos; define paleta y tarjetas. Útil para diseño del módulo pendiente. |
| F33 | 5_guia_importacion_csv.pdf | 1 pág. completas | Vehículos/CSV | CSV con dos filas omitidas y cuatro columnas ECOS/económico/placas/capacidad. No sirve el importador actual de historial. |
| F34 | 5_Guia_Operativa_Modulo_Pipas.pdf | 1 pág. completas | Precios | Guía operativa nominal; repite zonas/garzas/colores, sin pasos operativos nuevos. |
| F35 | 6. Modelo Clases y Arquitectura.pdf | 1 pág. completas | Reportes/UML | Abstracción ViajePipa, PadronBeneficiario y ReporteGestorExcel; no demuestra que esas clases existan en el código legado. |
| F36 | 6.- Modelo de Clases UML y Arquitectura T‚cnica.pdf | 1 pág. completas | Cambio de fechas/UML | Lee IDs del TXT y aplica cambios a EntregaServicio; confirma el enfoque masivo que contradice F26. |
| F37 | 6.-Modelo de Clases UML y Arquitectura T‚cnica - Contratos.pdf | 1 pág. completas | Contratos/UML | Controlador/entidad y polling de catálogos cada 15 s; modelo propuesto adaptable, no obligación de repetir polling. |
| F38 | 6_estandares_ui_tlalpan.pdf | 1 pág. completas | UI institucional | Paleta específica; guinda coincide, colores secundarios difieren del CSS actual. Falta validación de accesibilidad de nuevos flujos. |
| F39 | 6_Normativa_Municipal_Tlalpan_Precios.pdf | 1 pág. completas | Precios/normativa | No incluye sustento normativo verificable, importes o vigencias. Su título no valida cuotas oficiales. |
| F40 | 7. Documentacion Tecnica Completa.pdf | 1 pág. completas | Reportes | Seis IDs de garza, estados y recomendaciones de legado. Difiere del listado de cuatro garzas de los PDF de precios. |
| F41 | 7.- Documentaci¢n T‚cnica Completa e Integraci¢n.pdf | 1 pág. completas | Cambio de fechas/código | UPDATE masivo sobre entrega_servicio con distribución de fechas; fragmento insuficiente para validar permisos y auditoría anunciados. |
| F42 | 7.-Documentaci¢n T‚cnica Completa e Integraci¢n - Contratos.pdf | 1 pág. completas | Contratos/código | Fragmentos de inserción/consulta, no implementación íntegra ni prueba de integración en nuestro servidor. |
| F43 | 7_bitacora_auditoria_cambios.pdf | 1 pág. completas | Vehículos/auditoría | Valores anteriores/nuevos, tipo de movimiento, usuario y fecha. La auditoría actual se debe ampliar al nuevo dominio. |
| F44 | 7_Bitacora_Cambios_Tarifas_2026.pdf | 1 pág. completas | Precios/bitácora | No contiene cambios reales de tarifa ni estructura de bitácora; repite texto común. |
| F45 | 8. Propuesta Ampliaci¢n de Reportes.pdf | 2 pág. completas | Propuesta reportes | Colonias, organizaciones, demografía y gasto; plantea sexo/nacimiento/costo congelado/tarifas históricas. No demuestra colapso de memoria sin mediciones. |
| F46 | AATPT-1028-2022_CANCELADO.txt | Texto completo y 70 registros | Ejemplo cancelación | 70 vínculos, 70 entregas únicas, una factura; todos con estado 1. Sin fechas originales, motivo detallado o prueba del estado posterior. |
| F47 | ConcentradoGral_2026-11-10 al 2026-11-10.xlsx | Todas las celdas con contenido | Ejemplo Excel | Hoja Concentrado_Gral: 24 agrupaciones, todo cero, sin fórmulas. Color XML inválido; lectura completa recuperada por XML. |
| F48 | Modulo_Graficos_Completo.pdf | 7 pág. completas | Gráficos | Leídas 7 páginas. Código roto en p.4, constante 6143 en p.5, zona horaria distinta y agregaciones a revisar. No es fuente íntegra ejecutable. |
| F49 | Modulo_Graficos_Propuesta_Rediseno.pdf | 4 pág. completas | Propuesta dashboard | Leídas 4 páginas. Filtros, contratos, KPIs y mapa por zonas. Montos/organizaciones ilustrativos; falta catálogo territorial real. |
| F50 | recibopdf.pdf | 1 pág. completas | Ejemplo recibo | Una página con QR numérico decodificado, 8 m³, 60 días y total 90; no define correspondencia del ID ni función del firmante. |
| F51 | UMAPE-1902-2022.pdf | 3 pág. completas | Ejemplo facturación | Leídas 3 páginas. 96 renglones, 768 m³; cálculos y totales comprobados. QR folio/importe con cuatro decimales; faltan reglas de interoperabilidad. |

## Evidencia de cobertura y límites

El inventario CSV adjunto conserva nombre, ID, páginas y SHA-256 de cada archivo, además de su resultado. Permite comparar otra versión del paquete sin confundir documentos de títulos similares. Las extracciones, vistas de las 63 páginas y comprobaciones aritméticas quedaron en `tmp/revision-zip-pipas/` como material local de trabajo; no se incorporaron datos personales al informe.

No se ejecutó el PHP incluido en los PDF, no se importaron sus datos en la aplicación y no se comprobó que los fragmentos correspondan al código real del sistema antiguo. El Excel se analizó por su contenido XML; no se declara comprobada su apariencia ni su funcionamiento en Excel. Las imágenes de conjunto complementan la lectura textual completa de los PDF; no constituyen una corrección editorial de sus maquetas.
