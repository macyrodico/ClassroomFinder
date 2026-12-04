<?php
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$roomId = (int) ($_POST['room_id'] ?? 0);
$date = trim($_POST['schedule_date'] ?? '');
$startTime = trim($_POST['start_time'] ?? '');
$endTime = trim($_POST['end_time'] ?? '');
$title = trim($_POST['title'] ?? '');

if ($roomId <= 0 || $date === '' || $startTime === '' || $endTime === '' || $title === '') {
    http_response_code(400);
    echo json_encode(['error' => 'All reservation fields are required.']);
    exit;
}

// Server-side validation blocking past dates
$today = date('Y-m-d');
if ($date < $today) {
    http_response_code(400);
    echo json_encode(['error' => 'Past dates are not allowed for room reservations.']);
    exit;
}

if ($startTime >= $endTime) {
    http_response_code(400);
    echo json_encode(['error' => 'End time must be later than start time.']);
    exit;
}

if (!isset($_FILES['approval_doc']) || $_FILES['approval_doc']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Approval document upload (PDF, JPG, or PNG) is required.']);
    exit;
}

$maxBytes = 5 * 1024 * 1024; // 5 MB
if ($_FILES['approval_doc']['size'] > $maxBytes) {
    http_response_code(400);
    echo json_encode(['error' => 'Approval document must be 5 MB or smaller.']);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($_FILES['approval_doc']['tmp_name']);
$allowedDocs = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];

if (!isset($allowedDocs[$mime])) {
    http_response_code(400);
    echo json_encode(['error' => 'Only PDF, JPG, and PNG approval files are allowed.']);
    exit;
}

// Check for overlapping schedules on the same room and date
$conflictStmt = $pdo->prepare(
    'SELECT id, title, start_time, end_time
     FROM schedules
     WHERE room_id = :room_id
       AND schedule_date = :schedule_date
       AND start_time < :end_time
       AND end_time > :start_time'
);
$conflictStmt->execute([
    ':room_id' => $roomId,
    ':schedule_date' => $date,
    ':start_time' => $startTime,
    ':end_time' => $endTime,
]);

if ($conflict = $conflictStmt->fetch()) {
    http_response_code(409);
    echo json_encode([
        'error' => "Conflict with '{$conflict['title']}' ({$conflict['start_time']} - {$conflict['end_time']})."
    ]);
    exit;
}

$docDir = __DIR__ . '/../uploads/approvals/';
if (!is_dir($docDir)) {
    mkdir($docDir, 0775, true);
}

$docFilename = 'doc_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedDocs[$mime];
if (!move_uploaded_file($_FILES['approval_doc']['tmp_name'], $docDir . $docFilename)) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not store approval document.']);
    exit;
}

$insertRes = $pdo->prepare(
    "INSERT INTO schedules (room_id, schedule_date, start_time, end_time, title, source_type, approval_doc_path, status)
     VALUES (:room_id, :schedule_date, :start_time, :end_time, :title, 'reservation', :doc_path, 'Reserved')"
);
$insertRes->execute([
    ':room_id' => $roomId,
    ':schedule_date' => $date,
    ':start_time' => $startTime,
    ':end_time' => $endTime,
    ':title' => $title,
    ':doc_path' => 'uploads/approvals/' . $docFilename,
]);

$updateRoom = $pdo->prepare("UPDATE rooms SET status = 'Reserved' WHERE id = :id");
$updateRoom->execute([':id' => $roomId]);

echo json_encode(['message' => 'Room reservation approved and recorded.']);