# jooservices/dto

This file adds project-only rules.

- Runtime: PHP `>= 8.5`, extensions `dom`, `libxml`, `mbstring`; `psr/http-message` is the only third-party runtime package
- First public line: **`v3.0.0`**; current line: **`v4.0.0`**
- All PHP tooling via Docker (`php:8.5-cli-trixie`)
- CI on GitHub-hosted `ubuntu-latest` runners
- Constructor + `with()` are both first-class; `from()` uses source keys, `with()` uses property names only
- Lints at **max** with **no ignore**: PHPStan max, full PSR-12 PHPCS, full PHPMD rulesets, Pint `per`
- IDE: install recommended extensions (Cursor/VS Code `.vscode/`); format-on-save uses `tools/pint` (Docker). PHPStorm uses `.idea` inspection profile + Pint file watcher
