#!/usr/bin/env bash
#
# Publish PowerGarage to the powerplayx.com web root.
#
# Usage: ./scripts/publish.sh [--no-bump]
#
# By default the build number is incremented before publishing. Use --no-bump
# for a redeploy that should not create a new version.
#
# The source tree stays in this repository. The published directory contains a
# copy of the application plus small root entry points that include the public
# pages (this server does not run mod_rewrite). Uploaded subscription bills in
# the published storage/ directory are preserved.
#
set -euo pipefail

umask 022

BUMP_BUILD=1
for arg in "$@"; do
    case "$arg" in
        --no-bump) BUMP_BUILD=0 ;;
        -h|--help)
            echo "Usage: ./scripts/publish.sh [--no-bump]"
            exit 0
            ;;
        *)
            echo "Unknown option: $arg" >&2
            exit 1
            ;;
    esac
done

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST="/home/deck/Documents/www/powerplayx.com/PowerGarage"

if [[ ! -d "$SRC/app" || ! -d "$SRC/public" ]]; then
    echo "Run this script from a full PowerGarage checkout." >&2
    exit 1
fi

for tool in rsync install setfacl php; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        echo "Required command not found: $tool" >&2
        exit 1
    fi
done

# Refuse to publish a tree with a PHP syntax error.
php -l "$SRC/config.php" >/dev/null
find "$SRC/app" "$SRC/public" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

if [[ "$BUMP_BUILD" == "1" ]]; then
    php "$SRC/scripts/version.php" --bump
else
    php "$SRC/scripts/version.php" >/dev/null
fi

mkdir -p "$DEST/storage/bills"

# Copy application code. Keep live uploads in $DEST/storage untouched.
rsync -a --delete --checksum \
    --exclude '/storage/' \
    --exclude '/config.example.php' \
    --exclude '/deploy/' \
    --exclude '/scripts/' \
    --exclude '/tests/' \
    --exclude '/.git/' \
    "$SRC/" "$DEST/"

# Install the Apache/PHP configuration and public-URL settings for this target.
# PHP-FPM only applies .user.ini files in the directory of the real script, so
# install it beside both the public root pages and the admin upload page.
install -m 0644 "$SRC/deploy/powerplayx.htaccess" "$DEST/.htaccess"
install -m 0644 "$SRC/deploy/powerplayx.user.ini" "$DEST/.user.ini"
install -m 0644 "$SRC/deploy/powerplayx.user.ini" "$DEST/public/.user.ini"
install -m 0644 "$SRC/deploy/powerplayx.user.ini" "$DEST/public/admin/.user.ini"

# The web server does not have mod_rewrite. Create small entry points in the
# published root that include the matching page under public/. This keeps the
# real PHP files (and their relative require paths) in public/ untouched and
# leaves a self-contained deployment that also survives FTP-style copies.
find "$DEST" -maxdepth 1 -type l -delete
for page in "$DEST"/public/*.php; do
    name="$(basename "$page")"
    if [[ "$name" == "config.php" ]]; then
        echo "Refusing to create a root wrapper named config.php" >&2
        exit 1
    fi
    printf '<?php\nrequire __DIR__ . %s;\n' "'/public/$name'" > "$DEST/$name"
done
mkdir -p "$DEST/admin"
for page in "$DEST"/public/admin/*.php; do
    name="$(basename "$page")"
    printf '<?php\nrequire __DIR__ . %s;\n' "'/../public/admin/$name'" > "$DEST/admin/$name"
done

# The root entry point and browser assets are real files/directories here.
rsync -a --delete --checksum "$SRC/public/assets/" "$DEST/assets/"

# Permissions: Apache/PHP-FPM must be able to read the code and config. The
# config file contains database credentials, so keep it group-only.
find "$DEST" -path "$DEST/storage" -prune -o -type d -exec chmod 0755 {} +
find "$DEST" -path "$DEST/storage" -prune -o -type f -exec chmod 0644 {} +
if [[ -f "$DEST/run.sh" ]]; then chmod 0755 "$DEST/run.sh"; fi
chgrp http "$DEST/config.php"
chmod 0640 "$DEST/config.php"

# PHP-FPM writes uploaded bills as the http user. Clear inherited ACL masks on
# the runtime directory, give the http group write access, and keep setgid so
# new uploads remain in that group.
find "$DEST/storage" -type d -exec setfacl -b {} + 2>/dev/null || true
find "$DEST/storage" -type d -exec chgrp http {} + -exec chmod 2775 {} +

echo "Published to $DEST"
echo "Public URL: https://powerplayx.com/PowerGarage/"
echo "Served locally: http://127.0.0.1/PowerGarage/"
