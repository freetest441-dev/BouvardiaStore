<?php
// Categories API for admin UI
// Supports JSON or form POSTs. Expects an admin session set by admin/admin-login.php

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../bouvardia-backend/config/database.php';

$database = new Database();
$db = $database->connect();
if (!$db) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Require admin session
if (empty($_SESSION['admin_logged_in'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Parse input
$input = [];
$raw = file_get_contents('php://input');
if ($raw) {
    $json = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE) $input = $json;
}
$input = array_merge($_POST, $input ?: []);

$action = $input['action'] ?? ($_SERVER['REQUEST_METHOD'] === 'GET' ? 'list' : 'create');

try {
    if ($action === 'list') {
        $stmt = $db->prepare('SELECT id, uuid, name, slug, description, parent_id, image_url, display_order, is_active, created_at FROM categories ORDER BY display_order ASC, name ASC');
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['categories' => $rows]);
        exit();
    }

    if ($action === 'create') {
        $name = trim($input['name'] ?? '');
        $slug = trim($input['slug'] ?? '');
        $description = $input['description'] ?? null;
        $parent = isset($input['parent_id']) && $input['parent_id'] !== '' ? intval($input['parent_id']) : null;
        $image = $input['image_url'] ?? null;
        $order = isset($input['display_order']) ? intval($input['display_order']) : 0;
        $active = (isset($input['is_active']) ? (int)$input['is_active'] : 1);

        if ($name === '' || $slug === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Name and slug are required']);
            exit();
        }

        // Ensure slug uniqueness
        $c = $db->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $c->bindParam(':slug', $slug);
        $c->execute();
        if ($c->rowCount() > 0) {
            http_response_code(409);
            echo json_encode(['error' => 'Slug already exists']);
            exit();
        }

        $ins = $db->prepare('INSERT INTO categories (name, slug, description, parent_id, image_url, display_order, is_active, created_at) VALUES (:name,:slug,:desc,:parent,:image,:ord,:active,NOW())');
        $ins->bindParam(':name', $name);
        $ins->bindParam(':slug', $slug);
        $ins->bindParam(':desc', $description);
        $ins->bindParam(':parent', $parent);
        $ins->bindParam(':image', $image);
        $ins->bindParam(':ord', $order);
        $ins->bindParam(':active', $active);
        $ok = $ins->execute();

        if (!$ok) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create category']);
            exit();
        }

        echo json_encode(['success' => true, 'id' => $db->lastInsertId()]);
        exit();
    }

    if ($action === 'update') {
        $id = intval($input['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['error' => 'Invalid id']); exit(); }

        $fields = [];
        $params = [':id' => $id];
        foreach (['name','slug','description','parent_id','image_url','display_order','is_active'] as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "$f = :$f";
                $params[":$f"] = $input[$f] === '' ? null : $input[$f];
            }
        }

        if (empty($fields)) { echo json_encode(['success' => true]); exit(); }

        $sql = 'UPDATE categories SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $s = $db->prepare($sql);
        $ok = $s->execute($params);
        echo json_encode(['success' => (bool)$ok]);
        exit();
    }

    if ($action === 'delete') {
        $id = intval($input['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['error' => 'Invalid id']); exit(); }
        // Soft delete: set is_active = 0
        $d = $db->prepare('UPDATE categories SET is_active = 0 WHERE id = :id');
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
