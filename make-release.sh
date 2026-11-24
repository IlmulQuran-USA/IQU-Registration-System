#!/usr/bin/env bash
# Builds the WordPress upload zip without the Claude/dev files listed in .distignore.
# macOS / Linux. Run from the plugin folder:  bash make-release.sh
set -e
[ -f iqu-registration.php ] || { echo "Run inside the plugin folder."; exit 1; }
command -v zip >/dev/null || { echo "zip not found."; exit 1; }
ver=$(grep -oE "define\('IQU_VERSION', *'[^']+'" iqu-registration.php | grep -oE "'[0-9][^']*'" | tr -d "'")
stage=$(mktemp -d)
cp -R . "$stage/iqu-registration"
grep -vE '^[[:space:]]*(#|$)' .distignore | while IFS= read -r pat; do
  pat=$(printf '%s' "$pat" | tr -d '\r')
  find "$stage/iqu-registration" -name "$pat" -prune -exec rm -rf {} +
done
out="$(cd .. && pwd)/iqu-registration-$ver.zip"
rm -f "$out"
(cd "$stage" && zip -qr "$out" iqu-registration)
rm -rf "$stage"
echo "Built $out"
