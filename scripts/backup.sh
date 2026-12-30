#!/usr/bin/env bash
set -euo pipefail
umask 077

app_dir=/srv/larashop/app
backup_root=/srv/larashop/backups
cd "$app_dir"
compose=(docker compose --project-name larashop --env-file .env.docker)

resource_guard() {
    local available disk
    available=$(awk '/^MemAvailable:/ { print $2 }' /proc/meminfo)
    disk=$(df -Pk / | awk 'NR == 2 { print $4 }')
    printf 'Available: RAM=%s KiB disk=%s KiB\n' "$available" "$disk"
    if (( available < 307200 || disk < 3145728 )); then
        printf 'STOP: VPS below the agreed resource threshold\n' >&2
        return 1
    fi
}

resource_guard
install -d -m 0700 "$backup_root"
backup=$(mktemp -d "$backup_root/$(date +%Y%m%d-%H%M%S).XXXXXXXX")
printf 'Backup: %s\n' "$backup"
cp .env.docker "$backup/.env.docker"
cp docker-compose.yml "$backup/docker-compose.yml"
docker inspect --format '{{.Image}}' larashop-app-1 > "$backup/previous-image"

count_sql="SELECT 'tables',COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() UNION ALL SELECT 'users',COUNT(*) FROM users UNION ALL SELECT 'products',COUNT(*) FROM products UNION ALL SELECT 'orders',COUNT(*) FROM orders UNION ALL SELECT 'payments',COUNT(*) FROM payments UNION ALL SELECT 'product_images',COUNT(*) FROM product_images;"
live_counts() {
    "${compose[@]}" exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -NB larashop -e "$1"' sh "$count_sql"
}

live_counts > "$backup/counts-before.tsv"
"${compose[@]}" exec -T db sh -c '
    MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb-dump -uroot --single-transaction --quick --skip-lock-tables --hex-blob larashop
' | gzip -1 > "$backup/database.sql.gz"
"${compose[@]}" exec -T app tar -C /var/www/html/public/content-media -czf - . > "$backup/media.tar.gz"
"${compose[@]}" exec -T app tar -C /var/www/html/storage -czf - \
    --exclude='./framework/cache' --exclude='./framework/views' --exclude='./framework/sessions' --exclude='./logs' . > "$backup/storage-data.tar.gz"
live_counts > "$backup/counts-after.tsv"
cmp -s "$backup/counts-before.tsv" "$backup/counts-after.tsv"
gzip -t "$backup/database.sql.gz"
tar -tzf "$backup/media.tar.gz" > /dev/null
tar -tzf "$backup/storage-data.tar.gz" > /dev/null
resource_guard

verify_name="larashop-backup-verify-$(basename "$backup" | tr '[:upper:]' '[:lower:]')"
db_image=$(docker inspect --format '{{.Image}}' larashop-db-1)
docker run --pull never --rm -d --name "$verify_name" --network none \
    --memory 448m --cpus 0.5 --tmpfs /var/lib/mysql:rw,nosuid,nodev,size=320m \
    -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=larashop \
    "$db_image" --skip-networking --innodb-buffer-pool-size=48M --performance-schema=OFF \
    > "$backup/verify-container-id"
trap 'docker stop -t 5 "$verify_name" >/dev/null || true' EXIT

ready=false
for _ in $(seq 1 45); do
    resource_guard > /dev/null
    # Run init with an isolated socket directory. SELECT from the empty target
    # database ensures the init script has actually created it.
    if docker exec "$verify_name" mariadb -uroot -NB larashop -e 'SELECT 1' > /dev/null 2>&1; then
        if docker exec "$verify_name" sh -c 'test "$(cat /proc/1/comm)" = mariadbd'; then
            ready=true
            break
        fi
    fi
    sleep 2
done
if [[ "$ready" != true ]]; then
    printf 'Isolated restore server did not become ready\n' >&2
    exit 1
fi
gzip -dc "$backup/database.sql.gz" | docker exec -i "$verify_name" mariadb -uroot larashop
docker exec "$verify_name" mariadb -uroot -NB larashop -e "$count_sql" > "$backup/counts-restored.tsv"
diff -u "$backup/counts-before.tsv" "$backup/counts-restored.tsv"
resource_guard
(
    cd "$backup"
    sha256sum .env.docker docker-compose.yml previous-image database.sql.gz media.tar.gz storage-data.tar.gz counts-restored.tsv > SHA256SUMS
    sha256sum --check --status SHA256SUMS
    printf 'Verified database restore and tar integrity at %s\n' "$(date -Is)" > VERIFIED
)
printf 'Verified counts (aggregate only)\n'
cat "$backup/counts-restored.tsv"
du -sh "$backup"
printf 'BACKUP_VERIFIED=%s\n' "$backup"
