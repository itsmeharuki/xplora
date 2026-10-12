#!/usr/bin/env bash
set -euo pipefail
umask 022

domain_path="${1:?Pass the absolute Hostinger domain directory.}"
release_id="${2:?Pass the release identifier.}"
php_bin="${3:-/opt/alt/php84/usr/bin/php}"

[[ "$domain_path" == /* && -d "$domain_path" ]]
[[ "$(basename "$(dirname "$domain_path")")" == domains ]]
[[ "$release_id" =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ ]]
domain_path="$(cd "$domain_path" && pwd -P)"
app_path="$domain_path/xplora"
public_path="$domain_path/public_html"
incoming="$app_path/incoming"
release_path="$app_path/releases/$release_id"
shared_path="$app_path/shared"

if [[ -L "$public_path" || -L "$app_path" ]]; then
    echo 'Use physical public_html and xplora directories for this deployment layout.' >&2
    exit 1
fi

if [[ -e "$app_path/current" && ! -L "$app_path/current" ]]; then
    echo 'xplora/current must be a deployment symlink, not an existing directory.' >&2
    exit 1
fi

if [[ -e "$release_path" ]]; then
    echo 'This release already exists; rerun the GitHub workflow to create a new release.' >&2
    exit 1
fi

cleanup_uploads() {
    rm -f -- "$incoming/$release_id.tar.gz" "$incoming/$release_id.env" "$incoming/$release_id.sh"
}
trap cleanup_uploads EXIT

mkdir -p "$shared_path" "$public_path"

if [[ ! -f "$shared_path/.env" ]]; then
    if [[ -f "$public_path/.env" ]]; then
        install -m 600 "$public_path/.env" "$shared_path/.env"
        if [[ -d "$public_path/storage" && ! -L "$public_path/storage" ]]; then
            mkdir -p "$shared_path/storage"
            cp -an "$public_path/storage/." "$shared_path/storage/"
        fi
        echo 'Using the existing File Manager environment from public_html/.env.'
    elif [[ -f "$incoming/$release_id.env" ]]; then
        install -m 600 "$incoming/$release_id.env" "$shared_path/.env"
    else
        echo 'Set HOSTINGER_ENV from .env.hostinger.example, or create xplora/shared/.env before deploying.' >&2
        exit 1
    fi
fi

chmod 600 "$shared_path/.env"
"$php_bin" -r 'if (PHP_VERSION_ID < 80401 || ! extension_loaded("pdo_mysql")) { fwrite(STDERR, "Select PHP 8.4.1+ with pdo_mysql in Hostinger, including the SSH PHP binary.\n"); exit(1); }'

mkdir -p "$release_path" "$shared_path/storage/app/private" "$shared_path/storage/app/public" \
    "$shared_path/storage/framework/cache/data" "$shared_path/storage/framework/sessions" \
    "$shared_path/storage/framework/views" "$shared_path/storage/logs"
tar -xzf "$incoming/$release_id.tar.gz" -C "$release_path"
ln -s "$shared_path/.env" "$release_path/.env"
ln -s "$shared_path/storage" "$release_path/storage"
chmod -R u+rwX "$release_path/bootstrap/cache" "$shared_path/storage"
cd "$release_path"

"$php_bin" artisan package:discover --no-interaction

if "$php_bin" -r 'require "vendor/autoload.php"; $environment = Dotenv\Dotenv::createArrayBacked(getcwd())->load(); exit(empty($environment["APP_KEY"]) ? 0 : 1);'; then
    "$php_bin" artisan key:generate --force --no-interaction
fi

# Only forward migrations run; imported data and existing users are retained.
"$php_bin" artisan migrate --force --no-interaction
"$php_bin" artisan storage:link --no-interaction
"$php_bin" artisan config:cache --no-interaction
"$php_bin" artisan event:cache --no-interaction
"$php_bin" artisan route:cache --no-interaction
"$php_bin" artisan view:cache --no-interaction

# Publish real files: some Hostinger configurations deny public entry-point symlinks.
# Keep the application and its secrets outside the document root.
backup_path="$shared_path/public-backups/$release_id"
shopt -s dotglob nullglob
for source_path in "$release_path/public/"*; do
    asset_name="$(basename "$source_path")"
    if [[ "$asset_name" == .htaccess ]]; then
        continue
    fi
    target_path="$public_path/$asset_name"
    if [[ -e "$target_path" || -L "$target_path" ]]; then
        mkdir -p "$backup_path"

        if [[ "$asset_name" == storage && -d "$target_path" ]]; then
            cp -an "$target_path/." "$shared_path/storage/app/public/"
        fi

        if [[ "$asset_name" == index.php || ( "$asset_name" == build && -d "$target_path" && ! -L "$target_path" ) ]]; then
            cp -a "$target_path" "$backup_path/$asset_name"
        else
            mv "$target_path" "$backup_path/$asset_name"
        fi
    fi

    if [[ "$asset_name" == storage ]]; then
        ln -s "$shared_path/storage/app/public" "$target_path"
    elif [[ "$asset_name" == index.php ]]; then
        staged_index="$public_path/index.php-$release_id"
        printf '%s\n' '<?php' '' "require __DIR__.'/../xplora/current/public/index.php';" > "$staged_index"
        chmod 644 "$staged_index"
        "$php_bin" -l "$staged_index"
        mv -f "$staged_index" "$target_path"
    elif [[ "$asset_name" == build ]]; then
        mkdir -p "$target_path"
        for build_asset in "$source_path/"*; do
            if [[ "$(basename "$build_asset")" != manifest.json ]]; then
                cp -a "$build_asset" "$target_path/"
            fi
        done
        cp "$source_path/manifest.json" "$target_path/manifest.json-$release_id"
        mv -f "$target_path/manifest.json-$release_id" "$target_path/manifest.json"
        chmod -R u=rwX,go=rX "$target_path"
    else
        cp -a "$source_path" "$target_path"
        chmod -R u=rwX,go=rX "$target_path"
    fi
done

# Recover cached browser assets even when a separate hPanel checkout removed them.
for retained_assets in "$app_path/releases/"*/public/build/assets; do
    if [[ -d "$retained_assets" ]]; then
        mkdir -p "$public_path/build/assets"
        cp -an "$retained_assets/." "$public_path/build/assets/"
    fi
done

# Protect files left by an earlier hPanel Git checkout in public_html.
cat > "$public_path/.htaccess-$release_id" <<'HTACCESS'
DirectoryIndex index.php
<FilesMatch "^(\.|artisan$|composer\.|package(-lock)?\.json$|.*\.(sql|sh|ya?ml)$)">
    Require all denied
</FilesMatch>
<IfModule mod_rewrite.c>
    RewriteRule ^(?:app|bootstrap|config|database|resources|routes|vendor|tests|scripts|public)(?:/|$) - [F,L,NC]
    RewriteRule (^|/)\.(?!well-known(?:/|$)) - [F,L]
</IfModule>
HTACCESS
cat "$release_path/public/.htaccess" >> "$public_path/.htaccess-$release_id"
chmod 644 "$public_path/.htaccess-$release_id"
mv -f "$public_path/.htaccess-$release_id" "$public_path/.htaccess"

# Keep the active code in place until every deployment command succeeds.
ln -s "$release_path" "$app_path/current-$release_id"
mv -Tf "$app_path/current-$release_id" "$app_path/current"

echo "Hostinger deployment complete: $release_id"
