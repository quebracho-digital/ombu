#!/usr/bin/env bash
# Checks that production runs the code of a public commit, from outside and
# without trusting us beyond what /build.json says:
#
#   1. reads the commit and the hash production publishes at /build.json;
#   2. clones github.com/quebracho-digital/ombu at that commit;
#   3. builds deploy/Dockerfile of that commit, the image prod runs, and in it
#      runs `composer install --no-dev`, as scripts/deploy-ser5.sh does;
#   4. hashes the result with scripts/build-hash.sh and compares.
#
#   scripts/verify-build.sh [URL]            default https://ombu.quebracho.digital
#   scripts/verify-build.sh --commit SHA     only rebuild and print the hash
#
# Needs git, curl, jq and docker. Leaves the clone in a temporary directory
# and prints its path, to diff manifests (build-hash.sh --manifest) by hand.
#
# What a match proves: the files production reports match a public commit
# plus its composer.lock. It still rests on production reporting honestly;
# it is the first step of an attestation, not the whole of one.
set -euo pipefail

REPO=${OMBU_REPO:-https://github.com/quebracho-digital/ombu.git}
URL=https://ombu.quebracho.digital
COMMIT= WANT=
if [ "${1:-}" = --commit ]; then COMMIT=${2:?commit}; else URL=${1:-$URL}; fi

if [ -z "$COMMIT" ]; then
  BUILD=$(curl -fsS "$URL/build.json")
  echo "$BUILD" | jq .
  COMMIT=$(echo "$BUILD" | jq -r .commit)
  WANT=$(echo "$BUILD" | jq -r .hash)
fi

TMP=$(mktemp -d)
echo "== clone $COMMIT into $TMP/ombu"
git clone -q "$REPO" "$TMP/ombu"
git -C "$TMP/ombu" -c advice.detachedHead=false checkout -q "$COMMIT"

TAG=ombu-verify:${COMMIT:0:12}
echo "== build deploy/Dockerfile as $TAG"
docker build -q -t "$TAG" "$TMP/ombu/deploy" >/dev/null

# A dist download that fails makes composer clone the package instead, with
# the files .gitattributes leaves out of the zip: another hash. Those
# packages are removed and installed again, up to three times. A package
# the lock has only as git (dist null, e.g. a dev branch from drupal.org)
# is always cloned, in prod too: that one is fine (build-hash.sh skips .git).
for attempt in 1 2 3; do
  echo "== composer install --no-dev (attempt $attempt)"
  docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer \
    -v "$TMP/ombu:/var/www/html" "$TAG" \
    composer install --no-dev --no-interaction --no-progress -q
  SRC=$(jq -r '(.packages // .)[] | select(."installation-source" == "source" and .dist != null)
    | "vendor/composer/" + ."install-path"' "$TMP/ombu/vendor/composer/installed.json")
  [ -z "$SRC" ] && break
  echo "Installed from git though the lock has a zip (failed downloads): $(echo "$SRC" | wc -l)" >&2
  if [ "$attempt" = 3 ]; then echo "$SRC" >&2; exit 2; fi
  (cd "$TMP/ombu" && echo "$SRC" | xargs rm -rf)
done

GOT=$("$(dirname "$0")/build-hash.sh" "$TMP/ombu")
echo "commit  $COMMIT"
echo "rebuilt $GOT"
[ -z "$WANT" ] && exit 0
echo "prod    $WANT"
if [ "$GOT" = "$WANT" ]; then echo "MATCH"; else echo "MISMATCH (clone kept in $TMP/ombu)" >&2; exit 1; fi
