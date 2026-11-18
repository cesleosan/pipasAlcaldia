# Estado de implementación — 17 de noviembre de 2026

Complementa la revisión documental de los 51 archivos; no cambia sus conclusiones históricas.

## Incorporado en el código

- Catálogos de organizaciones, vehículos, zonas, puntos de carga, cobertura, tarifas con vigencia, contratos y periodos; bajas lógicas y auditoría.
- Importación de vehículos con vista previa, unidad explícita, control de versiones y confirmación atómica.
- Entregas vinculadas a recibos, capacidad vehicular y tarifa histórica, con folio SACMEX y referencia documental.
- Soportes administrativos para transportistas: vista previa, selección de entregas, IVA por tasa, presupuesto, PDF, QR interno, cancelación y respaldo del historial.
- Corrección individual de fecha de entrega con motivo, autorización, vista previa y conservación de los valores anteriores. Se exige cancelar el soporte activo antes de corregir.
- Panel de servicios, volumen y contratos; mapa de coordenadas disponibles; Excel por organización, territorio, mes y demografía; filtros y Excel del padrón.
- Permisos de consulta/captura/finanzas y horarios opcionales de caja. Los turnos de usuario no restringen el inicio de sesión.
- Migración 005: la cuota ciudadana se interpreta como total con IVA incluido; los recibos anteriores conservan su desglose.

## Evidencia local

Las pruebas usaron una base aislada `pipas_tlalpan_test_…` y el servidor HTTP 8089. Pasaron los escenarios de integración (30), pagos (44), operación (37), correcciones (9), HTTP de pagos (28), importes (2) y la última ejecución HTTP de operación (35). Se comprobó además el estado final de la prueba concurrente: un único soporte vigente y presupuesto ejercido exacto. Se validaron sintaxis PHP/JavaScript y ausencia de errores de espacios en el diff.

El cálculo de los 96 servicios del documento de ejemplo reproduce base 92,569.68, IVA 14,811.15 y total 107,380.83. El PDF se inspeccionó visualmente en su primera y última página con una prueba larga de 96 renglones. El Excel abre como libro de seis hojas y sus celdas de texto no se convierten en fórmulas. No se declara terminada una revisión visual autenticada de todas las pantallas en escritorio y móvil.

## Aún pendiente

El servidor dedicado no fue modificado. Requiere publicar el código, respaldo, migraciones 004/005 y comprobación con su conexión real. Las instrucciones están en `DESPLIEGUE_OPERACION.md`.

La aceptación institucional requiere catálogos, importes y autorizaciones oficiales. No se implementó correspondencia con QR heredados, integración remota SACMEX, entregas parciales, agrupación de varios recibos por salida física, polígonos oficiales, importación masiva de contratos ni distribución masiva de correcciones entre fechas. La firma institucional del recibo ciudadano sigue pendiente de definición. Estos límites están visibles en la aplicación; no se sustituyen por valores inventados.
