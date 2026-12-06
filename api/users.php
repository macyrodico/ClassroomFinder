<?php
require_once __DIR__ . '/../config/auth.php';

$admin = require_role([]); // admin only
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT id, full_name, email, role, is_active, (id_photo_path IS NOT NULL) AS has_id, created_at
         FROM users ORDER BY is_active ASC, created_at DESC'
    );
    echo json_encode(['users' => $stmt->fetchAll(), 'me' => (int) $admin['id']]);
    exit;
}

if ($method === 'POST') {
    $data = request_data();
    $action = $data['action'] ?? '';
    $userId = (int) ($data['user_id'] ?? 0);

    if ($userId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid user.']);
        exit;
    }

    // Prevents the last admin from locking themselves out
    if ($userId === (int) $admin['id']) {
        http_response_code(400);
        echo json_encode(['error' => 'You cannot change your own role or status.']);
        exit;
    }

    if ($action === 'set_role') {
        $role = $data['role'] ?? '';
        if (!in_array($role, ['student_leader', 'class_officer', 'faculty', 'admin'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid role.']);
            exit;
        }
        $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $stmt->execute([':role' => $role, ':id' => $userId]);
        echo json_encode(['message' => 'Role updated.']);
        exit;
    }

    if ($action === 'set_active') {
        $active = !empty($data['active']) ? 1 : 0;
        $stmt = $pdo->prepare('UPDATE users SET is_active = :a WHERE id = :id');
        $stmt->execute([':a' => $active, ':id' => $userId]);
        echo json_encode(['message' => $active ? 'Account approved.' : 'Account deactivated.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unknown action.']);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
