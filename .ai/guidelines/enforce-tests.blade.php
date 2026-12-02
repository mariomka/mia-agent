# Test Enforcement

- Every change must be tested. Write a new test or update an existing one, and assert behavior the user can observe.
- Config files, seeders and migrations need no dedicated tests. PHPStan (level max) and Pint are the gate for those.
- While working and before each commit, run only the tests the change affects: `just test <files>` or `just test --filter=<name>` for Pest, and `npx vitest run <file>` for Vitest.
- Before each commit run the quality gates in this order: `just check-types`, `just lint`, `just check-lint`, then the affected tests.
- `just check` is the full gate: type coverage, the whole Pest and Vitest suites, lint and static analysis. `.husky/pre-push` runs it, so do not run it by hand except right before pushing.
