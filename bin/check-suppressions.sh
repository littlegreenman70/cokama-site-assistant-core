#!/usr/bin/env bash
#
# Suppression audit for the Cokama house rules.
#
# Reports lines that hide a security problem instead of fixing it:
#   - phpcs:ignore / phpcs:disable on WordPress.Security.*, PreparedSQL*, PluginCheck.Security.*
#   - any unserialize()
#   - a bare phpcs:ignore with no sniff name
#
# Usage: bin/check-suppressions.sh [path]
# Exits 0 when the count is zero, 1 when anything is found.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="${1:-$ROOT}"

if [[ ! -d "$TARGET" ]]; then
	echo "check-suppressions: no such directory: $TARGET" >&2
	exit 2
fi

FILES=()
while IFS= read -r -d '' file; do
	FILES+=("$file")
done < <(
	find "$TARGET" -type f -name '*.php' \
		-not -path '*/vendor/*' \
		-not -path '*/vendor-prefixed/*' \
		-not -path '*/node_modules/*' \
		-not -path '*/tests/wordpress/*' \
		-print0
)

count=0
report() {
	count=$((count + 1))
	echo "$1"
}

for file in "${FILES[@]}"; do
	# Security suppressions.
	while IFS=: read -r line text; do
		[[ -z "$line" ]] && continue
		if [[ "$text" =~ WordPress\.Security\.|WordPress\.DB\.PreparedSQL|PluginCheck\.Security\. ]]; then
			report "${file#"$ROOT"/}:$line: forbidden security suppression: $(echo "$text" | sed 's/^[[:space:]]*//')"
		fi
	done < <(grep -nE 'phpcs:(ignore|disable)' "$file" || true)

	# unserialize on any value.
	while IFS=: read -r line text; do
		[[ -z "$line" ]] && continue
		report "${file#"$ROOT"/}:$line: unserialize() is not allowed: $(echo "$text" | sed 's/^[[:space:]]*//')"
	done < <(grep -nE '(^|[^_a-zA-Z])unserialize[[:space:]]*\(' "$file" || true)

	# Bare phpcs:ignore without a sniff name.
	while IFS=: read -r line text; do
		[[ -z "$line" ]] && continue
		if [[ ! "$text" =~ phpcs:ignore[[:space:]]+[A-Za-z] ]]; then
			report "${file#"$ROOT"/}:$line: bare phpcs:ignore with no sniff name: $(echo "$text" | sed 's/^[[:space:]]*//')"
		fi
	done < <(grep -nE 'phpcs:ignore([[:space:]]|$)' "$file" || true)
done

if [[ "$count" -eq 0 ]]; then
	echo "check-suppressions: 0"
	exit 0
fi

echo "check-suppressions: $count"
exit 1
