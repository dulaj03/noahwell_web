<?php
/**
 * NOAHVELLE Luxury Fashion Photo Resolver
 * Returns high-resolution editorial imagery with category matching
 * and alternate view support for hover states.
 */

if (!defined('POS_UPLOADS_DIR')) {
    define('POS_UPLOADS_DIR', 'F:/XAMPP/htdocs/noahvelle/backend/uploads/products');
}

function get_editorial_photos() {
    return [
        'top' => [
            'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1534126511673-b6899657816a?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1502716119720-b23a93e5fe1b?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1524504388940-b1c1722653e1?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1544441893-675973e31985?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=800&q=80'
        ],
        'shirt' => [
            'https://images.unsplash.com/photo-1598554747436-c9293d6a588f?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1602810318383-e386cc2a3ccf?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1539109136881-3be0616acf4b?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1596755094514-f87e34085b2c?auto=format&fit=crop&w=800&q=80'
        ],
        'dress' => [
            'https://images.unsplash.com/photo-1572804013309-59a88b7e92f1?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1595777457583-95e059d581b8?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1539109136881-3be0616acf4b?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1496747611176-843222e1e57c?auto=format&fit=crop&w=800&q=80'
        ],
        'skirt' => [
            'https://images.unsplash.com/photo-1524504388940-b1c1722653e1?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1583496661160-fb5886a0aaaa?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=800&q=80'
        ],
        'pant' => [
            'https://images.unsplash.com/photo-1509631179647-0177331693ae?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1541099649105-f69ad21f3246?auto=format&fit=crop&w=800&q=80'
        ],
        'bag' => [
            'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=800&q=80'
        ]
    ];
}

/**
 * Validates whether a URL points directly to an image resource rather than an HTML webpage
 */
function is_valid_image_url($url) {
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    
    // Check file extension in URL path
    $path = parse_url($url, PHP_URL_PATH) ?? '';
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $validExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'avif'];
    if (in_array($ext, $validExts)) {
        return true;
    }

    // Known image delivery networks and CDNs
    $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
    if (str_contains($host, 'images.unsplash.com') ||
        str_contains($host, 'res.cloudinary.com') ||
        str_contains($host, 'imgix.net') ||
        str_contains($host, 'shopify.com') ||
        str_contains($host, 'fastly.net') ||
        str_contains($host, 'cloudfront.net')) {
        return true;
    }

    return false;
}

/**
 * Finds the physical file on disk across all potential upload paths
 */
function find_local_image_file($imageUrl) {
    if (empty($imageUrl)) {
        return null;
    }
    $fileBase = basename($imageUrl);
    $cleanPath = ltrim($imageUrl, '/');

    $searchPaths = [
        // 1. Noahwell_Web backend uploads (where files may be uploaded)
        'F:/XAMPP/htdocs/Noahwell_Web/backend/uploads/products/' . $fileBase,
        'F:/XAMPP/htdocs/Noahwell_Web/backend/' . $cleanPath,
        'F:/XAMPP/htdocs/noahwell_web/backend/uploads/products/' . $fileBase,
        'F:/XAMPP/htdocs/noahwell_web/backend/' . $cleanPath,

        // 2. Noahwell_Web root uploads
        'F:/XAMPP/htdocs/Noahwell_Web/uploads/products/' . $fileBase,
        'F:/XAMPP/htdocs/Noahwell_Web/' . $cleanPath,
        'F:/XAMPP/htdocs/noahwell_web/uploads/products/' . $fileBase,
        'F:/XAMPP/htdocs/noahwell_web/' . $cleanPath,

        // 3. POS system backend uploads
        'F:/XAMPP/htdocs/noahvelle/backend/uploads/products/' . $fileBase,
        'F:/XAMPP/htdocs/noahvelle/backend/' . $cleanPath,
        'F:/XAMPP/htdocs/noahvelle/' . $cleanPath,

        // 4. Workspace locations
        'F:/Pandan Labs/Noahvell/Noahwell_Web/backend/uploads/products/' . $fileBase,
        'F:/Pandan Labs/Noahvell/Noahwell_Web/backend/' . $cleanPath,
        'F:/Pandan Labs/Noahvell/Noahwell_Web/uploads/products/' . $fileBase,
        'F:/Pandan Labs/Noahvell/Noahwell_Web/' . $cleanPath,

        // 5. Dynamic relative paths from current file
        dirname(__DIR__) . '/uploads/products/' . $fileBase,
        dirname(__DIR__) . '/' . $cleanPath,
        dirname(dirname(__DIR__)) . '/uploads/products/' . $fileBase,
        dirname(dirname(__DIR__)) . '/' . $cleanPath
    ];

    foreach ($searchPaths as $p) {
        if (file_exists($p) && !is_dir($p)) {
            return $p;
        }
    }

    return null;
}

function resolve_product_images($productId, $productName = '', $categoryName = '', $rawImageUrl = '') {
    // 1. External URL - only if it is an actual image resource
    if (is_valid_image_url($rawImageUrl)) {
        return [
            'image' => $rawImageUrl,
            'hover_image' => $rawImageUrl
        ];
    }

    // 2. Local file on disk (checked across all POS and Web upload paths)
    $localFile = find_local_image_file($rawImageUrl);
    if ($localFile) {
        $proxy = 'backend/api/image.php?id=' . (int) $productId;
        return [
            'image' => $proxy,
            'hover_image' => $proxy
        ];
    }

    // 3. Fallback: Curated Category Editorial Photos
    $pools = get_editorial_photos();
    $catLower = strtolower($categoryName);
    $nameLower = strtolower($productName);

    $chosenPool = null;
    foreach ($pools as $key => $pool) {
        if (str_contains($catLower, $key) || str_contains($nameLower, $key)) {
            $chosenPool = $pool;
            break;
        }
    }

    if (!$chosenPool) {
        $chosenPool = $pools['top'];
    }

    $count = count($chosenPool);
    $idx = abs((int) $productId ?: crc32($productName)) % $count;
    $hoverIdx = ($idx + 1) % $count;

    return [
        'image' => $chosenPool[$idx],
        'hover_image' => $chosenPool[$hoverIdx]
    ];
}
