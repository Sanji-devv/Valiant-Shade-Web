#!/usr/bin/env bash
# gm / gmh DNS: resolver vs yetkili NS (Let's Encrypt NXDOMAIN teşhisi).
set -euo pipefail

HOSTS=(gm.valiantshade.com gmh.valiantshade.com)

echo "==> Genel resolver (8.8.8.8)"
for h in "${HOSTS[@]}"; do
  a="$(dig +short A "$h" @8.8.8.8 | head -1)"
  aaaa="$(dig +short AAAA "$h" @8.8.8.8 | head -1)"
  echo "  $h  A=${a:-—}  AAAA=${aaaa:-—}"
done

echo "==> Yetkili NS (GoDaddy — LE bunu doğrular)"
mapfile -t NS_LIST < <(dig +short NS valiantshade.com @8.8.8.8 | sort -u)
for h in "${HOSTS[@]}"; do
  for ns in "${NS_LIST[@]}"; do
    a="$(dig +short A "$h" @"$ns" | head -1)"
    echo "  $h @$ns  A=${a:-NXDOMAIN/boş}"
  done
done

LE_LOG="${LE_LOG:-/var/log/letsencrypt/letsencrypt.log}"
if [[ -f "${LE_LOG}" ]]; then
  echo "==> LE rate-limit (son kayıt, varsa)"
  grep -F 'too many failed authorizations' "${LE_LOG}" \
    | grep -E 'gm\.valiantshade\.com|gmh\.valiantshade\.com' \
    | tail -4 || echo "  (yok)"
fi

echo ""
echo "Not: dig 8.8.8.8 cevap verip certbot NXDOMAIN diyorsa kayıt yeni eklenmiş olabilir;"
echo "LE negatif önbellek + saatlik rate-limit için ~1 saat bekleyin, sonra tek script çalıştırın."