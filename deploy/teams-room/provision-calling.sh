#!/usr/bin/env bash
set -euo pipefail
lock="${1:?Provide the independently reviewed package-lock.json}"
stage="${2:?Provide the empty staging directory}"
test -f "$lock"
test "$(node -p 'process.versions.node.split(".")[0]')" = 22
mkdir -p "$stage"
if [ -n "$(ls -A "$stage")" ]; then echo "Stage must be empty" >&2; exit 1; fi
here="$(cd "$(dirname "$0")" && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
for file in package.json index.html room.css main.mjs room-controller.mjs calling-adapter.mjs; do cp "$here/$file" "$tmp/"; done
cp "$lock" "$tmp/package-lock.json"
(cd "$tmp" && npm ci --ignore-scripts --no-audit --no-fund && npm run build)
test -f "$tmp/dist/index.html"
cp -R "$tmp/dist/." "$stage/"
cp "$here/.htaccess" "$stage/.htaccess"
echo "Static Teams staging output ready for separate provider and media acceptance; not deployed."
