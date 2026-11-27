#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

IMAGE_NAME="apex-drupal-rfp:latest"
CONTAINER_NAME="apex-drupal-rfp"
VOLUME_NAME="apex_drupal_data"
HOST_PORT="2034"

RESET_DATA=0
if [ "${1:-}" = "--reset" ]; then
  RESET_DATA=1
fi

docker rm -f "${CONTAINER_NAME}" >/dev/null 2>&1 || true
docker rmi -f "${IMAGE_NAME}" >/dev/null 2>&1 || true

if [ "${RESET_DATA}" -eq 1 ]; then
  docker volume rm -f "${VOLUME_NAME}" >/dev/null 2>&1 || true
fi

docker build -t "${IMAGE_NAME}" .

docker volume create "${VOLUME_NAME}" >/dev/null

docker run -d \
  --name "${CONTAINER_NAME}" \
  --restart unless-stopped \
  -p "${HOST_PORT}:80" \
  -v "${VOLUME_NAME}:/var/www/data" \
  "${IMAGE_NAME}" >/dev/null

for i in $(seq 1 30); do
  if curl -fsS "http://127.0.0.1:${HOST_PORT}/" >/dev/null 2>&1; then
    echo "Drupal RFP Portal ready at http://127.0.0.1:${HOST_PORT}"
    exit 0
  fi
  sleep 1
done

echo "Container started; check logs with: docker logs ${CONTAINER_NAME}"
