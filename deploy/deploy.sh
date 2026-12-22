#!/usr/bin/env bash
#
# Despliegue de Matriz en el droplet ERP-ZURZAM (Apache + mod_php). El entorno sale
# del nombre con que esta instalado el script:
#   deploy-matriz-gestion -> rama main en /var/www/gestion (https://gestion.zurzam.com)
#   deploy-matriz-uat     -> rama dev  en /var/www/Matriz  (https://uat.zurzam.com)
#
# Lo ejecuta Jenkins por SSH (ver Jenkinsfile):
#   sudo flock -w 1800 /var/lock/matriz-<entorno>.lock /usr/local/sbin/deploy-matriz-<entorno> <sha> <tar del frontend>
#
# Instalacion inicial en el servidor:
#   install -o root -g root -m 750 deploy/deploy.sh /usr/local/sbin/deploy-matriz-gestion
#   install -o root -g root -m 750 deploy/deploy.sh /usr/local/sbin/deploy-matriz-uat

set -Eeuo pipefail

readonly SCRIPT_NAME="$(basename "$0")"

case "${SCRIPT_NAME}" in
  deploy-matriz-gestion)
    readonly DEPLOY_ROOT="/var/www/gestion"
    readonly BRANCH="main"
    readonly DOMAIN="gestion.zurzam.com"
    ;;
  deploy-matriz-uat)
    readonly DEPLOY_ROOT="/var/www/Matriz"
    readonly BRANCH="dev"
    readonly DOMAIN="uat.zurzam.com"
    ;;
  *)
    echo "Entorno desconocido para ${SCRIPT_NAME}: instalar como deploy-matriz-gestion o deploy-matriz-uat." >&2
    exit 1
    ;;
esac

readonly BACKEND_ROOT="${DEPLOY_ROOT}/backend"
readonly FRONTEND_ROOT="${DEPLOY_ROOT}/frontend"
readonly DIST_NEXT="${FRONTEND_ROOT}/.dist-next"
readonly DIST_PREV="${FRONTEND_ROOT}/.dist-prev"
readonly RELEASE_SHA="${1:-}"
readonly RELEASE_ARCHIVE="${2:-}"

if [[ "${EUID}" -ne 0 ]]; then
  echo "Este script debe ejecutarse mediante sudo." >&2
  exit 1
fi

if [[ ! "${RELEASE_SHA}" =~ ^[0-9a-f]{40}$ ]]; then
  echo "SHA de despliegue invalido." >&2
  exit 1
fi

case "${RELEASE_ARCHIVE}" in
  /tmp/matriz-frontend-*.tar.gz) ;;
  *)
    echo "Ruta de artefacto invalida." >&2
    exit 1
    ;;
esac

if [[ ! -f "${RELEASE_ARCHIVE}" ]]; then
  echo "No se encontro el artefacto ${RELEASE_ARCHIVE}." >&2
  exit 1
fi

cd "${DEPLOY_ROOT}"

if ! git diff --quiet || ! git diff --cached --quiet; then
  echo "El servidor tiene cambios rastreados sin confirmar; se cancela el despliegue." >&2
  git status --short >&2
  exit 1
fi

git fetch origin "${BRANCH}"
git cat-file -e "${RELEASE_SHA}^{commit}"

if ! git merge-base --is-ancestor "${RELEASE_SHA}" "origin/${BRANCH}"; then
  echo "El commit solicitado no pertenece a origin/${BRANCH}." >&2
  exit 1
fi

# El frontend se descomprime antes de entrar en mantenimiento.
rm -rf "${DIST_NEXT}"
mkdir -p "${DIST_NEXT}"
tar -xzf "${RELEASE_ARCHIVE}" -C "${DIST_NEXT}"

if [[ ! -f "${DIST_NEXT}/index.html" ]]; then
  echo "El artefacto del frontend no contiene index.html." >&2
  exit 1
fi

maintenance_enabled=0

restore_application() {
  if [[ "${maintenance_enabled}" -eq 1 ]]; then
    cd "${BACKEND_ROOT}"
    php artisan up || true
  fi
}

trap restore_application EXIT

cd "${BACKEND_ROOT}"
php artisan down --retry=60
maintenance_enabled=1

cd "${DEPLOY_ROOT}"
if git show-ref --verify --quiet "refs/heads/${BRANCH}"; then
  git checkout "${BRANCH}"
  git merge --ff-only "${RELEASE_SHA}"
else
  # Primera vez en esta rama (p. ej. /var/www/Matriz al pasar de main a dev).
  git checkout -b "${BRANCH}" "${RELEASE_SHA}"
  git branch --set-upstream-to="origin/${BRANCH}" "${BRANCH}"
fi

cd "${BACKEND_ROOT}"
COMPOSER_ALLOW_SUPERUSER=1 composer install \
  --no-dev \
  --no-interaction \
  --prefer-dist \
  --optimize-autoloader \
  --no-progress

php artisan migrate --force

if [[ ! -e public/storage && ! -L public/storage ]]; then
  php artisan storage:link
fi

php artisan optimize

chown -R www-data:www-data storage bootstrap/cache
# Sin tocar los .gitignore rastreados: un chmod sobre ellos cambia el modo en git
# y el siguiente despliegue se cancelaria por "cambios rastreados sin confirmar".
find storage bootstrap/cache -mindepth 1 ! -name '.gitignore' -exec chmod ug+rwX {} +

# Cambio del frontend: Apache sirve frontend/dist.
cd "${FRONTEND_ROOT}"
rm -rf "${DIST_PREV}"
if [[ -d dist ]]; then
  mv dist "${DIST_PREV}"
fi
mv "${DIST_NEXT}" dist

cd "${BACKEND_ROOT}"
php artisan up
maintenance_enabled=0
trap - EXIT

http_code() {
  curl --silent --output /dev/null --write-out '%{http_code}' \
    --resolve "${DOMAIN}:443:127.0.0.1" \
    -H 'Accept: application/json' \
    "https://${DOMAIN}$1" || true
}

front_code="$(http_code /)"
api_code="$(http_code /api/auth/me)"

if [[ "${front_code}" != "200" ]]; then
  if [[ -d "${DIST_PREV}" ]]; then
    cd "${FRONTEND_ROOT}"
    rm -rf dist
    mv "${DIST_PREV}" dist
  fi
  echo "El frontend respondio ${front_code}; se restauro el anterior." >&2
  exit 1
fi

# Sin sesion, la API debe responder 401 (JSON de Laravel).
if [[ "${api_code}" != "401" ]]; then
  echo "La API respondio ${api_code} en vez de 401; revisar storage/logs/laravel.log." >&2
  exit 1
fi

# La version nueva del script queda instalada para el siguiente despliegue.
install -o root -g root -m 750 \
  "${DEPLOY_ROOT}/deploy/deploy.sh" \
  "/usr/local/sbin/${SCRIPT_NAME}"

rm -f -- "${RELEASE_ARCHIVE}"

echo "Matriz (${BRANCH}) desplegada en ${RELEASE_SHA} (https://${DOMAIN})."
