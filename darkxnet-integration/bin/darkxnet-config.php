<?php

declare(strict_types=1);

use Darkxnet\Configuration\ConfigManager;
use Darkxnet\Configuration\EnvFile;

require_once dirname(__DIR__).'/src/Configuration/EnvFile.php';
require_once dirname(__DIR__).'/src/Configuration/ConfigManager.php';

$root = dirname(__DIR__, 2);
$arguments = $argv;
array_shift($arguments);
$command = array_shift($arguments) ?? 'help';
$options = [];
foreach ($arguments as $argument) {
    if (!str_starts_with($argument, '--')) {
        fwrite(STDERR, "Unexpected argument: {$argument}".PHP_EOL);
        exit(2);
    }
    [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, 'true');
    $options[$name] = $value;
}

$envPath = $options['env'] ?? ($root.DIRECTORY_SEPARATOR.'.env');
$envPath = str_starts_with($envPath, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $envPath)
    ? $envPath
    : $root.DIRECTORY_SEPARATOR.$envPath;

try {
    $manager = new ConfigManager();

    if ($command === 'help' || $command === '--help') {
        echo "DARKXNET configuration manager".PHP_EOL;
        echo "  php darkxnet-integration/bin/darkxnet-config.php init [--env=.env]".PHP_EOL;
        echo "  php darkxnet-integration/bin/darkxnet-config.php validate [--env=.env]".PHP_EOL;
        echo "  php darkxnet-integration/bin/darkxnet-config.php render [--env=.env] [--overwrite] [--yes]".PHP_EOL;
        echo "  php darkxnet-integration/bin/darkxnet-config.php sync-razorpay [--env=.env] --confirm".PHP_EOL;
        exit(0);
    }

    if ($command === 'init') {
        if (is_file($envPath)) {
            throw new RuntimeException("Refusing to replace existing root configuration: {$envPath}");
        }
        $template = EnvFile::read($root.DIRECTORY_SEPARATOR.'.env.example');
        $generated = [];
        foreach ([
            'APP_KEY',
            'PNLCS_RUNTIME_APP_KEY',
            'COOLIFY_RUNTIME_APP_KEY',
            'PELICAN_RUNTIME_APP_KEY',
        ] as $key) {
            if (($template[$key] ?? '') === '') {
                $template[$key] = 'base64:'.base64_encode(random_bytes(32));
                $generated[] = $key;
            }
        }
        foreach ([
            'DB_PASSWORD',
            'PNLCS_DB_PASSWORD',
            'COOLIFY_DB_PASSWORD',
            'COOLIFY_REDIS_PASSWORD',
            'COOLIFY_PUSHER_APP_KEY',
            'COOLIFY_PUSHER_APP_SECRET',
            'COOLIFY_ROOT_USER_PASSWORD',
            'PELICAN_DB_PASSWORD',
            'PELICAN_DB_ROOT_PASSWORD',
            'PELICAN_REDIS_PASSWORD',
        ] as $key) {
            if (($template[$key] ?? '') === '') {
                $template[$key] = bin2hex(random_bytes(32));
                $generated[] = $key;
            }
        }
        if (($template['COOLIFY_RUNTIME_APP_ID'] ?? '') === '') {
            $template['COOLIFY_RUNTIME_APP_ID'] = bin2hex(random_bytes(16));
            $generated[] = 'COOLIFY_RUNTIME_APP_ID';
        }
        if (($template['COOLIFY_PUSHER_APP_ID'] ?? '') === '') {
            $template['COOLIFY_PUSHER_APP_ID'] = (string) random_int(100000, 999999);
            $generated[] = 'COOLIFY_PUSHER_APP_ID';
        }

        $parent = dirname($envPath);
        if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
            throw new RuntimeException("Unable to create root configuration directory: {$parent}");
        }
        $handle = @fopen($envPath, 'x');
        if ($handle === false) {
            throw new RuntimeException("Refusing to replace existing root configuration: {$envPath}");
        }
        $contents = EnvFile::serialize($template, 'Local DARKXNET configuration. Keep private; generated values are not production credentials.');
        if (fwrite($handle, $contents) !== strlen($contents)) {
            fclose($handle);
            unlink($envPath);
            throw new RuntimeException("Unable to write root configuration: {$envPath}");
        }
        fclose($handle);
        try {
            $manager->secureFile($envPath);
        } catch (Throwable $exception) {
            @unlink($envPath);
            throw $exception;
        }
        echo "Created local root configuration: {$envPath}".PHP_EOL;
        echo 'Generated secret values (not displayed): '.implode(', ', $generated).PHP_EOL;
        echo 'Provider integrations remain disabled. Review values before any deployment.'.PHP_EOL;
        exit(0);
    }

    $manager->secureFile($envPath);
    $values = EnvFile::read($envPath);
    $errors = $manager->validate($values);
    if ($command === 'validate') {
        foreach (['PNLCS', 'COOLIFY', 'PELICAN'] as $provider) {
            $enabled = in_array(strtolower($values[$provider.'_ENABLED'] ?? 'false'), ['true', '1', 'yes', 'on'], true);
            echo $provider.': '.($enabled ? 'enabled' : 'disabled').PHP_EOL;
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                fwrite(STDERR, 'ERROR: '.$error.PHP_EOL);
            }
            exit(1);
        }
        echo 'Configuration is valid. No provider requests were made.'.PHP_EOL;
        exit(0);
    }

    if ($command === 'sync-razorpay') {
        if (!in_array(strtolower($options['confirm'] ?? 'false'), ['true', '1', 'yes', 'on'], true)) {
            throw new RuntimeException('Refusing to change live billing gateway settings without --confirm.');
        }
        if (!in_array(strtolower($values['PNLCS_ENABLED'] ?? 'false'), ['true', '1', 'yes', 'on'], true)
            || !in_array(strtolower($values['RAZORPAY_ENABLED'] ?? 'false'), ['true', '1', 'yes', 'on'], true)) {
            throw new RuntimeException('Set PNLCS_ENABLED=true and RAZORPAY_ENABLED=true before synchronizing.');
        }

        require_once dirname(__DIR__).'/src/Pnlcs/CurlHttpTransport.php';
        require_once dirname(__DIR__).'/src/Pnlcs/PnlcsApiClient.php';
        require_once dirname(__DIR__).'/src/Pnlcs/RazorpaySynchronizer.php';
        $client = new Darkxnet\Pnlcs\PnlcsApiClient($values);
        $updated = (new Darkxnet\Pnlcs\RazorpaySynchronizer($client))->sync($values);
        echo 'PNLCS confirmed Razorpay settings updated: '.implode(', ', $updated).PHP_EOL;
        echo 'Secret values were not displayed. PNLCS stores gateway settings encrypted.'.PHP_EOL;
        exit(0);
    }

    if ($command === 'render') {
        if ($errors !== []) {
            foreach ($errors as $error) {
                fwrite(STDERR, 'ERROR: '.$error.PHP_EOL);
            }
            exit(1);
        }
        if (isset($options['dry-run'])) {
            $directory = $manager->resolveDirectory($root, $values['DARKXNET_CONFIG_DIR']);
            foreach (array_keys($manager->generatedFiles($values)) as $path) {
                echo $directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path).PHP_EOL;
            }
            echo 'Dry run only. No configuration files were written.'.PHP_EOL;
            exit(0);
        }

        $overwrite = isset($options['overwrite']);
        if (isset($options['yes']) && !$overwrite) {
            throw new RuntimeException('--yes is only accepted together with --overwrite.');
        }
        if ($overwrite && !isset($options['yes'])) {
            fwrite(STDOUT, 'Overwrite generated files after creating backups? Type "yes": ');
            $answer = trim((string) fgets(STDIN));
            if ($answer !== 'yes') {
                echo 'Cancelled; no files were changed.'.PHP_EOL;
                exit(0);
            }
        }

        $written = $manager->writeFiles($root, $values['DARKXNET_CONFIG_DIR'], $values, $overwrite);
        foreach ($written as $file) {
            echo 'Generated: '.$file['path'].PHP_EOL;
            if ($file['backup'] !== null) {
                echo 'Backup: '.$file['backup'].PHP_EOL;
            }
        }
        echo 'Files are local configuration only. No upstream app was started or deployed.'.PHP_EOL;
        exit(0);
    }

    fwrite(STDERR, "Unknown command: {$command}".PHP_EOL);
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'ERROR: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
