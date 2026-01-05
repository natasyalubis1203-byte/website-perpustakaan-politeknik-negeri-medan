<?php
header('Content-Type: application/json');
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'perpustakaan_pnm';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan']);
    exit;
}

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    exit;
}

$mysqli->set_charset('utf8mb4');

$requestId = isset($_POST['request_id']) ? (int) $_POST['request_id'] : 0;
$action = isset($_POST['action']) ? trim($_POST['action']) : '';

if ($requestId <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
    $mysqli->close();
    exit;
}

// Cek apakah request ada
$checkStmt = $mysqli->prepare('SELECT id, status FROM loan_requests WHERE id = ?');
$checkStmt->bind_param('i', $requestId);
$checkStmt->execute();
$result = $checkStmt->get_result();
$request = $result->fetch_assoc();
$checkStmt->close();

if (!$request) {
    echo json_encode(['success' => false, 'message' => 'Data peminjaman tidak ditemukan']);
    $mysqli->close();
    exit;
}

// Handle different actions
if ($action === 'kembalikan') {
    // Update status menjadi dikembalikan
    $stmt = $mysqli->prepare('UPDATE loan_requests SET status = "dikembalikan", updated_at = NOW() WHERE id = ?');
    $stmt->bind_param('i', $requestId);
    
    if ($stmt->execute()) {
        // Update stok buku (tambah 1)
        $bookStmt = $mysqli->prepare('UPDATE books b 
            INNER JOIN loan_requests lr ON b.id = lr.book_id 
            SET b.stok = b.stok + 1 
            WHERE lr.id = ?');
        $bookStmt->bind_param('i', $requestId);
        $bookStmt->execute();
        $bookStmt->close();
        
        echo json_encode(['success' => true, 'message' => 'Buku berhasil dikembalikan. Stok buku telah diperbarui.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui status: ' . $stmt->error]);
    }
    $stmt->close();
    
} elseif ($action === 'hitung_ulang_denda') {
    // Hitung ulang denda berdasarkan tanggal sekarang
    $stmt = $mysqli->prepare('SELECT created_at FROM loan_requests WHERE id = ?');
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    if ($data) {
        $tanggalPinjam = new DateTime($data['created_at']);
        $tanggalJatuhTempo = clone $tanggalPinjam;
        $tanggalJatuhTempo->modify('+14 days');
        $sekarang = new DateTime();
        
        $denda = 0;
        if ($sekarang > $tanggalJatuhTempo) {
            $hariTerlambat = $sekarang->diff($tanggalJatuhTempo)->days;
            if ($hariTerlambat > 30) {
                $hariTerlambat = 30;
            }
            $denda = $hariTerlambat * 5000;
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Denda berhasil dihitung ulang.',
            'denda' => $denda,
            'hari_terlambat' => $denda > 0 ? ceil($denda / 5000) : 0
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Data tidak ditemukan']);
    }
    
} elseif ($action === 'update_status') {
    // Update status manual
    $newStatus = isset($_POST['status']) ? trim($_POST['status']) : '';
    
    if (!in_array($newStatus, ['disetujui', 'dikembalikan'], true)) {
        echo json_encode(['success' => false, 'message' => 'Status tidak valid']);
        $mysqli->close();
        exit;
    }
    
    $stmt = $mysqli->prepare('UPDATE loan_requests SET status = ?, updated_at = NOW() WHERE id = ?');
    $stmt->bind_param('si', $newStatus, $requestId);
    
    if ($stmt->execute()) {
        // Jika dikembalikan, update stok
        if ($newStatus === 'dikembalikan' && $request['status'] !== 'dikembalikan') {
            $bookStmt = $mysqli->prepare('UPDATE books b 
                INNER JOIN loan_requests lr ON b.id = lr.book_id 
                SET b.stok = b.stok + 1 
                WHERE lr.id = ?');
            $bookStmt->bind_param('i', $requestId);
            $bookStmt->execute();
            $bookStmt->close();
        }
        // Jika status diubah dari dikembalikan ke disetujui, kurangi stok
        if ($newStatus === 'disetujui' && $request['status'] === 'dikembalikan') {
            $bookStmt = $mysqli->prepare('UPDATE books b 
                INNER JOIN loan_requests lr ON b.id = lr.book_id 
                SET b.stok = b.stok - 1 
                WHERE lr.id = ? AND b.stok > 0');
            $bookStmt->bind_param('i', $requestId);
            $bookStmt->execute();
            $bookStmt->close();
        }
        
        echo json_encode(['success' => true, 'message' => 'Status berhasil diperbarui.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui status: ' . $stmt->error]);
    }
    $stmt->close();
    
} else {
    echo json_encode(['success' => false, 'message' => 'Aksi tidak valid']);
}

$mysqli->close();
?>

