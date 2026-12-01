<?php
/**
 * NOAHVELLE — Store Settings & Product Offers Schema/Helpers
 * Ensures `site_settings` and `product_offers` tables exist in noahvelle_web.
 */

function ensure_store_marketing_tables(PDO $webDb): void {
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    $webDb->exec("
        CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $webDb->exec("
        CREATE TABLE IF NOT EXISTS product_offers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL UNIQUE,
            offer_type ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage',
            discount_value DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
            badge_label VARCHAR(60) NULL,
            is_seasonal TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            starts_at DATE NULL,
            ends_at DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Seed defaults if missing
    $defaults = [
        'seasonal_effect'          => 'none',
        'seasonal_snow'            => '0',
        'seasonal_banner_text'     => 'COMPLIMENTARY SIGNATURE PACKAGING ON ALL ORDERS • TIMELESS ATELIER PIECES',
        'shipping_threshold_items' => '2',
        'shipping_below_fee'       => '400',
        'shipping_above_mode'      => 'free',
        'shipping_above_fee'       => '0'
    ];
    $stmt = $webDb->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    // Ensure `reviews` table has `is_selected` column for admin featured review curation (max 5)
    try {
        $colCheck = $webDb->query("SHOW COLUMNS FROM reviews LIKE 'is_selected'")->fetch();
        if (!$colCheck) {
            $webDb->exec("ALTER TABLE reviews ADD COLUMN is_selected TINYINT(1) NOT NULL DEFAULT 0 AFTER is_verified_purchase");
        }
    } catch (Exception $e) {
        // Table may not exist yet or permission limitation
    }
}

function get_seasonal_settings(PDO $webDb): array {
    ensure_store_marketing_tables($webDb);
    $rows = $webDb->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        'seasonal_effect'      => $rows['seasonal_effect'] ?? 'none',
        'seasonal_snow'        => ($rows['seasonal_snow'] ?? '0') === '1',
        'seasonal_banner_text' => $rows['seasonal_banner_text'] ?? 'COMPLIMENTARY SIGNATURE PACKAGING ON ALL ORDERS • TIMELESS ATELIER PIECES'
    ];
}

function get_shipping_settings(PDO $webDb): array {
    ensure_store_marketing_tables($webDb);
    $rows = $webDb->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key LIKE 'shipping_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $threshold = max(1, (int) ($rows['shipping_threshold_items'] ?? 2));
    $belowFee = max(0, (float) ($rows['shipping_below_fee'] ?? 400));
    $aboveMode = ($rows['shipping_above_mode'] ?? 'free') === 'fixed' ? 'fixed' : 'free';
    $aboveFee = $aboveMode === 'free' ? 0.0 : max(0, (float) ($rows['shipping_above_fee'] ?? 0));
    return [
        'threshold_items' => $threshold,
        'below_fee'       => $belowFee,
        'above_mode'      => $aboveMode,
        'above_fee'       => $aboveFee
    ];
}

function calculate_shipping_fee(PDO $webDb, int $totalItemCount, string $deliveryType = 'ship'): float {
    if ($deliveryType === 'pickup' || $totalItemCount <= 0) {
        return 0.00;
    }
    $cfg = get_shipping_settings($webDb);
    if ($totalItemCount < $cfg['threshold_items']) {
        return (float) $cfg['below_fee'];
    }
    return $cfg['above_mode'] === 'free' ? 0.00 : (float) $cfg['above_fee'];
}

function get_active_product_offers_map(PDO $webDb, array $productIds = []): array {
    ensure_store_marketing_tables($webDb);
    $today = date('Y-m-d');
    $sql = "SELECT product_id, offer_type, discount_value, badge_label, is_seasonal, starts_at, ends_at
            FROM product_offers
            WHERE is_active = 1
              AND (starts_at IS NULL OR starts_at <= ?)
              AND (ends_at IS NULL OR ends_at >= ?)";
    $params = [$today, $today];

    if (!empty($productIds)) {
        $ph = implode(',', array_fill(0, count($productIds), '?'));
        $sql .= " AND product_id IN ($ph)";
        foreach ($productIds as $pid) {
            $params[] = (int) $pid;
        }
    }

    $stmt = $webDb->prepare($sql);
    $stmt->execute($params);
    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int) $row['product_id']] = $row;
    }
    return $map;
}

function apply_offer_to_product_price(float $basePrice, ?array $offer): array {
    if (!$offer || $basePrice <= 0) {
        return [
            'price'             => $basePrice,
            'old_price'         => null,
            'discount_percent'  => 0,
            'offer_badge'       => null,
            'is_seasonal_offer' => false,
        ];
    }

    $discountVal = (float) ($offer['discount_value'] ?? 0);
    $type = $offer['offer_type'] ?? 'percentage';
    $finalPrice = $basePrice;

    if ($type === 'percentage' && $discountVal > 0) {
        $pct = min(95, max(0, $discountVal));
        $finalPrice = round($basePrice * (1 - $pct / 100), 2);
    } elseif ($type === 'fixed' && $discountVal > 0) {
        $finalPrice = max(0, round($basePrice - $discountVal, 2));
    }

    $hasDiscount = $finalPrice < $basePrice && $discountVal > 0;
    $discountPercent = $hasDiscount ? (int) round((1 - ($finalPrice / $basePrice)) * 100) : 0;
    $badgeLabel = trim((string) ($offer['badge_label'] ?? ''));

    return [
        'price'             => $hasDiscount ? $finalPrice : $basePrice,
        'old_price'         => $hasDiscount ? $basePrice : null,
        'discount_percent'  => $discountPercent,
        'offer_badge'       => $badgeLabel !== '' ? $badgeLabel : null,
        'is_seasonal_offer' => !empty($offer['is_seasonal']),
    ];
}
