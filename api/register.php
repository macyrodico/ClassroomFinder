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
$password = (string) ($_POST['password'] ?? '');
$passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
$dpaAccepted = isset($_POST['dpa_accepted']) && $_POST['dpa_accepted'] === '1';

// Replace '@pup.edu.ph' with your actual institutional domain
$allowedDomain = '@pup.edu.ph';

if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || substr($email, -strlen($allowedDomain)) !== $allowedDomain) {
    http_response_code(400);
    echo json_encode(['error' => "Please enter a valid institutional email ending in {$allowedDomain}."]);
    exit;
}

// 'admin' can NOT be self-registered. Admins are created in the database / promoted by another admin.
if (!in_array($role, ['student_leader', 'class_officer', 'faculty'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user role selected.']);
    exit;
}

if (strlen($password) < 8) {
    http_response_code(400);
    echo json_encode(['error' => 'Password must be at least 8 characters.']);
    exit;
}

if ($password !== $passwordConfirm) {
    http_response_code(400);
    echo json_encode(['error' => 'Passwords do not match.']);
    exit;
}

if (!$dpaAccepted) {
    http_response_code(400);
    echo json_encode(['error' => 'Data Privacy Act consent is required to register.']);
    exit;
}

// Check duplicate BEFORE saving any file
$dup = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$dup->execute([':email' => $email]);
if ($dup->fetch()) {
    http_response_code(409);
    echo json_encode(['error' => 'That institutional email is already registered.']);
    exit;
}

$idPhotoPath = null;
$savedFile = null;

// Student leaders and class officers are students, so a photo ID is required
if (in_array($role, ['student_leader', 'class_officer'], true)) {
    if (!isset($_FILES['id_photo']) || $_FILES['id_photo']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['error' => 'A photo ID upload (JPG/PNG, max 3 MB) is required for students.']);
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
        echo json_encode(['error' => 'Only JPG and PNG images are allowed for photo IDs.']);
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
    $savedFile = $destination;
}

// Faculty accounts unlock CSV seeding, so they wait for admin approval. Students are active immediately.
$isActive = $role === 'faculty' ? 0 : 1;

try {
    $stmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, password_hash, role, id_photo_path, dpa_accepted, is_active)
         VALUES (:full_name, :email, :password_hash, :role, :id_photo_path, 1, :is_active)'
    );
    $stmt->execute([
        ':full_name' => $fullName,
        ':email' => $email,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => $role,
        ':id_photo_path' => $idPhotoPath,
        ':is_active' => $isActive,
    ]);

    echo json_encode([
        'message' => $isActive
            ? 'Registration successful. You can now log in.'
            : 'Registration received. A faculty account must be approved by the admin before you can log in.',
    ]);
} catch (PDOException $e) {
    if ($savedFile && file_exists($savedFile)) { unlink($savedFile); } // no orphan uploads
    if ($e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['error' => 'That institutional email is already registered.']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Could not save user record.']);
    }
}
