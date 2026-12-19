#!/usr/bin/env bash
# Pruebas de punta a punta en el navegador (módulo Empresas). Usan una base SQLite temporal: no tocan tus datos.
# Requisitos: PHP y Composer instalados, `npm install` hecho en frontend, y Playwright disponible para Node
# (npm i -g playwright && npx playwright install chromium).  Uso:  bash e2e/run.sh
set -euo pipefail
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$(mktemp -d)"
export DB_CONNECTION=sqlite DB_DATABASE="$TMP/e2e.sqlite" DB_URL= APP_ENV=local
touch "$DB_DATABASE"
PIDS=()
limpiar() { for p in "${PIDS[@]:-}"; do kill "$p" 2>/dev/null || true; done; rm -rf "$TMP"; }
trap limpiar EXIT

cd "$RAIZ/backend"
php artisan migrate --force -q
php artisan usuarios:crear g1@e2e.pe "Gerente Uno" gerencia --password=Clave12345678 >/dev/null
php artisan usuarios:crear g2@e2e.pe "Cristina Bravo" gerencia --password=Clave12345678 >/dev/null
php artisan usuarios:crear t@e2e.pe "Tesorera" tesoreria --password=Clave12345678 >/dev/null
php artisan db:seed --class=EmpresasSeeder >/dev/null
php artisan contabilidad:demo >/dev/null
php artisan datos:demo >/dev/null        # bancos de ejemplo para probar el alcance por empresa

php artisan serve --host=127.0.0.1 --port=8000 >"$TMP/api.log" 2>&1 & PIDS+=($!)
cd "$RAIZ/frontend"
npx vite --host 127.0.0.1 --port 8080 >"$TMP/web.log" 2>&1 & PIDS+=($!)
for i in $(seq 1 40); do curl -sf http://127.0.0.1:8080 >/dev/null && curl -s http://127.0.0.1:8000/api/auth/me >/dev/null && break; sleep 1; done

E2E_RAIZ="$RAIZ" E2E_FIXTURES="$RAIZ/backend/tests/fixtures" E2E_SALIDA="$TMP" node "$RAIZ/e2e/empresas.cjs"
