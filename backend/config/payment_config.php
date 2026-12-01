<?php
/**
 * NOAHVELLE — Payment Gateway Configuration
 * Loads credentials from project-root .env (never exposed to frontend).
 */

$envPath = dirname(__DIR__, 2) . '/.env';
$env = [];
if (is_file($envPath) && is_readable($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $k = trim(substr($line, 0, $pos));
        $v = trim(substr($line, $pos + 1));
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }
        $v = str_replace('\n', "\n", $v);
        $env[$k] = $v;
    }
}

$getEnv = function (string $key, string $default = '') use ($env): string {
    if (isset($env[$key]) && $env[$key] !== '') return $env[$key];
    $val = getenv($key);
    return ($val !== false && $val !== '') ? (string) $val : $default;
};

return [
    'mintpay' => [
        'environment'         => str_contains($getEnv('MINTPAY_BASE_URL', 'https://stage.mintpay.lk'), 'stage') ? 'staging' : 'production',
        'base_url'            => $getEnv('MINTPAY_BASE_URL', 'https://stage.mintpay.lk'),
        'merchant_id'         => $getEnv('MINTPAY_MERCHANT_ID', 'sb0001'),
        'api_token'           => $getEnv('MINTPAY_API_TOKEN', ''),
        'staging_return_base' => $getEnv('MINTPAY_STAGING_RETURN_BASE', 'https://noahvelle.lk'),
    ],

    'koko' => [
        'environment'    => str_contains($getEnv('KOKO_ENDPOINT', 'https://qaapi.paykoko.com/api/merchants/orderCreate'), 'qaapi') ? 'qa' : 'production',
        'endpoint'       => $getEnv('KOKO_ENDPOINT', 'https://qaapi.paykoko.com/api/merchants/orderCreate'),
        'merchant_id'    => $getEnv('KOKO_MERCHANT_ID', ''),
        'api_key'        => $getEnv('KOKO_API_KEY', ''),
        'currency'       => $getEnv('KOKO_CURRENCY', 'LKR'),
        'plugin_name'    => $getEnv('KOKO_PLUGIN_NAME', 'customapi'),
        'plugin_version' => $getEnv('KOKO_PLUGIN_VERSION', '1.0.1'),
        'public_key'     => $getEnv('KOKO_PUBLIC_KEY', ''),
        'private_key'    => $getEnv('KOKO_PRIVATE_KEY', ''),
    ],
];
