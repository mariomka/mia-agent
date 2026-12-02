<laravel-boost-guidelines>
=== .ai/general rules ===

# General Guidelines

- Write all code, comments and commit messages in English, even when the request comes in another language.
- Name conditions before you branch on them: `$hasItems = $items !== []; if ($hasItems)`, not `if ($items !== [])`. The same applies in TypeScript.
- Prefer bulk queries over loops that save one model at a time: `Model::query()->whereIn('id', $ids)->update([...])`.
- Comments are for gotchas only: behavior a careful reader would not expect from the code. Keep each to one short line and never restate what the code does.
- Use the `just` recipes, not raw `php`, `composer` or `npm` commands, when a recipe exists. Run `just` to list them.
- Commit each finished change on its own with a one-line imperative message ("Add", "Fix", "Refactor") and no body.
- Regenerate the Boost guidelines with `just boost`, never raw `boost:install` or `boost:update`. The recipe also rewrites the raw commands in `CLAUDE.md` and `AGENTS.md` to their `just` equivalents.
- This repository is public. Never commit secrets, real participant data or internal company information.

=== .ai/mcp rules ===

# MCP Server

- `App\Mcp\Servers\MiaServer` at `POST /mcp` exposes the admin panel to MCP clients such as Claude. Clients connect with OAuth 2.1 through Passport: dynamic client registration, PKCE S256 only, and redirect URIs limited to `config/mcp.php`.
- Every capability of the admin panel must also exist as an MCP tool. When you add or change an admin action, add or change its tool in `app/Mcp/Tools` and register it in `MiaServer::$tools`.
- Tools validate their own arguments with the same limits as the admin form (`App\Interviews\InterviewRules`), shape output with `App\Mcp\Presenters`, and declare `#[IsReadOnly]` or `#[IsDestructive]` plus `#[IsOpenWorld(false)]`.
- Test tools with `MiaServer::actingAs($user)->tool(ToolClass::class, $arguments)`.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.6. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `just dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `just artisan route:list`). Use `just artisan list` to discover available commands and `just artisan [command] --help` to check parameters.
- Inspect routes with `just artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `just artisan config:show app.name`, `just artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `just artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `just artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be tested. Write a new test or update an existing one, and assert behavior the user can observe.
- Config files, seeders and migrations need no dedicated tests. PHPStan (level max) and Pint are the gate for those.
- While working and before each commit, run only the tests the change affects: `just test <files>` or `just test --filter=<name>` for Pest, and `npx vitest run <file>` for Vitest.
- Before each commit run the quality gates in this order: `just check-types`, `just lint`, `just check-lint`, then the affected tests.
- `just check` is the full gate: type coverage, the whole Pest and Vitest suites, lint and static analysis. `.husky/pre-push` runs it, so do not run it by hand except right before pushing.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `just artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `just artisan list` and check their parameters with `just artisan [command] --help`.
- If you're creating a generic PHP class, use `just artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `just artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `just artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Formatting and Linting

- After changing PHP or frontend files, run `just lint`. It applies Rector, Pint, ESLint and Prettier fixes.
- `just check-lint` checks the same tools without changing files, and `just check-types` runs PHPStan and vue-tsc.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `just artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Do not delete tests or test files without approval.
- Fake AI providers in tests with `InterviewAgent::fake()`, `InterviewSummarizer::fake()` and `Transcription::fake()`. Tests never call a real provider.

## Running Tests

- Run the narrowest set of tests that covers the change: `just test <file>` or `just test --filter=<name>`.
- The complete suite is `just check`, and the pre-push hook runs it.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
