#!/usr/bin/env bash
# gmh.valiantshade.com için ayrı Let's Encrypt sertifikası (GameMasterHelper yedek host).
set -euo pipefail

APP_ROOT="${APP_ROOT:-/var/www/Valiant-Shade-Web}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

export GM_HOST="${GM_HOST:-gmh.valiantshade.com}"
export NGINX_SITE="${NGINX_SITE:-/etc/nginx/sites-available/gmh.valiantshade.com}"
export NGINX_EXAMPLE="${NGINX_EXAMPLE:-${APP_ROOT}/deploy/nginx/gmh.valiantshade.com.conf}"

exec "${SCRIPT_DIR}/issue-gm-cert.sh"