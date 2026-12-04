<?php
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Please upload a valid CSV file.']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    http_response_code(400);
    echo json_encode(['error' => 'Only .csv files are accepted.']);
    exit;
}

$handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
if ($handle === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Unable to read uploaded CSV file.']);
    exit;
}

$header = fgetcsv($handle);
if (!$header || count($header) < 6) {
    fclose($handle);
    http_response_code(400);
    echo json_encode(['error' => 'CSV must have columns: room_code,schedule_date,start_time,end_time,title,status']);
    exit;
}

$inserted = 0;
$errors = [];
$rowNum = 1;

$roomStmt = $pdo->prepare('SELECT id FROM rooms WHERE room_code = :code');
$insertStmt = $pdo->prepare(
    "INSERT INTO schedules (room_id, schedule_date, start_time, end_time, title, source_type, status)
     VALUES (:room_id, :schedule_date, :start_time, :end_time, :title, 'csv_seed', :status)"
);
$statusStmt = $pdo->prepare('UPDATE rooms SET status = :status WHERE id = :id');

$pdo->beginTransaction();

try {
    while (($row = fgetcsv($handle)) !== false) {
        $rowNum++;
        if (count($row) < 6) {
            $errors[] = "Row {$rowNum}: Incomplete columns.";
            continue;
        }

        [$roomCode, $date, $startTime, $endTime, $title, $status] = array_map('trim', $row);

        $roomStmt->execute([':code' => $roomCode]);
        $room = $roomStmt->fetch();

        if (!$room) {
            $errors[] = "Row {$rowNum}: Room '{$roomCode}' not found.";
            continue;
        }

        if ($startTime >= $endTime) {
            $errors[] = "Row {$rowNum}: Start time must be earlier than end time.";
            continue;
        }

        $validStatuses = ['Scheduled', 'Reserved', 'Checked-In'];
        $cleanStatus = in_array($status, $validStatuses, true) ? $status : 'Scheduled';

        $insertStmt->execute([
            ':room_id' => $room['id'],
            ':schedule_date' => $date,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
            ':title' => $title,
            ':status' => $cleanStatus,
        ]);

        $statusStmt->execute([
            ':status' => $cleanStatus,
            ':id' => $room['id'],
        ]);

        $inserted++;
    }

    fclose($handle);
    $pdo->commit();

    echo json_encode([
        'message' => "CSV seeding complete. {$inserted} schedule(s) imported.",
        'warnings' => $errors,
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'CSV import failed: ' . $e->getMessage()]);
}