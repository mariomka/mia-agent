check_processes := env("CHECK_PROCESSES", "8")
php := "php -d memory_limit=2G"

# List available recipes
default:
  @just --list

# Install dependencies, prepare the environment and git hooks
setup:
  composer install
  npm ci
  [ -f .env ] || cp .env.example .env
  php artisan key:generate --no-interaction
  just passport-keys
  php artisan migrate --force
  npx husky
  npm run build

# Generate the OAuth signing keys for the MCP server when they are missing
passport-keys:
  @[ -f storage/oauth-private.key ] || php artisan passport:keys --no-interaction

# Run the dev processes (server, queue, logs, vite)
dev:
  php artisan dev

# Run an artisan command
artisan *args:
  php artisan {{args}}

# Apply lint fixes with rector, pint, eslint, and prettier
lint:
  {{php}} vendor/bin/rector
  {{php}} vendor/bin/pint --parallel
  npm run lint

# Run the full pre-merge gate: type coverage, every test, lint checks, and static analysis
check: check-type-coverage check-tests check-frontend check-lint check-types

# Run only the given Pest tests (file paths or --filter); the full suite is `just check`
test +args:
  php artisan test --compact {{args}}

# Enforce 100% type coverage
check-type-coverage:
  XDEBUG_MODE=off __PEST_PLUGIN_ENV=ci {{php}} -d variables_order=EGPCS vendor/bin/pest --type-coverage --min=100 --compact

# Run the whole Pest suite
check-tests:
  XDEBUG_MODE=off {{php}} vendor/bin/pest --parallel --processes={{check_processes}} --compact

# Run the whole frontend (Vitest) suite
check-frontend:
  npm run test -- --maxWorkers={{check_processes}}

# Check formatting and lint without applying fixes
check-lint: check-migrations
  {{php}} vendor/bin/pint --parallel --max-processes={{check_processes}} --test
  CHECK_PROCESSES={{check_processes}} {{php}} vendor/bin/rector --dry-run
  npm run lint:check

# Fail when the current history modifies, renames or deletes a migration that is already on origin/main
check-migrations:
  scripts/check-migrations-immutable.sh

# Run static analysis and frontend type checks
check-types:
  CHECK_PROCESSES={{check_processes}} {{php}} vendor/bin/phpstan --memory-limit=2G
  npm run types:check

# Regenerate the Laravel Boost guidelines, skills and MCP config, then point their commands at just recipes
boost:
  php artisan boost:update --ansi
  scripts/fix-boost-commands.sh
