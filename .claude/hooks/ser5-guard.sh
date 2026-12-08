#!/usr/bin/env bash
# PreToolUse(Bash): the deploy of Ombú to SER5 is `git pull`, by
# scripts/deploy-ser5.sh. Leo, 2026-11-25: "el deploy se hace con git pull en
# lugar de scp". It blocks only that: writing into Ombú's place on SER5
# (/data/docker/ombu, the ombu-* containers). scp, rsync and the rest stay free
# for any other task.
input=$(cat)
if command -v jq >/dev/null; then
  cmd=$(printf '%s' "$input" | jq -r '.tool_input.command // empty')
else
  cmd=$(printf '%s' "$input" | python3 -c 'import json,sys; print(json.load(sys.stdin).get("tool_input",{}).get("command",""))')
fi
# The break glass is Leo's alone (scripts/ser5-unlock, run with `!`): no
# Claude command may open it, read its file to forge it, or edit this guard.
if printf '%s' "$cmd" | grep -Eq 'ser5-unlock|ser5-guard'; then
  echo "Blocked: only Leo opens SER5's break glass, from the prompt: ! scripts/ser5-unlock <minutes> \"<reason>\"" >&2
  exit 2
fi
case "$cmd" in *scripts/deploy-ser5.sh*) exit 0 ;; esac
# Only what is about SER5 and Ombú's directory or containers.
printf '%s' "$cmd" | grep -Eq 'ser5|192\.168\.1\.66|@quebracho' || exit 0
printf '%s' "$cmd" | grep -Eq '/data/docker/ombu|ombu-(web|db|meilisearch)-1|docker[[:space:]]+compose' || exit 0
# Reading is fine (a redirect to /dev/null writes nothing); these write.
cmd=${cmd//\/dev\/null/}
unlock="${XDG_CONFIG_HOME:-$HOME/.config}/ombu/ser5-unlock"
if [ -f "$unlock" ] && [ "$(cut -d' ' -f1 "$unlock")" -gt "$(date +%s)" ] 2>/dev/null; then
  # Open: let it through, and keep it for the commit that follows.
  printf '%s ALLOWED: %s\n' "$(date -Is)" "$cmd" >> "${unlock}.log"
  exit 0
fi
if printf '%s' "$cmd" | grep -Eq '(^|[[:space:];&|])(scp|rsync|sftp)[[:space:]]|docker[[:space:]]+cp|docker[[:space:]]+compose[[:space:]]+(up|build|restart|down|cp)|tee[[:space:]]|sed[[:space:]]+-i|>>?[[:space:]]*/|git[[:space:]]+(commit|checkout|reset|stash|clean|apply|merge|rebase)|composer[[:space:]]+(require|update|remove)|apache2ctl|drush[^|]*(cim|config:import|updb|updatedb|deploy|config:set|cset|pmu)|(^|[[:space:]])(mv|cp|rm)[[:space:]]'; then
  cat >&2 <<'MSG'
Blocked: Ombú reaches SER5 only by commit, push and scripts/deploy-ser5.sh (git pull), never by copying files in. (scp/rsync to other places are fine.)
EMERGENCY (site down, or Leo asked for a hand change in prod): Claude, do not work around this. Tell Leo, in one line, the command you need and why, and ask him to run:
  ! scripts/ser5-unlock 60 "<reason>"
Then retry the same command. It closes by itself; `! scripts/ser5-unlock off` closes it early. Afterwards, put what changed by hand into a commit (DECISIONS.md, "SER5 break glass").
MSG
  exit 2
fi
exit 0
