<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('POST');
$input = glt_input();
$loginInput = $input['login'] ?? '';
$passwordInput = $input['password'] ?? '';
if (!is_string($loginInput) || !is_string($passwordInput)) {
    glt_json(['error' => 'Enter your username or email and password.'], 422);
}
$login = trim($loginInput);
$password = $passwordInput;

if ($login === '' || strlen($login) > 254 || $password === '' || strlen($password) > 1024) {
    glt_json(['error' => 'Enter your username or email and password.'], 422);
}

$statement = glt_pdo()->prepare(
    'SELECT user_id, username, email, password_hash, role, full_name, organization_name, phone
     FROM users WHERE username = :username OR email = :email LIMIT 1'
);
$statement->execute(['username' => $login, 'email' => $login]);
$user = $statement->fetch();
if (!$user || !password_verify($password, $user['password_hash'])) {
    glt_json(['error' => 'The username/email or password is incorrect.'], 401);
}

if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
    $rehash = glt_pdo()->prepare('UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id');
    $rehash->execute([
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'user_id' => $user['user_id'],
    ]);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['user_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
unset($user['password_hash']);
$user['user_id'] = (int) $user['user_id'];
$user['csrf_token'] = $_SESSION['csrf_token'];
glt_json(['user' => $user]);
