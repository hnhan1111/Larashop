#!/usr/bin/env bash
set -euo pipefail
umask 077

app=/srv/larashop/app
site=${LARASHOP_SITE:?Set LARASHOP_SITE to the verified Larashop HTTPS origin}
[[ "$site" =~ ^https://[a-zA-Z0-9.-]+$ ]]
script_dir=$(cd -- "$(dirname -- "$0")" && pwd)
release=${1:?Usage: deploy.sh /srv/larashop/releases/<name> larashop:<candidate-tag>}
candidate=${2:?Specify the pre-built application image}

release=$(realpath "$release")
[[ "$release" == /srv/larashop/releases/* && -f "$release/source.tar.gz" && -f "$release/app/docker-compose.yml" ]]
[[ "$candidate" =~ ^larashop:[a-zA-Z0-9._-]+$ && "$candidate" != larashop:latest ]]
docker image inspect "$candidate" --format '{{.Id}}' >/dev/null
cd "$app"
compose=(docker compose --project-name larashop --env-file .env.docker)
# Only update app and scheduler on the existing, isolated Larashop project.
db_id=$("${compose[@]}" ps -q db)
[[ -n "$db_id" && "$(docker inspect -f '{{.State.Health.Status}}' "$db_id")" == healthy ]]
[[ "$(docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$db_id")" == larashop ]]
[[ -z "$(docker port "$db_id")" ]]
[[ -f .env.docker && ! -L .env.docker && "$(stat -c %a .env.docker)" =~ ^[46]00$ ]]
[[ "$(docker inspect -f '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$candidate")" == "${LARASHOP_COMMIT:?Specify the full Git SHA}" ]]
[[ "$LARASHOP_COMMIT" =~ ^[a-f0-9]{40}$ ]]
(cd "$release" && sha256sum --check --status SHA256SUMS)
[[ "$(cat "$release/COMMIT")" == "$LARASHOP_COMMIT" ]]

resource_guard() {
    local memory disk
    memory=$(awk '/^MemAvailable:/ { print $2 }' /proc/meminfo)
    disk=$(df -Pk / | awk 'NR == 2 { print $4 }')
    printf 'Available: RAM=%s KiB disk=%s KiB\n' "$memory" "$disk"
    (( memory >= 307200 && disk >= 3145728 ))
}

# Compare the running project's routes and mounts without printing interpolated credentials.
python3 "$script_dir/check-release.py" "$release/app/docker-compose.yml" "$site"
resource_guard
curl -fsS --max-time 10 "$site/up" -o /dev/null
bash "$script_dir/backup.sh" | tee "$release/deploy-backup.log"
backup=$(sed -n 's/^BACKUP_VERIFIED=//p' "$release/deploy-backup.log")
[[ "$backup" == /srv/larashop/backups/* && -s "$backup/VERIFIED" ]]
old_image=$(cat "$backup/previous-image")
rollback_tag=larashop:rollback-$(basename "$backup" | tr '[:upper:]' '[:lower:]')
docker tag "$old_image" "$rollback_tag"
printf 'Rollback image: %s\n' "$rollback_tag"

tar -tzf "$release/source.tar.gz" | sed '/\/$/d' > "$release/release-files"
declare -a previous_files=()
while IFS= read -r name; do
    if [[ "$name" == /* || "$name" == ../* || "$name" == */../* || "$name" == .env.docker ]]; then
        printf 'Unsafe release path: %s\n' "$name" >&2
        exit 1
    fi
    if [[ -f "$name" ]]; then
        previous_files+=("$name")
    fi
done < "$release/release-files"
tar -czf "$backup/previous-source.tar.gz" -- "${previous_files[@]}"
tar -tzf "$backup/previous-source.tar.gz" >/dev/null
(cd "$backup" && sha256sum previous-source.tar.gz >>SHA256SUMS && sha256sum --check --status SHA256SUMS)

rollback() {
    local result=$?
    trap - ERR
    printf 'Deployment failed, restoring source, Compose and previous image.\n' >&2
    tar -xzf "$backup/previous-source.tar.gz"
    cp "$backup/docker-compose.yml" docker-compose.yml
    docker tag "$old_image" larashop:latest
    if "${compose[@]}" up -d --no-deps --no-build --pull never --wait --wait-timeout 120 app scheduler \
        && curl -fsS --max-time 10 "$site/up" -o /dev/null; then
        printf 'ROLLBACK_HEALTHY image=%s\n' "$rollback_tag"
    else
        printf 'STOP: automatic rollback could not restore /up\n' >&2
    fi
    exit "$result"
}

resource_guard
trap rollback ERR
tar -xzf "$release/source.tar.gz"
"${compose[@]}" config --quiet
docker tag "$candidate" larashop:latest
"${compose[@]}" up -d --no-deps --no-build --pull never --wait --wait-timeout 120 app scheduler
curl -fsS --max-time 10 "$site/up" -o /dev/null
"${compose[@]}" exec -T app php artisan migrate:status --no-ansi
[[ "$("${compose[@]}" ps -q db)" == "$db_id" ]]
"${compose[@]}" ps
resource_guard
trap - ERR
printf 'DEPLOY_HEALTHY image=%s backup=%s\n' "$candidate" "$backup"
