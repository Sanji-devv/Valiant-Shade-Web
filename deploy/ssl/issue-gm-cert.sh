#!/usr/bin/env bash
# gm.valiantshade.com için ayrı LE sertifikası (ana SAN sertifikasını kilitlemez).
set -euo pipefail

APP_ROOT="${APP_ROOT:-/var/www/Valiant-Shade-Web}"
WEBROOT_LARAVEL="${APP_ROOT}/public"
GM_HOST="${GM_HOST:-gm.valiantshade.com}"
NGINX_SITE="${NGINX_SITE:-/etc/nginx/sites-available/gm.valiantshade.com}"
EMAIL="${CERTBOT_EMAIL:-}"

if [[ -z "${EMAIL}" ]]; then
  EMAIL="$(grep -m1 '^email' /etc/letsencrypt/renewal/valiantshade.com.conf 2>/dev/null | cut -d= -f2 | tr -d ' ' || true)"
fi
[[ -n "${EMAIL}" ]] || EMAIL="admin@valiantshade.com"

dns_resolves() {
  local host="$1"
  local ans
  ans="$(dig +short A "${host}" @8.8.8.8 2>/dev/null | head -1)"
  [[ -n "${ans}" ]] && return 0
  ans="$(dig +short AAAA "${host}" @8.8.8.8 2>/dev/null | head -1)"
  [[ -n "${ans}" ]]
}

if ! dns_resolves "${GM_HOST}"; then
  echo "HATA: ${GM_HOST} DNS A/AAAA kaydı yok (8.8.8.8)." >&2
  exit 1
fi

echo "==> HTTP-01 webroot kontrolü: ${GM_HOST}"
TOKEN="cursor-gm-acme-$$"
mkdir -p "${WEBROOT_LARAVEL}/.well-known/acme-challenge"
echo "ok" > "${WEBROOT_LARAVEL}/.well-known/acme-challenge/${TOKEN}"
code="$(curl -sS -o /tmp/gm-acme-body -w '%{http_code}' "http://${GM_HOST}/.well-known/acme-challenge/${TOKEN}" || echo curl-fail)"
body="$(cat /tmp/gm-acme-body 2>/dev/null || true)"
rm -f "${WEBROOT_LARAVEL}/.well-known/acme-challenge/${TOKEN}"

if [[ "${code}" != "200" || "${body}" != "ok" ]]; then
  echo "HATA: ${GM_HOST} ACME dosyası okunamıyor (HTTP ${code}). nginx gm → Valiant-Shade-Web/public webroot." >&2
  exit 1
fi

echo "==> Certbot (yalnız ${GM_HOST})"
certbot certonly --webroot -w "${WEBROOT_LARAVEL}" \
  --non-interactive --agree-tos --email "${EMAIL}" \
  --cert-name "${GM_HOST}" \
  -d "${GM_HOST}"

if [[ -f "${NGINX_SITE}" ]]; then
  sed -i "s|/etc/letsencrypt/live/valiantshade.com/|/etc/letsencrypt/live/${GM_HOST}/|g" "${NGINX_SITE}"
  nginx -t
  systemctl reload nginx
fi

echo "OK — ${GM_HOST} sertifikası: /etc/letsencrypt/live/${GM_HOST}/"