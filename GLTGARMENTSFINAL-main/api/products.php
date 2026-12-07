<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('GET');
$statement = glt_pdo()->query(
    'SELECT product_id, slug, name, category, base_price, unit_label, moq,
            jersey_number_mode, image_path, description
     FROM products
     WHERE is_active = 1
     ORDER BY product_id'
);
glt_json(['products' => $statement->fetchAll()]);
