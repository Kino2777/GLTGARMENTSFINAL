<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('GET');
$user = glt_require_auth();
$user['csrf_token'] = (string) ($_SESSION['csrf_token'] ?? '');
glt_json(['user' => $user]);
