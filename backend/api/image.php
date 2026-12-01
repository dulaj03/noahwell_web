<?php
/**
 * NOAHVELLE Image Proxy & Resolver
 * Serves product images from product_images (up to 5 per product), POS local uploads, or neutral SVG placeholder.
 * Usage: image.php?id=80  |  image.php?img_id=12  |  image.php?id=80&idx=1  |  image.php?fallback=1
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/photo_resolver.php';

function serve_svg_placeholder($label = '') {
    $text = $label ?: 'NOAHVELLE';
    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 500" width="400" height="500">
  <rect width="400" height="500" fill="#f5f2ef"/>
  <rect x="60" y="180" width="280" height="1" fill="#c9b99a" opacity="0.6"/>
  <rect x="60" y="320" width="280" height="1" fill="#c9b99a" opacity="0.6"/>
  <text x="200" y="245" font-family="Georgia,serif" font-size="18" fill="#8b7355" text-anchor="middle" letter-spacing="6">{$text}</text>
  <text x="200" y="272" font-family="Georgia,serif" font-size="9" fill="#b0a090" text-anchor="middle" letter-spacing="4">ATELIER ARCHIVE</text>
</svg>
SVG;
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=3600');
    echo $svg;
    exit();
}

if (!empty($_GET['fallback']) || !empty($_GET['noimg'])) {
    serve_svg_placeholder();
}

$imgId = isset($_GET['img_id']) ? (int) $_GET['img_id'] : 0;
$productId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$idx = isset($_GET['idx']) ? max(0, (int) $_GET['idx']) : 0;

$imageUrl = '';

try {
    $webDb = Database::getWebConnection();
    $posDb = Database::getPosConnection();

    if ($imgId > 0) {
        $stmt = $webDb->prepare("SELECT image_path FROM product_images WHERE id = ? LIMIT 1");
        $stmt->execute([$imgId]);
        $row = $stmt->fetch();
        if ($row) {
            $imageUrl = $row['image_path'] ?? '';
        }
    } elseif ($productId > 0) {
        // Check multi-image table first
        $piStmt = $webDb->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
        $piStmt->execute([$productId]);
        $piRows = $piStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($piRows) && isset($piRows[$idx])) {
            $imageUrl = $piRows[$idx];
        } else {
            // Fallback to POS products.image_url
            $stmt = $posDb->prepare("SELECT image_url FROM products WHERE id = ? LIMIT 1");
            $stmt->execute([$productId]);
            $prod = $stmt->fetch();
            if ($prod) {
                $imageUrl = $prod['image_url'] ?? '';
            }
        }
    } elseif (!empty($_GET['url'])) {
        $imageUrl = trim($_GET['url']);
    }
} catch (Exception $e) {
    serve_svg_placeholder();
}

// 1. Base64 Data URI
if (!empty($imageUrl) && str_starts_with($imageUrl, 'data:image/')) {
    $parts = explode(',', $imageUrl, 2);
    if (count($parts) === 2) {
        $meta = $parts[0];
        $base64 = $parts[1];
        $mime = str_replace('data:', '', explode(';', $meta)[0]);
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        echo base64_decode($base64);
        exit();
    }
}

// 2. Physical local file
$localFilePath = find_local_image_file($imageUrl);
if ($localFilePath) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $localFilePath);
    finfo_close($finfo);
    header('Content-Type: ' . ($mime ?: 'image/jpeg'));
    header('Cache-Control: public, max-age=86400');
    readfile($localFilePath);
    exit();
}

// 3. External direct image URL
if (!empty($imageUrl) && is_valid_image_url($imageUrl)) {
    header('Location: ' . $imageUrl);
    exit();
}

// 4. Neutral SVG placeholder
serve_svg_placeholder();
