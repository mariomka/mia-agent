#!/usr/bin/env bash
set -euo pipefail

base=${1:-}

# GitHub sends an all-zero sha as the push base of a new branch.
if [[ -z $base || $base =~ ^0+$ ]]; then
  base=$(git merge-base origin/main HEAD)
fi

changed=$(git diff --name-status --diff-filter=a "$base" -- database/migrations)

if [ -n "$changed" ]; then
  echo "These migrations are already on main and must never change:" >&2
  echo "$changed" >&2
  echo "Production runs only the migrations it has not run before, so the edit would never reach it." >&2
  echo "Restore each one (git checkout $base -- <file>) and make the change in a new migration: php artisan make:migration add_x_to_y_table --table=y" >&2
  exit 1
fi
