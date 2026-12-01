#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

if [[ ! -f .env ]]; then
    echo ".env tidak ditemukan." >&2
    exit 1
fi

DOCKER_IMAGE="$(grep -E '^DOCKER_IMAGE=' .env | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"

# A stable local name:tag (e.g. apotek-pos-app:local), so the previous image can
# be kept next to it as name:previous for a rollback.
if [[ ! "${DOCKER_IMAGE}" =~ ^[a-z0-9][a-z0-9._/-]*:[A-Za-z0-9_][A-Za-z0-9._-]*$ ]]; then
    echo "DOCKER_IMAGE di .env wajib berbentuk nama:tag lokal, misalnya apotek-pos-app:local." >&2
    exit 1
fi

PREVIOUS_IMAGE="${DOCKER_IMAGE%:*}:previous"

# docker-compose.yml runs Redis with this password (cache, sessions, queue).
# Check it before touching anything, so a missing or dev password stops the
# deploy instead of leaving Redis down or open with a known password.
REDIS_PASSWORD_VALUE="$(grep -E '^REDIS_PASSWORD=' .env | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"

if [[ -z "${REDIS_PASSWORD_VALUE}" || "${REDIS_PASSWORD_VALUE}" == null || "${REDIS_PASSWORD_VALUE}" == redis || "${#REDIS_PASSWORD_VALUE}" -lt 24 ]]; then
    echo "REDIS_PASSWORD di .env wajib diisi string acak minimal 24 karakter (contoh: openssl rand -hex 32)." >&2
    exit 1
fi

unset REDIS_PASSWORD_VALUE

# Wait until the app container reports healthy. Returns 1 on timeout instead of
# stopping anything, so the caller can roll back.
wait_healthy() {
    local count=0
    local container
    container="$(docker compose ps -q app 2>/dev/null | head -1)"

    if [[ -z "${container}" ]]; then
        echo "Container app tidak ditemukan." >&2
        return 1
    fi

    until [[ "$(docker inspect --format='{{.State.Health.Status}}' "${container}" 2>/dev/null)" == "healthy" ]]; do
        if [[ "${count}" -ge 20 ]]; then
            echo "Health check timeout ($((count * 5))s)." >&2
            return 1
        fi

        echo "Waiting... ($((count * 5))s)"
        sleep 5
        count=$((count + 1))
    done
}

# Recreate nginx once the app is healthy. Its config is a single bind-mounted
# file: git reset replaces that file, and a running container keeps reading
# the old one until it is recreated. Recreating also drops any upstream
# address nginx looked up before the app container changed.
recreate_web_server() {
    docker compose up -d --no-deps --force-recreate server
}

mode="${1:-}"

# One deployment at a time: hold the lock while pulling and rolling out.
if command -v flock >/dev/null 2>&1; then
    exec 9>.deploy.lock
    flock -n 9 || { echo "Deployment lain sedang berjalan." >&2; exit 1; }
else
    echo "Peringatan: flock tidak tersedia, deploy berjalan tanpa kunci." >&2
fi

case "${mode}" in
    remote)
        ref="${2:-}"
        # Production only deploys the exact image digest that CI tested.
        if [[ ! "${ref}" =~ ^ghcr\.io/[a-z0-9._/-]+@sha256:[a-f0-9]{64}$ ]]; then
            echo "Usage: $0 remote <ghcr.io/...@sha256:digest>" >&2
            exit 1
        fi
        # Pull before touching anything, so a failed download changes nothing.
        docker pull "${ref}"
        ;;
    local)
        ;;
    *)
        echo "Usage: $0 remote <ghcr.io/...@sha256:digest> | $0 local" >&2
        exit 1
        ;;
esac

# Keep the image that is running now, to roll back to it if the new one fails.
has_previous=false
if docker image inspect "${DOCKER_IMAGE}" >/dev/null 2>&1; then
    docker tag "${DOCKER_IMAGE}" "${PREVIOUS_IMAGE}"
    has_previous=true
fi

if [[ "${mode}" == remote ]]; then
    docker tag "${ref}" "${DOCKER_IMAGE}"
else
    docker build -t "${DOCKER_IMAGE}" .
fi

docker compose up -d --remove-orphans

if ! wait_healthy; then
    echo "Container app baru tidak sehat. Log terakhir:" >&2
    docker compose logs --tail=100 app >&2 || true

    if [[ "${has_previous}" != true ]]; then
        echo "Tidak ada image sebelumnya untuk rollback." >&2
        exit 1
    fi

    echo "Rollback ke image sebelumnya (${PREVIOUS_IMAGE})..." >&2
    # Migrations that already ran are not reverted; the old code must cope with
    # the new schema (additive migrations keep this safe).
    docker tag "${PREVIOUS_IMAGE}" "${DOCKER_IMAGE}"
    docker compose up -d --remove-orphans

    if wait_healthy; then
        recreate_web_server || true
        echo "Rollback berhasil: versi sebelumnya berjalan lagi. Deploy dinyatakan GAGAL." >&2
    else
        echo "Rollback juga tidak sehat. Periksa server secara manual (docker compose ps / logs)." >&2
    fi

    exit 1
fi

recreate_web_server

# The :previous tag keeps the last good image from being pruned.
docker image prune -f
echo "Deployment successful"
