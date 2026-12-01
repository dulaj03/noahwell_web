<?php
/**
 * NOAHVELLE Public Storefront Settings API
 * Returns active seasonal effect configuration for the storefront.
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

try {
    $webDb = Database::getWebConnection();
    $settings = get_seasonal_settings($webDb);
    $settings['shipping'] = get_shipping_settings($webDb);
    send_json_response([
        'status' => 'success',
        'data'   => $settings
    ]);
} catch (Exception $e) {
    send_json_response([
        'status'  => 'error',
        'message' => $e->getMessage()
    ], 500);
}
