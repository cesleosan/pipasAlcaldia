# Recibos de Pago Suministro

Actualización: 7 de noviembre de 2026.

## Entrega de código

El recibo incluye garza, folio (año/serie/número), padrón, titular, domicilio, teléfono, operador que atendió, fecha/hora, vigencia, volumen, base, IVA, total y QR. El PDF tiene tamaño de 215 × 140 mm. Nombres y domicilios largos se acomodan en varias líneas, conservando su contenido. Los recibos anteriores se leen desde su snapshot, sin reescribir sus datos.

En «Revisar cobro» está «Vista previa del recibo · Sin cobrar». Esta vista usa datos guardados y dotación regular. No incorpora un cambio de teléfono aún no guardado ni una autorización extraordinaria seleccionada en el formulario; el comprobante final sí contiene la operación confirmada. La vista previa está marcada como borrador, no tiene QR válido y no reserva folio ni consume cuota. Si falta confirmar el IVA, los importes aparecen pendientes.

Desde un recibo emitido se pueden abrir de uno a tres ejemplares del mismo folio. Cada página conserva el mismo QR. Reimprimir no inserta cobros. El visor de impresión debe usar papel 215 × 140 mm, escala 100% y una copia por página cuando el PDF ya contiene varios ejemplares.

El QR contiene `PIPAS1:` seguido de un token aleatorio. Se consulta en «Consultar QR» con sesión y permiso de la garza, mediante lector que escriba el contenido o pegándolo en el campo. No abre una consulta pública en el teléfono y no es compatible automáticamente con los QR numéricos del sistema anterior. Leerlo nunca registra una entrega. La confirmación de entrega es una acción explícita de ROOT.

El PDF distingue cobro registrado, entrega registrada, vencido y cancelado. La reimpresión actualiza el estado visible conservando los datos e importes de emisión. Una cancelación requiere política habilitada, motivo y confirmación de que no hubo entrega; anula el folio sin reutilizarlo. No procesa reembolsos de dinero.

## Actualizar el servidor

Esta actualización de recibos no requiere otra migración SQL. La 003 ya fue aplicada y su acceso verificado en el servidor el 6 de noviembre. No ejecutar nuevamente el instalador ni modificar Nginx, PHP-FPM o proyectos vecinos.

Tras revisar y subir los cambios del repositorio local:

```bash
git add app/controllers/payments.php app/lib/Payments.php app/lib/PaymentDocuments.php app/views/payments/checkout.php app/views/payments/receipt.php tests/payments.php tests/payment_documents.php tests/payment_http.py docs/DESPLIEGUE_RECIBOS.md
git commit -m "Completar vista previa e impresion de recibos PIPAS"
git push origin main
```

En el servidor:

```bash
cd /var/www/html/pipasTlalpan
git status --short
git pull --ff-only origin main
php -l app/lib/PaymentDocuments.php
php -l app/lib/Payments.php
php -l app/controllers/payments.php
```

Si hay cambios locales en el servidor o `git pull` falla, conservarlos y revisar el mensaje; no usar `reset --hard`. La configuración local y credenciales siguen fuera de Git.

## Preparación operativa

1. ROOT entra en Pago Suministro → Configuración. El tratamiento de tarifa continúa pendiente: confirmar con el área responsable si la tarifa de Padrón ya incluye IVA. No seleccionar un modo solo para desbloquear la pantalla. Confirmar también tasa, vigencia, volumen y política de consumo.
2. Registrar el rango real de folios disponibles, año, serie exacta y garza. No copiar el folio del recibo de ejemplo ni usar rangos ficticios en producción.
3. Asignar garza a cada operador y otorgar permiso de caja cuando corresponda. El turno continúa siendo informativo.
4. Buscar un beneficiario activo en su garza y elegir un folio disponible. Conciliar viajes regulares previos del mes con una referencia verificable; cero solo si se comprobó que no hubo consumo previo.
5. Abrir la vista previa para revisar impresión y domicilio sin cobrar. Una vista previa no prueba que el cobro esté habilitado.
6. Con las reglas confirmadas y un pago real recibido, registrar un solo cobro, revisar el PDF y consultar su QR. No crear pagos ficticios en producción para comprobar el diseño.
7. Confirmar cancelaciones y extraordinarios solo después de acordar sus políticas. El saldo de autorizaciones anteriores requiere conciliación antes de habilitar su uso.

El nombre «Atendió» corresponde al operador real que registró el pago. No se ha atribuido la firma ni el cargo de la persona del recibo fotografiado: si debe aparecer un responsable institucional distinto, falta definir quién y cómo se mantiene esa asignación. El formato está listo para revisión operativa; no implica aprobación oficial del comprobante ni integración fiscal.

## Validación local

Usar exclusivamente una base efímera creada por `tests/integration.php`. Secuencia: `tests/payments.php`, `tests/prepare-ui.php`, `scripts/start-test.ps1`, `tests/payment_http.py`, `tests/payment_race.php` y `tests/payment_documents.php`. Al crear una nueva base de pruebas, iniciar el servidor de pruebas con ese nombre y no reutilizar un proceso que apunte a una base anterior.

Se verifican permisos, CSRF, rechazo de cobros con reglas pendientes, redondeo monetario, cuota, rollback, doble envío, concurrencia, cancelación y consultas de QR. Los PDFs de prueba incluyen borrador sin importes, cancelado, vencido, textos de longitud máxima y tres ejemplares. La muestra entregable contiene datos ficticios y se marca expresamente sin validez.
