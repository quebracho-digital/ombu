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
set -euo pipefail

MANIFEST=0
if [ "${1:-}" = --manifest ]; then MANIFEST=1; shift; fi
cd "${1:-.}"
export LC_ALL=C

manifest() {
  {
    git ls-files -z
    for d in vendor web/core web/modules/contrib web/themes/contrib web/profiles/contrib web/libraries; do
      # A package the lock only has as git (no zip) comes with its .git,
      # whose files differ on every clone: they are not code that runs.
      [ -d "$d" ] && find "$d" -name .git -prune -o \( -type f -o -type l \) -print0
    done
    find web -maxdepth 1 \( -type f -o -type l \) -print0
  } | sort -zu | {
    # Symlinks by their target, regular files by their content. A tracked
    # file missing from the tree is listed as such, so it changes the hash.
    while IFS= read -r -d '' f; do
      if [ -L "$f" ]; then printf 'link:%s  %s\n' "$(readlink "$f")" "$f"
      elif [ -f "$f" ]; then printf '%s\0' "$f" >&3
      else printf 'missing  %s\n' "$f"
      fi
    done 3> >(xargs -0 -r sha256sum)
  } | sort -k2
}

if [ "$MANIFEST" = 1 ]; then manifest; else manifest | sha256sum | cut -d' ' -f1; fi
