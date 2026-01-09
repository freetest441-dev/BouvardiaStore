<?php
session_start();

// Simple admin login handler
// Expects POST: email, password

require_once __DIR__ . '/../bouvardia-backend/config/database.php';

$database = new Database();
$db = $database->connect();

if (!$db) {
    header('Location: admin-login.html?error=1');
    exit();
}

$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';

if (empty($email) || empty($password)) {
    header('Location: admin-login.html?error=1');
    exit();
}

try {
    $stmt = $db->prepare('SELECT * FROM users WHERE email = :email AND is_active = 1 LIMIT 1');
    $stmt->bindParam(':email', $email);
    $stmt->execute();

    if ($stmt->rowCount() === 0) {
        header('Location: admin-login.html?error=1');
        exit();
    }

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!isset($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
        header('Location: admin-login.html?error=1');
        exit();
    }

    // Determine admin role: either is_admin flag or user_roles -> admin_roles
    $isAdmin = false;
    if (!empty($user['is_admin'])) {
        $isAdmin = true;
    } else {
        $r = $db->prepare('SELECT COUNT(*) AS cnt FROM user_roles ur JOIN admin_roles ar ON ur.role_id = ar.id WHERE ur.user_id = :uid');
        $r->bindParam(':uid', $user['id']);
        $r->execute();
        $res = $r->fetch(PDO::FETCH_ASSOC);
        if ($res && isset($res['cnt']) && (int)$res['cnt'] > 0) {
            $isAdmin = true;
        }
    }

    if (!$isAdmin) {
        header('Location: admin-login.html?error=1');
        exit();
    }

    // Successful login: set session and redirect to dashboard
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id'] = $user['id'];
    $_SESSION['admin_email'] = $user['email'];
    $_SESSION['admin_name'] = ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '');

    header('Location: dashboard.html');
    exit();

} catch (PDOException $e) {
    // On error, redirect back with generic error
    header('Location: admin-login.html?error=1');
    exit();
}

?>
