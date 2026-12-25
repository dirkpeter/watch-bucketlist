#!/usr/bin/env bash
# Runs php tests/run.php including the database tests, against a throwaway
# MySQL 8.4 container (the server's version). The container keeps running
# between calls for speed; `tools/test-db.sh --stop` removes it.
#
#   tools/test-db.sh            all tests
#   tools/test-db.sh validator  only tests whose name contains "validator"
#
# The tests drop all tables of this database: it holds nothing but test data.
set -euo pipefail
cd "$(dirname "$0")/.."

NAME=flimmer-test-mysql
PORT=33062

if [ "${1:-}" = "--stop" ]; then
  docker rm -f "$NAME" >/dev/null 2>&1 && echo "Stopped $NAME." || echo "$NAME was not running."
  exit 0
fi

docker info >/dev/null 2>&1 || { echo "Docker is not running. Start Docker Desktop first." >&2; exit 1; }

if [ -z "$(docker ps -q -f name="^${NAME}$")" ]; then
  docker rm -f "$NAME" >/dev/null 2>&1 || true
  echo "Starting MySQL 8.4 container $NAME on port $PORT …"
  docker image inspect mysql:8.4 >/dev/null 2>&1 || docker pull -q mysql:8.4 >/dev/null
  docker run -d --name "$NAME" -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=flimmer_test \
    -p "127.0.0.1:$PORT:3306" mysql:8.4 >/dev/null
fi

# Wait until MySQL accepts connections over TCP (the first start takes ~20 s).
for _ in $(seq 1 60); do
  docker exec "$NAME" mysql -h 127.0.0.1 -uroot -proot -e 'SELECT 1' flimmer_test >/dev/null 2>&1 && break
  sleep 1
done

FLIMMER_TEST_DB_HOST=127.0.0.1 FLIMMER_TEST_DB_PORT=$PORT FLIMMER_TEST_DB_NAME=flimmer_test \
FLIMMER_TEST_DB_USER=root FLIMMER_TEST_DB_PASS=root \
  php tests/run.php "$@"
