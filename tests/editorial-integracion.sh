#!/usr/bin/env bash
# Pruebas de integración de la API editorial y el puente de GitHub Actions.
# Requiere PHP con pdo_mysql y gd, y una base MySQL/MariaDB vacía o de pruebas.
# Local: usa la configuración privada existente (../privado/agenda-config.php). En CI la crea (DB_HOST).
set -euo pipefail
cd "$(dirname "$0")/.."
RAIZ="$(pwd)"
PRIV="$(dirname "$RAIZ")/privado"
mkdir -p "$PRIV"
if [ ! -f "$PRIV/agenda-config.php" ]; then
  cat > "$PRIV/agenda-config.php" <<PHP
<?php return ['db_host'=>'${DB_HOST:-127.0.0.1}','db_name'=>'ccpm','db_user'=>'ccpm','db_pass'=>'local','remitente'=>'contactocc1m@culturasanbernardo.cl','url_base'=>'http://127.0.0.1:8090'];
PHP
fi
# Respaldo de una configuración editorial real si existiera (en local).
[ -f "$PRIV/editorial-config.php" ] && cp "$PRIV/editorial-config.php" "$PRIV/editorial-config.php.respaldo-pruebas"
restaurar() {
  [ -n "${PID:-}" ] && kill "$PID" 2>/dev/null || true
  rm -f "$PRIV/editorial-config.php"
  [ -f "$PRIV/editorial-config.php.respaldo-pruebas" ] && mv "$PRIV/editorial-config.php.respaldo-pruebas" "$PRIV/editorial-config.php"
  return 0
}
trap restaurar EXIT
# El fixture cambia credenciales desde otro proceso CLI; no comparte su caché de opcodes con el servidor.
EDITORIAL_HTTP_LOCAL=1 php -d opcache.enable_cli=0 -d opcache.enable=0 -S 127.0.0.1:8090 -t "$RAIZ" >/tmp/editorial-php.log 2>&1 &
PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null http://127.0.0.1:8090/ && break; sleep 0.3; done
python3 tests/editorial_integracion.py
