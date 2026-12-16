#!/usr/bin/env bash
# Deploys Ombú to SER5 the one way Leo allows: a commit that is already on
# GitHub, brought with `git pull`. Nothing is copied by scp, rsync or docker cp.
#
# Run only after Leo says "deploya":  scripts/deploy-ser5.sh
#
# Order (Leo, 2026-11-25): commit - push - ssh - backup - cex - git pull -
# composer install - updb/cim - cr. Any problem stops it and Claude tells Leo
# before anything else is touched. Maintenance mode is set only right before
# the pull: the code is mounted in the container, so the pull is what puts new
# code in front of visitors while the database is still the old one.
set -euo pipefail

HOST=${SER5_HOST:-quebracho@192.168.1.66}
SRC=/data/docker/ombu/src/ombu
STAMP=$(date +%Y%m%d-%H%M)
say() { printf '\n== %s\n' "$*"; }
remote() { ssh "$HOST" "cd $SRC/deploy && $*"; }
drush() { remote "docker compose exec -T web drush $*"; }

say "1. Local: the commit to deploy is committed and on GitHub"
cd "$(dirname "$0")/.."
git fetch -q origin main
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "Uncommitted changes in tracked files: commit first." >&2; exit 1
fi
if [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]; then
  echo "HEAD is not origin/main: push (with Leo's OK) or pull first." >&2; exit 1
fi
NEW=$(git rev-parse --short HEAD)

say "1b. Local: composer audit of the lock being deployed"
# A deploy with an open security advisory stops here (2026-12-13: two
# deploys went out with nine, because the warning was not read).
if ! ddev exec composer audit --locked; then
  echo "composer audit found advisories (or could not run): update first." >&2; exit 1
fi

say "2. SER5: the checkout is clean, and what will come"
remote "git fetch -q origin main"
DIRTY=$(remote "git status --porcelain --untracked-files=no")
if [ -n "$DIRTY" ]; then
  echo "SER5 has local changes in tracked files; git pull could conflict:" >&2
  echo "$DIRTY" >&2; exit 2
fi
OLD=$(remote "git rev-parse --short HEAD")
echo "SER5 $OLD -> $NEW"
remote "git log --oneline HEAD..origin/main" | head -40
if ! remote "git merge-base --is-ancestor HEAD origin/main"; then
  echo "SER5 is not an ancestor of origin/main (diverged): no fast-forward." >&2; exit 2
fi

say "3. Backup: database and files"
remote "mkdir -p /data/docker/ombu/backups && docker compose exec -T db sh -c 'mariadb-dump -u\$MARIADB_USER -p\$MARIADB_PASSWORD \$MARIADB_DATABASE' | gzip > /data/docker/ombu/pre-$NEW-$STAMP.sql.gz && gzip -t /data/docker/ombu/pre-$NEW-$STAMP.sql.gz && tar -czf /data/docker/ombu/pre-$NEW-$STAMP-files.tgz -C $SRC web/sites/default/files"
remote "ls -lh /data/docker/ombu/pre-$NEW-$STAMP*"

say "4. Config on SER5 against config/sync (drift) before pulling"
drush "config:export --destination=/tmp/prod-cex-$STAMP -y" | tail -3
remote "docker compose exec -T web diff -rq /tmp/prod-cex-$STAMP ../config/sync | head -30 || true"
remote "docker compose exec -T web rm -rf /tmp/prod-cex-$STAMP"

say "5. Maintenance, then git pull --ff-only"
drush "state:set system.maintenance_mode 1 -y"
if ! remote "git pull --ff-only"; then
  drush "state:set system.maintenance_mode 0 -y" || true
  echo "The pull failed before changing anything: maintenance is off again." >&2; exit 2
fi
echo "Pulled: from here a failure leaves the site in maintenance mode."

# Paths from the top of the repository: remote() runs inside deploy/, where
# a plain deploy/*.conf named deploy/deploy/*.conf and never matched, so the
# container was not rebuilt when its Apache config changed. REBUILD=1 forces
# it (a deploy whose config change an earlier run missed). It runs before
# composer install: the image brings Composer, and the vendor/composer files
# it writes are in the build hash (2026-12-16: 2.8.12 wrote them, then the
# image moved to 2.11.4, and /build.json did not match a rebuild).
if [ "${REBUILD:-0}" = 1 ] || [ -n "$(remote "git diff --name-only $OLD HEAD -- ':(top)Dockerfile' ':(top)deploy/Dockerfile' ':(top,glob)deploy/*.conf' ':(top)deploy/compose.yaml'")" ]; then
  say "5b. The image or compose changed: rebuild the web container"
  remote "docker compose build --pull web && docker compose up -d --no-deps web"
  REBUILT=1
fi

say "6. composer install (checks the git packages really moved)"
remote "docker compose exec -T -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' web composer install --no-dev --no-interaction"

# A package once installed from git stays a git checkout when it moves to a
# tagged release; its files differ from the zip's and so does the build
# hash (scripts/source-installed.php). Those are removed and installed
# again from their zip.
SRC_PATHS=$(remote "docker compose exec -T web php scripts/source-installed.php")
if [ -n "$SRC_PATHS" ]; then
  say "6a. Reinstall from their zip: $(echo $SRC_PATHS)"
  remote "docker compose exec -T web rm -rf $(echo $SRC_PATHS)"
  remote "docker compose exec -T -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' web composer install --no-dev --no-interaction"
fi

# A new image can bring another Composer. composer install leaves the bin
# proxies (vendor/bin/*) as the old Composer wrote them, and they are in the
# build hash: the packages that have binaries are reinstalled, from cache.
if [ "${REBUILT:-0}" = 1 ]; then
  BIN_PKGS=$(remote "docker compose exec -T web php -r '\$j=json_decode(file_get_contents(\"vendor/composer/installed.json\"),true); foreach(\$j[\"packages\"] as \$p) if(!empty(\$p[\"bin\"])) echo \$p[\"name\"],\" \";'")
  say "6c. New image: reinstall the packages with binaries: $BIN_PKGS"
  remote "docker compose exec -T -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' web composer reinstall --no-interaction $BIN_PKGS"
fi

say "7. drush deploy = updb, cim, cr, deploy hooks"
drush "deploy -y"
drush "state:set system.maintenance_mode 0 -y"
drush "cr"

say "7b. Publish the commit and the hash of the code (/build.json)"
# After maintenance is off: the hash is not needed to serve the site, and a
# failure here must not leave it in maintenance. Hashed on SER5 itself,
# after composer install, so vendor counts; scripts/verify-build.sh
# rebuilds the same commit from GitHub and compares.
FULL=$(git rev-parse HEAD)
if BUILD_HASH=$(remote "../scripts/build-hash.sh .."); then
  echo "$BUILD_HASH"
  printf '{"commit":"%s","hash":"%s","deployed":"%s"}' "$FULL" "$BUILD_HASH" "$(date -u +%FT%TZ)" \
    | ssh "$HOST" "cd $SRC/deploy && docker compose exec -T web drush state:set ombu.build - --input-format=json" \
    || echo "WARNING: could not store the build in state; /build.json is stale." >&2
else
  echo "WARNING: build-hash.sh failed on SER5; /build.json is stale." >&2
fi

say "8. Checks"
HOST_URL=${OMBU_URL:-https://ombu.quebracho.digital}
for p in "" market.json llms.txt; do
  printf '%-14s ' "/$p"; curl -s -o /dev/null -w '%{http_code}\n' "$HOST_URL/$p"
done
printf '%-14s ' "install.php"; curl -s -o /dev/null -w '%{http_code} (403 expected)\n' "$HOST_URL/core/install.php"
drush "updbst" | tail -2
PUBLISHED=$(curl -fsS "$HOST_URL/build.json" | jq -r .commit || true)
[ "$PUBLISHED" = "$FULL" ] && echo "/build.json says $PUBLISHED" \
  || echo "WARNING: /build.json says '$PUBLISHED', not $FULL" >&2
echo "Deployed $NEW. Seeds, the live purchase and the blog post are separate steps."
