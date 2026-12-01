<?php
/**
 * NOAHVELLE — Payment Gateway API (Mintpay v2.1 & Koko QA)
 * Actions:
 *   POST ?action=initiate        — Initiates Mintpay session or Koko signed POST (rolls back draft order on error)
 *   GET  ?action=verify_mintpay  — Verifies Mintpay payment status via status-purchase API
 *   POST ?action=koko_callback   — Receives Koko server-to-server callback (_responseUrl)
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

$config = require __DIR__ . '/../config/payment_config.php';
$webDb  = Database::getWebConnection();
$posDb  = Database::getPosConnection();
$input  = get_json_input();
$action = $_GET['action'] ?? ($input['action'] ?? '');

// Ensure gateway_reference column exists
try {
    $col = $webDb->query("SHOW COLUMNS FROM orders LIKE 'gateway_reference'")->fetch();
    if (!$col) {
        $webDb->exec("ALTER TABLE orders ADD COLUMN gateway_reference VARCHAR(120) NULL AFTER payment_status");
    }
} catch (Exception $e) {}

function get_site_base_url(): string {
    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script   = $_SERVER['SCRIPT_NAME'] ?? '/backend/api/payment_gateway.php';
    $rootPath = preg_replace('#/backend/api/.*$#', '', $script);
    return $scheme . '://' . $host . $rootPath;
}

function rollback_failed_order(PDO $webDb, PDO $posDb, array $order, array $items): void {
    try {
        $orderId = (int) ($order['id'] ?? 0);
        if ($orderId <= 0) return;

        // Restore variation stock in POS DB
        $restoreStmt = $posDb->prepare("
            UPDATE products_variations
            SET stock = stock + ?
            WHERE product_id = ? AND (size = ? OR ? = '')
            LIMIT 1
        ");
        foreach ($items as $it) {
            $qty = max(1, (int) ($it['quantity'] ?? 1));
            $pid = (int) ($it['product_id'] ?? 0);
            $sz  = (string) ($it['size'] ?? '');
            if ($pid > 0) {
                $restoreStmt->execute([$qty, $pid, $sz, $sz]);
            }
        }

        // Remove draft order so failed gateway attempts never appear in Admin Panel
        $webDb->prepare("DELETE FROM order_items WHERE order_id = ?")->execute([$orderId]);
        $webDb->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
    } catch (Exception $e) {
        // Best-effort cleanup
    }
}

try {
    // --------------------------------------------------------
    // 1. INITIATE GATEWAY SESSION
    // --------------------------------------------------------
    if ($action === 'initiate') {
        $orderNumber = trim((string) ($input['order_number'] ?? ''));
        $method      = trim((string) ($input['payment_method'] ?? 'payhere'));

        if ($orderNumber === '') {
            send_json_response(['status' => 'error', 'message' => 'Missing order_number'], 400);
        }

        $oStmt = $webDb->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
        $oStmt->execute([$orderNumber]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            send_json_response(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $iStmt = $webDb->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $iStmt->execute([(int) $order['id']]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        $baseUrl = get_site_base_url();

        // ── A. MINTPAY (Web Integration v2.1) ──
        if ($method === 'mintpay') {
            $mp       = $config['mintpay'];
            $endpoint = rtrim($mp['base_url'], '/') . '/api/v2/purchase/merchant-gateway/';

            // Mintpay staging WAF rejects http://localhost / 127.0.0.1 in success_url/fail_url
            $isLocal    = (bool) preg_match('#^https?://(localhost|127\.0\.0\.1)(:|/|$)#i', $baseUrl);
            $returnBase = ($isLocal && !empty($mp['staging_return_base']))
                ? rtrim($mp['staging_return_base'], '/')
                : $baseUrl;

            $nowStr = date('Y-m-d H:i:s');
            $productsPayload = [];
            foreach ($items as $it) {
                $productsPayload[] = [
                    'name'         => $it['product_name'],
                    'product_id'   => (string) $it['product_id'],
                    'sku'          => (string) ($it['size'] ?: 'Standard'),
                    'quantity'     => (string) max(1, (int) $it['quantity']),
                    'unit_price'   => number_format((float) $it['unit_price'], 4, '.', ''),
                    'created_date' => $nowStr,
                    'updated_date' => $nowStr,
                ];
            }

            $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            if ($clientIp === '::1') $clientIp = '127.0.0.1';
            $fwdIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $clientIp;

            $payload = [
                'merchant_id'        => $mp['merchant_id'],
                'order_id'           => $order['order_number'],
                'total_price'        => number_format((float) $order['total_amount'], 4, '.', ''),
                'channel'            => 'ONL',
                'checkout_option'    => 'WEB',
                'customer_email'     => $order['customer_email'],
                'customer_telephone' => preg_replace('/\s+/', '', $order['customer_phone']),
                'ip'                 => $clientIp,
                'x_forwarded_for'    => $fwdIp,
                'delivery_street'    => $order['shipping_address'],
                'delivery_region'    => $order['city'] ?: 'Colombo',
                'delivery_postcode'  => $order['postal_code'] ?: '00100',
                'cart_created_date'  => date('Y-m-d H:i:s', strtotime($order['created_at'] ?: 'now')),
                'cart_updated_date'  => $nowStr,
                'success_url'        => $returnBase . '/pages/checkout.html?gateway=mintpay&status=success&order=' . urlencode($order['order_number']),
                'fail_url'           => $returnBase . '/pages/checkout.html?gateway=mintpay&status=fail&order=' . urlencode($order['order_number']),
                'products'           => $productsPayload,
            ];

            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload),
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Token ' . $mp['api_token'],
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_TIMEOUT        => 25,
            ]);
            $respRaw  = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            $resp         = json_decode((string) $respRaw, true);
            $checkoutLink = $resp['data']['checkout_link'] ?? '';
            $purchaseUid  = $resp['data']['uid'] ?? ($resp['data']['id'] ?? '');

            if ($httpCode >= 200 && $httpCode < 300 && $checkoutLink !== '') {
                if ($purchaseUid !== '') {
                    $upd = $webDb->prepare("UPDATE orders SET gateway_reference = ? WHERE id = ?");
                    $upd->execute([$purchaseUid, (int) $order['id']]);
                }
                send_json_response([
                    'status'       => 'success',
                    'mode'         => 'redirect',
                    'redirect_url' => $checkoutLink,
                    'purchase_id'  => $purchaseUid,
                    'order_number' => $order['order_number'],
                ]);
            }

            // Roll back draft order so failed gateway attempts don't show in Admin Panel
            rollback_failed_order($webDb, $posDb, $order, $items);

            $errDetail = is_array($resp) ? ($resp['data'] ?? ($resp['message'] ?? 'Gateway rejected request')) : ($curlErr ?: 'Gateway returned HTTP ' . $httpCode);
            send_json_response([
                'status'  => 'error',
                'message' => 'Mintpay gateway error (' . $httpCode . '): ' . (is_string($errDetail) ? $errDetail : json_encode($errDetail)),
            ], 502);
        }

        // ── B. KOKO: Buy Now Pay Later ──
        if ($method === 'koko') {
            $kk          = $config['koko'];
            $totalFloat  = (float) $order['total_amount'];
            if ($totalFloat <= 0) {
                rollback_failed_order($webDb, $posDb, $order, $items);
                send_json_response(['status' => 'error', 'message' => 'Order amount must be greater than zero.'], 400);
            }
            $amount      = number_format($totalFloat, 2, '.', '');
            $currency    = $kk['currency'] ?: 'LKR';
            $pluginName  = $kk['plugin_name'];
            $pluginVer   = $kk['plugin_version'];

            // Clean URLs with NO ? or & query parameters
            $returnUrl   = $baseUrl . '/pages/koko-return.html';
            $cancelUrl   = $baseUrl . '/pages/koko-cancel.html';
            $responseUrl = $baseUrl . '/backend/api/koko_callback.php';

            // 6-digit numeric orderId & merchantId-prefixed reference
            $kokoOrderId = (string) random_int(100000, 999999);
            $rand6       = (string) random_int(100000, 999999);
            $reference   = $kk['merchant_id'] . $rand6 . '-' . $kokoOrderId;

            // Persist kokoOrderId in gateway_reference so callback/verify maps back to this order
            $webDb->prepare("UPDATE orders SET gateway_reference = ? WHERE id = ?")->execute([$kokoOrderId, (int) $order['id']]);

            $nameParts   = preg_split('/\s+/', trim($order['customer_name']), 2);
            $firstName   = $nameParts[0] ?? 'Customer';
            $lastName    = $nameParts[1] ?? $firstName;
            $email       = $order['customer_email'];
            $description = 'NOAHVELLE Order ' . $order['order_number'];
            $mobileNo    = preg_replace('/\D+/', '', (string) $order['customer_phone']);

            // Exact 15-field concatenation order (no separators)
            $dataString = $kk['merchant_id'] . $amount . $currency . $pluginName . $pluginVer .
                          $returnUrl . $cancelUrl . $kokoOrderId . $reference .
                          $firstName . $lastName . $email . $description .
                          $kk['api_key'] . $responseUrl;

            $rawSig = '';
            $signOk = openssl_sign($dataString, $rawSig, $kk['private_key'], OPENSSL_ALGO_SHA256);
            if (!$signOk) {
                rollback_failed_order($webDb, $posDb, $order, $items);
                send_json_response(['status' => 'error', 'message' => 'Could not sign Koko payment request'], 500);
            }
            $signature = base64_encode($rawSig);

            // Compute 3-part interest-free instalment split (exact cents, remainder on 1st)
            $totalCents = (int) round($totalFloat * 100);
            $baseCents  = intdiv($totalCents, 3);
            $remCents   = $totalCents - ($baseCents * 3);
            $instalments = [
                number_format(($baseCents + $remCents) / 100, 2, '.', ''),
                number_format($baseCents / 100, 2, '.', ''),
                number_format($baseCents / 100, 2, '.', ''),
            ];

            $kokoFields = [
                '_mId'           => $kk['merchant_id'],
                'api_key'        => $kk['api_key'],
                '_returnUrl'     => $returnUrl,
                '_responseUrl'   => $responseUrl,
                '_cancelUrl'     => $cancelUrl,
                '_currency'      => $currency,
                '_amount'        => $amount,
                '_reference'     => $reference,
                '_pluginName'    => $pluginName,
                '_pluginVersion' => $pluginVer,
                '_orderId'       => $kokoOrderId,
                '_firstName'     => $firstName,
                '_lastName'      => $lastName,
                '_email'         => $email,
                '_description'   => $description,
                '_mobileNo'      => $mobileNo,
                'dataString'     => $dataString,
                'signature'      => $signature,
            ];

            // Pre-flight check to prevent sending customer to a raw 500 JSON page or saving a ghost order
            $ch = curl_init($kk['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($kokoFields),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT        => 20,
            ]);
            $kResp  = curl_exec($ch);
            $kCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $kRedir = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);

            if ($kCode >= 300 && $kCode < 400 && !empty($kRedir)) {
                send_json_response([
                    'status'       => 'success',
                    'mode'         => 'redirect',
                    'redirect_url' => $kRedir,
                    'actionUrl'    => $kk['endpoint'],
                    'order_number' => $order['order_number'],
                    'orderId'      => $kokoOrderId,
                    'reference'    => $reference,
                    'amount'       => $amount,
                    'currency'     => $currency,
                    'instalments'  => $instalments,
                    'formFields'   => $kokoFields,
                ]);
            }

            if ($kCode >= 200 && $kCode < 300 && stripos((string) $kResp, 'SYSTEM_ERROR') === false) {
                send_json_response([
                    'status'       => 'success',
                    'mode'         => 'form_post',
                    'actionUrl'    => $kk['endpoint'],
                    'action_url'   => $kk['endpoint'],
                    'order_number' => $order['order_number'],
                    'orderId'      => $kokoOrderId,
                    'reference'    => $reference,
                    'amount'       => $amount,
                    'currency'     => $currency,
                    'instalments'  => $instalments,
                    'formFields'   => $kokoFields,
                    'fields'       => $kokoFields,
                ]);
            }

            // Koko QA returned 500 SYSTEM_ERROR — roll back draft order so Admin Panel stays clean
            rollback_failed_order($webDb, $posDb, $order, $items);
            send_json_response([
                'status'  => 'error',
                'message' => 'Koko QA server (qaapi.paykoko.com) returned SYSTEM_ERROR (' . $kCode . '). Your order was not placed. Please contact Koko Merchant Support to verify the QA environment / credentials.',
            ], 502);
        }

        // ── C. PAYHERE (Direct confirmation until PayHere merchant keys are configured) ──
        send_json_response([
            'status'       => 'success',
            'mode'         => 'confirm',
            'order_number' => $order['order_number'],
        ]);
    }

    // --------------------------------------------------------
    // 2. VERIFY MINTPAY PAYMENT STATUS (Step A3 of Mintpay v2.1)
    // --------------------------------------------------------
    if ($action === 'verify_mintpay') {
        $orderNumber = trim((string) ($_GET['order'] ?? ''));
        if ($orderNumber === '') {
            send_json_response(['status' => 'error', 'message' => 'Missing order number'], 400);
        }

        $oStmt = $webDb->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
        $oStmt->execute([$orderNumber]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            send_json_response(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $purchaseId = trim((string) ($order['gateway_reference'] ?? ''));
        if ($purchaseId === '') {
            send_json_response([
                'status'         => 'success',
                'payment_status' => $order['payment_status'],
                'order_number'   => $order['order_number'],
            ]);
        }

        $mp = $config['mintpay'];
        $statusUrl = rtrim($mp['base_url'], '/') . '/api/v2/purchase/merchant-gateway/status-purchase/?' . http_build_query([
            'merchant_id' => $mp['merchant_id'],
            'purchase_id' => $purchaseId,
        ]);

        $ch = curl_init($statusUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Authorization: Token ' . $mp['api_token'],
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT        => 20,
        ]);
        $respRaw = curl_exec($ch);
        curl_close($ch);
        $resp = json_decode((string) $respRaw, true);

        $gwStatus = $resp['data']['status'] ?? '';
        $newPayStatus = $order['payment_status'];
        if (strcasecmp($gwStatus, 'Approved') === 0) {
            $newPayStatus = 'paid';
            $webDb->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'processing' WHERE id = ?")->execute([(int) $order['id']]);
        } elseif (strcasecmp($gwStatus, 'Rejected') === 0) {
            $newPayStatus = 'failed';
            $webDb->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?")->execute([(int) $order['id']]);
        }

        send_json_response([
            'status'         => 'success',
            'gateway_status' => $gwStatus,
            'payment_status' => $newPayStatus,
            'order_number'   => $order['order_number'],
        ]);
    }

    // --------------------------------------------------------
    // 2b. VERIFY KOKO PAYMENT STATUS (Merchant Order View API V1.0)
    // --------------------------------------------------------
    if ($action === 'verify_koko') {
        $orderNumber = trim((string) ($_GET['order'] ?? ''));
        if ($orderNumber === '') {
            send_json_response(['status' => 'error', 'message' => 'Missing order number'], 400);
        }

        $oStmt = $webDb->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
        $oStmt->execute([$orderNumber]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            send_json_response(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $kk = $config['koko'];
        $ovEndpoint = preg_replace('#/orderCreate$#', '/orderView', $kk['endpoint']);
        $ovDataString = $kk['merchant_id'] . $kk['plugin_name'] . $kk['plugin_version'] . $orderNumber . $kk['api_key'];
        $ovSig = '';
        openssl_sign($ovDataString, $ovSig, $kk['private_key'], OPENSSL_ALGO_SHA256);

        $ch = curl_init($ovEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                '_mId'           => $kk['merchant_id'],
                '_pluginName'    => $kk['plugin_name'],
                '_pluginVersion' => $kk['plugin_version'],
                'api_key'        => $kk['api_key'],
                '_orderId'       => $orderNumber,
                'signature'      => base64_encode($ovSig),
            ]),
            CURLOPT_TIMEOUT        => 20,
        ]);
        $respRaw = curl_exec($ch);
        curl_close($ch);
        $resp = json_decode((string) $respRaw, true);

        $gwStatus = strtoupper((string) ($resp['status'] ?? ''));
        $trnId    = trim((string) ($resp['trnId'] ?? ''));
        $newPayStatus = $order['payment_status'];

        if ($gwStatus === 'SUCCESS') {
            $newPayStatus = 'paid';
            $webDb->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'processing', gateway_reference = COALESCE(?, gateway_reference) WHERE id = ?")
                  ->execute([$trnId ?: null, (int) $order['id']]);
        } elseif ($gwStatus === 'FAILED') {
            $newPayStatus = 'failed';
            $webDb->prepare("UPDATE orders SET payment_status = 'failed', gateway_reference = COALESCE(?, gateway_reference) WHERE id = ?")
                  ->execute([$trnId ?: null, (int) $order['id']]);
        }

        send_json_response([
            'status'         => 'success',
            'gateway_status' => $gwStatus,
            'payment_status' => $newPayStatus,
            'order_number'   => $order['order_number'],
        ]);
    }

    // --------------------------------------------------------
    // 3. KOKO CALLBACK (_responseUrl)
    // --------------------------------------------------------
    if ($action === 'koko_callback') {
        $kk        = $config['koko'];
        $orderId   = trim((string) ($_POST['orderId'] ?? ($_GET['orderId'] ?? '')));
        $trnId     = trim((string) ($_POST['trnId'] ?? ($_GET['trnId'] ?? '')));
        $status    = strtoupper(trim((string) ($_POST['status'] ?? ($_GET['status'] ?? ''))));
        $desc      = trim((string) ($_POST['desc'] ?? ''));
        $signature = trim((string) ($_POST['signature'] ?? ''));

        if ($orderId === '') {
            send_json_response(['status' => 'error', 'message' => 'Missing orderId'], 400);
        }

        if ($signature !== '') {
            $verifyStr = $orderId . $trnId . $status . $desc;
            $sigBin    = base64_decode($signature, true);
            if ($sigBin !== false) {
                $ok = openssl_verify($verifyStr, $sigBin, $kk['public_key'], OPENSSL_ALGO_SHA256);
                if ($ok !== 1) {
                    send_json_response(['status' => 'error', 'message' => 'Invalid signature'], 403);
                }
            }
        }

        if ($status === 'SUCCESS') {
            $webDb->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'processing', gateway_reference = ? WHERE order_number = ?")
                  ->execute([$trnId ?: null, $orderId]);
        } else {
            $webDb->prepare("UPDATE orders SET payment_status = 'failed', gateway_reference = ? WHERE order_number = ?")
                  ->execute([$trnId ?: null, $orderId]);
        }

        send_json_response(['status' => 'success']);
    }

    send_json_response(['status' => 'error', 'message' => 'Invalid payment gateway action'], 400);

} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
