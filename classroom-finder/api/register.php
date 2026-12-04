<?php
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$fullName = trim($_POST['full_name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$role = $_POST['role'] ?? '';
$dpaAccepted = isset($_POST['dpa_accepted']) && $_POST['dpa_accepted'] === '1';

// Replace '@pup.edu.ph' with your actual institutional domain
$allowedDomain = '@pup.edu.ph';

if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, $allowedDomain)) {
    http_response_code(400);
    echo json_encode(['error' => "Please enter a valid institutional email ending in {$allowedDomain}."]);
    exit;
}

if (!in_array($role, ['student_leader', 'faculty', 'admin'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user role selected.']);
    exit;
}

if (!$dpaAccepted) {
    http_response_code(400);
    echo json_encode(['error' => 'Data Privacy Act consent is required to register.']);
    exit;
}

$idPhotoPath = null;

if ($role === 'student_leader') {
    if (!isset($_FILES['id_photo']) || $_FILES['id_photo']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['error' => 'Student Leader photo ID upload is required.']);
        exit;
    }

    $maxBytes = 3 * 1024 * 1024; // 3 MB
    if ($_FILES['id_photo']['size'] > $maxBytes) {
        http_response_code(400);
        echo json_encode(['error' => 'Photo ID must be 3 MB or smaller.']);
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES['id_photo']['tmp_name']);
    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    if (!isset($allowedMimes[$mime])) {
        http_response_code(400);
        echo json_encode(['error' => 'Only JPG and PNG images are allowed for Student Leader IDs.']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/ids/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $filename = 'id_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
    $destination = $uploadDir . $filename;

    if (!move_uploaded_file($_FILES['id_photo']['tmp_name'], $destination)) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save uploaded ID photo.']);
        exit;
    }

    $idPhotoPath = 'uploads/ids/' . $filename;
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, role, id_photo_path, dpa_accepted)
         VALUES (:full_name, :email, :role, :id_photo_path, :dpa_accepted)'
    );
    $stmt->execute([
        ':full_name' => $fullName,
        ':email' => $email,
        ':role' => $role,
        ':id_photo_path' => $idPhotoPath,
        ':dpa_accepted' => 1,
    ]);

    echo json_encode([
        'message' => 'Registration successful.',
        'user_id' => $pdo->lastInsertId(),
    ]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['error' => 'That institutional email is already registered.']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Could not save user record.']);
    }
}