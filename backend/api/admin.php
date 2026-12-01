<?php
/**
 * NOAHVELLE Admin Panel API
 * Strictly gated by PHP session + web_users.role = 'admin'
 * Manages both noahvelle_web (orders, users, reviews, newsletter, messages)
 * and noahvellepandan_pos (products, variations, categories).
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/photo_resolver.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
$posDb = Database::getPosConnection();
$input = get_json_input();
$action = $_GET['action'] ?? ($input['action'] ?? 'check');

/**
 * Verifies that the current session belongs to an active admin in web_users.
 * Terminates with 401/403 if not authorized.
 */
function require_admin(PDO $webDb): array {
    if (empty($_SESSION['admin_user']) || empty($_SESSION['admin_user']['id']) || empty($_SESSION['admin_authenticated'])) {
        send_json_response(['status' => 'error', 'message' => 'Admin authentication required'], 401);
    }

    $stmt = $webDb->prepare("SELECT id, first_name, last_name, email, role, is_active FROM web_users WHERE id = ? LIMIT 1");
    $stmt->execute([(int) $_SESSION['admin_user']['id']]);
    $user = $stmt->fetch();

    if (!$user || !$user['is_active'] || $user['role'] !== 'admin') {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_user']);
        send_json_response(['status' => 'error', 'message' => 'Forbidden: Admin access required'], 403);
    }

    return $user;
}

try {
    switch ($action) {
        // ------------------------------------------------------------------
        // 1. ADMIN AUTHENTICATION (login, check, logout)
        // ------------------------------------------------------------------
        case 'login':
            $identifier = strtolower(trim($input['identifier'] ?? ($input['username'] ?? ($input['email'] ?? ''))));
            $password = $input['password'] ?? '';

            if (empty($identifier) || empty($password)) {
                send_json_response(['status' => 'error', 'message' => 'Username or email and password are required'], 400);
            }

            $stmt = $webDb->prepare("SELECT id, first_name, last_name, username, email, password_hash, role, is_active FROM web_users WHERE LOWER(email) = ? OR LOWER(username) = ? LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                send_json_response(['status' => 'error', 'message' => 'Invalid username/email or password'], 401);
            }

            if (!$user['is_active']) {
                send_json_response(['status' => 'error', 'message' => 'This account has been disabled'], 403);
            }

            if ($user['role'] !== 'admin') {
                send_json_response(['status' => 'error', 'message' => 'Access denied. This account does not have administrator privileges.'], 403);
            }

            $adminData = [
                'id' => (int) $user['id'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'username' => $user['username'] ?? '',
                'name' => trim($user['first_name'] . ' ' . $user['last_name']),
                'email' => $user['email'],
                'role' => 'admin'
            ];

            // Set strictly admin-scoped session; never pollute customer $_SESSION['web_user']
            $_SESSION['admin_user'] = $adminData;
            $_SESSION['admin_authenticated'] = true;
            // Clear any lingering admin user from web_user session
            if (isset($_SESSION['web_user']) && ($_SESSION['web_user']['role'] ?? '') === 'admin') {
                unset($_SESSION['web_user']);
            }

            send_json_response([
                'status' => 'success',
                'message' => 'Admin signed in successfully',
                'admin' => $adminData
            ]);
            break;

        case 'check':
            if (!empty($_SESSION['admin_user']['id']) && !empty($_SESSION['admin_authenticated'])) {
                $stmt = $webDb->prepare("SELECT id, first_name, last_name, email, role, is_active FROM web_users WHERE id = ? LIMIT 1");
                $stmt->execute([(int) $_SESSION['admin_user']['id']]);
                $fresh = $stmt->fetch();

                if ($fresh && $fresh['is_active'] && $fresh['role'] === 'admin') {
                    $adminData = [
                        'id' => (int) $fresh['id'],
                        'first_name' => $fresh['first_name'],
                        'last_name' => $fresh['last_name'],
                        'name' => trim($fresh['first_name'] . ' ' . $fresh['last_name']),
                        'email' => $fresh['email'],
                        'role' => 'admin'
                    ];
                    $_SESSION['admin_user'] = $adminData;
                    send_json_response(['status' => 'success', 'authenticated' => true, 'admin' => $adminData]);
                }
            }
            unset($_SESSION['admin_authenticated'], $_SESSION['admin_user']);
            send_json_response(['status' => 'success', 'authenticated' => false, 'admin' => null]);
            break;

        case 'logout':
            unset($_SESSION['admin_authenticated'], $_SESSION['admin_user']);
            send_json_response(['status' => 'success', 'message' => 'Signed out']);
            break;

        // ------------------------------------------------------------------
        // 2. DASHBOARD OVERVIEW STATS
        // ------------------------------------------------------------------
        case 'dashboard':
            require_admin($webDb);

            $orderStats = $webDb->query("
                SELECT
                    COUNT(*) AS total_orders,
                    SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END) AS pending_orders,
                    COALESCE(SUM(CASE WHEN order_status != 'cancelled' THEN total_amount ELSE 0 END), 0) AS total_revenue
                FROM orders
            ")->fetch();

            $customerCount = (int) $webDb->query("SELECT COUNT(*) FROM web_users WHERE role = 'customer'")->fetchColumn();
            $newsletterCount = (int) $webDb->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'subscribed'")->fetchColumn();
            $pendingReviews = (int) $webDb->query("SELECT COUNT(*) FROM reviews WHERE status = 'pending'")->fetchColumn();
            $unreadMessages = (int) $webDb->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn();

            $activeProducts = (int) $posDb->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
            $totalProducts = (int) $posDb->query("SELECT COUNT(*) FROM products")->fetchColumn();
            $lowStockCount = (int) $posDb->query("SELECT COUNT(*) FROM products_variations WHERE stock <= low_stock_threshold")->fetchColumn();

            $recentOrders = $webDb->query("
                SELECT id, order_number, customer_name, customer_email, total_amount, order_status, payment_status, created_at
                FROM orders
                ORDER BY created_at DESC
                LIMIT 6
            ")->fetchAll();

            $lowStockItems = $posDb->query("
                SELECT pv.id AS variation_id, p.id AS product_id, p.name AS product_name, pv.size, pv.color, pv.stock, pv.low_stock_threshold
                FROM products_variations pv
                INNER JOIN products p ON pv.product_id = p.id
                WHERE p.status = 'active' AND pv.stock <= pv.low_stock_threshold
                ORDER BY pv.stock ASC
                LIMIT 8
            ")->fetchAll();

            send_json_response([
                'status' => 'success',
                'stats' => [
                    'total_revenue' => (float) ($orderStats['total_revenue'] ?? 0),
                    'total_orders' => (int) ($orderStats['total_orders'] ?? 0),
                    'pending_orders' => (int) ($orderStats['pending_orders'] ?? 0),
                    'active_products' => $activeProducts,
                    'total_products' => $totalProducts,
                    'low_stock_count' => $lowStockCount,
                    'customers_count' => $customerCount,
                    'newsletter_count' => $newsletterCount,
                    'pending_reviews' => $pendingReviews,
                    'unread_messages' => $unreadMessages
                ],
                'recent_orders' => $recentOrders,
                'low_stock_items' => $lowStockItems
            ]);
            break;

        // ------------------------------------------------------------------
        // 3. ORDERS MANAGEMENT
        // ------------------------------------------------------------------
        case 'orders':
            require_admin($webDb);
            $statusFilter = trim($_GET['status'] ?? '');
            $search = trim($_GET['search'] ?? '');

            $sql = "SELECT * FROM orders WHERE 1=1";
            $params = [];
            if ($statusFilter && $statusFilter !== 'all') {
                $sql .= " AND order_status = ?";
                $params[] = $statusFilter;
            }
            if ($search !== '') {
                $sql .= " AND (order_number LIKE ? OR customer_name LIKE ? OR customer_email LIKE ?)";
                $like = "%$search%";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            $sql .= " ORDER BY created_at DESC LIMIT 100";

            $stmt = $webDb->prepare($sql);
            $stmt->execute($params);
            $orders = $stmt->fetchAll();

            if (!empty($orders)) {
                $itemStmt = $webDb->prepare("SELECT * FROM order_items WHERE order_id = ?");
                foreach ($orders as &$ord) {
                    $itemStmt->execute([$ord['id']]);
                    $ord['items'] = $itemStmt->fetchAll();
                }
                unset($ord);
            }

            send_json_response(['status' => 'success', 'data' => $orders]);
            break;

        case 'update_order_status':
            require_admin($webDb);
            $orderId = (int) ($input['order_id'] ?? 0);
            $orderStatus = $input['order_status'] ?? '';
            $paymentStatus = $input['payment_status'] ?? '';

            $validOrderStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
            $validPaymentStatuses = ['pending', 'paid', 'failed', 'refunded'];

            if ($orderId <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Invalid order ID'], 400);
            }

            $fields = [];
            $params = [];
            if (in_array($orderStatus, $validOrderStatuses, true)) {
                $fields[] = "order_status = ?";
                $params[] = $orderStatus;
            }
            if (in_array($paymentStatus, $validPaymentStatuses, true)) {
                $fields[] = "payment_status = ?";
                $params[] = $paymentStatus;
            }

            if (empty($fields)) {
                send_json_response(['status' => 'error', 'message' => 'No valid status provided'], 400);
            }

            $params[] = $orderId;
            $stmt = $webDb->prepare("UPDATE orders SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($params);

            send_json_response(['status' => 'success', 'message' => 'Order status updated']);
            break;

        // ------------------------------------------------------------------
        // 4. PRODUCTS & INVENTORY MANAGEMENT (noahvellepandan_pos)
        // ------------------------------------------------------------------
        case 'products':
            require_admin($webDb);
            $search = trim($_GET['search'] ?? '');
            $categoryId = isset($_GET['category_id']) ? (int) $_GET['category_id'] : 0;

            $sql = "
                SELECT p.*, c.name AS category_name,
                       COALESCE(SUM(pv.stock), 0) AS total_stock,
                       COUNT(pv.id) AS variation_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN products_variations pv ON p.id = pv.product_id
                WHERE 1=1
            ";
            $params = [];
            if ($search !== '') {
                $sql .= " AND (p.name LIKE ? OR p.brand LIKE ?)";
                $like = "%$search%";
                $params[] = $like;
                $params[] = $like;
            }
            if ($categoryId > 0) {
                $sql .= " AND p.category_id = ?";
                $params[] = $categoryId;
            }
            $sql .= " GROUP BY p.id ORDER BY p.id DESC";

            $stmt = $posDb->prepare($sql);
            $stmt->execute($params);
            $products = $stmt->fetchAll();

            $varStmt = $posDb->prepare("SELECT id, size, color, stock, sku FROM products_variations WHERE product_id = ? ORDER BY id ASC");
            $imgStmt = $webDb->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            foreach ($products as &$p) {
                $varStmt->execute([$p['id']]);
                $p['variations'] = $varStmt->fetchAll();

                $imgStmt->execute([$p['id']]);
                $imgs = $imgStmt->fetchAll();
                // If no rows in product_images yet but POS has a valid local/external image_url, expose it as virtual primary
                if (empty($imgs) && !empty($p['image_url']) && (find_local_image_file($p['image_url']) || is_valid_image_url($p['image_url']))) {
                    $insImg = $webDb->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, 0)");
                    $insImg->execute([$p['id'], $p['image_url']]);
                    $imgStmt->execute([$p['id']]);
                    $imgs = $imgStmt->fetchAll();
                }
                $p['images'] = $imgs;
                $p['has_local_image'] = !empty($imgs) || (bool) find_local_image_file($p['image_url'] ?? '') || is_valid_image_url($p['image_url'] ?? '');
            }
            unset($p);

            send_json_response(['status' => 'success', 'data' => $products]);
            break;

        case 'save_product':
            require_admin($webDb);
            $id = isset($input['id']) ? (int) $input['id'] : 0;
            $name = trim($input['name'] ?? '');
            $categoryId = (int) ($input['category_id'] ?? 1);
            $brand = trim($input['brand'] ?? 'NOAHVELLE');
            $price = (float) ($input['price'] ?? 0);
            $cost = (float) ($input['cost'] ?? 0);
            $description = trim($input['description'] ?? '');
            $status = ($input['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $imageUrl = trim($input['image_url'] ?? '');

            if ($name === '' || $price <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Product name and valid price are required'], 400);
            }

            if ($id > 0) {
                $stmt = $posDb->prepare("
                    UPDATE products
                    SET name = ?, category_id = ?, brand = ?, price = ?, cost = ?, description = ?, status = ?, image_url = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $categoryId, $brand, $price, $cost, $description, $status, $imageUrl, $id]);
                send_json_response(['status' => 'success', 'message' => 'Product updated', 'id' => $id]);
            } else {
                $stmt = $posDb->prepare("
                    INSERT INTO products (name, category_id, brand, cost, price, image_url, description, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$name, $categoryId, $brand, $cost, $price, $imageUrl, $description, $status]);
                $newId = (int) $posDb->lastInsertId();

                // Create default variation if size/stock provided
                $defaultSize = trim($input['default_size'] ?? 'Free Size');
                $defaultColor = trim($input['default_color'] ?? 'Standard');
                $defaultStock = max(0, (int) ($input['default_stock'] ?? 10));
                $varId = 'VAR-' . $newId . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                $varStmt = $posDb->prepare("
                    INSERT INTO products_variations (id, product_id, size, color, stock, initial_stock)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $varStmt->execute([$varId, $newId, $defaultSize, $defaultColor, $defaultStock, $defaultStock]);

                send_json_response(['status' => 'success', 'message' => 'Product created', 'id' => $newId], 201);
            }
            break;

        case 'upload_product_image':
        case 'upload_product_images':
            require_admin($webDb);
            $productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
            if ($productId <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Product ID is required'], 400);
            }

            // Normalize either single 'image' or multiple 'images[]'
            $filesList = [];
            if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
                $cnt = count($_FILES['images']['name']);
                for ($i = 0; $i < $cnt; $i++) {
                    if ($_FILES['images']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                    $filesList[] = [
                        'name' => $_FILES['images']['name'][$i],
                        'tmp_name' => $_FILES['images']['tmp_name'][$i],
                        'error' => $_FILES['images']['error'][$i]
                    ];
                }
            } elseif (!empty($_FILES['image'])) {
                $filesList[] = $_FILES['image'];
            }

            if (empty($filesList)) {
                send_json_response(['status' => 'error', 'message' => 'Please select at least one image file'], 400);
            }

            // Check existing count (MAX 5 images per product)
            $cntStmt = $webDb->prepare("SELECT COUNT(*) FROM product_images WHERE product_id = ?");
            $cntStmt->execute([$productId]);
            $existingCount = (int) $cntStmt->fetchColumn();

            $remainingSlots = 5 - $existingCount;
            if ($remainingSlots <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Maximum 5 images allowed per product. Please remove an image first.'], 400);
            }
            if (count($filesList) > $remainingSlots) {
                send_json_response(['status' => 'error', 'message' => "You can only add $remainingSlots more image(s) (max 5 total)."], 400);
            }

            $uploadDir = dirname(__DIR__) . '/uploads/products';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $uploadedRows = [];
            $nextOrder = $existingCount;

            foreach ($filesList as $idx => $file) {
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    send_json_response(['status' => 'error', 'message' => 'File upload error code: ' . $file['error']], 400);
                }
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed, true)) {
                    send_json_response(['status' => 'error', 'message' => 'Only JPG, PNG, and WEBP images are allowed'], 400);
                }

                $filename = 'prod_' . $productId . '_' . time() . '_' . ($idx + 1) . '_' . bin2hex(random_bytes(2)) . '.' . $ext;
                $destPath = $uploadDir . '/' . $filename;

                if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                    send_json_response(['status' => 'error', 'message' => 'Failed to save uploaded image'], 500);
                }

                // Keep workspace uploads folder in sync so robocopy /MIR never purges uploaded images
                $workspaceUploadDir = 'F:/Pandan Labs/Noahvell/Noahwell_Web/backend/uploads/products';
                if (is_dir($workspaceUploadDir) && realpath($uploadDir) !== realpath($workspaceUploadDir)) {
                    @copy($destPath, $workspaceUploadDir . '/' . $filename);
                }

                $dbImageUrl = 'uploads/products/' . $filename;
                $ins = $webDb->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
                $ins->execute([$productId, $dbImageUrl, $nextOrder]);
                $uploadedRows[] = [
                    'id' => (int) $webDb->lastInsertId(),
                    'image_path' => $dbImageUrl,
                    'sort_order' => $nextOrder
                ];
                $nextOrder++;
            }

            // Sync primary image (first image) to POS products.image_url
            $firstStmt = $webDb->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1");
            $firstStmt->execute([$productId]);
            $firstPath = $firstStmt->fetchColumn();
            if ($firstPath) {
                $posUpd = $posDb->prepare("UPDATE products SET image_url = ? WHERE id = ?");
                $posUpd->execute([$firstPath, $productId]);
            }

            // Return full updated list
            $allStmt = $webDb->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            $allStmt->execute([$productId]);
            $allImages = $allStmt->fetchAll();

            send_json_response([
                'status' => 'success',
                'message' => count($uploadedRows) . ' image(s) uploaded',
                'images' => $allImages
            ]);
            break;

        case 'delete_product_image':
            require_admin($webDb);
            $imageId = (int) ($input['image_id'] ?? 0);
            $productId = (int) ($input['product_id'] ?? 0);
            if ($imageId <= 0 || $productId <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Image ID and Product ID are required'], 400);
            }

            $rowStmt = $webDb->prepare("SELECT image_path FROM product_images WHERE id = ? AND product_id = ? LIMIT 1");
            $rowStmt->execute([$imageId, $productId]);
            $imgRow = $rowStmt->fetch();
            if (!$imgRow) {
                send_json_response(['status' => 'error', 'message' => 'Image not found'], 404);
            }

            $delStmt = $webDb->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?");
            $delStmt->execute([$imageId, $productId]);

            // Re-index sort_order and sync primary image to POS products.image_url
            $remStmt = $webDb->prepare("SELECT id, image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            $remStmt->execute([$productId]);
            $remaining = $remStmt->fetchAll();

            $updOrder = $webDb->prepare("UPDATE product_images SET sort_order = ? WHERE id = ?");
            foreach ($remaining as $i => $r) {
                $updOrder->execute([$i, $r['id']]);
            }

            $newPrimary = !empty($remaining) ? $remaining[0]['image_path'] : '';
            $posUpd = $posDb->prepare("UPDATE products SET image_url = ? WHERE id = ?");
            $posUpd->execute([$newPrimary, $productId]);

            $allStmt = $webDb->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            $allStmt->execute([$productId]);

            send_json_response([
                'status' => 'success',
                'message' => 'Image removed',
                'images' => $allStmt->fetchAll()
            ]);
            break;

        case 'reorder_product_images':
            require_admin($webDb);
            $productId = (int) ($input['product_id'] ?? 0);
            $imageIds = $input['image_ids'] ?? [];

            if ($productId <= 0 || !is_array($imageIds) || empty($imageIds)) {
                send_json_response(['status' => 'error', 'message' => 'Product ID and image IDs list are required'], 400);
            }

            $updOrder = $webDb->prepare("UPDATE product_images SET sort_order = ? WHERE id = ? AND product_id = ?");
            foreach ($imageIds as $idx => $imgId) {
                $updOrder->execute([(int) $idx, (int) $imgId, $productId]);
            }

            // Sync the first image (sort_order = 0) as primary into POS products.image_url
            $firstStmt = $webDb->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1");
            $firstStmt->execute([$productId]);
            $firstPath = $firstStmt->fetchColumn();
            if ($firstPath) {
                $posUpd = $posDb->prepare("UPDATE products SET image_url = ? WHERE id = ?");
                $posUpd->execute([$firstPath, $productId]);
            }

            $allStmt = $webDb->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
            $allStmt->execute([$productId]);

            send_json_response([
                'status' => 'success',
                'message' => 'Image order updated',
                'images' => $allStmt->fetchAll()
            ]);
            break;

        case 'toggle_product_status':
            require_admin($webDb);
            $productId = (int) ($input['id'] ?? 0);
            $status = ($input['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            if ($productId <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Invalid product ID'], 400);
            }
            $stmt = $posDb->prepare("UPDATE products SET status = ? WHERE id = ?");
            $stmt->execute([$status, $productId]);
            send_json_response(['status' => 'success', 'message' => 'Product status updated']);
            break;

        case 'update_variation_stock':
            require_admin($webDb);
            $variationId = trim($input['variation_id'] ?? '');
            $stock = max(0, (int) ($input['stock'] ?? 0));
            if ($variationId === '') {
                send_json_response(['status' => 'error', 'message' => 'Variation ID is required'], 400);
            }
            $stmt = $posDb->prepare("UPDATE products_variations SET stock = ? WHERE id = ?");
            $stmt->execute([$stock, $variationId]);
            send_json_response(['status' => 'success', 'message' => 'Stock updated']);
            break;

        // ------------------------------------------------------------------
        // 5. CATEGORIES MANAGEMENT
        // ------------------------------------------------------------------
        case 'categories':
            require_admin($webDb);
            $cats = $posDb->query("
                SELECT c.*, COUNT(p.id) AS product_count
                FROM categories c
                LEFT JOIN products p ON p.category_id = c.id
                GROUP BY c.id
                ORDER BY c.id ASC
            ")->fetchAll();
            send_json_response(['status' => 'success', 'data' => $cats]);
            break;

        case 'save_category':
            require_admin($webDb);
            $id = isset($input['id']) ? (int) $input['id'] : 0;
            $name = trim($input['name'] ?? '');
            $description = trim($input['description'] ?? '');
            if ($name === '') {
                send_json_response(['status' => 'error', 'message' => 'Category name is required'], 400);
            }
            if ($id > 0) {
                $stmt = $posDb->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $description, $id]);
                send_json_response(['status' => 'success', 'message' => 'Category updated']);
            } else {
                $stmt = $posDb->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
                $stmt->execute([$name, $description]);
                send_json_response(['status' => 'success', 'message' => 'Category created', 'id' => (int) $posDb->lastInsertId()], 201);
            }
            break;

        // ------------------------------------------------------------------
        // 6. CUSTOMERS & ADMINS MANAGEMENT
        // ------------------------------------------------------------------
        case 'customers':
            require_admin($webDb);
            $users = $webDb->query("
                SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.phone, u.city, u.role, u.is_active, u.created_at,
                       COUNT(o.id) AS orders_count,
                       COALESCE(SUM(CASE WHEN o.order_status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) AS total_spent
                FROM web_users u
                LEFT JOIN orders o ON u.id = o.user_id
                GROUP BY u.id
                ORDER BY u.created_at DESC
            ")->fetchAll();
            send_json_response(['status' => 'success', 'data' => $users]);
            break;

        case 'toggle_user_active':
            $currentAdmin = require_admin($webDb);
            $userId = (int) ($input['user_id'] ?? 0);
            $isActive = (int) ($input['is_active'] ?? 1) ? 1 : 0;
            if ($userId === (int) $currentAdmin['id']) {
                send_json_response(['status' => 'error', 'message' => 'You cannot disable your own admin account'], 400);
            }
            $stmt = $webDb->prepare("UPDATE web_users SET is_active = ? WHERE id = ?");
            $stmt->execute([$isActive, $userId]);
            send_json_response(['status' => 'success', 'message' => 'User status updated']);
            break;

        case 'create_admin':
            require_admin($webDb);
            $first = trim($input['first_name'] ?? '');
            $last = trim($input['last_name'] ?? '');
            $username = strtolower(trim($input['username'] ?? ''));
            $email = strtolower(trim($input['email'] ?? ''));
            $password = $input['password'] ?? '';
            if (!$first || !$username || !$email || strlen($password) < 8) {
                send_json_response(['status' => 'error', 'message' => 'First name, username, valid email, and password (8+ chars) are required'], 400);
            }
            if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) {
                send_json_response(['status' => 'error', 'message' => 'Username must be 3-30 characters (letters, numbers, ., _, -)'], 400);
            }
            $chk = $webDb->prepare("SELECT id FROM web_users WHERE email = ? OR LOWER(username) = ?");
            $chk->execute([$email, $username]);
            if ($chk->fetch()) {
                send_json_response(['status' => 'error', 'message' => 'An account with this email or username already exists'], 409);
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $webDb->prepare("INSERT INTO web_users (first_name, last_name, username, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 'admin', 1)");
            $ins->execute([$first, $last, $username, $email, $hash]);
            send_json_response(['status' => 'success', 'message' => 'Admin account created'], 201);
            break;

        // ------------------------------------------------------------------
        // 7. REVIEWS MODERATION (PRODUCT-WISE & MAX 5 FEATURED)
        // ------------------------------------------------------------------
        case 'review_products':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            // Aggregate review counts per product from noahvelle_web.reviews
            $statsRows = $webDb->query("
                SELECT 
                    product_id,
                    COUNT(*) AS total_reviews,
                    SUM(CASE WHEN is_selected = 1 AND status = 'approved' THEN 1 ELSE 0 END) AS selected_count,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                    ROUND(AVG(rating), 1) AS avg_rating,
                    MAX(created_at) AS latest_review_at
                FROM reviews
                GROUP BY product_id
            ")->fetchAll();
            $statsMap = [];
            foreach ($statsRows as $sr) {
                $statsMap[(int) $sr['product_id']] = $sr;
            }

            // Fetch products from POS
            $posProds = $posDb->query("
                SELECT p.id, p.name, p.price, p.image_url, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.status = 'active'
                ORDER BY p.id DESC
            ")->fetchAll();

            $result = [];
            foreach ($posProds as $pp) {
                $pid = (int) $pp['id'];
                $st = $statsMap[$pid] ?? null;
                $result[] = [
                    'product_id'       => $pid,
                    'name'             => $pp['name'],
                    'category'         => ucwords(strtolower($pp['category_name'] ?? 'Collection')),
                    'price'            => (float) $pp['price'],
                    'image'            => 'backend/api/image.php?id=' . $pid,
                    'total_reviews'    => $st ? (int) $st['total_reviews'] : 0,
                    'selected_count'   => $st ? (int) $st['selected_count'] : 0,
                    'approved_count'   => $st ? (int) $st['approved_count'] : 0,
                    'pending_count'    => $st ? (int) $st['pending_count'] : 0,
                    'avg_rating'       => $st ? (float) $st['avg_rating'] : 0,
                    'latest_review_at' => $st ? $st['latest_review_at'] : null,
                ];
            }

            // Sort: products with reviews first (by latest review), then remaining products
            usort($result, function ($a, $b) {
                if (($a['total_reviews'] > 0) !== ($b['total_reviews'] > 0)) {
                    return $b['total_reviews'] <=> $a['total_reviews'];
                }
                if ($a['total_reviews'] !== $b['total_reviews']) {
                    return $b['total_reviews'] <=> $a['total_reviews'];
                }
                return $b['product_id'] <=> $a['product_id'];
            });

            send_json_response(['status' => 'success', 'data' => $result]);
            break;

        case 'product_reviews':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $pid = (int) ($_GET['product_id'] ?? 0);
            if ($pid <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Missing product_id'], 400);
            }

            $pStmt = $posDb->prepare("SELECT p.id, p.name, p.price, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.id = ? LIMIT 1");
            $pStmt->execute([$pid]);
            $prod = $pStmt->fetch();

            $rStmt = $webDb->prepare("SELECT * FROM reviews WHERE product_id = ? ORDER BY is_selected DESC, created_at DESC");
            $rStmt->execute([$pid]);
            $reviews = $rStmt->fetchAll();

            $selectedCount = 0;
            foreach ($reviews as $r) {
                if ((int) ($r['is_selected'] ?? 0) === 1 && ($r['status'] ?? '') === 'approved') {
                    $selectedCount++;
                }
            }

            send_json_response([
                'status' => 'success',
                'product' => [
                    'id'             => $pid,
                    'name'           => $prod['name'] ?? ("Product #$pid"),
                    'category'       => ucwords(strtolower($prod['category_name'] ?? 'Collection')),
                    'price'          => isset($prod['price']) ? (float) $prod['price'] : 0,
                    'image'          => 'backend/api/image.php?id=' . $pid,
                    'selected_count' => $selectedCount,
                    'max_selected'   => 5
                ],
                'data' => $reviews
            ]);
            break;

        case 'toggle_select_review':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $id = (int) ($input['id'] ?? 0);
            $select = isset($input['is_selected']) ? (int) (bool) $input['is_selected'] : 1;

            $revStmt = $webDb->prepare("SELECT id, product_id, status FROM reviews WHERE id = ? LIMIT 1");
            $revStmt->execute([$id]);
            $rev = $revStmt->fetch();
            if (!$rev) {
                send_json_response(['status' => 'error', 'message' => 'Review not found'], 404);
            }
            $pid = (int) $rev['product_id'];

            if ($select === 1) {
                $cntStmt = $webDb->prepare("SELECT COUNT(*) FROM reviews WHERE product_id = ? AND is_selected = 1 AND status = 'approved' AND id != ?");
                $cntStmt->execute([$pid, $id]);
                $currentSelected = (int) $cntStmt->fetchColumn();
                if ($currentSelected >= 5) {
                    send_json_response([
                        'status' => 'error',
                        'message' => 'Maximum of 5 reviews can be selected to display on the website for this product. Please deselect another review first.'
                    ], 400);
                }
                // Selecting a review also ensures it is approved
                $upd = $webDb->prepare("UPDATE reviews SET is_selected = 1, status = 'approved' WHERE id = ?");
                $upd->execute([$id]);
            } else {
                $upd = $webDb->prepare("UPDATE reviews SET is_selected = 0 WHERE id = ?");
                $upd->execute([$id]);
            }

            $newCntStmt = $webDb->prepare("SELECT COUNT(*) FROM reviews WHERE product_id = ? AND is_selected = 1 AND status = 'approved'");
            $newCntStmt->execute([$pid]);
            send_json_response([
                'status' => 'success',
                'is_selected' => $select,
                'selected_count' => (int) $newCntStmt->fetchColumn(),
                'message' => $select ? 'Review selected to display on storefront.' : 'Review removed from storefront display.'
            ]);
            break;

        case 'reviews':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $reviews = $webDb->query("SELECT * FROM reviews ORDER BY created_at DESC LIMIT 100")->fetchAll();
            send_json_response(['status' => 'success', 'data' => $reviews]);
            break;

        case 'update_review_status':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $id = (int) ($input['id'] ?? 0);
            $status = $input['status'] ?? '';
            if (!in_array($status, ['approved', 'pending', 'rejected'], true)) {
                send_json_response(['status' => 'error', 'message' => 'Invalid review status'], 400);
            }
            if ($status !== 'approved') {
                $stmt = $webDb->prepare("UPDATE reviews SET status = ?, is_selected = 0 WHERE id = ?");
            } else {
                $stmt = $webDb->prepare("UPDATE reviews SET status = ? WHERE id = ?");
            }
            $stmt->execute([$status, $id]);
            send_json_response(['status' => 'success', 'message' => 'Review updated']);
            break;

        case 'delete_review':
            require_admin($webDb);
            $id = (int) ($input['id'] ?? 0);
            $stmt = $webDb->prepare("DELETE FROM reviews WHERE id = ?");
            $stmt->execute([$id]);
            send_json_response(['status' => 'success', 'message' => 'Review deleted']);
            break;

        // ------------------------------------------------------------------
        // 8. NEWSLETTER SUBSCRIBERS
        // ------------------------------------------------------------------
        case 'newsletter':
            require_admin($webDb);
            $subs = $webDb->query("SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC")->fetchAll();
            send_json_response(['status' => 'success', 'data' => $subs]);
            break;

        case 'delete_subscriber':
            require_admin($webDb);
            $id = (int) ($input['id'] ?? 0);
            $stmt = $webDb->prepare("DELETE FROM newsletter_subscribers WHERE id = ?");
            $stmt->execute([$id]);
            send_json_response(['status' => 'success', 'message' => 'Subscriber removed']);
            break;

        // ------------------------------------------------------------------
        // 9. CONTACT MESSAGES
        // ------------------------------------------------------------------
        case 'messages':
            require_admin($webDb);
            $msgs = $webDb->query("SELECT * FROM contact_messages ORDER BY created_at DESC")->fetchAll();
            send_json_response(['status' => 'success', 'data' => $msgs]);
            break;

        case 'mark_message_read':
            require_admin($webDb);
            $id = (int) ($input['id'] ?? 0);
            $isRead = (int) ($input['is_read'] ?? 1) ? 1 : 0;
            $stmt = $webDb->prepare("UPDATE contact_messages SET is_read = ? WHERE id = ?");
            $stmt->execute([$isRead, $id]);
            send_json_response(['status' => 'success', 'message' => 'Message updated']);
            break;

        case 'delete_message':
            require_admin($webDb);
            $id = (int) ($input['id'] ?? 0);
            $stmt = $webDb->prepare("DELETE FROM contact_messages WHERE id = ?");
            $stmt->execute([$id]);
            send_json_response(['status' => 'success', 'message' => 'Message deleted']);
            break;

        // ------------------------------------------------------------------
        // 10. SEASONAL EFFECTS & PRODUCT-WISE OFFERS
        // ------------------------------------------------------------------
        case 'seasonal_settings':
            require_admin($webDb);
            send_json_response(['status' => 'success', 'data' => get_seasonal_settings($webDb)]);
            break;

        case 'save_seasonal_settings':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $allowedEffects = ['none', 'christmas', 'new_year', 'valentines'];
            $effect = trim((string) ($input['seasonal_effect'] ?? 'none'));
            if (!in_array($effect, $allowedEffects, true)) {
                $effect = 'none';
            }
            $snow = !empty($input['seasonal_snow']) ? '1' : '0';
            $bannerText = trim((string) ($input['seasonal_banner_text'] ?? ''));

            $stmt = $webDb->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $stmt->execute(['seasonal_effect', $effect]);
            $stmt->execute(['seasonal_snow', $snow]);
            $stmt->execute(['seasonal_banner_text', $bannerText]);

            send_json_response([
                'status'  => 'success',
                'message' => 'Seasonal settings updated',
                'data'    => get_seasonal_settings($webDb)
            ]);
            break;

        case 'shipping_settings':
            require_admin($webDb);
            send_json_response(['status' => 'success', 'data' => get_shipping_settings($webDb)]);
            break;

        case 'save_shipping_settings':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $threshold = max(1, (int) ($input['threshold_items'] ?? 2));
            $belowFee = max(0, (float) ($input['below_fee'] ?? 0));
            $aboveMode = ($input['above_mode'] ?? 'free') === 'fixed' ? 'fixed' : 'free';
            $aboveFee = $aboveMode === 'free' ? 0.0 : max(0, (float) ($input['above_fee'] ?? 0));

            $stmt = $webDb->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $stmt->execute(['shipping_threshold_items', (string) $threshold]);
            $stmt->execute(['shipping_below_fee', (string) $belowFee]);
            $stmt->execute(['shipping_above_mode', $aboveMode]);
            $stmt->execute(['shipping_above_fee', (string) $aboveFee]);

            send_json_response([
                'status'  => 'success',
                'message' => 'Shipping fee rules saved',
                'data'    => get_shipping_settings($webDb)
            ]);
            break;

        case 'offers':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $offers = $webDb->query("SELECT * FROM product_offers ORDER BY updated_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);

            $productMap = [];
            if (!empty($offers)) {
                $pIds = array_map(fn($o) => (int) $o['product_id'], $offers);
                $ph = implode(',', array_fill(0, count($pIds), '?'));
                $pStmt = $posDb->prepare("SELECT p.id, p.name, p.price, p.status, c.name AS category_name
                                          FROM products p
                                          LEFT JOIN categories c ON p.category_id = c.id
                                          WHERE p.id IN ($ph)");
                $pStmt->execute($pIds);
                foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
                    $productMap[(int) $p['id']] = $p;
                }
            }

            foreach ($offers as &$o) {
                $pid = (int) $o['product_id'];
                $p = $productMap[$pid] ?? null;
                $basePrice = $p ? (float) $p['price'] : 0.0;
                $pricing = apply_offer_to_product_price($basePrice, $o);
                $o['product_name'] = $p ? $p['name'] : "Product #$pid";
                $o['category_name'] = $p ? ($p['category_name'] ?? '—') : '—';
                $o['base_price'] = $basePrice;
                $o['offer_price'] = $pricing['price'];
                $o['discount_percent'] = $pricing['discount_percent'];
            }
            unset($o);

            send_json_response(['status' => 'success', 'data' => $offers]);
            break;

        case 'save_product_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $productId = (int) ($input['product_id'] ?? 0);
            if ($productId <= 0) {
                send_json_response(['status' => 'error', 'message' => 'Please select a valid product'], 400);
            }
            $offerType = ($input['offer_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
            $discountValue = max(0, (float) ($input['discount_value'] ?? 0));
            if ($offerType === 'percentage' && $discountValue > 95) {
                send_json_response(['status' => 'error', 'message' => 'Percentage discount cannot exceed 95%'], 400);
            }
            $badgeLabel = trim((string) ($input['badge_label'] ?? ''));
            if ($discountValue <= 0 && $badgeLabel === '') {
                send_json_response(['status' => 'error', 'message' => 'Enter a discount value or an offer tag label'], 400);
            }
            $isSeasonal = !empty($input['is_seasonal']) ? 1 : 0;
            $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;
            $startsAt = !empty($input['starts_at']) ? trim((string) $input['starts_at']) : null;
            $endsAt = !empty($input['ends_at']) ? trim((string) $input['ends_at']) : null;

            $stmt = $webDb->prepare("
                INSERT INTO product_offers (product_id, offer_type, discount_value, badge_label, is_seasonal, is_active, starts_at, ends_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    offer_type = VALUES(offer_type),
                    discount_value = VALUES(discount_value),
                    badge_label = VALUES(badge_label),
                    is_seasonal = VALUES(is_seasonal),
                    is_active = VALUES(is_active),
                    starts_at = VALUES(starts_at),
                    ends_at = VALUES(ends_at)
            ");
            $stmt->execute([
                $productId,
                $offerType,
                $discountValue,
                $badgeLabel !== '' ? $badgeLabel : null,
                $isSeasonal,
                $isActive,
                $startsAt ?: null,
                $endsAt ?: null
            ]);

            send_json_response(['status' => 'success', 'message' => 'Product offer saved']);
            break;

        case 'toggle_product_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $id = (int) ($input['id'] ?? 0);
            $isActive = !empty($input['is_active']) ? 1 : 0;
            $stmt = $webDb->prepare("UPDATE product_offers SET is_active = ? WHERE id = ?");
            $stmt->execute([$isActive, $id]);
            send_json_response(['status' => 'success', 'message' => 'Offer status updated']);
            break;

        case 'delete_product_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $id = (int) ($input['id'] ?? 0);
            $stmt = $webDb->prepare("DELETE FROM product_offers WHERE id = ?");
            $stmt->execute([$id]);
            send_json_response(['status' => 'success', 'message' => 'Product offer removed']);
            break;

        case 'hero_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $rows = $webDb->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'hero_offer_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
            send_json_response([
                'status' => 'success',
                'data' => [
                    'active'           => ($rows['hero_offer_active'] ?? '0') === '1',
                    'title'            => $rows['hero_offer_title'] ?? 'SEASONAL EDIT',
                    'discount_percent' => (int) ($rows['hero_offer_percent'] ?? 0),
                    'ends_at'          => $rows['hero_offer_ends_at'] ?? ''
                ]
            ]);
            break;

        case 'save_bulk_hero_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $productIds = is_array($input['product_ids'] ?? null) ? array_values(array_filter(array_map('intval', $input['product_ids']), fn($id) => $id > 0)) : [];
            $discountPct = max(1, min(95, (int) ($input['discount_percent'] ?? 0)));
            $title = trim((string) ($input['title'] ?? 'SEASONAL EDIT')) ?: 'SEASONAL EDIT';
            $badgeLabel = trim((string) ($input['badge_label'] ?? ''));
            $startsAt = !empty($input['starts_at']) ? trim((string) $input['starts_at']) : null;
            $endsAt = !empty($input['ends_at']) ? trim((string) $input['ends_at']) : null;

            if (empty($productIds)) {
                send_json_response(['status' => 'error', 'message' => 'Please select at least one product.'], 400);
            }
            if ($discountPct <= 0 || $discountPct > 95) {
                send_json_response(['status' => 'error', 'message' => 'Discount percentage must be between 1% and 95%.'], 400);
            }
            if (empty($endsAt)) {
                send_json_response(['status' => 'error', 'message' => 'Please set an End Date for the countdown clock.'], 400);
            }

            $offerStmt = $webDb->prepare("
                INSERT INTO product_offers (product_id, offer_type, discount_value, badge_label, is_seasonal, is_active, starts_at, ends_at)
                VALUES (?, 'percentage', ?, ?, 1, 1, ?, ?)
                ON DUPLICATE KEY UPDATE
                    offer_type = 'percentage',
                    discount_value = VALUES(discount_value),
                    badge_label = VALUES(badge_label),
                    is_seasonal = 1,
                    is_active = 1,
                    starts_at = VALUES(starts_at),
                    ends_at = VALUES(ends_at)
            ");
            foreach ($productIds as $pid) {
                $offerStmt->execute([
                    $pid,
                    $discountPct,
                    $badgeLabel !== '' ? $badgeLabel : $title,
                    $startsAt ?: null,
                    $endsAt
                ]);
            }

            $setStmt = $webDb->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $setStmt->execute(['hero_offer_active', '1']);
            $setStmt->execute(['hero_offer_title', $title]);
            $setStmt->execute(['hero_offer_percent', (string) $discountPct]);
            $setStmt->execute(['hero_offer_ends_at', $endsAt]);

            send_json_response([
                'status'  => 'success',
                'count'   => count($productIds),
                'message' => "Applied {$discountPct}% offer to " . count($productIds) . " product(s) and updated the Offers Hero countdown."
            ]);
            break;

        case 'clear_hero_offer':
            require_admin($webDb);
            ensure_store_marketing_tables($webDb);
            $setStmt = $webDb->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('hero_offer_active', '0') ON DUPLICATE KEY UPDATE setting_value = '0'");
            $setStmt->execute();
            send_json_response(['status' => 'success', 'message' => 'Hero campaign banner reset.']);
            break;

        default:
            send_json_response(['status' => 'error', 'message' => "Unknown admin action: $action"], 400);
            break;
    }
} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
