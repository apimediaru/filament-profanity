#!/usr/bin/env bash
set -euo pipefail

composer workbench:build
setsid composer workbench:serve &
server=$!
trap 'kill -- -"$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true' EXIT

base=http://127.0.0.1:8000/admin/profanity-rules
list=$(curl --fail --silent --show-error --retry 10 --retry-connrefused --retry-delay 1 --max-time 10 "$base")
form=$(curl --fail --silent --show-error --max-time 10 "$base/create")
[[ "$list" == *ListRules* ]]
[[ "$form" == *CreateRule* ]]
