#!/usr/bin/env bash
# ACME webroot erişimini kontrol et (certbot öncesi).
set -euo pipefail

APP_ROOT="${APP_ROOT:-/var/www/Valiant-Shade-Web}"
WEBROOT="${WEBROOT:-${APP_ROOT}/public}"
TOKEN="cursor-acme-ping-$$"
HOSTS=(
  valiantshade.com
  gazete.valiantshade.com
  md.valiantshade.com
  gm.valiantshade.com
  gmh.valiantshade.com
  npc.valiantshade.com
  tanri.valiantshade.com
  god.valiantshade.com
)

mkdir -p "${WEBROOT}/.well-known/acme-challenge"
echo "ok" > "${WEBROOT}/.well-known/acme-challenge/${TOKEN}"

failed=0
echo "Webroot: ${WEBROOT}/.well-known/acme-challenge/${TOKEN}"
for h in "${HOSTS[@]}"; do
  url="http://${h}/.well-known/acme-challenge/${TOKEN}"
  code="$(curl -sS -o /tmp/acme-ping-body -w '%{http_code}' "${url}" || echo curl-fail)"
  body="$(cat /tmp/acme-ping-body 2>/dev/null || true)"
  if [[ "${code}" == "200" && "${body}" == "ok" ]]; then
    echo "OK  ${h} (${code})"
  else
    echo "HATA ${h} (HTTP ${code}, body='${body}')" >&2
    failed=1
  fi
done

rm -f "${WEBROOT}/.well-known/acme-challenge/${TOKEN}"

exit "${failed}"