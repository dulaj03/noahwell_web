<?php
/**
 * NOAHVELLE Categories API
 * Source: noahvellepandan_pos.categories
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/response.php';

handle_cors_preflight();

try {
    $posPdo = Database::getPosConnection();

    // Query categories with live active product counts
    $sql = "SELECT 
                c.id, 
                c.name, 
                c.description, 
                COUNT(p.id) AS product_count 
            FROM categories c
            LEFT JOIN products p ON c.id = p.category_id AND p.status = 'active'
            GROUP BY c.id, c.name, c.description
            ORDER BY c.name ASC";

    $stmt = $posPdo->query($sql);
    $categories = $stmt->fetchAll();

    // Format for frontend
    $formatted = array_map(function ($cat) {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', trim($cat['name'])));
        return [
            'id' => (int) $cat['id'],
            'name' => ucwords(strtolower($cat['name'])),
            'raw_name' => $cat['name'],
            'slug' => $slug,
            'description' => $cat['description'] ?? '',
            'product_count' => (int) $cat['product_count']
        ];
    }, $categories);

    send_json_response([
        'status' => 'success',
        'count' => count($formatted),
        'data' => $formatted
    ]);

} catch (Exception $e) {
    send_json_response([
        'status' => 'error',
        'message' => $e->getMessage()
    ], 500);
}
