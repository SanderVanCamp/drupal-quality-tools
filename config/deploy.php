<?php

/**
 * @file
 * Configures reusable Drupal deployments from environment variables.
 */

declare(strict_types=1);

use Deployer\Exception\ConfigurationException;
use Deployer\Host\Host;

use function Deployer\host;
use function Deployer\set;

/**
 * Loads project deployment variables from the process or .deploy.env.
 */
function dqt_load_deploy_env(): void {
  $cwd = getcwd();
  $default_file = $cwd === FALSE ? NULL : $cwd . '/.deploy.env';
  $file = dqt_env('DEPLOY_ENV_FILE', $default_file);
  if ($file === NULL || !is_file($file) || !is_readable($file)) {
    return;
  }

  $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if ($lines === FALSE) {
    return;
  }

  foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
      continue;
    }

    if (str_starts_with($line, 'export ')) {
      $line = trim(substr($line, 7));
    }

    $parts = explode('=', $line, 2);
    if (count($parts) !== 2) {
      continue;
    }

    $name = trim($parts[0]);
    if (preg_match('/^[A-Z_][A-Z0-9_]*$/i', $name) !== 1) {
      continue;
    }

    if (getenv($name) !== FALSE) {
      continue;
    }

    $value = trim(trim($parts[1]), "\"'");
    putenv($name . '=' . $value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
  }
}

/**
 * Gets an environment variable or default value.
 */
function dqt_env(string $name, ?string $default = NULL): ?string {
  $value = getenv($name);
  if ($value === FALSE || $value === '') {
    return $default;
  }

  return $value;
}

/**
 * Gets a boolean environment variable or default value.
 */
function dqt_env_bool(string $name, bool $default): bool {
  $value = dqt_env($name);
  if ($value === NULL) {
    return $default;
  }

  $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
  return $parsed ?? $default;
}

/**
 * Gets an integer environment variable or default value.
 */
function dqt_env_int(string $name, int $default): int {
  $value = dqt_env($name);
  if ($value === NULL) {
    return $default;
  }

  return (int) $value;
}

/**
 * Gets a comma-separated or JSON-list environment variable.
 *
 * @param list<string> $default
 *   Default values.
 *
 * @return list<string>
 *   Parsed values.
 */
function dqt_env_list(string $name, array $default): array {
  $value = dqt_env($name);
  if ($value === NULL) {
    return $default;
  }

  if (str_starts_with($value, '[')) {
    $decoded = json_decode($value, TRUE);
    if (is_array($decoded)) {
      return array_values(array_map(
        static fn (mixed $item): string => (string) $item,
        $decoded
      ));
    }
  }

  return array_values(array_filter(
    array_map('trim', explode(',', $value)),
    static fn (string $item): bool => $item !== ''
  ));
}

dqt_load_deploy_env();

$cwd = getcwd();
$application = dqt_env(
  'DEPLOY_APPLICATION',
  $cwd === FALSE ? 'drupal' : basename($cwd)
);
$repository = dqt_env('DEPLOY_REPOSITORY');
if ($repository === NULL) {
  throw new ConfigurationException('Set DEPLOY_REPOSITORY in .deploy.env or the environment.');
}

$shared_dirs = dqt_env_list('DEPLOY_SHARED_DIRS', [
  'web/sites/default/files',
  'web/sites/default/private',
]);
$shared_files = dqt_env_list('DEPLOY_SHARED_FILES', [
  'web/sites/default/settings.php',
]);
$writable_dirs = dqt_env_list('DEPLOY_WRITABLE_DIRS', $shared_dirs);
$keep_releases = dqt_env_int('DEPLOY_KEEP_RELEASES', 5);
$drupal_site = dqt_env('DEPLOY_DRUPAL_SITE', 'default');
$remote_env_file = dqt_env('DEPLOY_REMOTE_ENV_FILE', '/dev/null');

set('application', $application);
set('repository', $repository);
set('branch', dqt_env('DEPLOY_BRANCH', 'main'));
set('keep_releases', $keep_releases);
set('git_recursive', dqt_env_bool('DEPLOY_GIT_RECURSIVE', TRUE));
set('forward_agent', dqt_env_bool('DEPLOY_FORWARD_AGENT', TRUE));
set('writable_mode', dqt_env('DEPLOY_WRITABLE_MODE', 'chmod'));
set('http_user', dqt_env('DEPLOY_HTTP_USER', 'www-data'));
set('shared_dirs', $shared_dirs);
set('shared_files', $shared_files);
set('writable_dirs', $writable_dirs);
set('drupal_site', $drupal_site);
set('remote_env_file', $remote_env_file);
set('local_dump_dir', dqt_env('DEPLOY_LOCAL_DUMP_DIR', 'backups'));
set('scp_identity_file', '');

$stages = dqt_env_list('DEPLOY_STAGES', ['prod', 'staging']);
foreach ($stages as $stage) {
  $prefix = 'DEPLOY_' . (string) preg_replace('/[^A-Za-z0-9]+/', '_', strtoupper($stage));
  $hostname = dqt_env($prefix . '_HOST');
  if ($hostname === NULL) {
    continue;
  }

  $stage_host = host($stage);
  assert($stage_host instanceof Host);
  $stage_host->set('hostname', $hostname);
  $stage_host->set('stage', dqt_env($prefix . '_STAGE', $stage));
  $stage_host->set('branch', dqt_env($prefix . '_BRANCH', dqt_env('DEPLOY_BRANCH', 'main')));
  $stage_host->set('remote_user', dqt_env(
    $prefix . '_REMOTE_USER',
    dqt_env('DEPLOY_REMOTE_USER', 'deployer')
  ));
  $stage_host->set('port', dqt_env_int($prefix . '_PORT', dqt_env_int('DEPLOY_PORT', 22)));
  $stage_host->set('deploy_path', dqt_env(
    $prefix . '_DEPLOY_PATH',
    dqt_env('DEPLOY_PATH', '/var/www/' . $application)
  ));
  $stage_host->set('drupal_uri', dqt_env(
    $prefix . '_DRUPAL_URI',
    dqt_env('DEPLOY_DRUPAL_URI', 'https://' . $hostname)
  ));
  $stage_host->set('http_user', dqt_env(
    $prefix . '_HTTP_USER',
    dqt_env('DEPLOY_HTTP_USER', 'www-data')
  ));
  $stage_host->set('writable_mode', dqt_env(
    $prefix . '_WRITABLE_MODE',
    dqt_env('DEPLOY_WRITABLE_MODE', 'chmod')
  ));
  $stage_host->set('forward_agent', dqt_env_bool(
    $prefix . '_FORWARD_AGENT',
    dqt_env_bool('DEPLOY_FORWARD_AGENT', TRUE)
  ));
  $stage_host->set('shared_dirs', dqt_env_list(
    $prefix . '_SHARED_DIRS',
    $shared_dirs
  ));
  $stage_host->set('shared_files', dqt_env_list(
    $prefix . '_SHARED_FILES',
    $shared_files
  ));
  $stage_host->set('writable_dirs', dqt_env_list(
    $prefix . '_WRITABLE_DIRS',
    $writable_dirs
  ));
  $stage_host->set('keep_releases', dqt_env_int(
    $prefix . '_KEEP_RELEASES',
    $keep_releases
  ));
  $stage_host->set('drupal_site', dqt_env(
    $prefix . '_DRUPAL_SITE',
    $drupal_site
  ));
  $stage_host->set('remote_env_file', dqt_env(
    $prefix . '_REMOTE_ENV_FILE',
    $remote_env_file
  ));

  $identity_file = dqt_env(
    $prefix . '_IDENTITY_FILE',
    dqt_env('DEPLOY_IDENTITY_FILE')
  );
  if ($identity_file === NULL) {
    continue;
  }

  $stage_host->set('identity_file', $identity_file);
  $stage_host->set('scp_identity_file', '-i ' . $identity_file);
}
