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

if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    $mysqli->close();
    exit;
}

// Cek apakah user dengan ID tersebut ada dan adalah user biasa (bukan admin)
$checkStmt = $mysqli->prepare('SELECT id FROM users WHERE id = ? AND role = "user"');
$checkStmt->bind_param('i', $id);
$checkStmt->execute();
$result = $checkStmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Anggota tidak ditemukan']);
    $checkStmt->close();
    $mysqli->close();
    exit;
}

$checkStmt->close();

// Hapus user
$stmt = $mysqli->prepare('DELETE FROM users WHERE id = ? AND role = "user"');

if ($stmt) {
    $stmt->bind_param('i', $id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Anggota berhasil dihapus']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menghapus: ' . $stmt->error]);
    }
    
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menyiapkan query']);
}

$mysqli->close();
?>

