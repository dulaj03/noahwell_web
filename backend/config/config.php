<?php
/**
 * NOAHVELLE Luxury Fashion Atelier — Backend Configuration
 * Dual Database System: POS (noahvellepandan_pos) & Web (noahvelle_web)
 */

// Environment setting
if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'development'); // 'development' or 'production'
}

// Timezone (Sri Lanka)
date_default_timezone_set('Asia/Colombo');

// --- DATABASE CONFIGURATION ---
// Host
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}

// POS Database Name
if (!defined('DB_POS_NAME')) {
    define('DB_POS_NAME', 'noahvellepandan_pos');
}

// Web Database Name
if (!defined('DB_WEB_NAME')) {
    define('DB_WEB_NAME', 'noahvelle_web');
}

// Credentials (XAMPP default: root / empty password; easily customized for production)
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}

if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}

// --- STORE & LOCALIZATION SETTINGS ---
if (!defined('CURRENCY_CODE')) {
    define('CURRENCY_CODE', 'LKR');
}
if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', 'LKR');
}
if (!defined('SHIPPING_FEE_FLAT')) {
    define('SHIPPING_FEE_FLAT', 350.00); // Standard Sri Lanka courier fee
}
if (!defined('FREE_SHIPPING_THRESHOLD')) {
    define('FREE_SHIPPING_THRESHOLD', 10000.00); // Free shipping over 10,000 LKR
}

// --- JWT / SESSION SECRET ---
if (!defined('AUTH_SECRET_KEY')) {
    define('AUTH_SECRET_KEY', 'noahvelle-atelier-luxury-jwt-secret-key-2026');
}

// --- UPLOAD PATHS ---
if (!defined('POS_UPLOADS_DIR')) {
    define('POS_UPLOADS_DIR', 'F:/XAMPP/htdocs/noahvelle/backend/uploads/products');
}
if (!defined('WEB_UPLOADS_DIR')) {
    define('WEB_UPLOADS_DIR', __DIR__ . '/../../assets/images/products');
}
