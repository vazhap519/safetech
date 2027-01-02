#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
project="a06-${GITHUB_RUN_ID:-local}-${GITHUB_RUN_ATTEMPT:-1}-$$"
dc() { docker compose -p "$project" -f compose.yml "$@"; }
cleanup() { dc down --volumes --remove-orphans; }
trap cleanup EXIT
dc build a
dc up -d --wait db
run() { dc run --rm --no-deps "$@"; }
ready() {
  for i in $(seq 1 30); do
    if run b ready; then return 0; fi
    sleep 1
  done
  return 1
}
run a setup
run b ledger
# Kill the actual container process, not merely the compose client.
dc run -d --no-deps --name "$project-holder" a hold
ready
docker kill --signal KILL "$project-holder"
docker rm "$project-holder"
if run b brief; then echo "Unexpected unlocked briefing"; exit 1; fi
sleep 91
run b brief
run a brief
run b clear
# Weekly live lease race: first worker pauses after its existence query.
dc run -d --no-deps --name "$project-slow" a slow-brief weekly
ready
sleep 91
test "$(docker inspect -f '{{.State.Running}}' "$project-slow")" = true
run b brief weekly
run b resume
test "$(timeout 40 docker wait "$project-slow")" = 0
docker rm "$project-slow"
# Daily and weekly repeat calls across both containers.
run a brief & p1=$!
run b brief weekly & p2=$!
wait "$p1"; wait "$p2"
logs=$(mktemp -d)
trap 'rm -rf "$logs"; cleanup' EXIT
pids=()
for i in 1 2 3 4; do
  service=a
  if (( i % 2 == 0 )); then service=b; fi
  run "$service" budget >"$logs/$i" 2>&1 & pids+=("$!")
done
for pid in "${pids[@]}"; do wait "$pid"; done
cat "$logs/"*
test "$(grep -h -c MOCK_SENT "$logs/"* | awk '{s+=$1} END {print s}')" = 1
state=$(run b inspect)
echo "$state"
python3 -c 'import json,sys; assert json.loads(sys.argv[1]) == {"briefings":1,"weekly":1,"reserved":1,"pending":1}' "$state"
echo "A06 PostgreSQL container checks passed"
