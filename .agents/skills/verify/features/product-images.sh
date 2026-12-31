#!/usr/bin/env bash
# The product-images.md journey: the ShopWired fake's product image calls, against a throwaway Postgres.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
REPO="$(cd "$HERE/../../../.." && pwd -P)"
DB_PASSWORD=product-images
PRODUCT=1
LISTED_SECONDS=4

if [ "$#" -ne 0 ]; then
    echo 'Usage (no arguments): .agents/skills/verify/features/product-images.sh' >&2
    exit 64
fi
for tool in php curl jq docker; do
    command -v "$tool" >/dev/null 2>&1 || { echo "product-images: needs $tool" >&2; exit 75; }
done
docker info >/dev/null 2>&1 || { echo 'product-images: docker daemon not reachable' >&2; exit 75; }

OUT="$(mktemp -d)"
CONTAINER="alz-product-images-$$"
FAKE_PID=''
clean_up() {
    [ -z "$FAKE_PID" ] || kill "$FAKE_PID" 2>/dev/null || true
    docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
    rm -rf "$OUT"
}
trap clean_up EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

wait_for() {
    local name="$1" tries=0
    shift
    until "$@" >/dev/null 2>&1; do
        tries=$((tries + 1))
        [ "$tries" -lt 60 ] || { echo "product-images: $name did not start" >&2; exit 75; }
        sleep 1
    done
}

PG_VERSION="$(sed -n 's/^SUPABASE_POSTGRES_VERSION=//p' "$REPO/database/baseline/versions.env")"
docker run -d --rm --name "$CONTAINER" -e "POSTGRES_PASSWORD=$DB_PASSWORD" -p 127.0.0.1::5432 "supabase/postgres:$PG_VERSION" >/dev/null
# intentional: over TCP, because the image's set-up server listens on the socket alone and stops when it is done.
wait_for Postgres docker exec "$CONTAINER" pg_isready -U postgres -h localhost
docker exec -i -e "PGPASSWORD=$DB_PASSWORD" "$CONTAINER" psql -q -v ON_ERROR_STOP=1 -U postgres -h localhost postgres >/dev/null <<SQL
create schema shopwired;
create table shopwired.products (external_id integer, title text, images jsonb);
create table shopwired.product_variations (external_id integer, product_external_id integer, image_index integer);
insert into shopwired.products values ($PRODUCT, 'Probe', '[
    {"id": 11, "url": "https://cdn.example.test/11.jpg", "description": "Front", "sort_order": 0},
    {"id": 12, "url": "https://cdn.example.test/12.jpg", "description": "Side", "sort_order": 1},
    {"id": 13, "url": "https://cdn.example.test/13.jpg", "description": null, "sort_order": 2}
]');
SQL

DB_ADDRESS="$(docker port "$CONTAINER" 5432/tcp | head -1)"
FAKE_PORT="$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo explode(":", stream_socket_get_name($s, false))[1];')"
DB_HOST=127.0.0.1 DB_PORT="${DB_ADDRESS##*:}" DB_PASSWORD="$DB_PASSWORD" FAKE_LOG="$OUT/requests.log" \
    IMAGE_STORE="$OUT/images.json" DELETED_IMAGE_LISTED_SECONDS="$LISTED_SECONDS" \
    php -S "127.0.0.1:$FAKE_PORT" "$HERE/../shopwired-fake/fake.php" >"$OUT/fake.log" 2>&1 &
FAKE_PID=$!
wait_for 'the fake' curl -sf --noproxy '*' "http://127.0.0.1:$FAKE_PORT/health"

FAILED=0
check() {
    if [ "$2" = "$3" ]; then
        echo "ok $1"
    else
        echo "FAIL $1: wanted $2, got $3"
        FAILED=1
    fi
}

# Prints the body, then the status on a line of its own.
call() {
    curl -s --noproxy '*' -X "$1" -H 'Content-Type: application/json' -w '\n%{http_code}\n' ${3:+--data "$3"} "http://127.0.0.1:$FAKE_PORT/v1/products/$PRODUCT$2"
}
status() { printf '%s\n' "$1" | tail -1; }
body() { printf '%s\n' "$1" | sed '$d' | jq -c "$2"; }
listed() { body "$(call GET /images)" 'map([.id, .sortOrder])'; }

check 'list: the seeded images' '[[11,0],[12,1],[13,2]]' "$(listed)"

added="$(call POST /images '{"image": "https://storage.example.test/new.jpg", "sortOrder": 0}')"
NEW="$(body "$added" .id)"
check 'add: answers 201 with the new image' "201 [\"id\",\"url\",\"description\",\"sortOrder\"]" "$(status "$added") $(body "$added" 'keys_unsorted')"
check 'add: puts the image last whatever sortOrder it is sent' "[[11,0],[12,1],[13,2],[$NEW,3]]" "$(listed)"
check 'add: the product shows it too' "[11,12,13,$NEW]" "$(body "$(call GET '')" '.images | map(.id)')"
check 'add: refuses a call without an image' 422 "$(status "$(call POST /images '{}')")"

deleted="$(call DELETE /images/12)"
check 'delete: answers 204' 204 "$(status "$deleted")"
check 'delete: the image is still listed' "[[11,0],[12,1],[13,2],[$NEW,3]]" "$(listed)"
check 'delete: a second one answers 404' 404 "$(status "$(call DELETE /images/12)")"

updated="$(call PUT "/images/$NEW" '{"image": "https://storage.example.test/other.jpg", "sortOrder": 1, "description": "Side"}')"
check 'update: sets the alt text and position and ignores a new image' "200 [\"Side\",1,$(body "$added" .url)]" "$(status "$updated") $(body "$updated" '[.description, .sortOrder, .url]')"
check 'update: an image the product does not have answers 404' 404 "$(status "$(call PUT /images/999 '{"sortOrder": 1}')")"

sleep "$((LISTED_SECONDS + 1))"
check 'replace: the new image ends in the place of the deleted one' "[[11,0],[$NEW,1],[13,2]]" "$(listed)"

exit "$FAILED"
