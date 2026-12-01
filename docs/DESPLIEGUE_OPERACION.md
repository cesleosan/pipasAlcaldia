# Despliegue de operación y transporte — 17 de noviembre de 2026

## Actualización de flujos — 25 de noviembre de 2026

Los cambios recientes agregan la pantalla ROOT `index.php?route=preparacion`, orientación de Caja y una bandeja de recibos pendientes en Entregas. Después de publicar estos archivos en el repositorio, en el servidor ejecutar:

```bash
cd /var/www/html/pipasTlalpan
git status --short
# Si hay cambios locales, revisarlos antes de actualizar; no descartarlos.
git pull --ff-only
bash scripts/deploy-migrations.sh
```

El script exige que la aplicación apunte a `pipas_tlalpan` local en puerto 3306, respalda únicamente esa base en `/root/respaldos-pipas` y aplica 002–006 en orden. Solicita dos veces la contraseña administrativa de MariaDB: respaldo y actualización. Se detiene ante errores. No crea usuarios QA, folios ni tarifas; no modifica otros proyectos ni reinicia servicios. Ejecutarlo sin capturas/cobros en curso; las operaciones DDL de MariaDB no se revierten como una transacción y el respaldo debe conservarse. Si falla una migración, no declarar el despliegue completo: revisar el error y el comprobador antes de permitir capturas.

Abrir después `http://189.202.180.44/pipas/index.php?route=preparacion` con ROOT:

1. Confirmar que las tablas están presentes y que la tarifa incluye IVA.
2. Entrar en Reglas de caja y guardar la confirmación de operación tras revisar su texto. Las políticas de cancelación y extraordinarios son independientes; no se activan por ejecutar SQL.
3. Asignar la serie y rango de folios autorizados del año actual a cada garza. El sistema no puede inventar la numeración oficial.
4. Buscar beneficiario, elegir folio y conciliar el consumo previo del mes (incluso cero, con referencia). Confirmar el cobro y descargar el recibo.
5. En Operación, completar los catálogos pendientes que muestra el panel. Entregas selecciona el recibo cobrado de su garza y registra el servicio realizado. Finanzas elige sus entregas para contrato/periodo y emite el soporte.

Verificación local de esta actualización: 160 comprobaciones HTTP de perfiles, 28 de Caja y 35 de Operación, más 5 comprobaciones del traspaso recibo → entrega → soporte/cancelación. No se ejecutó el script de despliegue contra el servidor dedicado desde esta sesión.

Estos cambios pertenecen únicamente a PIPAS. No requieren modificar Nginx, Apache, PHP-FPM ni los otros proyectos. El código debe subirse al repositorio antes de actualizar el servidor. No ejecutar `scripts/install.php` ni las pruebas con la base operativa.

## Actualizar y respaldar

En el servidor, verificar que no existan cambios locales antes de actualizar. Si `git status --short` muestra archivos, revisar esas diferencias antes de continuar; no descartarlas.

```bash
cd /var/www/html/pipasTlalpan
git status --short
git pull --ff-only
ls -l sql/004_operacion_integral.sql sql/005_tarifa_iva_incluido.sql
php -r 'require "app/bootstrap.php"; echo $config["db_host"], ":", $config["db_port"], " / ", $config["db_name"], PHP_EOL;'
```

Continuar con el siguiente bloque solo si la base indicada es `pipas_tlalpan` en el MariaDB local esperado. Realizarlo sin capturas ni cobros en curso. La contraseña solicitada es la de administración de MariaDB, no la del usuario web.

```bash
(
set -e
cd /var/www/html/pipasTlalpan
umask 077
mkdir -p /root/respaldos-pipas
respaldo="/root/respaldos-pipas/pipas-antes-operacion-$(date +%Y%m%d-%H%M%S).sql"
mariadb-dump -u root -p --single-transaction pipas_tlalpan > "$respaldo"
test -s "$respaldo"
mariadb -u root -p pipas_tlalpan < sql/004_operacion_integral.sql
mariadb -u root -p pipas_tlalpan < sql/005_tarifa_iva_incluido.sql
php scripts/check-operation.php
echo "Migraciones terminadas. Respaldo: $respaldo"
)
```

004 agrega catorce tablas y conserva las tablas y registros anteriores. 005 configura la cuota ciudadana como total con IVA incluido, según la confirmación del responsable; no recalcula recibos históricos ni habilita por sí sola cobros pendientes de configuración. Ambas se pueden repetir, pero `CREATE TABLE IF NOT EXISTS` no corrige tablas 004 creadas con versiones preliminares: comparar su estructura antes de usar una instalación de desarrollo anterior.

El usuario de aplicación necesita sus permisos existentes de SELECT/INSERT/UPDATE/DELETE sobre `pipas_tlalpan.*`; no requiere privilegios para crear tablas. El comprobador usa esa conexión y no muestra contraseñas. Si falla, detener la puesta en operación y revisar el error. No restaurar un respaldo sobre datos nuevos sin revisar qué operaciones se perderían.

## Preparar la operación

1. Ingresar como ROOT y abrir **Operación y transporte**.
2. Registrar organizaciones y ECOS, zonas, puntos de carga y su cobertura por colonia con datos autorizados. Los puntos de carga se distinguen de las cajas/garzas de cobro existentes.
3. Registrar vehículos o importar CSV UTF-8 (dos filas iniciales institucionales, después ECOS/económico/placas/capacidad). Elegir litros o m³ y confirmar la vista previa. Los vehículos ausentes no se desactivan.
4. Registrar tarifas de transporte **base sin IVA**, tasa, vigencia y documento que las autoriza. No confundirlas con la cuota ciudadana, que ya incluye IVA.
5. Registrar contratos con presupuesto total autorizado y periodos con fecha límite de recepción.
6. Asignar permisos de consulta, captura y finanzas. ROOT conserva administración. Los turnos personales no bloquean el inicio de sesión; el horario de caja es independiente y solo restringe nuevos cobros cuando se habilita expresamente.
7. Comprobar un flujo acordado de recibo, entrega, soporte PDF y consulta de QR antes de iniciar uso operativo. No registrar entregas ficticias en producción.

## Criterios y límites

- Una entrega representa el servicio de un recibo; no equivale necesariamente a una salida física del camión. Por ahora requiere el volumen completo, capacidad suficiente y tarifa vigente.
- El recibo ciudadano y el soporte para pagar al transportista son documentos distintos. El soporte es administrativo, no CFDI. Conserva costos, datos y autorización históricos.
- La corrección de fecha es individual, con vista previa, motivo y referencia de autorización. Para entregas facturadas, cancelar primero el soporte. No modifica sus PDF históricos ni distribuye fechas automáticamente entre varios servicios.
- El QR nuevo de soportes se consulta dentro de PIPAS con permiso financiero. No afirma compatibilidad con los QR numéricos del sistema anterior.
- Pendientes para cerrar con el área: catálogos/tarifas oficiales, correspondencia de QR legado y firma del recibo institucional, reglas de entregas parciales/múltiples recibos por viaje y polígonos oficiales del mapa. El folio SACMEX es una referencia capturada; no hay conexión automática con SACMEX.
- Hay captura individual de contratos; no importador masivo de contratos. El mapa muestra puntos con coordenadas disponibles, no cobertura oficial por polígonos. No se inventan coordenadas históricas.

## Validación local

Las pruebas operativas escriben exclusivamente en bases con prefijo `pipas_tlalpan_test_`. El servidor de pruebas usa el puerto 8089 y datos ficticios. Secuencia desde una base de pruebas nueva: `tests/integration.php`, `tests/payments.php`, `tests/operations.php`, `tests/prepare-ui.php`; iniciar `scripts/start-test.ps1`; ejecutar `tests/operations_http.py`, `tests/operation_corrections.php`, `tests/payment_http.py`, `tests/operations_race.php`. `tests/operation_amounts.php` no necesita conexión. Los escenarios de corrección/concurrencia son secuenciales y no deben repetirse sobre sus mismos datos sin preparar una base nueva.

Se verifican permisos, CSRF, IVA, transacciones, importaciones, correcciones, cancelaciones, exportaciones y concurrencia. La comprobación HTTP no sustituye la aceptación visual de escritorio/móvil ni la validación institucional del formato impreso.
