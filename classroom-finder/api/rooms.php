<?php
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT id, room_code, floor_number, capacity, status, updated_at
         FROM rooms
         ORDER BY floor_number ASC, room_code ASC'
    );
    echo json_encode(['rooms' => $stmt->fetchAll()]);
    exit;
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $roomId = (int) ($data['room_id'] ?? 0);
    $status = $data['status'] ?? '';
    $allowed = ['Scheduled', 'Reserved', 'Checked-In', 'Vacant'];

    if ($roomId <= 0 || !in_array($status, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid room or status value.']);
        exit;
    }

    $stmt = $pdo->prepare('UPDATE rooms SET status = :status WHERE id = :id');
    $stmt->execute([
        ':status' => $status,
        ':id' => $roomId,
    ]);

    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Room not found.']);
        exit;
    }

    echo json_encode(['message' => "Room status updated to {$status}."]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);