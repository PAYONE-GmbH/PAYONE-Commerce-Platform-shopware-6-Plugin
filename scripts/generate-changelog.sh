#!/usr/bin/env bash
# Generates the root changelogs from the per-version files in changelog/ (the single source of truth):
#
#   changelog/en/<version>.md  ->  CHANGELOG.md          (English)
#   changelog/de/<version>.md  ->  CHANGELOG_de-DE.md    (German)
#
# The output follows Keep a Changelog (https://keepachangelog.com/en/1.1.0/): one "## [<version>] - <date>"
# section per version, newest first. The date is the commit date of the version's git tag (<version> or
# v<version>) and is left out for versions without a tag.
#
# The release workflow commits the generated files in the release commit, before the tag exists. For the version being
# released it passes the date: RELEASE_VERSION=<version> RELEASE_DATE=<YYYY-MM-DD> scripts/generate-changelog.sh
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

tag_date() {
    local tag

    for tag in "$1" "v$1"; do
        if git rev-parse -q --verify "refs/tags/${tag}^{commit}" > /dev/null; then
            git log -1 --format=%cs "${tag}^{commit}"

            return 0
        fi
    done

    return 1
}

generate() {
    local source="$1" output="$2" intro="$3"
    local file version date heading

    {
        printf '# Changelog\n\n%s\n' "$intro"

        while IFS= read -r file; do
            version="$(basename "$file" .md)"
            heading="## [${version}]"

            if date="$(tag_date "$version")"; then
                heading="${heading} - ${date}"
            elif [ "$version" = "${RELEASE_VERSION:-}" ] && [ -n "${RELEASE_DATE:-}" ]; then
                heading="${heading} - ${RELEASE_DATE}"
            fi

            printf '\n%s\n\n' "$heading"
            # Drop the "# <version>" title of the source file and its leading and trailing blank lines.
            sed -e '1{/^# /d}' "$file" | sed -e '/./,$!d' | sed -e :a -e '/^\n*$/{$d;N;ba' -e '}'
        done < <(find "$source" -maxdepth 1 -name '*.md' | sort -rV)
    } > "$output"
}

generate changelog/en CHANGELOG.md \
    'All notable changes to this project are documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).'
generate changelog/de CHANGELOG_de-DE.md \
    'Alle wesentlichen Änderungen an diesem Projekt werden in dieser Datei dokumentiert. Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/).'
