# General Guidelines

- Write all code, comments and commit messages in English, even when the request comes in another language.
- Name conditions before you branch on them: `$hasItems = $items !== []; if ($hasItems)`, not `if ($items !== [])`. The same applies in TypeScript.
- Prefer bulk queries over loops that save one model at a time: `Model::query()->whereIn('id', $ids)->update([...])`.
- Comments are for gotchas only: behavior a careful reader would not expect from the code. Keep each to one short line and never restate what the code does.
- Use the `just` recipes, not raw `php`, `composer` or `npm` commands, when a recipe exists. Run `just` to list them.
- Commit each finished change on its own with a one-line imperative message ("Add", "Fix", "Refactor") and no body.
- Regenerate the Boost guidelines with `just boost`, never raw `boost:install` or `boost:update`. The recipe also rewrites the raw commands in `CLAUDE.md` and `AGENTS.md` to their `just` equivalents.
- This repository is public. Never commit secrets, real participant data or internal company information.
