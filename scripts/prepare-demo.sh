#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
read -r -s -p 'Contraseña administrativa de MariaDB (solo para crear la base DEMO): ' PIPAS_DEMO_ADMIN_PASSWORD
echo
export PIPAS_DEMO_ADMIN_PASSWORD
trap 'unset PIPAS_DEMO_ADMIN_PASSWORD' EXIT
php scripts/prepare-demo.php
