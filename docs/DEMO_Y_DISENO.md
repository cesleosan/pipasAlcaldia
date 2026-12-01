# Interfaz y demostración de PIPAS

## Qué incluye esta actualización

El Centro de operación sustituye la lista de instrucciones SQL por accesos a caja, folios, entregas, soportes y usuarios. Los catálogos, formularios y reportes comparten espaciado, colores institucionales, estados y navegación adaptable a móvil. La información técnica de instalación solo se muestra, plegada, cuando falta una actualización.

En la revisión del dedicado, `/pipas/css/operations.css` respondía 404 y `/pipas/css/app.css` respondía 200. Por eso varios paneles aparecían sin espaciado. Los estilos de operación ahora vienen integrados en `app.css`; esta actualización no requiere cambiar Nginx. Al modificar `public/css/operations.css`, ejecutar `php scripts/build-styles.php` y subir también `public/css/app.css`. La plantilla versiona el enlace mediante la fecha del archivo.

## Base y cuentas de demostración

`scripts/prepare-demo.sh` crea **pipas_tlalpan_demo**, con estructura y datos propios. Usa la conexión local configurada para identificar la cuenta de aplicación y le concede SELECT, INSERT, UPDATE y DELETE solamente sobre la nueva base. No inserta datos ficticios en `pipas_tlalpan`.

La primera carga contiene:

- 18 beneficiarios ficticios, con domicilios y coordenadas de muestra.
- 3 garzas de caja y 3 conjuntos de organización, zona, punto de carga, cobertura, vehículo, tarifa y contrato.
- 300 folios, un periodo y reglas de caja habilitadas para la demostración.
- 14 cobros de $90.00 con IVA incluido, 11 entregas y 3 soportes.
- 3 recibos pendientes de entrega y 5 entregas disponibles para preparar soportes.
- 7 usuarios con contraseñas individuales generadas en el servidor.

Los importes, domicilios, capacidades y autorizaciones son ejemplos ficticios. Los PDF de este entorno llevan la marca de demostración sin validez. La sesión y la base son independientes de la operación normal, y la franja superior identifica el entorno en cada pantalla.

| Usuario | Perfil y alcance |
| --- | --- |
| `demo_root` | Administración completa de la demostración |
| `demo_altas` | Captura y edición del padrón |
| `demo_consulta_padron` | Consulta del padrón |
| `demo_caja` | Cobros en DEMO · Caja Centro |
| `demo_entregas` | Entregas correspondientes a DEMO · Caja Centro |
| `demo_finanzas` | Soportes de facturación y consulta operativa |
| `demo_consulta_operacion` | Consulta operativa sin administración |

Las contraseñas están en `storage/accesos-demo.txt`, con permisos 600 en Linux. Este archivo y los demás datos de `storage` están excluidos de Git. Cada instalación genera sus propias contraseñas; las locales no son las del dedicado. No publicar el archivo de accesos en el repositorio.

## Publicar los archivos

En Git Bash, desde el proyecto local, revisar y subir los cambios:

```bash
cd ~/OneDrive/Documentos/pipasTlalpan
git status --short
git add app public scripts tests docs
git commit -m "Mejora paneles operativos y agrega demostracion completa"
git push origin main
```

En el dedicado, con la sesión root habitual:

```bash
cd /var/www/html/pipasTlalpan
git status --short
git pull --ff-only
```

Si Git indica que `scripts/deploy-migrations.sh` tiene cambios locales por el ajuste anterior de TCP a SOCKET, conservarlos en un stash de ese archivo y repetir el pull:

```bash
git diff -- scripts/deploy-migrations.sh
git stash push -m "Respaldo ajuste local SOCKET de PIPAS" -- scripts/deploy-migrations.sh
git pull --ff-only
```

La versión nueva ya conserva el uso de SOCKET. El stash queda guardado para consultar cualquier modificación adicional; no aplicarlo automáticamente. Si hay cambios locales en otros archivos, revisarlos antes de actualizar.

## Preparar el dedicado

Después de actualizar los archivos:

```bash
cd /var/www/html/pipasTlalpan
bash scripts/prepare-demo.sh
cat storage/accesos-demo.txt
```

La contraseña solicitada es la administrativa de **MariaDB**, la que ya funcionó con `mariadb --protocol=SOCKET -u root -p`. Con `db_host=localhost`, PHP usa esa conexión por socket en Linux. No es la contraseña de inicio de sesión en PIPAS. El script crea las tablas de la nueva base por sí mismo; no requiere volver a aplicar las migraciones sobre la base operativa que ya quedó actualizada.

Abrir:

```text
http://189.202.180.44/pipas/index.php?entorno=demo
```

Iniciar con `demo_root` y su contraseña del archivo. Para QA por rol, usar la cuenta correspondiente en esta misma dirección. La entrada habitual sin `entorno=demo` sigue utilizando la base operativa. Los catálogos y folios autorizados de producción se cargan por separado.

La preparación conserva las contraseñas y los registros de las etapas ya completadas al ejecutarse nuevamente en el mismo mes. No es un restablecimiento de las pruebas realizadas. Los lotes de folios y movimientos se identifican por mes.

## Recorrido sugerido para QA

1. Entrar como `demo_root` al Centro de operación y al Tablero operativo; revisar indicadores, mapa y contratos.
2. Entrar como `demo_caja`, seleccionar DEMO · Caja Centro y buscar `PERSONA 16`. Tiene saldo inicial registrado y puede iniciar un cobro. Elegir un folio, revisar y confirmar; después abrir el recibo PDF.
3. Entrar como `demo_entregas`. El recibo inicial de `PERSONA 13` está pendiente. Elegir **Registrar entrega**, vehículo DEMO001 y cobertura DEMO · Colonia Centro / DEMO · Carga Centro; capturar la fecha real, 8 m³ y referencias ficticias de prueba, y confirmar.
4. Entrar como `demo_finanzas`. En Facturación, elegir el contrato DEMO del centro, el periodo actual y las entregas del centro aún sin soporte. Previsualizar, revisar importes y emitir con folio y responsables ficticios.
5. Abrir el PDF del soporte y exportar el reporte a Excel. Los datos recién capturados deben aparecer al consultar las fechas correspondientes.
6. Revisar los perfiles de consulta: pueden consultar su módulo y no administrar usuarios. Las restricciones se validan también en el servidor.

Los ejemplos corresponden a la primera carga. Tras realizar QA, los recibos y las entregas cambian de estado como en el flujo normal.

## Desarrollo y validación

En el equipo local se preparó con `php scripts/prepare-demo.php --local`, que admite exclusivamente el MariaDB de desarrollo en el puerto 3308. La dirección es `http://127.0.0.1:8088/index.php?entorno=demo`.

Validación realizada el 1 de diciembre de 2026:

- 160 comprobaciones de perfiles y 35 del flujo operativo en la base local de pruebas.
- 72 comprobaciones HTTP de DEMO: páginas, permisos, PDF, Excel, guardado del IVA como porcentaje, preservación del entorno e independencia de la sesión operativa.
- 5 comprobaciones de carga: integridad del flujo, repetición sin duplicados y comparación de la base operativa antes y después.
- Revisión de cinco pantallas a 1440 y 390 píxeles, sin desbordamiento horizontal de la página.
- Renderizado y revisión del recibo y del soporte PDF, incluyendo la marca de muestra.
- Revisión de sintaxis PHP, JavaScript y Bash y de espacios en el diff.

Los archivos `tests/demo_http.py` y `tests/demo_data.php` son pruebas locales; no ejecutarlos contra producción. `tests/demo_captcha_fixture.php` solo funciona en CLI con una sesión existente de la base DEMO. `tests/demo_visual.mjs` utiliza Chrome de pruebas en el puerto local 8093 y un perfil temporal propio.
