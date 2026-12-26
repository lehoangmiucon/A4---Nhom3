#!/usr/bin/env bash
# Linux activation, called locally by cPanel Cron. Provision shared state first.
set -Eeuo pipefail
umask 027

fail() { printf '%s\n' "$*" >&2; exit 1; }
[[ $# -eq 7 || $# -eq 8 ]] || fail 'Expected deploy root, release ID, checksum, URL, PHP, dump client, revision and optional public path.'
root=$(realpath -e -- "$1")
release_id=$2
checksum=$3
url=${4%/}
php_bin=$5
dump_bin=$6
revision=$7
web_public=${8:-}
web_public=${web_public%/}
[[ "$root" != / && -f "$root/.helpdesk-deploy-root" ]] || fail 'Dedicated deployment marker missing.'
[[ "$release_id" =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ ]] || fail 'Invalid release ID.'
[[ "$checksum" =~ ^[a-f0-9]{64}$ && "$revision" =~ ^[a-f0-9]{40}$ ]] || fail 'Invalid checksum/revision.'
[[ "$release_id" == "$revision"-* ]] || fail 'Release and revision differ.'
[[ "$url" == https://* ]] || fail 'HTTPS application URL required.'
[[ -f "$root/shared/.env" && -d "$root/shared/storage" ]] || fail 'Shared production environment/storage missing.'
if [[ -n "$web_public" ]]; then
  [[ "$web_public" == /*/public && -d "$web_public" && "$web_public" != "$root/"* ]] || fail 'Invalid existing cPanel public path.'
  if [[ -L "$web_public" ]]; then
    [[ "$(readlink -- "$web_public")" == "$root/current/public" ]] || fail 'Public path has an unexpected symlink target.'
  else
    [[ ! -e "$root/backups/public-before-$release_id" ]] || fail 'Public baseline backup already exists.'
  fi
fi
for tool in flock tar sha256sum curl "$php_bin" "$dump_bin"; do
  command -v "$tool" >/dev/null || fail 'A required server executable is unavailable.'
done
exec 9>"$root/.deploy.lock"
flock -n 9 || fail 'Another deployment owns the server lock.'

archive="$root/incoming/$release_id.tar.gz"
release="$root/releases/$release_id"
[[ -f "$archive" && ! -e "$release" ]] || fail 'Archive missing or release already exists.'
printf '%s  %s\n' "$checksum" "$archive" | sha256sum --check --status || fail 'Archive checksum mismatch.'
mkdir -p -- "$root/releases" "$root/backups"
chmod 700 "$root/backups"
previous=''
if [[ -e "$root/current" || -L "$root/current" ]]; then
  [[ -L "$root/current" ]] || fail 'current must be a symlink; existing hosting layout was not migrated.'
  previous=$(realpath -e -- "$root/current")
  [[ "$previous" == "$root/releases/"* ]] || fail 'Previous release is outside this application.'
fi
[[ ! -e "$root/shared/storage/framework/down" && ! -e "$root/shared/storage/framework/maintenance.php" ]] \
  || fail 'Application is already in maintenance; investigate before deployment.'

maintenance=false
migration_started=false
on_error() {
  trap - ERR
  if [[ "$maintenance" == true && "$migration_started" == false ]]; then
    "$php_bin" "${previous:-$release}/artisan" up --no-interaction >/dev/null 2>&1 || true
  elif [[ "$migration_started" == true ]]; then
    "$php_bin" "$release/artisan" down --retry=60 --no-interaction >/dev/null 2>&1 || true
    printf '%s\n' 'Deployment stopped after migration began. Maintenance retained; inspect schema and backup before recovery. No automatic DB rollback was attempted.' >&2
  fi
  printf '%s\n' 'Deployment failed. Previous release and private SQL backup were retained.' >&2
  exit 1
}
trap on_error ERR

mkdir -- "$release"
# Runtime source contains no secrets. Apache can serve static files as a
# different user than PHP-FPM; only code uses normal 755/644 permissions.
chmod 755 "$release"
(
  umask 022
  tar -xzf "$archive" --directory "$release" --no-same-owner --no-same-permissions
)
[[ -f "$release/artisan" && -f "$release/vendor/autoload.php" && ! -e "$release/.env" && ! -e "$release/storage" ]] \
  || fail 'Invalid runtime archive.'
ln -s -- "$root/shared/.env" "$release/.env"
ln -s -- "$root/shared/storage" "$release/storage"
mkdir -p -- "$release/bootstrap/cache" "$root/shared/storage/app/public" "$root/shared/storage/app/private" \
  "$root/shared/storage/framework/cache/data" "$root/shared/storage/framework/sessions" \
  "$root/shared/storage/framework/views" "$root/shared/storage/logs"
ln -s -- "$root/shared/storage/app/public" "$release/public/storage"

cd -- "$release"
"$php_bin" scripts/deploy/preflight.php "$url"
"$php_bin" artisan package:discover --no-interaction
"$php_bin" artisan config:cache --no-interaction
"$php_bin" artisan view:cache --no-interaction
# Do not cache routes: this project intentionally contains closure routes.
"$php_bin" artisan down --retry=60 --no-interaction
maintenance=true
"$php_bin" scripts/deploy/backup-database.php "$root/backups/$release_id.sql" "$dump_bin"
migration_started=true
"$php_bin" artisan migrate --force --no-interaction

# Switch only complete releases. Neither .env, uploads nor APP_KEY are generated/replaced.
ln -s -- "$release" "$root/.current-$release_id"
mv -Tf -- "$root/.current-$release_id" "$root/current"
if [[ -n "$web_public" && ! -L "$web_public" ]]; then
  # The original .htaccess/.env/storage stay in place. Preserve the old public
  # directory outside web root before linking the first versioned public tree.
  mv -- "$web_public" "$root/backups/public-before-$release_id"
  if ! ln -s -- "$root/current/public" "$web_public"; then
    mv -- "$root/backups/public-before-$release_id" "$web_public" || true
    false
  fi
fi
if [[ -n "$previous" ]]; then
  printf '%s\n' "$previous" > "$root/previous-release"
fi
"$php_bin" artisan queue:restart --no-interaction
"$php_bin" artisan up --no-interaction
curl --fail --silent --show-error --retry 3 --retry-delay 2 --max-time 20 "$url/up" >/dev/null
verified=false
for attempt in {1..30}; do
  actual=$(curl --fail --silent --show-error --max-time 5 "$url/up/deployment?release=$release_id" 2>/dev/null || true)
  if printf '%s' "$actual" | "$php_bin" -r '$json=json_decode(stream_get_contents(STDIN),true); exit(($json["revision"]??null)===$argv[1] && ($json["release"]??null)===$argv[2]?0:1);' "$revision" "$release_id"; then
    verified=true
    break
  fi
  sleep 5
done
[[ "$verified" == true ]]
trap - ERR
printf 'Deployment succeeded: %s\n' "$revision"
