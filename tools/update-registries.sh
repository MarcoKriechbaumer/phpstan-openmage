#!/usr/bin/env bash
# Brings config/removed-methods.neon, config/removed-events.neon and
# config/removed-classes.neon up to a newer OpenMage release. Used by
# .github/workflows/update-registries.yml, runnable locally as well.
#
# Usage: tools/update-registries.sh [--rebuild] [target-tag]
#   Without a tag the newest vX.Y.Z tag of OpenMage/magento-lts is used.
#   --rebuild recreates all three registries from v19.4.0 instead of
#   appending (walks every 20.x release, takes a while).
#
# Methods and events are compared against v19.4.0 once per release (v19.4.0
# -> each 20.x release up to the target), classes against the release before.
# Every entry is labelled with the first release that no longer has it
# ("Removed in X"); an entry already labelled keeps its label, one that is
# back in a later release drops out. Notes of removed-events.neon edited by
# hand survive.
# removed-classes.neon keeps its entries; classes removed by each release
# between the current and the target version are appended, labelled with
# that release. Classes that exist again in the target are left out.
#
# Afterwards tools/update-docs.php brings the counts and the version in
# README.md up to date and adds a CHANGELOG.md entry.
#
# REPO_URL overrides the repository to clone (e.g. a local checkout).
#
# Prints the new version on stdout when the registries were updated, nothing
# when they are already up to date.

set -euo pipefail

REPO_URL=${REPO_URL:-https://github.com/OpenMage/magento-lts}
METHODS=config/removed-methods.neon
EVENTS=config/removed-events.neon
CLASSES=config/removed-classes.neon
BASE_TAG=v19.4.0

cd "$(dirname "$0")/.."

# a > b in version order
newer() {
    [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -1)" = "$1" ]
}

rebuild=0
if [ "${1:-}" = "--rebuild" ]; then
    rebuild=1
    shift
fi

current=$(grep -oP '^# Generated from OpenMage/magento-lts v\S+ -> v\K[0-9.]+' "$METHODS")

all_tags=$(git ls-remote --tags --refs "$REPO_URL" 'v*' \
    | sed 's#.*refs/tags/##' \
    | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' \
    | sort -V)

target=${1:-$(tail -1 <<< "$all_tags")}
target=${target#v}
if ! [[ "$target" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Invalid tag '$target', expected vX.Y.Z." >&2
    exit 1
fi

if [ "$rebuild" = 0 ] && ! newer "$target" "$current"; then
    echo "Registries are up to date (v$current)." >&2
    exit 0
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Registries as they were, for the README/CHANGELOG update at the end.
mkdir "$work/old"
cp "$METHODS" "$EVENTS" "$CLASSES" "$work/old/"

checkout() {
    if [ ! -d "$work/$1" ]; then
        git clone -q --depth 1 --branch "$1" --filter=blob:none --sparse "$REPO_URL" "$work/$1" 2>/dev/null
        git -C "$work/$1" sparse-checkout set --no-cone /app/code/core/ /lib/Varien/ /lib/Mage/
    fi
}

# Replaces the header version and keeps everything up to "parameters:".
header() {
    sed -n '/^parameters:/q;p' "$1" | sed "s/$current/$target/g"
}

# Removed classes, one release at a time so every entry gets its own label.
# Only the 20.x+ line is walked; 19.4.x maintenance tags would compare across
# branches.
start=v$current
if [ "$rebuild" = 1 ]; then
    start=$BASE_TAG
    sed -n '1,/^        removedClasses:/p' "$CLASSES" > "$work/empty.neon"
    mv "$work/empty.neon" "$CLASSES"
    printf 'parameters:\n    openmage:\n        removedMethods:\n' > "$work/methods-chain.neon"
    printf 'parameters:\n    openmage:\n        removedEvents:\n' > "$work/events-chain.neon"
else
    cp "$METHODS" "$work/methods-chain.neon"
    cp "$EVENTS" "$work/events-chain.neon"
fi

hops=$start
for tag in $(grep -v '^v19\.' <<< "$all_tags"); do
    if newer "$tag" "$start" && ! newer "$tag" "v$target"; then
        hops="$hops $tag"
    fi
done

checkout "v$target"
checkout "$BASE_TAG"
prev=""
for tag in $hops; do
    if [ -n "$prev" ]; then
        echo "Removed in $tag ..." >&2
        checkout "$prev"
        checkout "$tag"
        php -d memory_limit=2G tools/generate-removed-classes.php \
            "$work/$prev" "$work/$tag" "${tag#v}" "$CLASSES" "--absent-in=$work/v$target" >> "$work/new-classes.neon"

        # Methods and events: the existing entries (and their labels) carry
        # over, whatever is newly missing in this release gets its label.
        php -d memory_limit=2G tools/generate-removed-methods.php \
            "$work/$BASE_TAG" "$work/$tag" "${BASE_TAG#v}" "${tag#v}" "$work/methods-chain.neon" > "$work/methods-next.neon"
        mv "$work/methods-next.neon" "$work/methods-chain.neon"
        php -d memory_limit=2G tools/generate-removed-events.php \
            "$work/$BASE_TAG" "$work/$tag" "${BASE_TAG#v}" "${tag#v}" "$work/events-chain.neon" "--notes=$EVENTS" > "$work/events-next.neon"
        mv "$work/events-next.neon" "$work/events-chain.neon"

        [ "$prev" = "v$target" ] || [ "$prev" = "$BASE_TAG" ] || rm -rf "${work:?}/$prev"
    fi
    prev=$tag
done

{ header "$CLASSES"; sed -n '/^parameters:/,$p' "$CLASSES"; cat "$work/new-classes.neon" 2>/dev/null || true; } > "$work/classes.neon"
mv "$work/classes.neon" "$CLASSES"

# AreaEventChecker hardcodes the events Front::init() dispatches before area
# events are loaded. Stop if the target release changed that list.
front="$work/v$target/app/code/core/Mage/Core/Controller/Varien/Front.php"
early=$(awk '/function init\(\)/ {on = 1} on && /^    }/ {exit} on' "$front" \
    | grep -oP "dispatchEvent\('\K[^']+" | tr '\n' ' ')
if [ "$early" != "controller_front_init_before controller_front_init_routers " ]; then
    echo "Front::init() in v$target dispatches: $early- update AreaEventChecker::EARLY_EVENTS." >&2
    exit 1
fi

{ header "$METHODS"; sed -n '/^parameters:/,$p' "$work/methods-chain.neon"; } > "$work/methods.neon"
mv "$work/methods.neon" "$METHODS"
{ header "$EVENTS"; sed -n '/^parameters:/,$p' "$work/events-chain.neon"; } > "$work/events.neon"
mv "$work/events.neon" "$EVENTS"

php tools/update-docs.php "$current" "$target" "$work/old"

echo "$target"
