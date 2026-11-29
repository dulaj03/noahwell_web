<?php
require_once __DIR__ . '/config/Database.php';
$posDb = Database::getPosConnection();
$s = $posDb->query('SELECT id, name, image_url FROM products WHERE id = 4');
print_r($s->fetch(PDO::FETCH_ASSOC));
