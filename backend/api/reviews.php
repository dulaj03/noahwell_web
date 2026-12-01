<?php
/**
 * NOAHVELLE Reviews API
 * Target: noahvelle_web.reviews
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
ensure_store_marketing_tables($webDb);
$input = get_json_input();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // ----------------------------------------------------
    // 1. SUBMIT REVIEW (POST) — Account required
    // ----------------------------------------------------
    if ($method === 'POST') {
        $productId = (int) ($input['product_id'] ?? 0);
        $name = trim($input['name'] ?? ($input['reviewer_name'] ?? ''));
        $email = strtolower(trim($input['email'] ?? ($input['reviewer_email'] ?? '')));
        $rating = max(1, min(5, (int) ($input['rating'] ?? 5)));
        $title = trim($input['title'] ?? '');
        $comment = trim($input['comment'] ?? ($input['review'] ?? ''));

        $userId = isset($_SESSION['web_user']['id']) ? (int) $_SESSION['web_user']['id'] : null;
        if ($userId && empty($email) && !empty($_SESSION['web_user']['email'])) {
            $email = strtolower(trim($_SESSION['web_user']['email']));
        }
        if ($userId && empty($name)) {
            $fn = $_SESSION['web_user']['first_name'] ?? ($_SESSION['web_user']['firstName'] ?? '');
            $ln = $_SESSION['web_user']['last_name'] ?? ($_SESSION['web_user']['lastName'] ?? '');
            $name = trim($fn . ' ' . $ln);
        }

        // Fallback: verify email belongs to a registered web_users account
        if (!$userId && !empty($email)) {
            $uStmt = $webDb->prepare("SELECT id, first_name, last_name FROM web_users WHERE LOWER(email) = ? LIMIT 1");
            $uStmt->execute([$email]);
            $uRow = $uStmt->fetch();
            if ($uRow) {
                $userId = (int) $uRow['id'];
                if (empty($name)) {
                    $name = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? ''));
                }
            }
        }

        if (!$userId) {
            send_json_response([
                'status' => 'error',
                'require_account' => true,
                'message' => 'You must have an account and sign in to write a review.'
            ], 401);
        }

        if ($productId <= 0 || empty($name) || empty($email) || empty($comment)) {
            send_json_response(['status' => 'error', 'message' => 'Product ID, name, email, and review comment are required.'], 400);
        }

        // Check if user purchased this item
        $isVerified = 0;
        $checkStmt = $webDb->prepare("SELECT oi.id FROM order_items oi 
                                      JOIN orders o ON oi.order_id = o.id 
                                      WHERE o.user_id = ? AND oi.product_id = ? LIMIT 1");
        $checkStmt->execute([$userId, $productId]);
        if ($checkStmt->fetch()) {
            $isVerified = 1;
        }

        $stmt = $webDb->prepare("INSERT INTO reviews (product_id, user_id, reviewer_name, reviewer_email, rating, title, comment, is_verified_purchase, is_selected, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'approved')");
        $stmt->execute([$productId, $userId, $name, $email, $rating, $title, $comment, $isVerified]);

        send_json_response([
            'status' => 'success',
            'message' => 'Thank you for your review! It has been submitted.',
            'review_id' => (int) $webDb->lastInsertId()
        ], 201);
    }

    // ----------------------------------------------------
    // 2. GET REVIEWS FOR A PRODUCT (GET) — Max 5 featured/approved
    // ----------------------------------------------------
    $productId = (int) ($_GET['product_id'] ?? 0);
    if ($productId <= 0) {
        send_json_response(['status' => 'error', 'message' => 'Missing product_id'], 400);
    }

    // Prefer admin-selected reviews (is_selected = 1, max 5). If none selected yet, show up to 5 latest approved.
    $selStmt = $webDb->prepare("SELECT id, reviewer_name, rating, title, comment, is_verified_purchase, is_selected, created_at 
                                FROM reviews 
                                WHERE product_id = ? AND status = 'approved' AND is_selected = 1 
                                ORDER BY created_at DESC LIMIT 5");
    $selStmt->execute([$productId]);
    $reviews = $selStmt->fetchAll();

    if (empty($reviews)) {
        $stmt = $webDb->prepare("SELECT id, reviewer_name, rating, title, comment, is_verified_purchase, is_selected, created_at 
                                 FROM reviews 
                                 WHERE product_id = ? AND status = 'approved' 
                                 ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$productId]);
        $reviews = $stmt->fetchAll();
    }

    $summaryStmt = $webDb->prepare("SELECT 
                                        COUNT(id) as total, 
                                        COALESCE(AVG(rating), 0) as average,
                                        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as star5,
                                        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as star4,
                                        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as star3,
                                        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as star2,
                                        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as star1
                                    FROM reviews 
                                    WHERE product_id = ? AND status = 'approved'");
    $summaryStmt->execute([$productId]);
    $summary = $summaryStmt->fetch();

    send_json_response([
        'status' => 'success',
        'summary' => [
            'total' => (int) ($summary['total'] ?? 0),
            'average' => ((int) ($summary['total'] ?? 0)) > 0 ? round((float) $summary['average'], 1) : 5.0,
            'breakdown' => [
                '5' => (int) ($summary['star5'] ?? 0),
                '4' => (int) ($summary['star4'] ?? 0),
                '3' => (int) ($summary['star3'] ?? 0),
                '2' => (int) ($summary['star2'] ?? 0),
                '1' => (int) ($summary['star1'] ?? 0)
            ]
        ],
        'data' => $reviews
    ]);

} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
