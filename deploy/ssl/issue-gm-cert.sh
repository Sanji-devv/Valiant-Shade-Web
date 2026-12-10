#!/usr/bin/env bash
# GameMaster host için ayrı Let's Encrypt sertifikası (varsayılan: gm.valiantshade.com).
# gmh: bash deploy/ssl/issue-gmh-cert.sh  veya GM_HOST=... NGINX_SITE=... issue-gm-cert.sh
#
# ÖNEMLİ:
# - Ana valiantshade.com sertifikasına certbot --expand -d gm.valiantshade.com EKLEMEYİN.
#   Bir domain başarısız olunca tüm SAN yenilemesi düşer ve LE rate-limit tetiklenir.
# - DNS + HTTP-01 hazırsa: bash deploy/ssl/issue-gm-cert.sh
# - "too many failed authorizations" sonrası ~1 saat bekleyin; ardından yalnız bu script.
set -euo pipefail

APP_ROOT="${APP_ROOT:-/var/www/Valiant-Shade-Web}"
WEBROOT_LARAVEL="${APP_ROOT}/public"
GM_HOST="${GM_HOST:-gm.valiantshade.com}"
NGINX_SITE="${NGINX_SITE:-/etc/nginx/sites-available/gm.valiantshade.com}"
NGINX_EXAMPLE="${APP_ROOT}/deploy/nginx/gm.valiantshade.com.conf"
EMAIL="${CERTBOT_EMAIL:-}"
LE_LOG="${LE_LOG:-/var/log/letsencrypt/letsencrypt.log}"
CERT_DIR="/etc/letsencrypt/live/${GM_HOST}"

if [[ -z "${EMAIL}" ]]; then
  EMAIL="$(grep -m1 '^email' /etc/letsencrypt/renewal/valiantshade.com.conf 2>/dev/null | cut -d= -f2 | tr -d ' ' || true)"
fi
[[ -n "${EMAIL}" ]] || EMAIL="admin@valiantshade.com"

dns_resolves() {
  local host="$1"
  local ans ns
  local -a nss
  mapfile -t nss < <(dig +short NS valiantshade.com @8.8.8.8 2>/dev/null)
  for ns in "${nss[@]}"; do
    ans="$(dig +short A "${host}" @"${ns}" 2>/dev/null | head -1)"
    [[ -n "${ans}" ]] && return 0
    ans="$(dig +short AAAA "${host}" @"${ns}" 2>/dev/null | head -1)"
    [[ -n "${ans}" ]] && return 0
  done
  ans="$(dig +short A "${host}" @8.8.8.8 2>/dev/null | head -1)"
  [[ -n "${ans}" ]] && return 0
  ans="$(dig +short AAAA "${host}" @8.8.8.8 2>/dev/null | head -1)"
  [[ -n "${ans}" ]]
}

le_gm_rate_limited() {
  [[ -f "${LE_LOG}" ]] || return 1
  local line
  line="$(grep -F 'too many failed authorizations' "${LE_LOG}" | grep -F "${GM_HOST}" | tail -1 || true)"
  [[ -n "${line}" ]] || return 1

  if [[ "${line}" =~ retry\ after\ ([0-9]{4}-[0-9]{2}-[0-9]{2}[[:space:]][0-9:]+)\ UTC ]]; then
    local retry_utc="${BASH_REMATCH[1]}"
    local retry_epoch now_epoch
    retry_epoch="$(date -u -d "${retry_utc} UTC" +%s 2>/dev/null || true)"
    now_epoch="$(date -u +%s)"
    if [[ -n "${retry_epoch}" && "${now_epoch}" -lt "${retry_epoch}" ]]; then
      echo "LE rate-limit aktif: ${GM_HOST}" >&2
      echo "Tekrar deneme zamanı (UTC): ${retry_utc}" >&2
      echo "Bu süre dolmadan certbot çalıştırmayın (manuel --expand -d gm dahil)." >&2
      return 0
    fi
  fi

  return 1
}

apply_nginx_tls_paths() {
  if [[ ! -f "${NGINX_SITE}" ]]; then
    if [[ -f "${NGINX_EXAMPLE}" ]]; then
      echo "UYARI: ${NGINX_SITE} yok — örnek: ${NGINX_EXAMPLE}" >&2
    fi
    return 0
  fi

  sed -i "s|/etc/letsencrypt/live/valiantshade.com/|/etc/letsencrypt/live/${GM_HOST}/|g" "${NGINX_SITE}"
  if [[ -f "${CERT_DIR}/fullchain.pem" ]]; then
    sed -i "s|ssl_certificate[[:space:]]\+.*|ssl_certificate     ${CERT_DIR}/fullchain.pem;|" "${NGINX_SITE}"
    sed -i "s|ssl_certificate_key[[:space:]]\+.*|ssl_certificate_key ${CERT_DIR}/privkey.pem;|" "${NGINX_SITE}"
  fi
  nginx -t
  systemctl reload nginx
}

if ! dns_resolves "${GM_HOST}"; then
  dns_label="${GM_HOST%%.valiantshade.com}"
  echo "HATA: ${GM_HOST} yetkili NS veya 8.8.8.8 üzerinde A/AAAA yok." >&2
  echo "GoDaddy: Type A, Host ${dns_label} → 158.51.78.172 — ardından: bash deploy/ssl/check-gm-dns.sh" >&2
  exit 1
fi

if le_gm_rate_limited; then
  exit 2
fi

if [[ -f "${CERT_DIR}/fullchain.pem" ]]; then
  if openssl x509 -checkend "$((30 * 86400))" -noout -in "${CERT_DIR}/fullchain.pem" 2>/dev/null; then
    echo "==> Mevcut sertifika yeterli (30+ gün); certbot atlandı."
    apply_nginx_tls_paths
    echo "OK — ${CERT_DIR}/"
    exit 0
  fi
  echo "==> Sertifika süresi yakın; yenileniyor..."
fi

echo "==> HTTP-01 webroot kontrolü: ${GM_HOST}"
TOKEN="cursor-gm-acme-$$"
mkdir -p "${WEBROOT_LARAVEL}/.well-known/acme-challenge"
echo "ok" > "${WEBROOT_LARAVEL}/.well-known/acme-challenge/${TOKEN}"
code="$(curl -sS -o /tmp/gm-acme-body -w '%{http_code}' "http://${GM_HOST}/.well-known/acme-challenge/${TOKEN}" || echo curl-fail)"
body="$(cat /tmp/gm-acme-body 2>/dev/null || true)"
rm -f "${WEBROOT_LARAVEL}/.well-known/acme-challenge/${TOKEN}"

if [[ "${code}" != "200" || "${body}" != "ok" ]]; then
  echo "HATA: ${GM_HOST} ACME dosyası okunamıyor (HTTP ${code})." >&2
  echo "nginx: gm.valiantshade.com → webroot ${WEBROOT_LARAVEL} (deploy/nginx/gm.valiantshade.com.conf)." >&2
  exit 1
fi

echo "==> Certbot (yalnız ${GM_HOST}, --expand kullanılmıyor)"
if ! certbot certonly --webroot -w "${WEBROOT_LARAVEL}" \
  --non-interactive --agree-tos --email "${EMAIL}" \
  --cert-name "${GM_HOST}" \
  -d "${GM_HOST}"; then
  echo "" >&2
  echo "Certbot başarısız (NXDOMAIN / rate-limit olabilir). Teşhis: bash deploy/ssl/check-gm-dns.sh" >&2
  echo "DNS oturduktan ve limit süresi geçince: bash deploy/ssl/expand-gamemaster-san.sh (önerilen) veya bu script." >&2
  exit 1
fi

apply_nginx_tls_paths

echo "OK — ${CERT_DIR}/"
openssl x509 -in "${CERT_DIR}/fullchain.pem" -noout -subject -dates -ext subjectAltName 2>/dev/null || true