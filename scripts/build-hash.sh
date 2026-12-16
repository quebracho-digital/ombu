#!/usr/bin/env bash
# Prints the hash of the code a checkout of Ombú runs: the files git tracks
# plus what `composer install` puts next to them (vendor, core, contrib, the
# scaffold files at the top of web/). Settings, uploaded files and anything
# untracked stay out, so production and a fresh clone give the same hash.
#
#   scripts/build-hash.sh [DIR]              the hash alone
#   scripts/build-hash.sh --manifest [DIR]   one "sha256  path" line per file
#
# The hash is the sha256 of the manifest. Prod publishes it at /build.json
# (deploy-ser5.sh) and scripts/verify-build.sh rebuilds it from GitHub.
# Only content and paths count: owners, modes and times do not.
# Any file that cannot be read stops the script: a hash over fewer files
# than exist would attest less than it claims.
set -euo pipefail

MANIFEST=0
if [ "${1:-}" = --manifest ]; then MANIFEST=1; shift; fi
cd "${1:-.}"
export LC_ALL=C
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

# 1. Every path, once, NUL-separated.
{
  git ls-files -z
  for d in vendor web/core web/modules/contrib web/themes/contrib web/profiles/contrib web/libraries; do
    # A package the lock only has as git (no zip) comes with its .git,
    # whose files differ on every clone: they are not code that runs.
    if [ -d "$d" ]; then find "$d" -name .git -prune -o \( -type f -o -type l \) -print0; fi
  done
  find web -maxdepth 1 \( -type f -o -type l \) -print0
} | sort -zu > "$TMP/paths"

# Composer files whose package order varies (see 2b): hashed sorted.
CANON="vendor/composer/installed.json vendor/composer/autoload_files.php vendor/composer/autoload_static.php vendor/composer/include_paths.php"

# 2. Split them, in one pass: symlinks by target, files to hash, missing.
: > "$TMP/files"
: > "$TMP/lines"
while IFS= read -r -d '' f; do
  if [ -L "$f" ]; then printf 'link:%s  %s\n' "$(readlink "$f")" "$f" >> "$TMP/lines"
  elif [[ " $CANON " == *" $f "* ]]; then continue
  elif [ -f "$f" ]; then printf '%s\0' "$f" >> "$TMP/files"
  else printf 'missing  %s\n' "$f" >> "$TMP/lines"
  fi
done < "$TMP/paths"

# 2b. Four files Composer generates list the packages in the order they
#     were installed, which on a checkout updated deploy after deploy is not
#     a fresh install's. Their lines (installed.json: its packages, the
#     fields that decide the code, keys sorted) are sorted before hashing: the content counts, the order does
#     not. The order these files give PHP is the one thing not attested.
for f in $CANON; do
  [ -f "$f" ] || continue
  if [ "${f##*.}" = json ]; then
    # Only what decides which code loads: the registry's descriptive
    # fields (keywords, security coverage) change after an install.
    h=$(jq -cS '(.packages // .)[] | {name, version, type, autoload, bin,
        "include-path", "install-path", "installation-source",
        source: .source.reference, dist: .dist.reference}' "$f" \
      | sort | sha256sum | cut -d' ' -f1)
  else
    h=$(sort "$f" | sha256sum | cut -d' ' -f1)
  fi
  printf 'sorted:%s  %s\n' "$h" "$f" >> "$TMP/lines"
done

# 3. Hash the files afterwards, so no two writers share the output; xargs
#    exits non-zero when sha256sum cannot read one, and set -e stops here.
xargs -0 -r sha256sum < "$TMP/files" >> "$TMP/lines"

sort -k2 "$TMP/lines" > "$TMP/manifest"
if [ "$MANIFEST" = 1 ]; then cat "$TMP/manifest"; else sha256sum < "$TMP/manifest" | cut -d' ' -f1; fi
