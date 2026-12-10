#!/usr/bin/env bash
# gm + gmh'yi mevcut valiantshade.com sertifikasına ekler (nginx zaten valiantshade.com yolunu kullanabilir).
# Ayrı gm/gmh sertifikası yerine önerilen yol — tek renew, tarayıcı uyarısı kalkar.
set -euo pipefail

APP_ROOT="${APP_ROOT:-/var/www/Valiant-Shade-Web}"
WEBROOT_LARAVEL="${APP_ROOT}/public"
EMAIL="${CERTBOT_EMAIL:-}"
LE_LOG="${LE_LOG:-/var/log/letsencrypt/letsencrypt.log}"

GM_HOSTS=(gm.valiantshade.com gmh.valiantshade.com)

CORE_DOMAINS=(
  valiantshade.com
  www.valiantshade.com
  gazete.valiantshade.com
  gazette.valiantshade.com
  harita.valiantshade.com
  map.valiantshade.com
  md.valiantshade.com
)

OPTIONAL_DOMAINS=(
  npc.valiantshade.com
  tanri.valiantshade.com
  god.valiantshade.com
)

dns_at_authority() {
  local host="$1"
  local ns a
  mapfile -t nss < <(dig +short NS valiantshade.com @8.8.8.8)
  for ns in "${nss[@]}"; do
    a="$(dig +short A "$host" @"$ns" 2>/dev/null | head -1)"
    [[ -n "${a}" ]] && return 0
  done
  return 1
}

le_rate_limited() {
  local host="$1"
  [[ -f "${LE_LOG}" ]] || return 1
  local line
  line="$(grep -F 'too many failed authorizations' "${LE_LOG}" | grep -F "${host}" | tail -1 || true)"
  [[ -n "${line}" ]] || return 1
  if [[ "${line}" =~ retry\ after\ ([0-9]{4}-[0-9]{2}-[0-9]{2}[[:space:]][0-9:]+)\ UTC ]]; then
    local retry_utc="${BASH_REMATCH[1]}"
    local retry_epoch now_epoch
    retry_epoch="$(date -u -d "${retry_utc} UTC" +%s 2>/dev/null || true)"
    now_epoch="$(date -u +%s)"
    if [[ -n "${retry_epoch}" && "${now_epoch}" -lt "${retry_epoch}" ]]; then
      echo "LE rate-limit: ${host} — tekrar deneme (UTC): ${retry_utc}" >&2
      return 0
    fi
  fi
  return 1
}

if [[ -z "${EMAIL}" ]]; then
  EMAIL="$(grep -m1 '^email' /etc/letsencrypt/renewal/valiantshade.com.conf 2>/dev/null | cut -d= -f2 | tr -d ' ' || true)"
fi
[[ -n "${EMAIL}" ]] || EMAIL="admin@valiantshade.com"

for h in "${GM_HOSTS[@]}"; do
  if ! dns_at_authority "${h}"; then
    label="${h%%.valiantshade.com}"
    echo "HATA: ${h} GoDaddy yetkili NS'te yok. Type A, Host ${label} → 158.51.78.172" >&2
    exit 1
  fi
  if le_rate_limited "${h}"; then
    echo "Bu süre dolmadan certbot çalıştırmayın. Teşhis: bash deploy/ssl/check-gm-dns.sh" >&2
    exit 2
  fi
done

DOMAINS=("${CORE_DOMAINS[@]}" "${GM_HOSTS[@]}")
for d in "${OPTIONAL_DOMAINS[@]}"; do
  if dns_at_authority "${d}"; then
    DOMAINS+=("$d")
  fi
done

D_ARGS=()
for d in "${DOMAINS[@]}"; do
  D_ARGS+=(-d "$d")
done

echo "==> SAN genişletme: ${DOMAINS[*]}"
certbot certonly --webroot -w "${WEBROOT_LARAVEL}" \
  --non-interactive --agree-tos --email "${EMAIL}" --expand \
  --cert-name valiantshade.com \
  "${D_ARGS[@]}"

for site in gm.valiantshade.com gmh.valiantshade.com; do
  f="/etc/nginx/sites-available/${site}"
  if [[ -f "${f}" ]]; then
    sed -i 's|/etc/letsencrypt/live/gm\.valiantshade\.com/|/etc/letsencrypt/live/valiantshade.com/|g' "${f}"
    sed -i 's|/etc/letsencrypt/live/gmh\.valiantshade\.com/|/etc/letsencrypt/live/valiantshade.com/|g' "${f}"
    sed -i 's|ssl_certificate[[:space:]]\+.*|ssl_certificate     /etc/letsencrypt/live/valiantshade.com/fullchain.pem;|' "${f}"
    sed -i 's|ssl_certificate_key[[:space:]]\+.*|ssl_certificate_key /etc/letsencrypt/live/valiantshade.com/privkey.pem;|' "${f}"
  fi
done

nginx -t
systemctl reload nginx

echo "OK — gm/gmh artık valiantshade.com SAN içinde:"
openssl x509 -in /etc/letsencrypt/live/valiantshade.com/fullchain.pem -noout -ext subjectAltName \
  | tr ',' '\n' | grep -E 'gm\.|gmh\.' || true