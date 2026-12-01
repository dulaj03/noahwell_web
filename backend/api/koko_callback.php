<?php
/**
 * NOAHVELLE — Clean Koko Server-to-Server Callback Endpoint
 * Route: /backend/api/koko_callback.php (no ? or & query params)
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

$config = require __DIR__ . '/../config/payment_config.php';
$webDb  = Database::getWebConnection();

try {
    $kk        = $config['koko'];
    $orderId   = trim((string) ($_POST['orderId'] ?? ($_GET['orderId'] ?? '')));
    $trnId     = trim((string) ($_POST['trnId'] ?? ($_GET['trnId'] ?? '')));
    $status    = strtoupper(trim((string) ($_POST['status'] ?? ($_GET['status'] ?? ''))));
    $signature = trim((string) ($_POST['signature'] ?? ''));

    if ($orderId === '') {
        send_json_response(['status' => 'error', 'message' => 'Missing orderId'], 400);
    }

    // Verify signature (Base64) over ${orderId}${trnId}${status} using KOKO_PUBLIC_KEY and RSA-SHA256
    if ($signature !== '' && !empty($kk['public_key'])) {
        $verifyStr = $orderId . $trnId . $status;
        $sigBin    = base64_decode($signature, true);
        if ($sigBin === false || openssl_verify($verifyStr, $sigBin, $kk['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            send_json_response(['status' => 'error', 'message' => 'Invalid signature'], 403);
        }
    }

    $newStatus = ($status === 'SUCCESS') ? 'paid' : 'failed';
    $stmt = $webDb->prepare("
        UPDATE orders
        SET payment_status = ?,
            order_status = CASE WHEN ? = 'paid' THEN 'processing' ELSE order_status END,
            gateway_reference = COALESCE(?, gateway_reference)
        WHERE order_number = ? OR gateway_reference = ?
    ");
    $stmt->execute([$newStatus, $newStatus, $trnId ?: null, $orderId, $orderId]);

    send_json_response(['status' => 'success', 'payment_status' => $newStatus], 200);
} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
