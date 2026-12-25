# Flimmer

A shared watchlist for movies and series (PWA) at https://flimmer.dirk-peter.de:
find titles via TMDB (German and English), see who added what and where it
streams in Germany, tick off what you watched (series per season).
The spec (behaviour, conventions, design brief, operations, work packages)
lives in the [wiki](https://github.com/dirkpeter/watch-bucketlist/wiki).
Stack and building blocks follow [Paul](https://github.com/dirkpeter/paul).

## Stack

- Backend: PHP 8.5 (compatible with 8.4) without a framework, MySQL 8.4 via PDO
- Frontend: TypeScript and SCSS with Preact, built with Vite
- Data: TMDB API v3 (token in `config.php`, never in the browser)
- Hosting: netcup web hosting with Plesk, deployed by GitHub Actions

## Layout

| Path | Deployed to | Content |
| --- | --- | --- |
| `public/` | `httpdocs/` | PHP entry points (`setup.php`, `api/index.php`), `.htaccess` |
| `web/` | `httpdocs/` (built) | Frontend sources; `npm run build` writes `dist/` |
| `app/` | `app/` above the docroot | PHP code (`src/`), migrations, CLI scripts (`bin/`) |
| `tests/` | – | `php tests/run.php`; `test_client.php` is the API test client (fresh database, clock, cookie jar) |
| `tools/` | – | Server check, migration script for the workflow, dev router, test database |

On the server `config.php` sits next to `app/`, outside the docroot. `setup.php`
creates it; deploys never touch it.

PHP files are snake_case, classes PascalCase in the `Flimmer` namespace. Composer
loads them with a classmap: after adding a class, run `composer dump-autoload`.

## Local development

Requirements: PHP 8.4+, Composer, Node 24 (`nvm use`), Docker for the database.

```sh
composer install
npm install
php tests/run.php          # unit tests; DB tests are skipped without a database
tools/test-db.sh           # all tests against MySQL 8.4 in Docker (container flimmer-test-mysql, port 33062)
npm test                   # frontend unit tests (node --test, web/tests/)
```

Run the app against a local database (the test container hosts it too):

```sh
docker exec flimmer-test-mysql mysql -uroot -proot -e 'CREATE DATABASE IF NOT EXISTS flimmer_dev'
export FLIMMER_DB_HOST=127.0.0.1 FLIMMER_DB_PORT=33062 FLIMMER_DB_NAME=flimmer_dev FLIMMER_DB_USER=root FLIMMER_DB_PASS=root
export FLIMMER_TMDB_TOKEN=…   # optional
php app/bin/migrate.php
php -S localhost:8000 -t public tools/dev-router.php &   # PHP and API
npm run dev                                              # frontend; Vite proxies /api to :8000
```

Without a database the API still runs: `/api/health` then reports `not_set_up`.
Database tests drop all tables of `FLIMMER_TEST_DB_NAME`: never point them at real data.

## API

`public/api/index.php` is the front controller for everything below `/api/`.
The code lives in `app/src/`: `Api` checks the request (CSRF via `Sec-Fetch-Site`
and `Origin`, JSON bodies only), routes it and turns every outcome into JSON;
endpoint classes in `app/src/endpoints/` register their routes. Errors use
`{ "error": { "code", "message", "fields" } }`. `Db` runs every query as a
prepared statement.

| Endpoint | Login | Purpose |
| --- | --- | --- |
| `GET /api/health` | no | version, database, schema state, whether a TMDB token is set; checked by the deploy |

## Deploy

Every push to `main` runs `.github/workflows/deploy.yml`: tests on PHP 8.4 and
8.5, frontend build, then an FTP-SSL upload (with deletions in `httpdocs/`,
`app/` and `vendor/`), optional migrations and a smoke test of the live site.
Secrets: `FTP_USER`, `FTP_PASS`; while they are missing the upload is skipped.

First setup on the server, schema changes and the server check: wiki pages
"Deploy und Wartung" and "Server und Hosting".
