<?php
/**
 * NOAHVELLE Reviews API
 * Target: noahvelle_web.reviews
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
$input = get_json_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // ----------------------------------------------------
    // 1. SUBMIT REVIEW (POST)
    // ----------------------------------------------------
    if ($method === 'POST') {
        $productId = (int) ($input['product_id'] ?? 0);
        $name = trim($input['name'] ?? ($input['reviewer_name'] ?? ''));
        $email = strtolower(trim($input['email'] ?? ($input['reviewer_email'] ?? '')));
        $rating = max(1, min(5, (int) ($input['rating'] ?? 5)));
        $title = trim($input['title'] ?? '');
        $comment = trim($input['comment'] ?? ($input['review'] ?? ''));
        $userId = isset($_SESSION['web_user']) ? (int) $_SESSION['web_user']['id'] : null;

        if ($productId <= 0 || empty($name) || empty($email) || empty($comment)) {
            send_json_response(['status' => 'error', 'message' => 'Product ID, name, email, and review comment are required.'], 400);
        }

        // Check if user purchased this item
        $isVerified = 0;
        if ($userId) {
            $checkStmt = $webDb->prepare("SELECT oi.id FROM order_items oi 
                                          JOIN orders o ON oi.order_id = o.id 
                                          WHERE o.user_id = ? AND oi.product_id = ? LIMIT 1");
            $checkStmt->execute([$userId, $productId]);
            if ($checkStmt->fetch()) {
                $isVerified = 1;
            }
        }

        $stmt = $webDb->prepare("INSERT INTO reviews (product_id, user_id, reviewer_name, reviewer_email, rating, title, comment, is_verified_purchase, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')");
        $stmt->execute([$productId, $userId, $name, $email, $rating, $title, $comment, $isVerified]);

        send_json_response([
            'status' => 'success',
            'message' => 'Thank you for your review. It has been published.',
            'review_id' => (int) $webDb->lastInsertId()
        ], 201);
    }

    // ----------------------------------------------------
    // 2. GET REVIEWS FOR A PRODUCT (GET)
    // ----------------------------------------------------
    $productId = (int) ($_GET['product_id'] ?? 0);
    if ($productId <= 0) {
        send_json_response(['status' => 'error', 'message' => 'Missing product_id'], 400);
    }

    $stmt = $webDb->prepare("SELECT id, reviewer_name, rating, title, comment, is_verified_purchase, created_at 
                             FROM reviews 
                             WHERE product_id = ? AND status = 'approved' 
                             ORDER BY created_at DESC");
    $stmt->execute([$productId]);
    $reviews = $stmt->fetchAll();

    $summaryStmt = $webDb->prepare("SELECT COUNT(id) as total, COALESCE(AVG(rating), 5.0) as average 
                                    FROM reviews 
                                    WHERE product_id = ? AND status = 'approved'");
    $summaryStmt->execute([$productId]);
    $summary = $summaryStmt->fetch();

    send_json_response([
        'status' => 'success',
        'summary' => [
            'total' => (int) $summary['total'],
            'average' => round((float) $summary['average'], 1)
        ],
        'data' => $reviews
    ]);

} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
