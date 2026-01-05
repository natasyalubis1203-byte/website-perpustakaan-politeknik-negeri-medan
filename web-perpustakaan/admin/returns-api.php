<?php
header('Content-Type: application/json');
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'perpustakaan_pnm';

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'returns' => []]);
    exit;
}

$mysqli->set_charset('utf8mb4');

// Ambil data peminjaman yang sudah disetujui (bisa dikembalikan) dan yang sudah dikembalikan
$sql = "SELECT 
    lr.id,
    lr.book_id,
    lr.login_number,
    lr.status,
    lr.created_at,
    lr.updated_at,
    b.judul,
    b.penulis,
    COALESCE(u.nama, lr_req.nama, CONCAT('Anggota #', lr.login_number)) as nama_anggota
FROM loan_requests lr
JOIN books b ON b.id = lr.book_id
LEFT JOIN users u ON u.username = lr.login_number
LEFT JOIN login_requests lr_req ON lr_req.login_number = lr.login_number
WHERE lr.status IN ('disetujui', 'dikembalikan')
ORDER BY 
    CASE lr.status 
        WHEN 'disetujui' THEN 1 
        WHEN 'dikembalikan' THEN 2 
    END,
    lr.created_at DESC";

$returns = [];
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Hitung tanggal jatuh tempo (asumsi 14 hari dari tanggal pinjam)
        $tanggalPinjam = new DateTime($row['created_at']);
        $tanggalJatuhTempo = clone $tanggalPinjam;
        $tanggalJatuhTempo->modify('+14 days');
        
        // Hitung tanggal kembali (jika sudah dikembalikan)
        $tanggalKembali = null;
        if ($row['status'] === 'dikembalikan' && $row['updated_at']) {
            $tanggalKembali = new DateTime($row['updated_at']);
        }
        
        // Hitung denda (Rp 5.000 per hari keterlambatan, maksimal 30 hari)
        $denda = 0;
        if ($tanggalKembali) {
            $selisihHari = $tanggalKembali->diff($tanggalJatuhTempo)->days;
            if ($tanggalKembali > $tanggalJatuhTempo) {
                // Terlambat
                $hariTerlambat = $selisihHari;
                if ($hariTerlambat > 30) {
                    $hariTerlambat = 30; // Maksimal 30 hari
                }
                $denda = $hariTerlambat * 5000; // Rp 5.000 per hari
            }
        } else {
            // Belum dikembalikan, hitung denda potensial
            $sekarang = new DateTime();
            if ($sekarang > $tanggalJatuhTempo) {
                $hariTerlambat = $sekarang->diff($tanggalJatuhTempo)->days;
                if ($hariTerlambat > 30) {
                    $hariTerlambat = 30;
                }
                $denda = $hariTerlambat * 5000;
            }
        }
        
        $returns[] = [
            'id' => $row['id'],
            'book_id' => $row['book_id'],
            'judul' => $row['judul'],
            'penulis' => $row['penulis'],
            'login_number' => $row['login_number'],
            'nama_anggota' => $row['nama_anggota'] ? $row['nama_anggota'] : 'Anggota #' . $row['login_number'],
            'status' => $row['status'],
            'tanggal_pinjam' => $row['created_at'],
            'tanggal_jatuh_tempo' => $tanggalJatuhTempo->format('Y-m-d'),
            'tanggal_kembali' => $tanggalKembali ? $tanggalKembali->format('Y-m-d') : null,
            'denda' => $denda,
            'hari_terlambat' => $denda > 0 ? ceil($denda / 5000) : 0
        ];
    }
    $result->free();
}

$mysqli->close();

echo json_encode(['success' => true, 'returns' => $returns]);
?>

