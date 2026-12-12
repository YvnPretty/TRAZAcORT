#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"
if [[ ! -e .env ]]; then
  (
    umask 077
    set -C
    printf 'TRAZACOST_APP_KEY=base64:%s\nTRAZACOST_DB_PASSWORD=%s\nTRAZACOST_ROOT_PASSWORD=%s\nTRAZACOST_PORT=18990\n' \
      "$(openssl rand -base64 32)" "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > .env
  )
fi
if docker info >/dev/null 2>&1; then
  docker_cmd=(docker)
elif sudo -n docker info >/dev/null 2>&1; then
  docker_cmd=(sudo -n docker)
else
  echo 'Docker no está disponible para esta sesión. Abre Docker y verifica el acceso.' >&2
  exit 1
fi
"${docker_cmd[@]}" compose up -d --build --wait
printf 'TrazaCost: http://127.0.0.1:%s/\n' "$(sed -n 's/^TRAZACOST_PORT=//p' .env | head -n 1 | sed 's/[^0-9]//g' | grep . || printf 18990)"
