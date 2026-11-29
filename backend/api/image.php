<?php
/**
 * NOAHVELLE Image Proxy & Resolver
 * Serves product images from POS or high-resolution luxury editorial photos
 * Usage: image.php?id=80 or image.php?url=uploads/products/prod_X.jpg
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/photo_resolver.php';

$productId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$posDb = Database::getPosConnection();

$imageUrl = '';
$categoryName = '';
$productName = '';

if ($productId > 0) {
    $stmt = $posDb->prepare("SELECT p.name, p.image_url, c.name as category_name 
                             FROM products p 
                             LEFT JOIN categories c ON p.category_id = c.id 
                             WHERE p.id = ? LIMIT 1");
    $stmt->execute([$productId]);
    $prod = $stmt->fetch();
    if ($prod) {
        $productName = strtolower($prod['name'] ?? '');
        $imageUrl = $prod['image_url'] ?? '';
        $categoryName = strtolower($prod['category_name'] ?? '');
    }
} elseif (!empty($_GET['url'])) {
    $imageUrl = trim($_GET['url']);
}

// 1. Check if Base64 Data URI
if (!empty($imageUrl) && str_starts_with($imageUrl, 'data:image/')) {
    $parts = explode(',', $imageUrl, 2);
    if (count($parts) === 2) {
        $meta = $parts[0];
        $base64 = $parts[1];
        $mime = str_replace('data:', '', explode(';', $meta)[0]);
        $binary = base64_decode($base64);
        header("Content-Type: " . $mime);
        header("Cache-Control: public, max-age=86400");
        echo $binary;
        exit();
    }
}

// 2. Check if physical local file exists on disk
$localFilePath = find_local_image_file($imageUrl);
if ($localFilePath) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $localFilePath);
    finfo_close($finfo);
    header("Content-Type: " . ($mime ?: 'image/jpeg'));
    header("Cache-Control: public, max-age=86400");
    readfile($localFilePath);
    exit();
}

// 3. Check if external direct image URL
if (!empty($imageUrl) && is_valid_image_url($imageUrl)) {
    header("Location: " . $imageUrl);
    exit();
}

// 4. Resolve high-resolution fashion editorial photography
$photos = resolve_product_images($productId, $productName, $categoryName, $imageUrl);
header("Location: " . $photos['image'], true, 302);
exit();
