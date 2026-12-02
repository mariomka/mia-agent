#!/usr/bin/env bash
# Rewrites the raw commands in the Boost-generated guidelines to their `just` recipes.

set -euo pipefail

for file in AGENTS.md CLAUDE.md; do
    [ -f "$file" ] || continue

    sed -E -i.bak \
        -e 's/composer run dev/just dev/g' \
        -e 's/php artisan test --compact/just test/g' \
        -e 's/php artisan test/just test/g' \
        -e 's/php artisan /just artisan /g' \
        -e 's#vendor/bin/pint --dirty --format agent#just lint#g' \
        -e 's#vendor/bin/pint --dirty#just lint#g' \
        "$file"
    rm "$file.bak"
done
