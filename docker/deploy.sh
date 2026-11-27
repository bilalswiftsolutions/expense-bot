#!/usr/bin/env bash
# Builds the production image on this machine and ships it to the server.
# The server only loads the image and restarts the stack; it never builds.
#
# Usage: docker/deploy.sh            (DEPLOY_HOST defaults to root@46.225.103.192)
set -euo pipefail

host="${DEPLOY_HOST:-root@46.225.103.192}"
dir="${DEPLOY_DIR:-/opt/expense-bot}"
image="expense-bot-app:prod"

cd "$(dirname "$0")/.."

docker build -f docker/app/Dockerfile --target production -t "$image" .

ssh "$host" "mkdir -p $dir"
scp compose.prod.yaml "$host:$dir/compose.yaml"
docker save "$image" | gzip -1 | ssh "$host" "gunzip | docker load"

ssh "$host" "cd $dir \
  && chown 33:33 .env && chmod 600 .env \
  && docker compose pull --quiet pgsql redis quickchart waha \
  && docker compose up -d --wait pgsql redis quickchart waha \
  && docker compose run --rm --no-deps app php artisan migrate --force \
  && docker compose up -d --force-recreate app queue \
  && docker image prune -f >/dev/null \
  && docker compose ps"
