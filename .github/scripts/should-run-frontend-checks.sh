#!/usr/bin/env sh

set -eu

if [ "$#" -ne 2 ]; then
    echo "Usage: $0 <base-sha> <head-sha>" >&2
    exit 64
fi

base_sha="$1"
head_sha="$2"
merge_base="$(git merge-base "$base_sha" "$head_sha")"

if git diff --quiet "$merge_base" "$head_sha" -- \
    frontend/ \
    public/js/badge.js \
    .github/workflows/ci.yml \
    .github/scripts/should-run-frontend-checks.sh \
    Dockerfile \
    package.json \
    bun.lock; then
    echo "false"
else
    status="$?"

    if [ "$status" -eq 1 ]; then
        echo "true"
    else
        echo "Unable to determine frontend check scope." >&2
        exit "$status"
    fi
fi
