<?php
// Admin users API for admin UI
// Supports JSON or form POSTs. Expects an admin session set by admin-login.php

session_start();
header('Content-Type: application/json; charset=utf-8');

// Require DB
require_once __DIR__ . '/../bouvardia-backend/config/database.php';

$database = new Database();
$db = $database->connect();
if (!$db) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Basic auth: require admin session
if (empty($_SESSION['admin_logged_in'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Read input (JSON or form)
$input = [];
$raw = file_get_contents('php://input');
if ($raw) {
    $json = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE) $input = $json;
}
// Merge with $_POST for form submissions
$input = array_merge($_POST, $input ?: []);

$action = $input['action'] ?? ($_SERVER['REQUEST_METHOD'] === 'GET' ? 'list' : 'create');

try {
    if ($action === 'list') {
        // list admin users (either is_admin flag or users with roles)
        $query = "SELECT u.id,u.email,u.first_name,u.last_name,u.phone,u.is_admin,u.is_active,u.created_at
                  FROM users u
                  LEFT JOIN user_roles ur ON ur.user_id = u.id
                  WHERE u.is_admin = 1 OR ur.role_id IS NOT NULL
                  GROUP BY u.id
                  ORDER BY u.created_at DESC";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['users' => $users]);
        exit();
    }

    if ($action === 'create') {
        // required fields
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        $first = $input['first_name'] ?? '';
        $last = $input['last_name'] ?? '';
        $phone = $input['phone'] ?? null;
        $role = $input['role'] ?? null; // e.g., super-admin, admin, manager, editor
        $status = ($input['status'] ?? 'active') === 'active' ? 1 : 0;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid input']);
            exit();
        }

        // check existing
        $c = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $c->bindParam(':email', $email);
        $c->execute();
        if ($c->rowCount() > 0) {
            http_response_code(409);
            echo json_encode(['error' => 'Email already exists']);
            exit();
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $isAdminFlag = ($role === 'super-admin' || $role === 'admin') ? 1 : 0;

        $ins = $db->prepare('INSERT INTO users (email,password_hash,first_name,last_name,phone,is_admin,is_active,email_verified,created_at)
            VALUES (:email,:ph,:fn,:ln,:phone,:is_admin,:is_active,0,NOW())');
        $ins->bindParam(':email', $email);
        $ins->bindParam(':ph', $hash);
        $ins->bindParam(':fn', $first);
        $ins->bindParam(':ln', $last);
        $ins->bindParam(':phone', $phone);
        $ins->bindParam(':is_admin', $isAdminFlag);
        $ins->bindParam(':is_active', $status);
        $ok = $ins->execute();
        if (!$ok) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create user']);
            exit();
        }
        $userId = $db->lastInsertId();

        // If a role was supplied, attempt to link to admin_roles
        if ($role) {
            // Try to find matching admin_roles by simplified name
            $roleKey = str_replace('-', ' ', $role);
            $r = $db->prepare('SELECT id FROM admin_roles WHERE LOWER(REPLACE(name, " ", "-")) = LOWER(:rkey) LIMIT 1');
            $r->bindParam(':rkey', $role);
            $r->execute();
            if ($r->rowCount() > 0) {
                $roleRow = $r->fetch(PDO::FETCH_ASSOC);
                $roleId = $roleRow['id'];
                $ir = $db->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:uid,:rid)');
                $ir->bindParam(':uid', $userId);
                $ir->bindParam(':rid', $roleId);
                $ir->execute();
            }
        }

        echo json_encode(['success' => true, 'user_id' => $userId]);
        exit();
    }

    if ($action === 'update') {
        $id = intval($input['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['error'=>'invalid id']); exit(); }

        $fields = [];
        $params = [':id' => $id];
        foreach (['email','first_name','last_name','phone'] as $f) {
            if (isset($input[$f])) { $fields[] = "$f = :$f"; $params[":$f"] = $input[$f]; }
        }
        if (isset($input['password']) && strlen($input['password'])>0) {
            $fields[] = "password_hash = :ph"; $params[':ph'] = password_hash($input['password'], PASSWORD_DEFAULT);
        }
        if (isset($input['status'])) { $fields[] = "is_active = :is_active"; $params[':is_active'] = ($input['status']==='active')?1:0; }

        if (empty($fields)) { echo json_encode(['success'=>true]); exit(); }

        $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $s = $db->prepare($sql);
        $ok = $s->execute($params);
        echo json_encode(['success' => (bool)$ok]);
        exit();
    }

    if ($action === 'delete') {
        $id = intval($input['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['error'=>'invalid id']); exit(); }
        $d = $db->prepare('UPDATE users SET is_active = 0 WHERE id = :id');
        $d->bindParam(':id', $id);
        $d->execute();
        echo json_encode(['success' => true]);
        exit();
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unknown action']);
    exit();

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
    exit();
}

?>
