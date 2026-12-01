<?php
/**
 * NOAHVELLE Orders API
 * Writes to: noahvelle_web.orders & noahvelle_web.order_items
 * Synchronizes with: noahvellepandan_pos.products_variations (deducts stock)
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
$posDb = Database::getPosConnection();
$input = get_json_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // ----------------------------------------------------
    // 1. PLACE A NEW ORDER (POST)
    // ----------------------------------------------------
    if ($method === 'POST') {
        $customerName = trim($input['name'] ?? ($input['customer_name'] ?? ''));
        $customerEmail = strtolower(trim($input['email'] ?? ($input['customer_email'] ?? '')));
        $customerPhone = trim($input['phone'] ?? ($input['customer_phone'] ?? ''));
        $shippingAddress = trim($input['address'] ?? ($input['shipping_address'] ?? ''));
        $city = trim($input['city'] ?? 'Colombo');
        $postalCode = trim($input['postal_code'] ?? '');
        $paymentMethod = trim((string) ($input['payment_method'] ?? 'payhere')); // 'koko', 'mintpay', 'payhere'
        $allowedMethods = ['koko', 'mintpay', 'payhere'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'payhere';
        }
        $items = $input['items'] ?? [];
        $notes = trim($input['notes'] ?? '');
        $userId = isset($_SESSION['web_user']) ? (int) $_SESSION['web_user']['id'] : null;

        if (empty($customerName) || empty($customerEmail) || empty($customerPhone) || empty($shippingAddress)) {
            send_json_response(['status' => 'error', 'message' => 'Please provide your full name, email, phone number, and delivery address.'], 400);
        }

        if (empty($items) || !is_array($items)) {
            send_json_response(['status' => 'error', 'message' => 'Your bag is empty.'], 400);
        }

        // Preload active offers so order prices match storefront offer prices
        $itemIds = array_values(array_filter(array_map(fn($it) => (int) ($it['id'] ?? ($it['product_id'] ?? 0)), $items), fn($id) => $id > 0));
        $offerMap = !empty($itemIds) ? get_active_product_offers_map($webDb, $itemIds) : [];

        // Validate items and calculate totals using real POS prices (with active offers)
        $subtotal = 0.00;
        $validatedItems = [];

        foreach ($items as $item) {
            $productId = (int) ($item['id'] ?? ($item['product_id'] ?? 0));
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $requestedSize = trim($item['size'] ?? '');
            $requestedColor = trim($item['color'] ?? '');

            // Fetch product from POS
            $prodStmt = $posDb->prepare("SELECT id, name, price, status FROM products WHERE id = ?");
            $prodStmt->execute([$productId]);
            $product = $prodStmt->fetch();

            if (!$product || $product['status'] !== 'active') {
                send_json_response(['status' => 'error', 'message' => "Item '{$item['name']}' is no longer available."], 400);
            }

            $pricing = apply_offer_to_product_price((float) $product['price'], $offerMap[$productId] ?? null);
            $unitPrice = (float) $pricing['price'];
            $lineTotal = $unitPrice * $qty;
            $subtotal += $lineTotal;

            // Find matching variation in POS
            $varStmt = $posDb->prepare("SELECT id, size, color, stock FROM products_variations 
                                        WHERE product_id = ? AND (size = ? OR ? = '') 
                                        LIMIT 1");
            $varStmt->execute([$productId, $requestedSize, $requestedSize]);
            $variation = $varStmt->fetch();

            $validatedItems[] = [
                'product_id' => $productId,
                'variation_id' => $variation ? $variation['id'] : null,
                'name' => $product['name'],
                'size' => $requestedSize ?: ($variation['size'] ?? 'Standard'),
                'color' => $requestedColor ?: ($variation['color'] ?? 'Standard'),
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'subtotal' => $lineTotal
            ];
        }

        // Calculate delivery fee using live DB shipping rules (by total item count & delivery type)
        $deliveryType = ($input['delivery_type'] ?? 'ship') === 'pickup' ? 'pickup' : 'ship';
        $totalItemCount = 0;
        foreach ($validatedItems as $vi) {
            $totalItemCount += (int) $vi['quantity'];
        }
        $shippingFee = calculate_shipping_fee($webDb, $totalItemCount, $deliveryType);
        $totalAmount = $subtotal + $shippingFee;

        // Generate luxury order number: NV-YYYYMMDD-XXXX
        $orderNumber = 'NV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        // Start transaction across databases
        $webDb->beginTransaction();
        $posDb->beginTransaction();

        try {
            // 1. Insert into noahvelle_web.orders
            $orderSql = "INSERT INTO orders (
                            order_number, user_id, customer_name, customer_email, customer_phone,
                            shipping_address, city, postal_code, subtotal, shipping_fee,
                            total_amount, payment_method, payment_status, order_status, notes
                         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?)";

            $stmt = $webDb->prepare($orderSql);
            $stmt->execute([
                $orderNumber, $userId, $customerName, $customerEmail, $customerPhone,
                $shippingAddress, $city, $postalCode, $subtotal, $shippingFee,
                $totalAmount, $paymentMethod, $notes
            ]);
            $orderId = (int) $webDb->lastInsertId();

            // 2. Insert items into noahvelle_web.order_items & decrement POS stock
            $itemSql = "INSERT INTO order_items (
                            order_id, product_id, variation_id, product_name, size, color,
                            unit_price, quantity, subtotal
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $itemStmt = $webDb->prepare($itemSql);

            $stockDeductStmt = $posDb->prepare("UPDATE products_variations 
                                                SET stock = GREATEST(0, stock - ?) 
                                                WHERE id = ?");

            foreach ($validatedItems as $vItem) {
                $itemStmt->execute([
                    $orderId, $vItem['product_id'], $vItem['variation_id'], $vItem['name'],
                    $vItem['size'], $vItem['color'], $vItem['unit_price'], $vItem['quantity'],
                    $vItem['subtotal']
                ]);

                // Decrement stock in POS inventory if variation exists
                if (!empty($vItem['variation_id'])) {
                    $stockDeductStmt->execute([$vItem['quantity'], $vItem['variation_id']]);
                }
            }

            // Commit both transactions
            $webDb->commit();
            $posDb->commit();

            send_json_response([
                'status' => 'success',
                'message' => 'Order placed successfully. Thank you for shopping with Noahvelle.',
                'order' => [
                    'id' => $orderId,
                    'order_number' => $orderNumber,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'subtotal' => $subtotal,
                    'shipping_fee' => $shippingFee,
                    'total_amount' => $totalAmount,
                    'payment_method' => $paymentMethod,
                    'items_count' => count($validatedItems),
                    'created_at' => date('Y-m-d H:i:s')
                ]
            ], 201);

        } catch (Exception $txException) {
            $webDb->rollBack();
            $posDb->rollBack();
            throw $txException;
        }
    }

    // ----------------------------------------------------
    // 2. GET ORDER DETAILS OR USER ORDER HISTORY (GET)
    // ----------------------------------------------------
    if (isset($_GET['order_number']) || isset($_GET['id'])) {
        $orderParam = $_GET['order_number'] ?? $_GET['id'];
        $sql = "SELECT * FROM orders WHERE (order_number = ? OR id = ?) LIMIT 1";
        $stmt = $webDb->prepare($sql);
        $stmt->execute([$orderParam, is_numeric($orderParam) ? (int)$orderParam : 0]);
        $order = $stmt->fetch();

        if (!$order) {
            send_json_response(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        // Fetch order items
        $itemsStmt = $webDb->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $itemsStmt->execute([$order['id']]);
        $order['items'] = $itemsStmt->fetchAll();

        send_json_response(['status' => 'success', 'data' => $order]);
    }

    // User's order list
    if (isset($_SESSION['web_user'])) {
        $userId = (int) $_SESSION['web_user']['id'];
        $stmt = $webDb->prepare("SELECT id, order_number, subtotal, shipping_fee, total_amount, payment_method, payment_status, order_status, shipping_address, city, created_at 
                                 FROM orders WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$userId]);
        $orders = $stmt->fetchAll();

        if (!empty($orders)) {
            $itemsStmt = $webDb->prepare("SELECT product_id, product_name, size, color, unit_price, quantity, subtotal 
                                          FROM order_items WHERE order_id = ?");
            foreach ($orders as &$ord) {
                $itemsStmt->execute([$ord['id']]);
                $ord['items'] = $itemsStmt->fetchAll();
            }
            unset($ord);
        }

        send_json_response(['status' => 'success', 'data' => $orders]);
    }

    send_json_response(['status' => 'error', 'message' => 'Unauthorized or missing order parameter'], 401);

} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
