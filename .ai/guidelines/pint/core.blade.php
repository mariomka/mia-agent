# Formatting and Linting

- After changing PHP or frontend files, run `just lint`. It applies Rector, Pint, ESLint and Prettier fixes.
- `just check-lint` checks the same tools without changing files, and `just check-types` runs PHPStan and vue-tsc.
