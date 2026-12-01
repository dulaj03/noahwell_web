<?php
/**
 * NOAHVELLE Photo Resolver
 * Resolves product image URLs from local disk or returns a neutral SVG placeholder.
 * No third-party stock/Unsplash images are used as fallback.
 */

if (!defined('POS_UPLOADS_DIR')) {
    define('POS_UPLOADS_DIR', 'F:/XAMPP/htdocs/noahvelle/backend/uploads/products');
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

    // 3. No image found — return proxy to SVG placeholder (no dummy stock photos)
    $proxy = 'backend/api/image.php?id=' . (int) $productId . '&noimg=1';
    return [
        'image' => $proxy,
        'hover_image' => $proxy
    ];
}
