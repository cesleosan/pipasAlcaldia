#!/usr/bin/env bash
# Ejecutar desde el proyecto en el servidor Linux. Solo actualiza pipas_tlalpan.
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
php -r 'require "app/bootstrap.php"; if ($config["db_name"] !== "pipas_tlalpan" || !in_array($config["db_host"], ["localhost","127.0.0.1"], true) || (string)$config["db_port"] !== "3306") {fwrite(STDERR,"DETENIDO: conexión distinta de pipas_tlalpan local:3306.\n");exit(1);}'
command -v mariadb >/dev/null
command -v mariadb-dump >/dev/null
for file in 002_usuario_asignacion 003_pago_suministro 004_operacion_integral 005_tarifa_iva_incluido 006_perfiles_funcionales; do
    test -s "sql/$file.sql"
done
umask 077
mkdir -p /root/respaldos-pipas
backup="/root/respaldos-pipas/pipas-antes-flujos-$(date +%Y%m%d-%H%M%S)-$$.sql"
echo 'Respaldo de PIPAS. Ingresa la contraseña administrativa de MariaDB.'
mariadb-dump --protocol=TCP -h 127.0.0.1 -P 3306 -u root -p --single-transaction pipas_tlalpan > "$backup"
test -s "$backup"
echo "Respaldo guardado: $backup"
echo 'Actualización de tablas. Ingresa de nuevo la contraseña de MariaDB.'
# Un solo cliente: ante error SQL se detiene y no imprime éxito.
cat sql/002_usuario_asignacion.sql sql/003_pago_suministro.sql sql/004_operacion_integral.sql sql/005_tarifa_iva_incluido.sql sql/006_perfiles_funcionales.sql | mariadb --protocol=TCP -h 127.0.0.1 -P 3306 -u root -p pipas_tlalpan
php scripts/check-operation.php
echo 'Tablas actualizadas. Abre index.php?route=preparacion para revisar reglas, folios y catálogos. No se crearon folios ni precios ficticios.'
