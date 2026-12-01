<?php
/**
 * NOAHVELLE Products API
 * Primary Source: noahvellepandan_pos (products, categories, products_variations)
 * Secondary Source: noahvelle_web (reviews, ratings)
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/photo_resolver.php';
require_once __DIR__ . '/../helpers/store_settings.php';

handle_cors_preflight();

try {
    $posDb = Database::getPosConnection();
    $webDb = Database::getWebConnection();

    // ----------------------------------------------------
    // 1. SINGLE PRODUCT LOOKUP BY ID
    // ----------------------------------------------------
    if (isset($_GET['id']) && is_numeric($_GET['id'])) {
        $productId = (int) $_GET['id'];

        $sql = "SELECT 
                    p.id, p.name, p.category_id, p.brand, p.cost, p.price, 
                    p.image_url, p.description, p.status, p.created_at, p.updated_at,
                    c.name as category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.id = ? AND p.status = 'active'
                LIMIT 1";

        $stmt = $posDb->prepare($sql);
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            send_json_response(['status' => 'error', 'message' => 'Product not found or inactive'], 404);
        }

        // Fetch variations (sizes, colors, stock, sku, barcode) from POS
        $varStmt = $posDb->prepare("SELECT id, size, color, stock, sku, barcode, low_stock_threshold 
                                    FROM products_variations 
                                    WHERE product_id = ? 
                                    ORDER BY id ASC");
        $varStmt->execute([$productId]);
        $variations = $varStmt->fetchAll();

        // Calculate total stock and distinct sizes/colors
        $totalStock = 0;
        $sizes = [];
        $colors = [];
        foreach ($variations as $v) {
            $totalStock += (int) ($v['stock'] ?? 0);
            if (!empty($v['size']) && !in_array($v['size'], $sizes)) {
                $sizes[] = $v['size'];
            }
            if (!empty($v['color']) && $v['color'] !== 'N/A' && !in_array($v['color'], $colors)) {
                $colors[] = $v['color'];
            }
        }

        // Fetch reviews & rating from Web Database
        $revStmt = $webDb->prepare("SELECT 
                                        COUNT(id) as total_reviews, 
                                        COALESCE(AVG(rating), 5.0) as average_rating 
                                    FROM reviews 
                                    WHERE product_id = ? AND status = 'approved'");
        $revStmt->execute([$productId]);
        $ratingSummary = $revStmt->fetch();

        // Fetch latest reviews list (prefer admin-selected reviews up to 5)
        $selRevStmt = $webDb->prepare("SELECT id, reviewer_name, rating, title, comment, is_verified_purchase, is_selected, created_at 
                                       FROM reviews 
                                       WHERE product_id = ? AND status = 'approved' AND is_selected = 1 
                                       ORDER BY created_at DESC LIMIT 5");
        $selRevStmt->execute([$productId]);
        $reviews = $selRevStmt->fetchAll();

        if (empty($reviews)) {
            $revListStmt = $webDb->prepare("SELECT id, reviewer_name, rating, title, comment, is_verified_purchase, is_selected, created_at 
                                            FROM reviews 
                                            WHERE product_id = ? AND status = 'approved' 
                                            ORDER BY created_at DESC LIMIT 5");
            $revListStmt->execute([$productId]);
            $reviews = $revListStmt->fetchAll();
        }

        // Fetch related products in the same category
        $relStmt = $posDb->prepare("SELECT p.id, p.name, p.price, p.image_url, c.name as category_name 
                                    FROM products p 
                                    LEFT JOIN categories c ON p.category_id = c.id 
                                    WHERE p.category_id = ? AND p.id != ? AND p.status = 'active' 
                                    LIMIT 4");
        $relStmt->execute([$product['category_id'], $productId]);
        $related = $relStmt->fetchAll();

        // Format related products
        $relatedFormatted = array_map(function ($r) {
            return [
                'id' => (int) $r['id'],
                'name' => $r['name'],
                'price' => (float) $r['price'],
                'category' => ucwords(strtolower($r['category_name'] ?? 'Ready-To-Wear')),
                'image' => 'backend/api/image.php?id=' . $r['id']
            ];
        }, $related);

        $resolvedPhotos = resolve_product_images($product['id'], $product['name'], $product['category_name'] ?? '', $product['image_url'] ?? '');

        // Fetch multi-images (max 5) from noahvelle_web.product_images
        $piStmt = $webDb->prepare("SELECT id, image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 5");
        $piStmt->execute([$productId]);
        $piRows = $piStmt->fetchAll();

        $productImagesList = [];
        foreach ($piRows as $pi) {
            $productImagesList[] = 'backend/api/image.php?img_id=' . (int) $pi['id'];
        }
        if (empty($productImagesList)) {
            $productImagesList[] = $resolvedPhotos['image'];
        }
        $primaryImg = $productImagesList[0];
        $hoverImg = $productImagesList[1] ?? $primaryImg;

        $offerMap = get_active_product_offers_map($webDb, [$productId]);
        $pricing = apply_offer_to_product_price((float) $product['price'], $offerMap[$productId] ?? null);

        $response = [
            'status' => 'success',
            'data' => [
                'id' => (int) $product['id'],
                'name' => $product['name'],
                'category_id' => (int) $product['category_id'],
                'category' => ucwords(strtolower($product['category_name'] ?? 'Ready-To-Wear')),
                'category_slug' => strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($product['category_name'] ?? ''))),
                'brand' => $product['brand'] ?? 'NOAHVELLE ATELIER',
                'price' => $pricing['price'],
                'old_price' => $pricing['old_price'],
                'discount_percent' => $pricing['discount_percent'],
                'offer_badge' => $pricing['offer_badge'],
                'is_seasonal_offer' => $pricing['is_seasonal_offer'],
                'description' => $product['description'] ?: 'Impeccably tailored garment crafted with luxurious textiles and signature Noahvelle craftsmanship.',
                'image' => $primaryImg,
                'hover_image' => $hoverImg,
                'images' => $productImagesList,
                'proxy_image' => 'backend/api/image.php?id=' . $product['id'],
                'raw_image_url' => $product['image_url'],
                'total_stock' => $totalStock,
                'in_stock' => $totalStock > 0,
                'sizes' => !empty($sizes) ? $sizes : [],
                'colors' => !empty($colors) ? $colors : [],
                'variations' => $variations,
                'rating' => round((float) ($ratingSummary['average_rating'] ?? 5.0), 1),
                'reviews_count' => (int) ($ratingSummary['total_reviews'] ?? 0),
                'reviews' => $reviews,
                'related_products' => $relatedFormatted
            ]
        ];

        send_json_response($response);
    }

    // ----------------------------------------------------
    // 2. PRODUCT LISTING WITH FILTERING, SORTING, SEARCH
    // ----------------------------------------------------
    $where = ["p.status = 'active'"];
    $params = [];

    // Filter by Category
    if (!empty($_GET['category'])) {
        $catParam = trim($_GET['category']);
        if (is_numeric($catParam)) {
            $where[] = "p.category_id = ?";
            $params[] = (int) $catParam;
        } else {
            // Match slug or name
            $where[] = "(LOWER(c.name) = ? OR LOWER(REPLACE(c.name, ' ', '-')) = ?)";
            $params[] = strtolower(str_replace('-', ' ', $catParam));
            $params[] = strtolower($catParam);
        }
    }

    // Search query
    if (!empty($_GET['search'])) {
        $search = '%' . trim($_GET['search']) . '%';
        $where[] = "(p.name LIKE ? OR p.brand LIKE ? OR p.description LIKE ?)";
        $params[] = $search;
        $params[] = $search;
        $params[] = $search;
    }

    // Sorting
    $sort = $_GET['sort'] ?? 'newest';
    $orderBy = 'p.id DESC';
    switch ($sort) {
        case 'price-asc':
            $orderBy = 'p.price ASC';
            break;
        case 'price-desc':
            $orderBy = 'p.price DESC';
            break;
        case 'name-asc':
            $orderBy = 'p.name ASC';
            break;
        case 'name-desc':
            $orderBy = 'p.name DESC';
            break;
        case 'newest':
        default:
            $orderBy = 'p.id DESC';
            break;
    }

    // Pagination
    $limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 60;
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $offset = ($page - 1) * $limit;

    $whereClause = implode(' AND ', $where);

    // Total count query
    $countSql = "SELECT COUNT(*) 
                 FROM products p 
                 LEFT JOIN categories c ON p.category_id = c.id 
                 WHERE {$whereClause}";
    $countStmt = $posDb->prepare($countSql);
    $countStmt->execute($params);
    $totalCount = (int) $countStmt->fetchColumn();

    // Main products query
    $sql = "SELECT 
                p.id, p.name, p.category_id, p.brand, p.cost, p.price, 
                p.image_url, p.description, p.created_at,
                c.name as category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE {$whereClause}
            ORDER BY {$orderBy}
            LIMIT {$limit} OFFSET {$offset}";

    $stmt = $posDb->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Collect product IDs to batch fetch variations & ratings
    $productIds = array_column($rows, 'id');
    $variationsByProduct = [];

    if (!empty($productIds)) {
        $inPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
        $varSql = "SELECT product_id, id, size, color, stock, sku, barcode 
                   FROM products_variations 
                   WHERE product_id IN ($inPlaceholders) 
                   ORDER BY id ASC";
        $varStmt = $posDb->prepare($varSql);
        $varStmt->execute($productIds);
        while ($v = $varStmt->fetch()) {
            $variationsByProduct[$v['product_id']][] = $v;
        }
    }

    // Preload multi-images for all listed products from noahvelle_web.product_images
    $imagesByProduct = [];
    if (!empty($rows)) {
        $pIds = array_map(fn($r) => (int) $r['id'], $rows);
        $ph = implode(',', array_fill(0, count($pIds), '?'));
        $piAll = $webDb->prepare("SELECT id, product_id FROM product_images WHERE product_id IN ($ph) ORDER BY sort_order ASC, id ASC");
        $piAll->execute($pIds);
        foreach ($piAll->fetchAll() as $pi) {
            $pidKey = (int) $pi['product_id'];
            if (!isset($imagesByProduct[$pidKey])) {
                $imagesByProduct[$pidKey] = [];
            }
            if (count($imagesByProduct[$pidKey]) < 5) {
                $imagesByProduct[$pidKey][] = 'backend/api/image.php?img_id=' . (int) $pi['id'];
            }
        }
    }

    // Preload active product offers from noahvelle_web.product_offers
    $offersByProduct = !empty($productIds) ? get_active_product_offers_map($webDb, $productIds) : [];

    // Format products
    $items = [];
    foreach ($rows as $p) {
        $pid = (int) $p['id'];
        $pVariations = $variationsByProduct[$pid] ?? [];

        $totalStock = 0;
        $sizes = [];
        $colors = [];
        foreach ($pVariations as $v) {
            $totalStock += (int) ($v['stock'] ?? 0);
            if (!empty($v['size']) && !in_array($v['size'], $sizes)) {
                $sizes[] = $v['size'];
            }
            if (!empty($v['color']) && $v['color'] !== 'N/A' && !in_array($v['color'], $colors)) {
                $colors[] = $v['color'];
            }
        }

        $catName = ucwords(strtolower($p['category_name'] ?? 'Ready-To-Wear'));
        $catSlug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($p['category_name'] ?? '')));

        $resolvedPhotos = resolve_product_images($pid, $p['name'], $p['category_name'] ?? '', $p['image_url'] ?? '');
        $pImages = $imagesByProduct[$pid] ?? [];
        if (empty($pImages)) {
            $pImages = [$resolvedPhotos['image']];
        }
        $primaryImg = $pImages[0];
        $hoverImg = $pImages[1] ?? $primaryImg;
        $pricing = apply_offer_to_product_price((float) $p['price'], $offersByProduct[$pid] ?? null);

        $items[] = [
            'id' => $pid,
            'name' => $p['name'],
            'category_id' => (int) $p['category_id'],
            'category' => $catName,
            'category_slug' => $catSlug,
            'brand' => $p['brand'] ?? 'NOAHVELLE',
            'price' => $pricing['price'],
            'old_price' => $pricing['old_price'],
            'discount_percent' => $pricing['discount_percent'],
            'offer_badge' => $pricing['offer_badge'],
            'is_seasonal_offer' => $pricing['is_seasonal_offer'],
            'image' => $primaryImg,
            'hover_image' => $hoverImg,
            'images' => $pImages,
            'proxy_image' => 'backend/api/image.php?id=' . $pid,
            'description' => $p['description'] ?: 'Impeccably tailored garment crafted with luxurious textiles and signature Noahvelle craftsmanship.',
            'total_stock' => $totalStock,
            'in_stock' => $totalStock > 0,
            'sizes' => !empty($sizes) ? $sizes : [],
            'colors' => !empty($colors) ? $colors : [],
            'variations' => $pVariations,
            'rating' => 5.0,
            'reviews_count' => 0
        ];
    }

    send_json_response([
        'status' => 'success',
        'pagination' => [
            'total' => $totalCount,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($totalCount / $limit)
        ],
        'count' => count($items),
        'data' => $items
    ]);

} catch (Exception $e) {
    send_json_response([
        'status' => 'error',
        'message' => $e->getMessage()
    ], 500);
}
