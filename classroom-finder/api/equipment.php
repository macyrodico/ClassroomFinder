<?php
require_once __DIR__ . '/../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$allowedEquipment = ['Remote', 'HDMI', 'Remote & HDMI'];

if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT id, item_name, borrower_name, room_code, quantity, borrowed_at, returned_at, state
         FROM equipment_logs
         ORDER BY id DESC'
    );
    echo json_encode(['logs' => $stmt->fetchAll()]);
    exit;
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $action = $data['action'] ?? 'borrow';

    if ($action === 'return') {
        $logId = (int) ($data['log_id'] ?? 0);
        if ($logId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid equipment log ID.']);
            exit;
        }

        $stmt = $pdo->prepare(
            "UPDATE equipment_logs
             SET state = 'Returned', returned_at = CURRENT_TIMESTAMP
             WHERE id = :id AND state = 'Checked-Out'"
        );
        $stmt->execute([':id' => $logId]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Active checked-out record not found.']);
            exit;
        }

        echo json_encode(['message' => 'Equipment marked as returned.']);
        exit;
    }

    $itemName = trim($data['item_name'] ?? '');
    $borrowerName = trim($data['borrower_name'] ?? '');
    $roomCode = strtoupper(trim($data['room_code'] ?? ''));
    $quantity = 1; // Enforced 1-to-1 per room

    if (!in_array($itemName, $allowedEquipment, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Only Remote, HDMI, or Remote & HDMI can be borrowed.']);
        exit;
    }

    if ($borrowerName === '' || $roomCode === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Borrower name and room code are required.']);
        exit;
    }

    // Verify the room exists in the rooms table
    $roomCheck = $pdo->prepare('SELECT id FROM rooms WHERE room_code = :room_code LIMIT 1');
    $roomCheck->execute([':room_code' => $roomCode]);
    if (!$roomCheck->fetch()) {
        http_response_code(404);
        echo json_encode(['error' => "Room {$roomCode} does not exist."]);
        exit;
    }

    // Enforce 1-to-1 per room: block duplicate active item checkouts for the same room
    $itemsToCheck = $itemName === 'Remote & HDMI'
        ? ['Remote', 'HDMI', 'Remote & HDMI']
        : [$itemName, 'Remote & HDMI'];

    $placeholders = implode(',', array_fill(0, count($itemsToCheck), '?'));
    $dupStmt = $pdo->prepare(
        "SELECT item_name FROM equipment_logs
         WHERE room_code = ? AND state = 'Checked-Out' AND item_name IN ($placeholders)
         LIMIT 1"
    );
    $dupStmt->execute(array_merge([$roomCode], $itemsToCheck));

    if ($existing = $dupStmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'error' => "Room {$roomCode} already has an active checkout ({$existing['item_name']}). Return it first."
        ]);
        exit;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO equipment_logs (item_name, borrower_name, room_code, quantity, state)
         VALUES (:item_name, :borrower_name, :room_code, :quantity, 'Checked-Out')"
    );
    $stmt->execute([
        ':item_name' => $itemName,
        ':borrower_name' => $borrowerName,
        ':room_code' => $roomCode,
        ':quantity' => $quantity,
    ]);

    echo json_encode([
        'message' => "{$itemName} (1-to-1) checked out for Room {$roomCode}.",
        'log_id' => $pdo->lastInsertId(),
    ]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);