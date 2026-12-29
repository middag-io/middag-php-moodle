#!/bin/sh
# site.sh <4.5|5.3> [pgsql|mysqli|mariadb]: starts a Moodle with the plugin of the cases, and installs it.
# site.sh <4.5|5.3> [pgsql|mysqli|mariadb] <command>...: runs a command in it, as the user of its web server.
# site.sh <4.5|5.3> [pgsql|mysqli|mariadb] down: takes it away. "pull" only takes the images.
set -eu

case "${1:-}" in
    4.5) export MOODLE_TAG=v4.5.17 PHP=8.3 DOCUMENT_ROOT=/moodle ;;
    5.3) export MOODLE_TAG=v5.3.2 PHP=8.4 DOCUMENT_ROOT=/moodle/public ;;
    *) sed -n '2,4s/^# //p' "$0" >&2; exit 2 ;;
esac
version=$1
shift

case "${1:-}" in
    pgsql|mysqli|mariadb) export DB_TYPE=$1; shift ;;
    *) export DB_TYPE=pgsql ;;
esac
# The versions of engines.yml.
case "$DB_TYPE" in
    pgsql) export DB_IMAGE=public.ecr.aws/docker/library/postgres:17 ;;
    mysqli) export DB_IMAGE=public.ecr.aws/docker/library/mysql:8.4 ;;
    mariadb) export DB_IMAGE=public.ecr.aws/docker/library/mariadb:11.4 ;;
esac

COMPOSE_PROJECT_NAME="${CASES_PROJECT:-moodle-cases}-$(echo "$version" | tr -d .)-${DB_TYPE}"
export COMPOSE_PROJECT_NAME
compose() { docker compose --file "$(dirname "$0")/compose.yaml" ${CASES_COMPOSE:+--file "$CASES_COMPOSE"} "$@"; }

case "${1:-}" in
    '') compose up --detach --build --pull missing && compose exec -T moodle sh tests/Cases/Host/site/install.sh ;;
    pull) compose pull --policy missing --ignore-buildable ;;
    down) compose down --volumes ;;
    *) compose exec -T --user www-data moodle "$@" ;;
esac
