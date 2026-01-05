<?php
header('Content-Type: application/json');
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'perpustakaan_pnm';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

$mysqli->set_charset('utf8mb4');

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
$username = isset($_POST['username']) ? trim($_POST['username']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

if ($id <= 0 || empty($nama) || empty($username)) {
    echo json_encode(['success' => false, 'message' => 'Data tidak lengkap']);
    $mysqli->close();
    exit;
}

// Cek apakah user dengan ID tersebut ada
$checkStmt = $mysqli->prepare('SELECT id, username FROM users WHERE id = ? AND role = "user"');
$checkStmt->bind_param('i', $id);
$checkStmt->execute();
$result = $checkStmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Anggota tidak ditemukan']);
    $checkStmt->close();
    $mysqli->close();
    exit;
}

$currentUser = $result->fetch_assoc();
$checkStmt->close();

// Cek apakah username sudah digunakan oleh user lain
if ($username !== $currentUser['username']) {
    $checkUsernameStmt = $mysqli->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
    $checkUsernameStmt->bind_param('si', $username, $id);
    $checkUsernameStmt->execute();
    $usernameResult = $checkUsernameStmt->get_result();
    
    if ($usernameResult->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Username sudah digunakan']);
        $checkUsernameStmt->close();
        $mysqli->close();
        exit;
    }
    $checkUsernameStmt->close();
}

// Update data
if (!empty($password)) {
    // Update dengan password baru
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $mysqli->prepare('UPDATE users SET nama = ?, username = ?, password = ? WHERE id = ? AND role = "user"');
    $stmt->bind_param('sssi', $nama, $username, $hashedPassword, $id);
} else {
    // Update tanpa mengubah password
    $stmt = $mysqli->prepare('UPDATE users SET nama = ?, username = ? WHERE id = ? AND role = "user"');
    $stmt->bind_param('ssi', $nama, $username, $id);
}

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Anggota berhasil diperbarui']);
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal memperbarui: ' . $stmt->error]);
}

$stmt->close();
$mysqli->close();
?>

