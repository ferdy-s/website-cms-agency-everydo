<?php
// admin/posts_delete.php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

// normalisasi koneksi
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    if (isset($conn) && $conn instanceof mysqli) {
        $koneksi = $conn;
    } else {
        die('Koneksi database tidak tersedia.');
    }
}

// hanya admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// validasi
$csrf = $_POST['csrf'] ?? '';
if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
    die('CSRF tidak valid. Silakan kembali dan coba lagi.');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

// hapus post (post_tags akan ikut terhapus karena FK ON DELETE CASCADE)
$stmt = $koneksi->prepare("DELETE FROM posts WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$ok = $stmt->execute();
$stmt->close();

// tulis log kalau tabel ada
$koneksi->query("CREATE TABLE IF NOT EXISTS log_aktivitas(
    id INT AUTO_INCREMENT PRIMARY KEY,
    aksi VARCHAR(255) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

if ($ok) {
    $aksi = "Hapus artikel #{$id}";
    $log = $koneksi->prepare("INSERT INTO log_aktivitas (aksi) VALUES (?)");
    $log->bind_param("s", $aksi);
    $log->execute();
    $log->close();
}

// kembali ke dashboard (atau bisa ke posts.php)
header('Location: index.php');
exit;
