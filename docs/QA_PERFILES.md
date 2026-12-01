# Perfiles y cuentas QA — 24 de noviembre de 2026

## Acceso al entorno

URL local: http://127.0.0.1:8089. Usa exclusivamente datos ficticios. Las siete cuentas y sus contraseñas individuales están en `storage/accesos-qa.txt`, excluido de Git. No reutilizar estas cuentas en el servidor operativo. La dirección 127.0.0.1 solo funciona desde la computadora donde está ejecutándose PIPAS; para una sesión remota compartida falta desplegar un entorno QA accesible al equipo.

| Cuenta | Función y alcance inicial | No debe poder |
|---|---|---|
| `qa_root` | Administración completa; usuarios, catálogos, padrón, caja y operación | Se usa únicamente para pruebas de administración |
| `qa_altas` | Consulta y edición del padrón existente | Crear beneficiarios, bloquear, cambiar dotación, cobrar o facturar |
| `qa_consulta_padron` | Consulta de padrón, ficha, resumen y Excel | Editar datos o acceder a caja/operación |
| `qa_caja` | Buscar beneficiarios y cobrar dentro del módulo de caja; recibos y reportes de su garza asignada | Modificar padrón, configurar folios/reglas, cancelar cobros o gestionar transportistas |
| `qa_entregas` | Consultar operación y registrar entregas de recibos de su garza asignada | Cobrar, emitir/cancelar soportes, corregir fechas o cambiar catálogos |
| `qa_finanzas` | Consultar operación, emitir y cancelar soportes, descargar PDF y consultar su QR | Registrar entregas, corregir fechas, modificar catálogos o cobrar al ciudadano |
| `qa_consulta_operacion` | Tablero, catálogos y reportes operativos en lectura, incluido Excel | Capturar entregas, emitir soportes o administrar |

ALTAS mantiene el comportamiento anterior: consulta y edición; la creación de beneficiarios sigue reservada a ROOT. Consulta operativa y Entregas pueden ver los datos operativos y costos disponibles en los reportes; no son perfiles de consulta de datos anonimizados. La restricción de garza para Entregas aplica al registro de servicios, no a la consulta general del tablero. Finanzas es una función global, no limitada a una organización. Los turnos personales se guardan sin restringir el acceso.

## Recorrido de aceptación

1. Iniciar cada sesión en ventana privada separada, capturando el CAPTCHA. Revisar el nombre del perfil en el menú y la pantalla inicial: Padrón para ROOT/ALTAS/Consulta de Padrón, Caja para Caja y tablero operativo para los perfiles de operación.
2. Ejecutar una acción permitida de cada perfil con datos ficticios: editar un domicilio en ALTAS, consultar/exportar con solo lectura, cobrar con Caja, registrar entrega con Entregas y generar/cancelar soporte con Finanzas. Los permisos no sustituyen las reglas de folios, tarifa vigente, volumen, vigencia del recibo, contrato y presupuesto.
3. Revisar que no aparezcan botones de edición en Consulta de Padrón ni enlaces de facturación en Entregas/Consulta Operativa.
4. Probar URLs prohibidas como `index.php?route=usuarios`, `index.php?route=nuevo`, `index.php?route=ps-config` y `index.php?route=op-config`: solo ROOT debe entrar. Intentar `route=op-facturas` con Entregas debe responder 403.
5. Caja no debe consultar recibos de otra garza; Entregas no debe registrar un recibo de otra garza. Comprobar con dos registros ficticios asignados a cajas diferentes, sin trasladar registros existentes para forzar el caso.
6. Verificar que todos pueden entrar a Mi cuenta y cerrar sesión. No cambiar las contraseñas de las cuentas automatizadas mientras se ejecuta la suite; el preparador detecta una credencial cambiada y no la sobrescribe.
7. Reportar cada hallazgo con cuenta/perfil, ruta, pasos, resultado esperado y obtenido. No adjuntar contraseñas a los reportes.

## Preparación y pruebas automatizadas

`scripts/prepare-qa-users.php` verifica que la conexión sea local y la base tenga prefijo `pipas_tlalpan_test_`. Aplica la migración 006 únicamente a esa base y crea cuentas nuevas con claves aleatorias. Al repetirse conserva las cuentas y contraseñas existentes; no restablece cambios manuales de permisos.

Con la base ficticia y los módulos 001–005 ya preparados:

```powershell
./scripts/start-local.ps1
./scripts/start-test.ps1
php scripts/prepare-qa-users.php
python tests/qa_profiles_http.py
```

La prueba HTTP usa el fixture CAPTCHA exclusivo de CLI y de la sesión de pruebas; el CAPTCHA del sitio permanece habilitado. La matriz validó 152 comprobaciones de inicio por función, vistas, menús y rechazos de peticiones GET/POST. No equivale a la aceptación humana completa de todos los procesos de negocio.

## Crear usuarios reales posteriormente

Publicar el código y aplicar `sql/006_perfiles_funcionales.sql` sobre la base PIPAS correcta después del respaldo habitual, con las migraciones 001–005 presentes. No ejecutar el preparador QA en producción. La migración agrega una tabla y no reasigna usuarios existentes.

ROOT puede seleccionar el **Perfil funcional** en Usuarios del sistema al crear un operador. Caja y Entregas requieren una garza activa. Los identificadores históricos ROOT=1 y ALTAS=11 se conservan: los perfiles funcionales complementan esos IDs con permisos explícitos, sin inventar IDs del sistema legado. Los usuarios anteriores mantienen su acceso hasta que se revise individualmente. La edición de asignación existente cambia garza/turno; no reasigna automáticamente su perfil. ROOT puede seguir ajustando permisos de caja y operación desde sus pantallas de configuración; la etiqueta identifica la plantilla inicial y esos ajustes pueden ampliar/reducir su alcance.

No se modificó el servidor dedicado ni sus usuarios durante esta preparación.
