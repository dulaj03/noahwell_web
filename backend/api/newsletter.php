<?php
/**
 * NOAHVELLE Newsletter Subscription API
 * Target: noahvelle_web.newsletter_subscribers
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
$input = get_json_input();

$email = strtolower(trim($input['email'] ?? ''));

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    send_json_response(['status' => 'error', 'message' => 'Please provide a valid email address.'], 400);
}

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

    // Check if already subscribed
    $stmt = $webDb->prepare("SELECT id, status FROM newsletter_subscribers WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetch();

    if ($existing) {
        if ($existing['status'] === 'unsubscribed') {
            $updateStmt = $webDb->prepare("UPDATE newsletter_subscribers SET status = 'subscribed', subscribed_at = CURRENT_TIMESTAMP WHERE id = ?");
            $updateStmt->execute([$existing['id']]);
            send_json_response([
                'status' => 'success',
                'message' => 'Welcome back to The Noahvelle Edit.'
            ]);
        }
        send_json_response([
            'status' => 'success',
            'message' => 'You are already subscribed to The Noahvelle Edit.'
        ]);
    }

    $insertStmt = $webDb->prepare("INSERT INTO newsletter_subscribers (email, ip_address) VALUES (?, ?)");
    $insertStmt->execute([$email, $ip]);

    send_json_response([
        'status' => 'success',
        'message' => 'Welcome to The Noahvelle Edit. Exclusive invitations and new arrivals will be delivered quietly.'
    ], 201);

} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
