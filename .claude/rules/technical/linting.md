---
description: Linting/formatting gate — run the matching linter before considering any change done.
paths:
  - "**/*.php"
  - "**/*.js"
  - "**/*.css"
  - "**/*.twig"
  - "**/*.yml"
  - "**/*.yaml"
---

# Linting & formatting (pre-CI gate)

> Companion to [testing.md](testing.md). **A change is not "done" until its linter passes.** Run the
> matching linter locally on the files you touched and make sure it exits with **0 errors** before
> handing off or committing (warnings don't block but should be looked at).

## Rule — run the linter that covers what you touched

| You touched… | Run | Autofix |
|---|---|---|
| `src/**`, any `.php` | `make php-cs-fixer` | `make php-cs-fixer-fix` |
| `templates/**` `.twig` | `make twig-cs-fixer` | `make twig-cs-fixer-fix` |
| `assets/**` `.js` / `.css` | `make lint` (ESLint + Prettier) | `make format` |
| `src/**` types, services, Doctrine | `make phpstan` (level 8) | — fix the code |
| `config/**`, templates, mapping | `make lint-symfony` (lint:twig/yaml/container, schema:validate) | — |
| `composer.json` / `package.json` | `make audit` | — |
| Everything before a commit | `make lint-all` | — |

The versioned **pre-commit hook** (`tools/git-hooks/pre-commit`, installed by `make hooks`) runs the
style linters on the staged files; the CI runs everything above on every push and pull request.
Never bypass the hook with `--no-verify` to get a commit through — fix the code.

- **PHP** style is `@Symfony` via **PHP-CS-Fixer** (`.php-cs-fixer.dist.php`).
- **Twig** style is **twig-cs-fixer** (`.twig-cs-fixer.php`).
- **JS/CSS** are checked by **ESLint** (`eslint.config.mjs`) + **Prettier** (`.prettierrc`).
- **Static analysis** is **PHPStan level 8** with the Symfony and Doctrine extensions
  (`phpstan.dist.neon`). No baseline: new errors are fixed, not ignored. Don't add `@phpstan-ignore`,
  inline `@var` overrides or casts just to silence it.

Autofix the mechanical issues (`*-fix`, `make format`) instead of hand-editing whitespace.

## Notes
- **Config lives in code — don't loosen it casually.** Rules come from `.php-cs-fixer.dist.php`, `phpstan.dist.neon`,
  `.twig-cs-fixer.php`, `eslint.config.mjs` and the Prettier config. Disabling a rule to make the
  linter green is a last resort and must be justified — prefer fixing the code.
- Every linter/plugin a config imports must be a **declared** dependency in `composer.json` /
  `package.json`, not a transitive one — a clean install (`composer install` / `npm ci`) only
  resolves declared packages, and a missing one crashes the whole lint step.
- Keep formatting changes out of feature diffs where possible: run the autofixer, review, commit
  style separately if it's noisy.
