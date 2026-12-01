<?php
/**
 * NOAHVELLE Web Authentication API
 * Database: noahvelle_web.web_users
 */

session_start();

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

$webDb = Database::getWebConnection();
$input = get_json_input();
$action = $_GET['action'] ?? ($input['action'] ?? 'check');

try {
    switch ($action) {
        // ----------------------------------------------------
        // 1. REGISTER
        // ----------------------------------------------------
        case 'register':
            $firstName = trim($input['first_name'] ?? '');
            $lastName = trim($input['last_name'] ?? '');
            $email = strtolower(trim($input['email'] ?? ''));
            $password = $input['password'] ?? '';
            $phone = trim($input['phone'] ?? '');

            if (empty($firstName) || empty($email) || empty($password)) {
                send_json_response(['status' => 'error', 'message' => 'First name, email, and password are required'], 400);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                send_json_response(['status' => 'error', 'message' => 'Please provide a valid email address'], 400);
            }

            if (strlen($password) < 6) {
                send_json_response(['status' => 'error', 'message' => 'Password must be at least 6 characters long'], 400);
            }

            // Check if email exists
            $stmt = $webDb->prepare("SELECT id FROM web_users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                send_json_response(['status' => 'error', 'message' => 'An account with this email already exists'], 409);
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $insertStmt = $webDb->prepare("INSERT INTO web_users (first_name, last_name, email, password_hash, phone) 
                                           VALUES (?, ?, ?, ?, ?)");
            $insertStmt->execute([$firstName, $lastName, $email, $passwordHash, $phone]);
            $userId = (int) $webDb->lastInsertId();

            // Set session
            $userData = [
                'id' => $userId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'name' => trim("$firstName $lastName"),
                'email' => $email,
                'phone' => $phone,
                'role' => 'customer'
            ];
            $_SESSION['web_user'] = $userData;

            send_json_response([
                'status' => 'success',
                'message' => 'Account created successfully',
                'user' => $userData
            ], 201);
            break;

        // ----------------------------------------------------
        // 2. LOGIN
        // ----------------------------------------------------
        case 'login':
            $email = strtolower(trim($input['email'] ?? ''));
            $password = $input['password'] ?? '';

            if (empty($email) || empty($password)) {
                send_json_response(['status' => 'error', 'message' => 'Email and password are required'], 400);
            }

            $stmt = $webDb->prepare("SELECT id, first_name, last_name, email, password_hash, phone, address, city, postal_code, role, is_active 
                                     FROM web_users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                send_json_response(['status' => 'error', 'message' => 'Invalid email or password'], 401);
            }

            if (!$user['is_active']) {
                send_json_response(['status' => 'error', 'message' => 'Your account is currently disabled'], 403);
            }

            $userData = [
                'id' => (int) $user['id'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'name' => trim($user['first_name'] . ' ' . $user['last_name']),
                'email' => $user['email'],
                'phone' => $user['phone'] ?? '',
                'address' => $user['address'] ?? '',
                'city' => $user['city'] ?? '',
                'postal_code' => $user['postal_code'] ?? '',
                'role' => $user['role']
            ];
            $_SESSION['web_user'] = $userData;

            send_json_response([
                'status' => 'success',
                'message' => 'Signed in successfully',
                'user' => $userData
            ]);
            break;

        // ----------------------------------------------------
        // 3. CURRENT USER / SESSION CHECK
        // ----------------------------------------------------
        case 'check':
        case 'me':
            if (isset($_SESSION['web_user'])) {
                // If it's an admin account lingering in web_user, purge it (admins belong to panel.html)
                if (isset($_SESSION['web_user']['role']) && $_SESSION['web_user']['role'] === 'admin') {
                    unset($_SESSION['web_user']);
                    send_json_response([
                        'status' => 'success',
                        'authenticated' => false,
                        'user' => null
                    ]);
                }

                // Fetch fresh data
                $stmt = $webDb->prepare("SELECT id, first_name, last_name, email, phone, address, city, postal_code, role, is_active 
                                         FROM web_users WHERE id = ? LIMIT 1");
                $stmt->execute([$_SESSION['web_user']['id']]);
                $fresh = $stmt->fetch();

                if ($fresh && $fresh['is_active'] && $fresh['role'] === 'customer') {
                    $userData = [
                        'id' => (int) $fresh['id'],
                        'first_name' => $fresh['first_name'],
                        'last_name' => $fresh['last_name'],
                        'name' => trim($fresh['first_name'] . ' ' . $fresh['last_name']),
                        'email' => $fresh['email'],
                        'phone' => $fresh['phone'] ?? '',
                        'address' => $fresh['address'] ?? '',
                        'city' => $fresh['city'] ?? '',
                        'postal_code' => $fresh['postal_code'] ?? '',
                        'role' => 'customer'
                    ];
                    $_SESSION['web_user'] = $userData;
                    send_json_response([
                        'status' => 'success',
                        'authenticated' => true,
                        'user' => $userData
                    ]);
                } else {
                    unset($_SESSION['web_user']);
                }
            }

            send_json_response([
                'status' => 'success',
                'authenticated' => false,
                'user' => null
            ]);
            break;

        // ----------------------------------------------------
        // 4. LOGOUT
        // ----------------------------------------------------
        case 'logout':
            unset($_SESSION['web_user']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            send_json_response([
                'status' => 'success',
                'message' => 'Logged out successfully'
            ]);
            break;

        // ----------------------------------------------------
        // 5. UPDATE PROFILE
        // ----------------------------------------------------
        case 'update_profile':
            if (!isset($_SESSION['web_user'])) {
                send_json_response(['status' => 'error', 'message' => 'Authentication required'], 401);
            }
            $userId = (int) $_SESSION['web_user']['id'];
            $firstName = trim($input['first_name'] ?? $_SESSION['web_user']['first_name']);
            $lastName = trim($input['last_name'] ?? $_SESSION['web_user']['last_name']);
            $phone = trim($input['phone'] ?? '');
            $address = trim($input['address'] ?? '');
            $city = trim($input['city'] ?? '');
            $postalCode = trim($input['postal_code'] ?? '');

            $stmt = $webDb->prepare("UPDATE web_users 
                                     SET first_name = ?, last_name = ?, phone = ?, address = ?, city = ?, postal_code = ? 
                                     WHERE id = ?");
            $stmt->execute([$firstName, $lastName, $phone, $address, $city, $postalCode, $userId]);

            $_SESSION['web_user']['first_name'] = $firstName;
            $_SESSION['web_user']['last_name'] = $lastName;
            $_SESSION['web_user']['name'] = trim("$firstName $lastName");
            $_SESSION['web_user']['phone'] = $phone;
            $_SESSION['web_user']['address'] = $address;
            $_SESSION['web_user']['city'] = $city;
            $_SESSION['web_user']['postal_code'] = $postalCode;

            send_json_response([
                'status' => 'success',
                'message' => 'Profile updated successfully',
                'user' => $_SESSION['web_user']
            ]);
            break;

        // ----------------------------------------------------
        // 6. CHANGE PASSWORD
        // ----------------------------------------------------
        case 'change_password':
            if (!isset($_SESSION['web_user'])) {
                send_json_response(['status' => 'error', 'message' => 'Authentication required'], 401);
            }
            $userId = (int) $_SESSION['web_user']['id'];
            $currentPassword = $input['current_password'] ?? '';
            $newPassword = $input['new_password'] ?? '';

            if (empty($currentPassword) || empty($newPassword)) {
                send_json_response(['status' => 'error', 'message' => 'Current password and new password are required'], 400);
            }

            if (strlen($newPassword) < 8) {
                send_json_response(['status' => 'error', 'message' => 'New password must be at least 8 characters long'], 400);
            }

            $stmt = $webDb->prepare("SELECT password_hash FROM web_users WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch();

            if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
                send_json_response(['status' => 'error', 'message' => 'Current password is incorrect'], 401);
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $upd = $webDb->prepare("UPDATE web_users SET password_hash = ? WHERE id = ?");
            $upd->execute([$newHash, $userId]);

            send_json_response([
                'status' => 'success',
                'message' => 'Password updated successfully'
            ]);
            break;

        // ----------------------------------------------------
        // 7. DELETE ACCOUNT
        // ----------------------------------------------------
        case 'delete_account':
            if (!isset($_SESSION['web_user'])) {
                send_json_response(['status' => 'error', 'message' => 'Authentication required'], 401);
            }
            $userId = (int) $_SESSION['web_user']['id'];
            $delStmt = $webDb->prepare("DELETE FROM web_users WHERE id = ?");
            $delStmt->execute([$userId]);

            unset($_SESSION['web_user']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }

            send_json_response([
                'status' => 'success',
                'message' => 'Your account has been deleted'
            ]);
            break;

        default:
            send_json_response(['status' => 'error', 'message' => "Unknown action: $action"], 400);
            break;
    }
} catch (Exception $e) {
    send_json_response(['status' => 'error', 'message' => $e->getMessage()], 500);
}
