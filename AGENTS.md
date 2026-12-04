# AGENTS.md

This repository is a Drupal project managed with DDEV and
`sandervancamp/drupal-quality-tools`. These instructions apply to Cline and
other coding agents operating in consuming projects.

## Non-Negotiable Environment Rules

- **DDEV is the runtime.** Execute all PHP, Composer, Drush, PHPCS, PHPCBF,
  PHPStan, GrumPHP, Deployer, Node.js, and npm commands inside DDEV.
  - Use `ddev exec ...`.
  - Use `ddev composer ...`.
  - Use `ddev drush ...`.
- **Never use host binaries.** Do not call host `php`, `composer`, `drush`,
  `phpcs`, `phpstan`, `grumphp`, `dep`, `node`, or `npm`.
- Confirm DDEV is running with `ddev describe` before diagnosing environment
  failures.
- **Never run interactive commands.** Pass `-y`, `--no-interaction`, or the
  appropriate `--answer` flags. Do not leave a process waiting for stdin.
- Do not run deployments, database downloads, SSH sessions, pushes, rollbacks,
  or other remote or destructive operations unless explicitly requested.

## Scope Boundaries

- Only create or modify files inside:
  - `web/modules/custom/`
  - `web/themes/custom/`
  - `config/sync/`
- Treat these as read-only:
  - `web/core/`
  - `web/modules/contrib/`
  - `web/themes/contrib/`
  - `vendor/`
  - generated package files under `vendor/sandervancamp/drupal-quality-tools/`
- Modify root configuration such as `composer.json`, `composer.lock`,
  `phpstan.neon`, `AGENTS.md`, or deployment files only when explicitly
  requested.
- Never patch Drupal core or contributed code directly. Use a supported update,
  patch workflow, or custom override instead.

## Secrets and Ignored Files

- Respect `.aiignore` and `.gitignore`.
- Never read, print, commit, or summarize:
  - `.env*`
  - `.deploy.env`
  - `web/sites/*/settings.local.php`
  - credentials, private keys, tokens, or database dumps
  - `web/sites/*/files/`
  - `vendor/`
  - `web/core/`
- Read protected files only when the user explicitly requests debugging a
  specific failure, and do not expose secret values in the response.
- Scope `rg` searches to custom code. Use `--ignore-file .aiignore` when needed.

## Token-Saving Workflow

1. Inspect the smallest relevant file or line range. Avoid dumping whole
   directories, lockfiles, large database dumps, or complete config exports.
2. Scaffold boilerplate with Drush generators before writing it manually.
   Inspect `ddev drush generate <type> --help` first and pass every required
   `--answer` option plus `-y` or another non-interactive flag. Never run a
   generator that will wait for prompts. Generator types include:
   - `controller`
   - `entity:content`
   - `entity:config`
   - `service`
   - `form`
   - `plugin:*`
3. Make surgical edits and preserve existing conventions.
4. Run targeted checks on touched paths first, then the full custom-code
   pipeline before finishing.
5. Keep final responses concise. Summarize changes and verification instead of
   repeating complete files or successful command output.

## PHP and Drupal Standards

### PHP

- Add `declare(strict_types=1);` to every executable PHP file. PHP templates
  that emit inline HTML before the opening tag are the only exception.
- Declare concrete classes `final` when there is no known subclass. Deliberate
  extension APIs must be documented with `@api`.
- Prefer readonly properties when they are typed, non-public, and initialized
  only in the constructor. Use readonly DTO/value-object classes where
  compatible with Drupal and parent types.
- Never use `else` or `elseif`. Use guard clauses and early returns.
- Keep nesting depth at 3 or less. Extract private helpers or return early.
- Use strict comparisons (`===`, `!==`).
- Pass strict parameters to `in_array()`, `array_search()`, `array_keys()`, and
  `base64_decode()`.
- Declare closures `static` when they do not use `$this`.
- Use static methods for pure, stateless helpers when doing so cannot break an
  interface, trait, parent class, or overridable method contract.
- **Typed constants:** Use typed constants (`string`, `int`, `bool`, etc.) for
  reusable string values instead of magic strings. Make constants `public` when
  they may be useful for other parts of the codebase or for external consumption.
  Example: a Drupal attribute-based entity can have `public const ENTITY_ID = 'contact'`
  and use that in `#attributes` and other places like `->getStorage(Contact::ENTITY_ID)`.
- **DTOs:** Use DTOs (Data Transfer Objects) where they make sense for transferring
  data between layers or services, keeping them lightweight and focused on a single
  responsibility.

- Declare closures `static` when they do not use `$this`.
- Use static methods for pure, stateless helpers when doing so cannot break an
  interface, trait, parent class, or overridable method contract.

### Drupal APIs

- Use dependency injection. Inject services using class or interface constants,
  for example `EntityTypeManagerInterface::class`, never `'entity_type.manager'`.
- Never call `\Drupal::service()`, `\Drupal::entityTypeManager()`, or other
  static `\Drupal::*` APIs from classes that support dependency injection.
- Use interfaces for dependencies unless a concrete class is required.
- Prefer plugins, event subscribers, services, and tagged services over
  procedural glue or module-wide static helpers.
- Add or update automated tests when behavior changes and a suitable test
  framework is available.

## Quality Tooling

The package provides:

- A custom PHPCS standard with Drupal/DrupalPractice plus project constraints.
- PHPStan level 6 with Drupal-aware extensions and strict rules.
- GrumPHP hooks for PHPCS, PHPStan, and conditional Drupal cache rebuilds.
- Deployer conventions loaded from environment variables.

Do not add PHP-CS-Fixer; the existing PHPCS/PHPStan rules already cover the
project constraints. Do not suppress findings merely to make the pipeline pass.
Fix the code or document a genuine false positive with a narrow suppression.

## Verification Pipeline

Run these in DDEV before completing a task. Use the package's custom standard:

1. **Auto-fix formatting:**

```bash
ddev exec vendor/bin/phpcbf \
  --standard=vendor/sandervancamp/drupal-quality-tools/phpcs/DrupalQualityTools/ruleset.xml \
  --extensions=php,module,inc,install,theme,profile,engine \
  --ignore="*/node_modules/*,*/vendor/*,*/dist/*,*/build/*" \
  web/modules/custom web/themes/custom
```

2. **Coding standards:**

```bash
ddev exec vendor/bin/phpcs \
  --standard=vendor/sandervancamp/drupal-quality-tools/phpcs/DrupalQualityTools/ruleset.xml \
  --extensions=php,module,inc,install,theme,profile,engine \
  --ignore="*/node_modules/*,*/vendor/*,*/dist/*,*/build/*" \
  web/modules/custom web/themes/custom
```

3. **Static analysis:**

```bash
ddev exec vendor/bin/phpstan analyse --level=6 \
  web/modules/custom web/themes/custom
```

4. **Drupal cache and registry rebuild** when routes, services, hooks, plugins,
   schemas, or other Drupal metadata change:

```bash
ddev drush cr
```

5. **Full commit checks** when valid Git metadata is available:

```bash
ddev exec vendor/bin/grumphp run
```

Never bypass hooks with `--no-verify`. Fix failures before reporting completion.

## Deployment Safety

- The shared Deployer recipe reads `.deploy.env` and process environment
  variables. Never read or expose `.deploy.env` values.
- Do not deploy, download a remote database, open SSH, or roll back unless the
  user explicitly requests that operation and confirms the target stage.
- Validate deployment configuration without connecting to a host when possible:

```bash
ddev exec vendor/bin/dep \
  -f vendor/sandervancamp/drupal-quality-tools/deploy.yaml config <stage>
```

- Use `ddev auth ssh` only when the user requests a deployment from DDEV.
- Deployment configuration must remain project-agnostic. Project values belong
  in `.deploy.env` or CI environment variables, never in the shared recipe.

## Completion Checklist

- Changes remain within the approved scope.
- No secrets or protected files were exposed.
- `strict_types`, early returns, nesting, strict comparisons, readonly, final,
  and static-method rules are satisfied.
- PHPCBF, PHPCS, PHPStan, and GrumPHP pass.
- `ddev drush cr` ran when Drupal metadata changed.
- The final response lists changed files, verification performed, and any
  remaining environment-specific limitation.

