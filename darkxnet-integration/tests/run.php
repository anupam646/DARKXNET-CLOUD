<?php

declare(strict_types=1);

use Darkxnet\Configuration\ConfigManager;
use Darkxnet\Configuration\EnvFile;
use Darkxnet\Pnlcs\PnlcsApiClient;
use Darkxnet\Pnlcs\PnlcsBillingApi;
use Darkxnet\Pnlcs\RazorpaySynchronizer;

require_once dirname(__DIR__).'/src/Configuration/EnvFile.php';
require_once dirname(__DIR__).'/src/Configuration/ConfigManager.php';
require_once dirname(__DIR__).'/src/Pnlcs/PnlcsApiClient.php';
require_once dirname(__DIR__).'/src/Pnlcs/PnlcsBillingApi.php';
require_once dirname(__DIR__).'/src/Pnlcs/RazorpaySynchronizer.php';

$tests = 0;
$failures = [];

$assert = static function (bool $condition, string $message) use (&$tests, &$failures): void {
    $tests++;
    if (!$condition) {
        $failures[] = $message;
    }
};

$fixture = [
    'APP_NAME' => 'DARKXNET CLOUD',
    'APP_ENV' => 'local',
    'APP_URL' => 'http://localhost:8080',
    'APP_KEY' => 'base64:integration-test',
    'DB_CONNECTION' => 'sqlite',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => 'darkxnet',
    'DB_USERNAME' => 'darkxnet',
    'DB_PASSWORD' => 'integration-db-secret',
    'PNLCS_ENABLED' => 'false',
    'PNLCS_API_URL' => '',
    'PNLCS_API_IDENTIFIER' => '',
    'PNLCS_API_SECRET' => '',
    'PNLCS_RUNTIME_URL' => 'http://localhost:8090',
    'PNLCS_RUNTIME_APP_KEY' => 'base64:pnlcs-key',
    'PNLCS_DB_HOST' => 'pnlcs-db',
    'PNLCS_DB_PORT' => '3306',
    'PNLCS_DB_DATABASE' => 'pnlcs',
    'PNLCS_DB_USERNAME' => 'pnlcs',
    'PNLCS_DB_PASSWORD' => 'pnlcs-db-secret',
    'PNLCS_QUEUE_CONNECTION' => 'sync',
    'COOLIFY_ENABLED' => 'false',
    'COOLIFY_API_URL' => '',
    'COOLIFY_API_TOKEN' => '',
    'COOLIFY_RUNTIME_URL' => 'http://localhost:8000',
    'COOLIFY_RUNTIME_APP_ID' => 'coolify-test-id',
    'COOLIFY_RUNTIME_APP_KEY' => 'base64:coolify-key',
    'COOLIFY_DB_HOST' => 'postgres',
    'COOLIFY_DB_PORT' => '5432',
    'COOLIFY_DB_DATABASE' => 'coolify',
    'COOLIFY_DB_USERNAME' => 'coolify',
    'COOLIFY_DB_PASSWORD' => 'coolify-db-secret',
    'COOLIFY_REDIS_PASSWORD' => 'coolify-redis-secret',
    'COOLIFY_PUSHER_APP_ID' => '123456',
    'COOLIFY_PUSHER_APP_KEY' => 'coolify-pusher-key',
    'COOLIFY_PUSHER_APP_SECRET' => 'coolify-pusher-secret',
    'COOLIFY_ROOT_USERNAME' => 'admin',
    'COOLIFY_ROOT_USER_EMAIL' => 'admin@example.test',
    'COOLIFY_ROOT_USER_PASSWORD' => 'coolify-admin-secret',
    'PELICAN_ENABLED' => 'false',
    'PELICAN_API_URL' => '',
    'PELICAN_APPLICATION_KEY' => '',
    'PELICAN_RUNTIME_URL' => 'http://localhost',
    'PELICAN_RUNTIME_APP_KEY' => 'base64:pelican-key',
    'PELICAN_LE_EMAIL' => 'ops@example.test',
    'PELICAN_DB_DATABASE' => 'panel',
    'PELICAN_DB_USERNAME' => 'pelican',
    'PELICAN_DB_PASSWORD' => 'pelican-db-secret',
    'PELICAN_DB_ROOT_PASSWORD' => 'pelican-root-secret',
    'PELICAN_REDIS_PASSWORD' => 'pelican-redis-secret',
    'MAIL_MAILER' => 'log',
    'MAIL_HOST' => '',
    'MAIL_PORT' => '587',
    'MAIL_USERNAME' => '',
    'MAIL_PASSWORD' => '',
    'MAIL_FROM_ADDRESS' => 'noreply@example.test',
    'MAIL_FROM_NAME' => 'DARKXNET CLOUD',
    'RAZORPAY_ENABLED' => 'false',
    'RAZORPAY_KEY_ID' => '',
    'RAZORPAY_KEY_SECRET' => '',
    'RAZORPAY_WEBHOOK_SECRET' => '',
    'RAZORPAY_TEST_MODE' => 'true',
    'DARKXNET_CONFIG_DIR' => 'runtime/generated',
];

$quoted = tempnam(sys_get_temp_dir(), 'darkxnet-env-');
file_put_contents($quoted, "NAME=\"DARKXNET CLOUD\" # inline comment\nTOKEN='abc#123'\nEMPTY=\n");
$parsed = EnvFile::read($quoted);
$assert(($parsed['NAME'] ?? '') === 'DARKXNET CLOUD', 'Parses double-quoted values with comments.');
$assert(($parsed['TOKEN'] ?? '') === 'abc#123', 'Preserves # inside single-quoted values.');
$assert(($parsed['EMPTY'] ?? null) === '', 'Parses empty values.');
unlink($quoted);

$manager = new ConfigManager();
$assert($manager->validate($fixture) === [], 'Accepts a valid local configuration with providers disabled.');

$badProvider = $fixture;
$badProvider['COOLIFY_ENABLED'] = 'true';
$errors = $manager->validate($badProvider);
$assert(count(array_filter($errors, static fn (string $error): bool => str_contains($error, 'COOLIFY_API_TOKEN'))) === 1, 'Requires Coolify credentials when the adapter is enabled.');

$badGateway = $fixture;
$badGateway['RAZORPAY_ENABLED'] = 'true';
$errors = $manager->validate($badGateway);
$assert(count(array_filter($errors, static fn (string $error): bool => str_contains($error, 'RAZORPAY_ENABLED requires PNLCS_ENABLED'))) === 1, 'Requires PNLCS integration before enabling centralized gateway sync.');

$badProduction = $fixture;
$badProduction['APP_ENV'] = 'production';
$errors = $manager->validate($badProduction);
$assert(count(array_filter($errors, static fn (string $error): bool => str_contains($error, 'APP_URL must use HTTPS'))) === 1, 'Requires HTTPS for production URLs.');

$globalClientKey = $fixture;
$globalClientKey['PELICAN_CLIENT_KEY'] = 'shared-client-key';
$errors = $manager->validate($globalClientKey);
$assert(count(array_filter($errors, static fn (string $error): bool => str_contains($error, 'PELICAN_CLIENT_KEY'))) === 1, 'Rejects a shared Pelican Client API key.');

$files = $manager->generatedFiles($fixture);
$integrationRuntime = $manager->integrationRuntime($fixture);
$assert(($integrationRuntime['SESSION_DRIVER'] ?? '') === 'database', 'Uses persistent database-backed sessions for the integration app.');
$assert(($integrationRuntime['SESSION_HTTP_ONLY'] ?? '') === 'true'
    && ($integrationRuntime['SESSION_SECURE_COOKIE'] ?? '') === 'false'
    && ($integrationRuntime['SESSION_SAME_SITE'] ?? '') === 'lax', 'Renders local session cookie protections without forcing HTTPS locally.');
$productionRuntime = $fixture;
$productionRuntime['APP_ENV'] = 'production';
$assert(($manager->integrationRuntime($productionRuntime)['SESSION_SECURE_COOKIE'] ?? '') === 'true', 'Requires secure session cookies for production.');
$assert(!str_contains($files['pnlcs/.env'], 'PNLCS_API_SECRET'), 'Does not inject PNLCS integration API secret into PNLCS runtime config.');
$assert(!str_contains($files['coolify/.env'], 'COOLIFY_API_TOKEN'), 'Does not inject Coolify API token into Coolify runtime config.');
$assert(!str_contains($files['pelican/.env'], 'PELICAN_APPLICATION_KEY'), 'Does not inject Pelican Application API key into Panel runtime config.');
$assert(str_contains($files['pelican/compose.override.yml'], '${PELICAN_DB_ROOT_PASSWORD}'), 'Overrides upstream Pelican compose placeholder with centralized root config interpolation.');
$assert(!str_contains($files['pelican/compose.override.yml'], 'SUPERNEEDSTOCHANGE'), 'Does not preserve upstream sample database credentials in generated override.');

$providerSecrets = $fixture;
$providerSecrets['PNLCS_API_SECRET'] = 'never-copy-this-pnlcs-api-secret';
$providerSecrets['COOLIFY_API_TOKEN'] = 'never-copy-this-coolify-token';
$providerSecrets['PELICAN_APPLICATION_KEY'] = 'never-copy-this-pelican-key';
$secretFiles = $manager->generatedFiles($providerSecrets);
$upstreamGenerated = implode("\n", array_intersect_key($secretFiles, array_flip([
    'pnlcs/.env',
    'coolify/.env',
    'pelican/.env',
    'pelican/compose.override.yml',
])));
$assert(!str_contains($upstreamGenerated, 'never-copy-this-pnlcs-api-secret'), 'Never emits PNLCS API secret into upstream runtime files.');
$assert(!str_contains($upstreamGenerated, 'never-copy-this-coolify-token'), 'Never emits Coolify API token into upstream runtime files.');
$assert(!str_contains($upstreamGenerated, 'never-copy-this-pelican-key'), 'Never emits Pelican Application key into upstream runtime files.');
$assert(str_contains($secretFiles['darkxnet-integration/.env'], 'never-copy-this-pnlcs-api-secret'), 'Keeps PNLCS adapter credentials in the protected integration runtime config.');
$assert(str_contains($secretFiles['darkxnet-integration/.env'], 'never-copy-this-coolify-token'), 'Keeps Coolify adapter credentials in the protected integration runtime config.');
$assert(str_contains($secretFiles['darkxnet-integration/.env'], 'never-copy-this-pelican-key'), 'Keeps Pelican Application key in the protected integration runtime config.');
$assert(!str_contains($secretFiles['darkxnet-integration/.env'], 'RAZORPAY_KEY_SECRET'), 'Does not inject payment gateway secrets into the integration runtime config.');

$gatewayConfiguration = $fixture;
$gatewayConfiguration['PNLCS_API_URL'] = 'https://billing.example.test';
$gatewayConfiguration['PNLCS_API_IDENTIFIER'] = 'test-identifier';
$gatewayConfiguration['PNLCS_API_SECRET'] = 'test-pnlcs-api-secret';
$gatewayConfiguration['APP_ENV'] = 'local';
$gatewayConfiguration['RAZORPAY_KEY_ID'] = 'rzp_test_id';
$gatewayConfiguration['RAZORPAY_KEY_SECRET'] = 'razorpay-key-secret';
$gatewayConfiguration['RAZORPAY_WEBHOOK_SECRET'] = 'razorpay-webhook-secret';
$gatewayConfiguration['RAZORPAY_TEST_MODE'] = 'true';
$responses = [
    [
        'status' => 200,
        'body' => json_encode([
            'result' => 'success',
            'parameters' => array_map(
                static fn (string $name): array => ['name' => $name, 'type' => $name === 'test_mode' ? 'yesno' : 'password'],
                ['key_id', 'key_secret', 'webhook_secret', 'test_mode']
            ),
        ], JSON_THROW_ON_ERROR),
    ],
    [
        'status' => 200,
        'body' => json_encode([
            'result' => 'success',
            'updated' => ['key_id', 'key_secret', 'webhook_secret', 'test_mode'],
        ], JSON_THROW_ON_ERROR),
    ],
];
$calls = [];
$transport = static function (string $method, string $url, array $headers, string $body) use (&$responses, &$calls): array {
    $calls[] = compact('method', 'url', 'headers', 'body');
    return array_shift($responses);
};
$pnlcsClient = new PnlcsApiClient($gatewayConfiguration, $transport);
$updated = (new RazorpaySynchronizer($pnlcsClient))->sync($gatewayConfiguration);
$assert(count($calls) === 2, 'Checks PNLCS module schema before updating gateway settings.');
$assert($calls[0]['method'] === 'GET' && str_contains($calls[0]['url'], '/api/v1/getmoduleconfigurationparameters?'), 'Uses the documented module schema GET endpoint.');
$assert($calls[1]['method'] === 'POST' && str_ends_with($calls[1]['url'], '/api/v1/updatemoduleconfiguration'), 'Uses the documented module settings POST endpoint.');
$assert(in_array('X-API-Secret: test-pnlcs-api-secret', $calls[0]['headers'], true), 'Sends PNLCS API secret only in the authentication header.');
$assert(in_array('key_secret', $updated, true) && !in_array('razorpay-key-secret', $updated, true), 'Returns updated setting names, never secret values.');
$posted = [];
parse_str($calls[1]['body'], $posted);
$assert(($posted['moduleType'] ?? '') === 'gateway' && ($posted['moduleName'] ?? '') === 'razorpay', 'Targets the verified PNLCS Razorpay module.');
$assert(($posted['parameters']['key_secret'] ?? '') === 'razorpay-key-secret', 'Sends secret via the documented form parameter body.');

$failedClient = new PnlcsApiClient($gatewayConfiguration, static fn (): array => [
    'status' => 403,
    'body' => 'Request rejected while processing test-pnlcs-api-secret',
]);
try {
    $failedClient->call('getmoduleconfigurationparameters', 'GET');
    $assert(false, 'Rejects non-successful PNLCS HTTP responses.');
} catch (RuntimeException $exception) {
    $assert(str_contains($exception->getMessage(), 'HTTP 403')
        && !str_contains($exception->getMessage(), 'test-pnlcs-api-secret'), 'Reports provider failure without echoing response content or credentials.');
}

$invalidOriginRejected = false;
try {
    $invalidOrigin = $gatewayConfiguration;
    $invalidOrigin['PNLCS_API_URL'] = 'https://billing.example.test/pnlcs';
    new PnlcsApiClient($invalidOrigin, static fn (): array => ['status' => 200, 'body' => '{}']);
} catch (RuntimeException $exception) {
    $invalidOriginRejected = str_contains($exception->getMessage(), 'origin');
}
$assert($invalidOriginRejected, 'Rejects PNLCS API URLs with a path to avoid ambiguous endpoint construction.');

$schemaCalls = 0;
$incompleteSchemaClient = new PnlcsApiClient($gatewayConfiguration, static function () use (&$schemaCalls): array {
    $schemaCalls++;
    return [
        'status' => 200,
        'body' => json_encode(['result' => 'success', 'parameters' => [['name' => 'key_id']]], JSON_THROW_ON_ERROR),
    ];
});
try {
    (new RazorpaySynchronizer($incompleteSchemaClient))->sync($gatewayConfiguration);
    $assert(false, 'Rejects an unexpected installed Razorpay module schema.');
} catch (RuntimeException $exception) {
    $assert(str_contains($exception->getMessage(), 'expected configuration schema'), 'Reports the schema mismatch without sending secrets.');
}
$assert($schemaCalls === 1, 'Does not update PNLCS when its schema differs from the verified fields.');

$billingCalls = [];
$billingResponses = [
    [
        'status' => 200,
        'body' => json_encode([
            'result' => 'success',
            'totalresults' => 1,
            'startnumber' => 0,
            'numreturned' => 1,
            'data' => [['id' => 5, 'client_id' => 42, 'status' => 'active']],
        ], JSON_THROW_ON_ERROR),
    ],
    [
        'status' => 200,
        'body' => json_encode([
            'result' => 'success',
            'products' => [
                ['id' => 7, 'name' => 'Visible product', 'hidden' => false, 'retired' => false],
                ['id' => 8, 'name' => 'Hidden product', 'hidden' => true, 'retired' => false],
            ],
        ], JSON_THROW_ON_ERROR),
    ],
    [
        'status' => 200,
        'body' => json_encode([
            'result' => 'success',
            'currencies' => [[
                'id' => 1,
                'code' => 'USD',
                'is_default' => true,
            ]],
        ], JSON_THROW_ON_ERROR),
    ],
];
$billingClient = new PnlcsApiClient($gatewayConfiguration, static function (
    string $method,
    string $url,
    array $headers,
    string $body
) use (&$billingCalls, &$billingResponses): array {
    $billingCalls[] = compact('method', 'url', 'headers', 'body');

    return array_shift($billingResponses);
});
$billingApi = new PnlcsBillingApi($billingClient);
$servicePage = $billingApi->listCustomerServices(42, 0, 50);
$catalog = $billingApi->listVisibleProducts();
$currencies = $billingApi->listCurrencies();
$assert(($servicePage['data'][0]['id'] ?? null) === 5, 'Reads PNLCS service pages through the documented client filter.');
$assert(str_contains($billingCalls[0]['url'], '/api/v1/getclientsproducts?')
    && str_contains($billingCalls[0]['url'], 'clientid=42')
    && str_contains($billingCalls[0]['url'], 'limitnum=50'), 'Uses the documented clientid and bounded page-size parameters.');
$assert(str_contains($billingCalls[1]['url'], '/api/v1/getproducts')
    && count($catalog) === 1, 'Filters hidden/retired PNLCS products using returned visibility fields.');
$assert(str_contains($billingCalls[2]['url'], '/api/v1/getcurrencies')
    && ($currencies[0]['code'] ?? null) === 'USD', 'Reads currency metadata without exposing exchange rates to the UI.');
$wrongOwnerClient = new PnlcsApiClient($gatewayConfiguration, static fn (): array => [
    'status' => 200,
    'body' => json_encode([
        'result' => 'success',
        'invoice' => ['id' => 9, 'client_id' => 99, 'status' => 'paid'],
    ], JSON_THROW_ON_ERROR),
]);
try {
    (new PnlcsBillingApi($wrongOwnerClient))->getInvoiceForCustomer(42, 9);
    $assert(false, 'Rejects an invoice owned by a different mapped PNLCS client.');
} catch (RuntimeException $exception) {
    $assert(str_contains($exception->getMessage(), 'does not belong'), 'Fails closed on a PNLCS invoice ownership mismatch.');
}

$temporaryRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'darkxnet-config-test-'.bin2hex(random_bytes(5));
mkdir($temporaryRoot, 0700, true);
$targetDirectory = $temporaryRoot.DIRECTORY_SEPARATOR.'generated';
mkdir($targetDirectory, 0700, true);
$existing = $targetDirectory.DIRECTORY_SEPARATOR.'pnlcs';
mkdir($existing, 0700, true);
$existingFile = $existing.DIRECTORY_SEPARATOR.'.env';
file_put_contents($existingFile, 'production-secret=keep-me'.PHP_EOL);
try {
    $manager->writeFiles($temporaryRoot, 'generated', $fixture, false);
    $assert(false, 'Refuses to overwrite an existing generated config by default.');
} catch (RuntimeException $exception) {
    $assert(str_contains($exception->getMessage(), 'Refusing to overwrite'), 'Explains config overwrite refusal.');
}
$assert(file_get_contents($existingFile) === 'production-secret=keep-me'.PHP_EOL, 'Preserves existing config after overwrite refusal.');
$assert($manager->resolveDirectory($temporaryRoot, 'runtime/generated') === $temporaryRoot.DIRECTORY_SEPARATOR.'runtime'.DIRECTORY_SEPARATOR.'generated', 'Resolves relative config directory under project root.');
try {
    $manager->resolveDirectory($temporaryRoot, '..\\outside');
    $assert(false, 'Rejects config paths that escape the project root.');
} catch (RuntimeException) {
    $assert(true, 'Rejects config paths that escape the project root.');
}

$freshRoot = $temporaryRoot.DIRECTORY_SEPARATOR.'fresh';
mkdir($freshRoot, 0700, true);
$written = $manager->writeFiles($freshRoot, 'runtime/generated', $fixture, false);
$assert(count($written) === 5, 'Writes the integration and three platform runtime env files plus Pelican Compose override.');
$generatedIntegration = $freshRoot.DIRECTORY_SEPARATOR.'runtime'.DIRECTORY_SEPARATOR.'generated'.DIRECTORY_SEPARATOR.'darkxnet-integration'.DIRECTORY_SEPARATOR.'.env';
$assert(is_file($generatedIntegration) && str_contains((string) file_get_contents($generatedIntegration), 'APP_NAME="DARKXNET CLOUD"'), 'Writes the integration app runtime config under the generated directory.');
$generatedPnlcs = $freshRoot.DIRECTORY_SEPARATOR.'runtime'.DIRECTORY_SEPARATOR.'generated'.DIRECTORY_SEPARATOR.'pnlcs'.DIRECTORY_SEPARATOR.'.env';
$assert(is_file($generatedPnlcs) && str_contains((string) file_get_contents($generatedPnlcs), 'APP_NAME="PNLCS"'), 'Writes PNLCS runtime config under the generated directory.');
$replaced = $manager->writeFiles($freshRoot, 'runtime/generated', $fixture, true);
$assert(count(array_filter($replaced, static fn (array $file): bool => $file['backup'] !== null)) === 5, 'Creates a backup for every generated file before overwrite.');

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($temporaryRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($iterator as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($temporaryRoot);

echo "Assertions: {$tests}".PHP_EOL;
if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, 'FAIL: '.$failure.PHP_EOL);
    }
    exit(1);
}
echo "All configuration manager tests passed.".PHP_EOL;
