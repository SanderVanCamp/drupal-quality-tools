# Drupal Quality Tools

Reusable GrumPHP, PHPCS, PHPStan, Deployer and Drush conventions for Drupal
projects using DDEV. This is a development-only Composer package, not a Drupal
module.

## Requirements

- PHP 8.2 or newer.
- A Drupal project with a `web` document root.
- DDEV for Git-hook execution and the supplied verification commands.
- Git when GrumPHP Git hooks are desired.

## Install in another project

When the package is available on Packagist, run these commands from the Drupal
project root:

```bash
ddev composer config extra.grumphp.config-default-path \
  vendor/sandervancamp/drupal-quality-tools/config/grumphp.yml
ddev composer require --dev sandervancamp/drupal-quality-tools
ddev exec vendor/bin/drupal-quality-tools init
```

Accept Composer's prompts for the GrumPHP, PHP_CodeSniffer installer and
PHPStan extension installer plugins. GrumPHP normally registers its Git hooks
automatically. To register them again, run:

```bash
ddev exec vendor/bin/grumphp git:init
```

If the package is hosted on GitHub but is not on Packagist yet, add its VCS
repository before requiring it:

```bash
ddev composer config repositories.drupal-quality-tools vcs \
  https://github.com/SanderVanCamp/drupal-quality-tools.git
```

The `init` command is idempotent. It installs `AGENTS.md`, creates a small
project-level `phpstan.neon`, missing custom-code directories and
documentation-only PHP placeholders without overwriting existing files. The
placeholders prevent PHPCS 4 from failing when there is no custom code.

## Reusable deployments

Deployer 7.5 is included with the package. The shared `deploy.yaml` contains no
project name, repository, hostname, SSH user, URI, or provider-specific path.

Create a project-local environment file from the supplied example:

```bash
cp vendor/sandervancamp/drupal-quality-tools/.deploy.env.example .deploy.env
```

Fill in at least `DEPLOY_REPOSITORY` and the `*_HOST` values for the stages used
by the project. Never commit `.deploy.env`; add it to the project's
`.gitignore`. Real process environment variables take precedence over values in
the file.

Deploy with the packaged recipe directly:

```bash
# Run once when deploying from inside DDEV so SSH keys are available.
ddev auth ssh

ddev exec vendor/bin/dep \
  -f vendor/sandervancamp/drupal-quality-tools/deploy.yaml config prod
ddev exec vendor/bin/dep \
  -f vendor/sandervancamp/drupal-quality-tools/deploy.yaml deploy prod
ddev exec vendor/bin/dep \
  -f vendor/sandervancamp/drupal-quality-tools/deploy.yaml db:download prod
```

Alternatively, add a project-level `deploy.yaml` wrapper:

```yaml
import:
  - vendor/sandervancamp/drupal-quality-tools/deploy.yaml
```

Then use `ddev exec vendor/bin/dep deploy prod` without `-f`.

Hosts are generated only when their `DEPLOY_<STAGE>_HOST` variable is present.
The default stages are `prod` and `staging`; arbitrary stages work as well:

```dotenv
DEPLOY_STAGES=prod,staging,qa
DEPLOY_QA_HOST=qa.example.com
DEPLOY_QA_DRUPAL_URI=https://qa.example.com
```

Other defaults can be overridden globally with `DEPLOY_*` variables or per
stage with `DEPLOY_<STAGE>_*` variables. List settings accept comma-separated
values or JSON arrays. See `.deploy.env.example` for the supported values,
including shared directories/files, writable paths, branch, SSH identity,
release retention, remote environment file, and local database dump directory.

The `deploy:drupal` and `db:download` tasks source `DEPLOY_REMOTE_ENV_FILE`
when it exists. This replaces provider-specific paths with an explicit,
per-project setting.

## What is configured

- PHPCBF through GrumPHP's automatic PHPCS fixer.
- PHPCS with the `Drupal` and `DrupalPractice` standards.
- A maximum function nesting depth of 3.
- Early returns instead of trailing conditionals where an early exit is safe.
- No `else` or `elseif` keywords.
- `declare(strict_types=1)` in every executable PHP file.
- Strict `===` and `!==` comparisons.
- Strict parameters in `in_array()`, `array_search()`, `array_keys()` and
  `base64_decode()`.
- Static closures where possible.
- Readonly properties when constructor-only initialization can be proven.
- Final concrete classes with no known subclasses.
- PHPStan level 6 with Drupal-aware extension discovery.
- PHPStan strict rules for stricter conditions, type checks and calls.
- Static methods where this cannot break interfaces or inheritance.
- PHP, module, include, install, theme, profile and engine file extensions.
- Conditional `drush cr` for custom hook, plugin, route, service and schema
  changes.
- GrumPHP Git hooks executed through `ddev exec php`.

The strict-types sniff skips PHP templates containing inline HTML before the
opening PHP tag because PHP cannot declare strict types after template output.

The readonly-property rule reports typed, non-public properties that have no
default, are never static, have exactly one plain constructor assignment, and
are not written, incremented, or unset elsewhere. Private properties are
considered in any class; protected properties are considered only in final
classes. Public properties are not automatically made readonly because that
changes the public API.

The final-class rule collects class declarations across the complete analysed
codebase. It reports concrete classes with no known subclasses. Classes marked
with `@api` are treated as explicit extension points and are not reported.
External extension points outside the analysed code should use `@api`.

The static-method rule reports private methods that never use `$this`, plus
non-overriding methods in final classes. It deliberately skips methods in
interfaces, traits, anonymous classes, non-final overridable methods, magic
methods and methods that implement a parent, interface or trait contract.

The custom PHPCS standard is stored at
`phpcs/DrupalQualityTools/ruleset.xml`. It imports the Drupal standards and
adds the project constraints.

## Why no PHP-CS-Fixer

PHP-CS-Fixer offers useful strict-comparison and strict-parameter fixers, but
it cannot enforce a maximum nesting depth, early returns, a literal ban on
every `else` and `elseif`, strict types in every executable file, readonly
properties, or final classes. Adding it would duplicate rules already covered
by PHPCS and PHPStan and introduce a second fixing pipeline.

PHPStan loads its Drupal file-extension settings automatically through
`phpstan/extension-installer`. The generated project-level `phpstan.neon`
imports level 6 and the default analysis paths from the package. GrumPHP loads
its shared configuration through Composer's
`extra.grumphp.config-default-path` setting.

## Verification

```bash
ddev exec vendor/bin/phpcbf \
  --standard=vendor/sandervancamp/drupal-quality-tools/phpcs/DrupalQualityTools/ruleset.xml \
  --extensions=php,module,inc,install,theme,profile,engine \
  --ignore="*/node_modules/*,*/vendor/*,*/dist/*,*/build/*" \
  web/modules/custom web/themes/custom

ddev exec vendor/bin/phpcs \
  --standard=vendor/sandervancamp/drupal-quality-tools/phpcs/DrupalQualityTools/ruleset.xml \
  --extensions=php,module,inc,install,theme,profile,engine \
  --ignore="*/node_modules/*,*/vendor/*,*/dist/*,*/build/*" \
  web/modules/custom web/themes/custom

ddev exec vendor/bin/phpstan analyse --level=6 \
  web/modules/custom web/themes/custom

ddev drush cr
ddev exec vendor/bin/grumphp run
```

The cache rebuild is only required when routes, services, hooks, plugins or
schemas change. GrumPHP requires a Git repository to determine changed files.

## Project-specific customization

PHPStan settings can be extended in the generated project-level
`phpstan.neon`. Keep the package include and add project-specific parameters:

```neon
includes:
  - vendor/sandervancamp/drupal-quality-tools/config/phpstan-paths.neon

parameters:
  reportUnmatchedIgnoredErrors: false
```

For GrumPHP customizations, create a project-level `grumphp.yml`:

```yaml
imports:
  - { resource: vendor/sandervancamp/drupal-quality-tools/config/grumphp.yml }

grumphp:
  process_timeout: 600
```

Then point Composer at the project-level file:

```bash
ddev composer config extra.grumphp.config-default-path grumphp.yml
```

## Develop the package locally

Add this repository definition to the consuming project's `composer.json`:

```json
{
    "type": "path",
    "url": "packages/drupal-quality-tools",
    "options": {
        "symlink": true,
        "versions": {
            "sandervancamp/drupal-quality-tools": "1.0.0"
        }
    }
}
```

Adjust `url` if the package is stored elsewhere and is accessible inside the
DDEV container. Then require `sandervancamp/drupal-quality-tools:^1.0` and run
the init command.

## Publish

This directory is ready to become an independent Git repository. Publish it to
GitHub, tag a release such as `v1.0.0`, and optionally submit it to Packagist.
Consumers should use a tagged constraint such as `^1.0` instead of the local
path repository's explicit development version.

Update an installed package with:

```bash
ddev composer update sandervancamp/drupal-quality-tools
```
