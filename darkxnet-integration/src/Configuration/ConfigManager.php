<?php

declare(strict_types=1);

namespace Darkxnet\Configuration;

use RuntimeException;

final class ConfigManager
{
    public function secureFile(string $path): void
    {
        $this->securePath($path, false);
    }

    /**
     * @param array<string, string> $root
     * @return list<string>
     */
    public function validate(array $root): array
    {
        $errors = [];
        foreach (['APP_NAME', 'APP_ENV', 'APP_URL', 'APP_KEY', 'DARKXNET_CONFIG_DIR'] as $key) {
            if (trim($root[$key] ?? '') === '') {
                $errors[] = "{$key} is required.";
            }
        }

        $environment = $root['APP_ENV'] ?? '';
        if (!in_array($environment, ['local', 'testing', 'production'], true)) {
            $errors[] = 'APP_ENV must be local, testing, or production.';
        }
        $this->validateUrl($root['APP_URL'] ?? '', 'APP_URL', $environment === 'production', $errors);
        foreach ([
            'PNLCS_RUNTIME_URL',
            'COOLIFY_RUNTIME_URL',
            'PELICAN_RUNTIME_URL',
        ] as $key) {
            $this->validateUrl($root[$key] ?? '', $key, $environment === 'production', $errors);
        }

        $configDir = $root['DARKXNET_CONFIG_DIR'] ?? '';
        if ($configDir !== '' && ($this->isAbsolutePath($configDir) || preg_match('~(^|[\\\\/])\.\.([\\\\/]|$)~', $configDir))) {
            $errors[] = 'DARKXNET_CONFIG_DIR must stay inside the project directory.';
        }

        foreach ([
            'PNLCS' => ['PNLCS_API_URL', 'PNLCS_API_IDENTIFIER', 'PNLCS_API_SECRET'],
            'COOLIFY' => ['COOLIFY_API_URL', 'COOLIFY_API_TOKEN'],
            'PELICAN' => ['PELICAN_API_URL', 'PELICAN_APPLICATION_KEY'],
        ] as $provider => $keys) {
            if (!$this->isEnabled($root[$provider.'_ENABLED'] ?? 'false')) {
                continue;
            }

            foreach ($keys as $key) {
                if (trim($root[$key] ?? '') === '') {
                    $errors[] = "{$key} is required when {$provider}_ENABLED=true.";
                }
            }
            $this->validateUrl(
                $root[$provider.'_API_URL'] ?? '',
                $provider.'_API_URL',
                $environment === 'production',
                $errors
            );
        }

        if ($this->isEnabled($root['RAZORPAY_ENABLED'] ?? 'false')) {
            if (!$this->isEnabled($root['PNLCS_ENABLED'] ?? 'false')) {
                $errors[] = 'RAZORPAY_ENABLED requires PNLCS_ENABLED=true.';
            }
            foreach (['RAZORPAY_KEY_ID', 'RAZORPAY_KEY_SECRET', 'RAZORPAY_WEBHOOK_SECRET'] as $key) {
                if (trim($root[$key] ?? '') === '') {
                    $errors[] = "{$key} is required when RAZORPAY_ENABLED=true.";
                }
            }
            if (!in_array(strtolower($root['RAZORPAY_TEST_MODE'] ?? ''), ['true', 'false', '1', '0'], true)) {
                $errors[] = 'RAZORPAY_TEST_MODE must be true, false, 1, or 0.';
            }
        }

        if (isset($root['PELICAN_CLIENT_KEY']) && trim($root['PELICAN_CLIENT_KEY']) !== '') {
            $errors[] = 'PELICAN_CLIENT_KEY is not a shared setting; use a verified per-customer delegated credential flow.';
        }

        foreach ([
            'PNLCS_RUNTIME_APP_KEY',
            'PNLCS_DB_PASSWORD',
            'COOLIFY_RUNTIME_APP_ID',
            'COOLIFY_RUNTIME_APP_KEY',
            'COOLIFY_DB_PASSWORD',
            'COOLIFY_REDIS_PASSWORD',
            'COOLIFY_PUSHER_APP_ID',
            'COOLIFY_PUSHER_APP_KEY',
            'COOLIFY_PUSHER_APP_SECRET',
            'COOLIFY_ROOT_USER_PASSWORD',
            'PELICAN_RUNTIME_APP_KEY',
            'PELICAN_DB_PASSWORD',
            'PELICAN_DB_ROOT_PASSWORD',
            'PELICAN_REDIS_PASSWORD',
        ] as $key) {
            if (trim($root[$key] ?? '') === '') {
                $errors[] = "{$key} is required to render runtime configuration.";
            }
        }

        if (trim($root['COOLIFY_ROOT_USER_EMAIL'] ?? '') === ''
            || filter_var($root['COOLIFY_ROOT_USER_EMAIL'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'COOLIFY_ROOT_USER_EMAIL must be a valid email address.';
        }
        if ($environment === 'production' && trim($root['PELICAN_LE_EMAIL'] ?? '') === '') {
            $errors[] = 'PELICAN_LE_EMAIL is required for a production Pelican runtime.';
        }

        return $errors;
    }

    /**
     * @param array<string, string> $root
     * @return array<string, string>
     */
    public function pnlcsRuntime(array $root): array
    {
        return [
            'APP_NAME' => 'PNLCS',
            'APP_ENV' => $root['APP_ENV'],
            'APP_KEY' => $root['PNLCS_RUNTIME_APP_KEY'],
            'APP_DEBUG' => $root['APP_ENV'] === 'local' ? 'true' : 'false',
            'APP_URL' => $root['PNLCS_RUNTIME_URL'],
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $root['PNLCS_DB_HOST'],
            'DB_PORT' => $root['PNLCS_DB_PORT'],
            'DB_DATABASE' => $root['PNLCS_DB_DATABASE'],
            'DB_USERNAME' => $root['PNLCS_DB_USERNAME'],
            'DB_PASSWORD' => $root['PNLCS_DB_PASSWORD'],
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => $root['PNLCS_QUEUE_CONNECTION'],
            'MAIL_MAILER' => $root['MAIL_MAILER'],
            'MAIL_HOST' => $root['MAIL_HOST'],
            'MAIL_PORT' => $root['MAIL_PORT'],
            'MAIL_USERNAME' => $root['MAIL_USERNAME'],
            'MAIL_PASSWORD' => $root['MAIL_PASSWORD'],
            'MAIL_FROM_ADDRESS' => $root['MAIL_FROM_ADDRESS'],
            'MAIL_FROM_NAME' => $root['MAIL_FROM_NAME'],
        ];
    }

    /**
     * @param array<string, string> $root
     * @return array<string, string>
     */
    public function integrationRuntime(array $root): array
    {
        return [
            'APP_NAME' => $root['APP_NAME'],
            'APP_ENV' => $root['APP_ENV'],
            'APP_KEY' => $root['APP_KEY'],
            'APP_DEBUG' => $root['APP_ENV'] === 'local' ? 'true' : 'false',
            'APP_URL' => $root['APP_URL'],
            'LOG_CHANNEL' => 'stack',
            'LOG_LEVEL' => $root['APP_ENV'] === 'local' ? 'debug' : 'warning',
            'DB_CONNECTION' => $root['DB_CONNECTION'],
            'DB_HOST' => $root['DB_HOST'],
            'DB_PORT' => $root['DB_PORT'],
            'DB_DATABASE' => $root['DB_DATABASE'],
            'DB_USERNAME' => $root['DB_USERNAME'],
            'DB_PASSWORD' => $root['DB_PASSWORD'],
            'SESSION_DRIVER' => 'database',
            'SESSION_SECURE_COOKIE' => $root['APP_ENV'] === 'production' ? 'true' : 'false',
            'SESSION_HTTP_ONLY' => 'true',
            'SESSION_SAME_SITE' => 'lax',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => $root['MAIL_MAILER'],
            'MAIL_HOST' => $root['MAIL_HOST'],
            'MAIL_PORT' => $root['MAIL_PORT'],
            'MAIL_USERNAME' => $root['MAIL_USERNAME'],
            'MAIL_PASSWORD' => $root['MAIL_PASSWORD'],
            'MAIL_FROM_ADDRESS' => $root['MAIL_FROM_ADDRESS'],
            'MAIL_FROM_NAME' => $root['MAIL_FROM_NAME'],
            'PNLCS_ENABLED' => $root['PNLCS_ENABLED'],
            'PNLCS_API_URL' => $root['PNLCS_API_URL'],
            'PNLCS_API_IDENTIFIER' => $root['PNLCS_API_IDENTIFIER'],
            'PNLCS_API_SECRET' => $root['PNLCS_API_SECRET'],
            'COOLIFY_ENABLED' => $root['COOLIFY_ENABLED'],
            'COOLIFY_API_URL' => $root['COOLIFY_API_URL'],
            'COOLIFY_API_TOKEN' => $root['COOLIFY_API_TOKEN'],
            'PELICAN_ENABLED' => $root['PELICAN_ENABLED'],
            'PELICAN_API_URL' => $root['PELICAN_API_URL'],
            'PELICAN_APPLICATION_KEY' => $root['PELICAN_APPLICATION_KEY'],
            'RAZORPAY_WEBHOOK_SECRET' => $root['RAZORPAY_WEBHOOK_SECRET'] ?? '',
            'PNLCS_WEBHOOK_SECRET' => $root['PNLCS_WEBHOOK_SECRET'] ?? '',
        ];
    }

    /**
     * @param array<string, string> $root
     * @return array<string, string>
     */
    public function coolifyRuntime(array $root): array
    {
        return [
            'APP_ENV' => $root['APP_ENV'],
            'APP_ID' => $root['COOLIFY_RUNTIME_APP_ID'],
            'APP_NAME' => 'Coolify',
            'APP_KEY' => $root['COOLIFY_RUNTIME_APP_KEY'],
            'APP_URL' => $root['COOLIFY_RUNTIME_URL'],
            'APP_DEBUG' => $root['APP_ENV'] === 'local' ? 'true' : 'false',
            'APP_PORT' => '8000',
            'DB_DATABASE' => $root['COOLIFY_DB_DATABASE'],
            'DB_USERNAME' => $root['COOLIFY_DB_USERNAME'],
            'DB_PASSWORD' => $root['COOLIFY_DB_PASSWORD'],
            'DB_HOST' => $root['COOLIFY_DB_HOST'],
            'DB_PORT' => $root['COOLIFY_DB_PORT'],
            'REDIS_PASSWORD' => $root['COOLIFY_REDIS_PASSWORD'],
            'PUSHER_APP_ID' => $root['COOLIFY_PUSHER_APP_ID'],
            'PUSHER_APP_KEY' => $root['COOLIFY_PUSHER_APP_KEY'],
            'PUSHER_APP_SECRET' => $root['COOLIFY_PUSHER_APP_SECRET'],
            'ROOT_USERNAME' => $root['COOLIFY_ROOT_USERNAME'],
            'ROOT_USER_EMAIL' => $root['COOLIFY_ROOT_USER_EMAIL'],
            'ROOT_USER_PASSWORD' => $root['COOLIFY_ROOT_USER_PASSWORD'],
            'REGISTRY_URL' => 'docker.io',
        ];
    }

    /**
     * @param array<string, string> $root
     * @return array<string, string>
     */
    public function pelicanRuntime(array $root): array
    {
        return [
            'APP_ENV' => $root['APP_ENV'],
            'APP_DEBUG' => $root['APP_ENV'] === 'local' ? 'true' : 'false',
            'APP_KEY' => $root['PELICAN_RUNTIME_APP_KEY'],
            'APP_URL' => $root['PELICAN_RUNTIME_URL'],
            'APP_INSTALLED' => 'false',
            'LE_EMAIL' => $root['PELICAN_LE_EMAIL'],
            'PELICAN_DB_DATABASE' => $root['PELICAN_DB_DATABASE'],
            'PELICAN_DB_USERNAME' => $root['PELICAN_DB_USERNAME'],
            'PELICAN_DB_PASSWORD' => $root['PELICAN_DB_PASSWORD'],
            'PELICAN_DB_ROOT_PASSWORD' => $root['PELICAN_DB_ROOT_PASSWORD'],
            'PELICAN_REDIS_PASSWORD' => $root['PELICAN_REDIS_PASSWORD'],
        ];
    }

    public function pelicanComposeOverride(): string
    {
        return <<<'YAML'
services:
  database:
    environment:
      MYSQL_ROOT_PASSWORD: "${PELICAN_DB_ROOT_PASSWORD}"
      MYSQL_PASSWORD: "${PELICAN_DB_PASSWORD}"
      MYSQL_DATABASE: "${PELICAN_DB_DATABASE}"
      MYSQL_USER: "${PELICAN_DB_USERNAME}"
  cache:
    command: ["redis-server", "--save", "20", "1", "--loglevel", "warning", "--requirepass", "${PELICAN_REDIS_PASSWORD}"]
  panel:
    environment:
      APP_URL: "${APP_URL}"
      APP_KEY: "${APP_KEY}"
      APP_ENV: "${APP_ENV}"
      APP_DEBUG: "${APP_DEBUG}"
      LE_EMAIL: "${LE_EMAIL}"
      DB_CONNECTION: "mariadb"
      DB_HOST: "database"
      DB_PORT: "3306"
      DB_DATABASE: "${PELICAN_DB_DATABASE}"
      DB_USERNAME: "${PELICAN_DB_USERNAME}"
      DB_PASSWORD: "${PELICAN_DB_PASSWORD}"
      CACHE_STORE: "redis"
      SESSION_DRIVER: "redis"
      QUEUE_CONNECTION: "redis"
      REDIS_HOST: "cache"
      REDIS_PASSWORD: "${PELICAN_REDIS_PASSWORD}"
YAML.PHP_EOL;
    }

    /**
     * @param array<string, string> $root
     * @return array<string, string>
     */
    public function generatedFiles(array $root): array
    {
        return [
            'darkxnet-integration/.env' => EnvFile::serialize(
                $this->integrationRuntime($root),
                'Generated from the DARKXNET root .env. Do not edit; do not commit.'
            ),
            'pnlcs/.env' => EnvFile::serialize(
                $this->pnlcsRuntime($root),
                'Generated from the DARKXNET root .env. Do not edit; do not commit.'
            ),
            'coolify/.env' => EnvFile::serialize(
                $this->coolifyRuntime($root),
                'Generated from the DARKXNET root .env. Do not edit; do not commit.'
            ),
            'pelican/.env' => EnvFile::serialize(
                $this->pelicanRuntime($root),
                'Generated from the DARKXNET root .env. Do not edit; do not commit.'
            ),
            'pelican/compose.override.yml' => $this->pelicanComposeOverride(),
        ];
    }

    /**
     * @param array<string, string> $values
     */
    public function writeFiles(string $rootPath, string $relativeDirectory, array $values, bool $overwrite): array
    {
        $directory = $this->resolveDirectory($rootPath, $relativeDirectory);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create configuration directory: {$directory}");
        }
        $this->securePath($directory, true);
        $files = $this->generatedFiles($values);
        $targets = [];
        foreach ($files as $relativePath => $contents) {
            $target = $directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $targets[$target] = $contents;
        }

        $collisions = array_filter(array_keys($targets), 'file_exists');
        if ($collisions !== [] && !$overwrite) {
            throw new RuntimeException(
                'Refusing to overwrite generated configuration. Use --overwrite after reviewing the existing files.'
            );
        }

        $written = [];
        foreach ($targets as $target => $contents) {
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
                throw new RuntimeException("Unable to create configuration directory: {$parent}");
            }
            $this->securePath($parent, true);

            $temporary = $target.'.tmp-'.bin2hex(random_bytes(6));
            if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
                throw new RuntimeException("Unable to write temporary configuration: {$temporary}");
            }
            @chmod($temporary, 0600);

            $backup = null;
            if (is_file($target)) {
                $backup = $target.'.backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
                if (!copy($target, $backup)) {
                    @unlink($temporary);
                    throw new RuntimeException("Unable to back up existing configuration: {$target}");
                }
                $this->securePath($backup, false);
                if (PHP_OS_FAMILY === 'Windows' && !unlink($target)) {
                    @unlink($temporary);
                    throw new RuntimeException("Unable to replace existing configuration: {$target}");
                }
            }

            if (!rename($temporary, $target)) {
                @unlink($temporary);
                if ($backup !== null && PHP_OS_FAMILY === 'Windows' && !is_file($target)) {
                    copy($backup, $target);
                }
                throw new RuntimeException("Unable to finalize configuration: {$target}");
            }
            $this->securePath($target, false);
            $written[] = ['path' => $target, 'backup' => $backup];
        }

        return $written;
    }

    public function resolveDirectory(string $rootPath, string $relativeDirectory): string
    {
        if ($relativeDirectory === '' || $this->isAbsolutePath($relativeDirectory)
            || preg_match('~(^|[\\\\/])\.\.([\\\\/]|$)~', $relativeDirectory)) {
            throw new RuntimeException('Generated configuration directory must be a safe relative path.');
        }

        return rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR
            .str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativeDirectory);
    }

    private function isEnabled(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['true', '1', 'yes', 'on'], true);
    }

    /**
     * @param list<string> $errors
     */
    private function validateUrl(string $value, string $key, bool $requireHttps, array &$errors): void
    {
        if ($value === '') {
            $errors[] = "{$key} must be a valid URL.";
            return;
        }

        $parts = parse_url($value);
        if ($parts === false || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            $errors[] = "{$key} must be an absolute HTTP(S) URL.";
            return;
        }
        if ($requireHttps && $parts['scheme'] !== 'https') {
            $errors[] = "{$key} must use HTTPS when APP_ENV=production.";
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            $errors[] = "{$key} must not contain embedded credentials.";
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            $errors[] = "{$key} must not contain a query string or fragment.";
        }
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
    }

    private function securePath(string $path, bool $directory): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            if (!@chmod($path, $directory ? 0700 : 0600)) {
                throw new RuntimeException("Unable to restrict permissions on configuration path: {$path}");
            }
            return;
        }

        $username = getenv('USERNAME');
        if ($username === false || $username === '') {
            throw new RuntimeException('USERNAME is unavailable; cannot safely set Windows configuration ACLs.');
        }
        $domain = getenv('USERDOMAIN');
        $identity = $domain !== false && $domain !== '' ? $domain.'\\'.$username : $username;
        $permission = $directory ? '(OI)(CI)(F)' : '(F)';
        $command = [
            'icacls',
            $path,
            '/inheritance:r',
            '/grant:r',
            $identity.':'.$permission,
            'SYSTEM:'.$permission,
            'BUILTIN\\Administrators:'.$permission,
        ];
        $pipes = [];
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start icacls for secure configuration permissions.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException(
                'Unable to restrict Windows configuration ACLs: '.trim((string) $stderr.' '.(string) $stdout)
            );
        }
    }
}
