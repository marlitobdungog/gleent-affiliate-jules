#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

compose() (
    unset APP_KEY
    files=(-f docker-compose.yml -f docker-compose.test.yml)
    if [[ -n "${CODEX_PROXY_CERT:-}" && -r "$CODEX_PROXY_CERT" ]]; then
        files+=(-f docker-compose.test-proxy.yml)
    fi
    docker compose --project-name gleent-affiliate-qa --env-file .env.qa \
        "${files[@]}" "$@"
)

case "${1:-}" in
    start)
        if [[ ! -f .env.qa ]]; then
            (umask 077; set -o noclobber; printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)" > .env.qa)
        fi
        compose up -d --build --wait
        ;;
    reset)
        compose exec -T --user www-data backend php artisan migrate:fresh \
            --seed --seeder=QaSeeder --force --no-interaction
        ;;
    test)
        shift
        compose exec -T --user www-data -e APP_ENV=testing -e DB_DATABASE=gleent_affiliate_test \
            -e APP_URL=http://localhost -e FRONTEND_URL=http://localhost:8089 \
            -e AFFILIATE_SHORT_LINK_BASE_URL=http://localhost -e SESSION_DRIVER=array \
            -e DB_URL= backend php artisan test "$@"
        ;;
    stop)
        compose down
        ;;
    *)
        printf 'Usage: bash scripts/test-environment.sh {start|reset|test [arguments]|stop}\n' >&2
        exit 2
        ;;
esac
