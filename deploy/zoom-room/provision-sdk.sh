#!/usr/bin/env bash
set -euo pipefail
# Stage reviewed, pinned public SDK scripts on a separate static host.
# Usage: bash provision-sdk.sh /absolute/reviewed-6.10.5.sha256 /absolute/empty-stage
manifest="${1:?Provide a reviewed SHA-256 manifest}"
out="${2:?Provide an empty staging directory}"
test -f "$manifest"
mkdir -p "$out"
if [ -n "$(ls -A "$out")" ]; then echo "Stage must be empty" >&2; exit 1; fi
version=6.10.5
files=(react.min.js react-dom.min.js redux.min.js redux-thunk.min.js lodash.min.js zoom-meeting-embedded-6.10.5.min.js)
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
for file in "${files[@]}"; do
  if [ "$file" = "zoom-meeting-embedded-$version.min.js" ]; then
    url="https://source.zoom.us/$file"
  else
    url="https://source.zoom.us/$version/lib/vendor/$file"
  fi
  hash="$(awk -v n="$file" '$2==n { print $1 }' "$manifest")"
  if ! [[ "$hash" =~ ^[a-fA-F0-9]{64}$ ]]; then echo "Exactly one reviewed digest required for $file" >&2; exit 1; fi
  curl --fail --silent --show-error --proto '=https' --max-time 120 --max-filesize 100000000 "$url" --output "$tmp/$file"
  printf '%s  %s\n' "$hash" "$file" | (cd "$tmp" && sha256sum --check --strict -)
done
here="$(cd "$(dirname "$0")" && pwd)"
cp "$here/index.html" "$here/room.js" "$here/room.css" "$here/.htaccess" "$out/"
mkdir "$out/sdk"
for file in "${files[@]}"; do cp "$tmp/$file" "$out/sdk/"; done
echo "Reviewed static staging files ready. No deployment or credentials changed."
