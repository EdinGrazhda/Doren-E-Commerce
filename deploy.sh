#!/bin/bash
#
# Deploys the latest main to the live server. Runs on the server: deploy
#
set -Eeuo pipefail

PROJECT="/home/doregcok"
PHP_BIN="/opt/alt/php84/usr/bin"

# The PHP the website runs on. Unlike PHP_BIN with php-composer.ini, it has GD for images.
SITE_PHP="/usr/local/bin/php"

# Use Node directly. The npm in ~/nodevenv is a hosting wrapper that looks for
# package.json in ~/node instead of this project, which makes "npm ci" fail.
NODE_BIN="/opt/alt/alt-nodejs20/root/usr/bin"

STEP="starting"
trap 'echo; echo "=== DEPLOY FAILED while: $STEP ==="' ERR

step() {
    STEP="$1"
    echo
    echo "=== $STEP ==="
}

# Everything lives in main() so bash reads the whole file before "git pull" can replace it.
main() {
    cd "$PROJECT"

    export TMPDIR="$PROJECT/tmp"
    export PHPRC="$PROJECT/php-composer.ini"
    export PATH="$NODE_BIN:$PHP_BIN:$PATH"
    export RAYON_NUM_THREADS=1
    export UV_THREADPOOL_SIZE=1
    export NODE_OPTIONS="--max-old-space-size=512"
    unset CL_APP_ROOT CL_VIRTUAL_ENV NODE_PATH

    step "Pulling latest code"
    git pull --ff-only origin main

    step "Installing Composer dependencies"
    php -c "$PHPRC" composer.phar install --no-dev --optimize-autoloader --no-interaction

    # The routes saved by the last deploy would hide new ones from the build.
    step "Clearing old caches"
    php artisan optimize:clear

    # Before the build, so the new code does not wait minutes for its columns.
    step "Running migrations"
    php artisan migrate --force

    step "Installing frontend dependencies"
    local lock_stamp="node_modules/.deploy-lock"
    local lock_hash
    lock_hash="$(node -v) $(sha256sum package-lock.json)"
    if [[ -f "$lock_stamp" && "$(cat "$lock_stamp")" == "$lock_hash" ]]; then
        echo "Unchanged since the last deploy, skipping."
    else
        npm ci --include=dev
        echo "$lock_hash" > "$lock_stamp"
    fi

    step "Building frontend"
    npm run build

    # The site is served from public_html, so nothing changes for visitors until
    # here. Assets go first: the new manifest must never point at missing files.
    step "Publishing to public_html"
    mkdir -p public_html/build/assets
    rsync -a public/build/assets/ public_html/build/assets/
    rsync -a --exclude='.well-known' --exclude='cgi-bin' public/ public_html/

    step "Creating missing image thumbnails"
    env -u PHPRC "$SITE_PHP" artisan images:thumbnails

    # Config and routes are cached for speed, so .env changes need a new deploy.
    step "Refreshing caches"
    php artisan optimize:clear
    php artisan optimize

    echo
    echo "=== Deploy completed: $(git log -1 --format='%h %s') ==="
}

main "$@"
exit
