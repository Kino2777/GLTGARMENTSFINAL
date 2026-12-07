<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('GET');
$statement = glt_pdo()->query(
    'SELECT brand_name, brand_logo_path FROM site_settings WHERE settings_id = 1'
);
$settings = $statement->fetch();
if (!$settings) {
    glt_json(['error' => 'Site branding has not been configured.'], 404);
}
glt_json(['settings' => $settings]);
