<?php
/**
 * NOAHVELLE Public Offers Summary API
 * Powers pages/offers.html dynamically from noahvelle_web + noahvellepandan_pos.
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

try {
    $webDb = Database::getWebConnection();
    $posDb = Database::getPosConnection();
    ensure_store_marketing_tables($webDb);

    $today = date('Y-m-d');

    // 1. Read site_settings for Hero campaign config
    $settingsRows = $webDb->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    $heroActive   = ($settingsRows['hero_offer_active'] ?? '0') === '1';
    $heroTitle    = trim((string) ($settingsRows['hero_offer_title'] ?? 'SEASONAL EDIT'));
    $heroPercent  = (int) ($settingsRows['hero_offer_percent'] ?? 0);
    $heroEndsAt   = trim((string) ($settingsRows['hero_offer_ends_at'] ?? ''));

    // 2. Fetch all currently active product_offers
    $activeOffers = get_active_product_offers_map($webDb);
    $offerPids = array_keys($activeOffers);

    // Fetch POS product details for active offers
    $offerProducts = [];
    if (!empty($offerPids)) {
        $ph = implode(',', array_fill(0, count($offerPids), '?'));
        $pStmt = $posDb->prepare("
            SELECT p.id, p.name, p.price, p.category_id, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id IN ($ph) AND p.status = 'active'
        ");
        $pStmt->execute($offerPids);
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $offerProducts[(int) $pr['id']] = $pr;
        }
    }

    // Compute max discount & earliest/latest end date from active offers
    $maxDiscountPct = 0;
    $bestEndsAt = '';
    $heroImage = '';
    $bannerImage = '';

    // Check product_images table for multi-images
    $imgByProd = [];
    if (!empty($offerPids)) {
        $ph = implode(',', array_fill(0, count($offerPids), '?'));
        $piStmt = $webDb->prepare("SELECT product_id, id FROM product_images WHERE product_id IN ($ph) ORDER BY sort_order ASC, id ASC");
        $piStmt->execute($offerPids);
        foreach ($piStmt->fetchAll(PDO::FETCH_ASSOC) as $pi) {
            $pid = (int) $pi['product_id'];
            if (!isset($imgByProd[$pid])) {
                $imgByProd[$pid] = 'backend/api/image.php?img_id=' . (int) $pi['id'];
            }
        }
    }

    foreach ($activeOffers as $pid => $off) {
        if (!isset($offerProducts[$pid])) continue;
        $basePrice = (float) $offerProducts[$pid]['price'];
        $pricing = apply_offer_to_product_price($basePrice, $off);
        if ($pricing['discount_percent'] > $maxDiscountPct) {
            $maxDiscountPct = $pricing['discount_percent'];
        }
        if (!empty($off['ends_at']) && $off['ends_at'] >= $today) {
            if ($bestEndsAt === '' || $off['ends_at'] > $bestEndsAt) {
                $bestEndsAt = $off['ends_at'];
            }
        }
        $imgUrl = $imgByProd[$pid] ?? ('backend/api/image.php?id=' . $pid);
        if ($heroImage === '') {
            $heroImage = $imgUrl;
        } elseif ($bannerImage === '') {
            $bannerImage = $imgUrl;
        }
    }
    if ($bannerImage === '') {
        $bannerImage = $heroImage;
    }

    // If hero_offer_active is enabled and not expired, use its values; otherwise derive from active offers
    if ($heroActive && $heroEndsAt !== '' && $heroEndsAt < $today) {
        $heroActive = false;
    }

    $effectivePercent = ($heroActive && $heroPercent > 0) ? $heroPercent : $maxDiscountPct;
    $effectiveEndsAt  = ($heroActive && $heroEndsAt !== '') ? $heroEndsAt : $bestEndsAt;
    $effectiveTitle   = ($heroActive && $heroTitle !== '') ? $heroTitle : 'SEASONAL EDIT';

    // 3. Build Top 2 Real Categories from DB
    // Fetch all categories with active products
    $catRows = $posDb->query("
        SELECT c.id, c.name, c.description, COUNT(p.id) AS product_count, MIN(p.id) AS sample_product_id
        FROM categories c
        INNER JOIN products p ON c.id = p.category_id AND p.status = 'active'
        GROUP BY c.id, c.name, c.description
        ORDER BY product_count DESC, c.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $catStats = [];
    foreach ($catRows as $cr) {
        $cid = (int) $cr['id'];
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($cr['name'])));
        $catStats[$cid] = [
            'id'           => $cid,
            'name'         => ucwords(strtolower($cr['name'])),
            'slug'         => $slug,
            'product_count'=> (int) $cr['product_count'],
            'offer_count'  => 0,
            'max_discount' => 0,
            'image'        => 'backend/api/image.php?id=' . (int) $cr['sample_product_id'],
            'has_offer_img'=> false
        ];
    }

    // Enrich categories with active offer counts & max discount
    foreach ($activeOffers as $pid => $off) {
        if (!isset($offerProducts[$pid])) continue;
        $cid = (int) $offerProducts[$pid]['category_id'];
        if (!isset($catStats[$cid])) continue;
        $pricing = apply_offer_to_product_price((float) $offerProducts[$pid]['price'], $off);
        $catStats[$cid]['offer_count']++;
        if ($pricing['discount_percent'] > $catStats[$cid]['max_discount']) {
            $catStats[$cid]['max_discount'] = $pricing['discount_percent'];
        }
        if (!$catStats[$cid]['has_offer_img']) {
            $catStats[$cid]['image'] = $imgByProd[$pid] ?? ('backend/api/image.php?id=' . $pid);
            $catStats[$cid]['has_offer_img'] = true;
        }
    }

    // Sort categories: those with active offers first (by offer_count DESC, max_discount DESC), then by product_count DESC
    $sortedCats = array_values($catStats);
    usort($sortedCats, function ($a, $b) {
        if ($a['offer_count'] !== $b['offer_count']) {
            return $b['offer_count'] <=> $a['offer_count'];
        }
        if ($a['max_discount'] !== $b['max_discount']) {
            return $b['max_discount'] <=> $a['max_discount'];
        }
        return $b['product_count'] <=> $a['product_count'];
    });

    // Take 2 real categories from DB
    $topTwoCategories = array_slice($sortedCats, 0, 2);

    // Fallback hero/banner image from first DB product if no active offers
    if ($heroImage === '' && !empty($catRows)) {
        $heroImage = 'backend/api/image.php?id=' . (int) $catRows[0]['sample_product_id'];
        $bannerImage = $heroImage;
    }

    send_json_response([
        'status' => 'success',
        'data' => [
            'hero' => [
                'has_active_offers' => count($offerProducts) > 0 || $heroActive,
                'title'             => $effectiveTitle,
                'discount_percent'  => $effectivePercent,
                'ends_at'           => $effectiveEndsAt,
                'offer_count'       => count($offerProducts),
                'image'             => $heroImage
            ],
            'categories' => $topTwoCategories,
            'banner' => [
                'image' => $bannerImage,
                'has_active_offers' => count($offerProducts) > 0
            ]
        ]
    ]);

} catch (Exception $e) {
    send_json_response([
        'status'  => 'error',
        'message' => $e->getMessage()
    ], 500);
}
