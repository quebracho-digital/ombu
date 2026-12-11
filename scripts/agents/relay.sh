#!/usr/bin/env bash
# Relay between Claude Code and jcode through FEEDBACK-jcode.md, without
# spending tokens while nothing happens.
#
#   scripts/agents/relay.sh [tmux-target-of-jcode]
#
# - A new "## Task" heading appended by Claude Code: if a tmux target is
#   given (e.g. "jcode:0.0"), types "seguí el feedback" into jcode's pane.
# - A new "## Answer"/"## Done by jcode" line, or a commit not made by
#   Claude: prints one line on stdout. Claude Code runs this script under its
#   Monitor tool, so each line wakes it to review.
# - Every event also goes to the log, for Leo.
set -u
cd "$(dirname "$0")/../.." || exit 1
f=FEEDBACK-jcode.md
target=${1:-}
log=${RELAY_LOG:-/tmp/ombu-relay.log}
tasks=$(grep -c '^## Task' "$f")
answers=$(grep -cE '^## Answer|^- ' <(sed -n '/^## Done by jcode/,$p' "$f"; grep '^## Answer' "$f"))
head=$(git rev-parse HEAD)
say() { echo "$(date +%H:%M) $*" | tee -a "$log"; }
while sleep 10; do
  t=$(grep -c '^## Task' "$f")
  if [ "$t" -gt "$tasks" ]; then
    tasks=$t
    echo "$(date +%H:%M) new task: $(grep '^## Task' "$f" | tail -1)" >>"$log"
    [ -n "$target" ] && tmux send-keys -t "$target" "seguí el feedback" Enter
  fi
  a=$(grep -cE '^## Answer|^- ' <(sed -n '/^## Done by jcode/,$p' "$f"; grep '^## Answer' "$f"))
  if [ "$a" -gt "$answers" ]; then answers=$a; say "jcode wrote in $f"; fi
  c=$(git rev-parse HEAD)
  if [ "$c" != "$head" ]; then
    head=$c
    git log -1 --format=%B | grep -q 'Claude Opus' || say "jcode commit: $(git log --oneline -1)"
  fi
done
