#!/usr/bin/env bash
# Prints the CHANGELOG.md section of a version (keepachangelog format) to stdout.
# Usage: scripts/changelog-section.sh 7.0.0
#
# Falls back to the base version for pre-release tags (7.0.0-rc1 -> 7.0.0), then to [Unreleased].
# Exits with 1 if no non-empty section is found.
set -euo pipefail

version="${1#v}"
changelog="${CHANGELOG_FILE:-CHANGELOG.md}"

section() {
    awk -v wanted="$1" '
        /^## / {
            if (found) { exit }
            heading = $0
            sub(/^## \[?/, "", heading)
            sub(/\]?[ ]*(-.*)?$/, "", heading)
            if (heading == wanted) { found = 1; next }
        }
        found { print }
    ' "$changelog" | sed -e '/./,$!d' | sed -e :a -e '/^\n*$/{$d;N;ba' -e '}'
}

for candidate in "$version" "${version%%-*}" "Unreleased"; do
    notes="$(section "$candidate")"

    if [ -n "${notes//[[:space:]]/}" ]; then
        printf '%s\n' "$notes"

        exit 0
    fi
done

echo "No section for ${version} in ${changelog}" >&2

exit 1
