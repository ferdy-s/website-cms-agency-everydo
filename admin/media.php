<?php
// admin/media.php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

// Normalisasi koneksi
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    if (isset($conn) && $conn instanceof mysqli) {
        $koneksi = $conn;
    } else {
        die('Koneksi database tidak tersedia.');
    }
}

// Proteksi admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$adminName = $_SESSION['name'] ?? 'Admin';

// ---------- CSRF ----------
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$CSRF = $_SESSION['csrf'];

// ---------- Utils ----------
function esc($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function ensure_dir($path)
{
    if (!is_dir($path)) {
        @mkdir($path, 0775, true);
    }
    return is_dir($path);
}
function allowed_mime($m)
{
    return in_array($m, ['image/jpeg', 'image/png', 'image/webp'], true);
}
function filename_sanitize($name)
{
    $name = preg_replace('/[^\w\.\-]+/u', '-', $name);
    $name = trim($name, '-.');
    return $name ?: ('img-' . bin2hex(random_bytes(4)) . '.jpg');
}
function unique_name_in($dir, $base)
{
    $p = pathinfo($base);
    $stem = $p['filename'];
    $ext = isset($p['extension']) ? '.' . $p['extension'] : '';
    $try = $stem . $ext;
    $i = 1;
    while (file_exists($dir . '/' . $try)) {
        $try = $stem . '-' . $i . $ext;
        $i++;
    }
    return $try;
}
function get_image_wh($file)
{
    $info = @getimagesize($file);
    return $info ? [$info[0] ?? null, $info[1] ?? null] : [null, null];
}
function can_webp()
{
    if (!function_exists('imagewebp')) return false;
    // basic check for GD
    return function_exists('gd_info');
}
function create_webp($src, $dst, $mime)
{
    if (!can_webp()) return [false, 'GD WebP tidak tersedia'];
    switch ($mime) {
        case 'image/jpeg':
            $im = @imagecreatefromjpeg($src);
            break;
        case 'image/png':
            $im = @imagecreatefrompng($src);
            imagepalettetotruecolor($im);
            imagealphablending($im, true);
            imagesavealpha($im, true);
            break;
        case 'image/webp': // jika sudah webp, cukup copy
            return [copy($src, $dst), null];
        default:
            return [false, 'MIME tidak didukung untuk WebP'];
    }
    if (!$im) return [false, 'Gagal membuka gambar sumber'];
    $ok = @imagewebp($im, $dst, 82);
    imagedestroy($im);
    return [$ok, $ok ? null : 'Gagal menyimpan WebP'];
}
function write_log(mysqli $db, $aksi)
{
    $res = $db->query("SHOW TABLES LIKE 'log_aktivitas'");
    if ($res && $res->num_rows > 0) {
        $stmt = $db->prepare("INSERT INTO log_aktivitas (aksi, created_at) VALUES (?, NOW())");
        if ($stmt) {
            $stmt->bind_param('s', $aksi);
            $stmt->execute();
            $stmt->close();
        }
    }
}

// ---------- Actions ----------
$errors = [];
$flash = null;
$warn = null;

// UPLOAD
if (($_POST['act'] ?? '') === 'upload') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman.';
    } else {
        if (!isset($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Pilih berkas gambar yang valid.';
        } else {
            $f = $_FILES['file'];
            $mime = mime_content_type($f['tmp_name']) ?: $f['type'];
            if (!allowed_mime($mime)) {
                $errors[] = 'Format tidak didukung. Gunakan JPEG/PNG/WEBP.';
            } else {
                // siapkan folder: uploads/original/YYYY/MM dan uploads/webp/YYYY/MM
                $y = date('Y');
                $m = date('m');
                $baseOriginal = __DIR__ . '/../uploads/original/' . $y . '/' . $m;
                $baseWebp     = __DIR__ . '/../uploads/webp/' . $y . '/' . $m;
                if (!ensure_dir($baseOriginal) || !ensure_dir($baseWebp)) {
                    $errors[] = 'Tidak bisa membuat folder upload.';
                } else {
                    $safe = filename_sanitize($f['name'] ?: ('img-' . bin2hex(random_bytes(4)) . '.jpg'));
                    $safe = unique_name_in($baseOriginal, $safe);
                    $destOriginal = $baseOriginal . '/' . $safe;

                    if (!@move_uploaded_file($f['tmp_name'], $destOriginal)) {
                        $errors[] = 'Gagal menyimpan file ke server.';
                    } else {
                        // Ambil dimensi
                        [$w, $h] = get_image_wh($destOriginal);
                        // Generate WebP
                        $webpRel = null;
                        $webpFile = pathinfo($safe, PATHINFO_FILENAME) . '.webp';
                        $destWebp = $baseWebp . '/' . $webpFile;

                        [$ok, $err] = create_webp($destOriginal, $destWebp, $mime);
                        if ($ok) {
                            $webpRel = 'uploads/webp/' . $y . '/' . $m . '/' . $webpFile;
                        } else {
                            $warn = 'Tidak dapat membuat WebP: ' . $err;
                        }

                        // Simpan DB
                        $origRel = 'uploads/original/' . $y . '/' . $m . '/' . $safe;
                        $alt = trim($_POST['alt_text'] ?? '');
                        $stmt = $koneksi->prepare("INSERT INTO media (original_path, webp_path, mime, width, height, alt_text, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                        if ($stmt) {
                            $stmt->bind_param('sssiss', $origRel, $webpRel, $mime, $w, $h, $alt);
                            if ($stmt->execute()) {
                                $flash = 'Media berhasil diunggah.';
                                write_log($koneksi, "Upload media: " . $origRel);
                            } else {
                                $errors[] = 'Gagal menyimpan data media ke database.';
                            }
                            $stmt->close();
                        } else {
                            $errors[] = 'Gagal menyiapkan query insert media.';
                        }
                    }
                }
            }
        }
    }
}

// UPDATE ALT
if (($_POST['act'] ?? '') === 'update') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $alt = trim($_POST['alt_text'] ?? '');
        if ($id <= 0) {
            $errors[] = 'ID tidak valid.';
        } else {
            $stmt = $koneksi->prepare("UPDATE media SET alt_text=? WHERE id=?");
            if ($stmt) {
                $stmt->bind_param('si', $alt, $id);
                $stmt->execute();
                $stmt->close();
                $flash = 'Alt text diperbarui.';
                write_log($koneksi, "Ubah alt media #$id");
            } else {
                $errors[] = 'Gagal menyiapkan query update.';
            }
        }
    }
}

// RE-GENERATE WEBP
if (($_POST['act'] ?? '') === 'regen') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $errors[] = 'ID tidak valid.';
        } else {
            $rs = $koneksi->prepare("SELECT original_path, mime FROM media WHERE id=? LIMIT 1");
            $rs->bind_param('i', $id);
            $rs->execute();
            $row = $rs->get_result()->fetch_assoc();
            $rs->close();
            if (!$row) {
                $errors[] = 'Media tidak ditemukan.';
            } else {
                $mime = $row['mime'];
                $origRel = $row['original_path'];
                $origAbs = realpath(__DIR__ . '/../' . $origRel);
                if (!$origAbs || !file_exists($origAbs)) {
                    $errors[] = 'File original tidak ditemukan di server.';
                } else {
                    // siapkan folder webp berdasarkan path original
                    // expected original: uploads/original/YYYY/MM/filename.ext
                    $parts = explode('/', $origRel);
                    $year = $parts[2] ?? date('Y');
                    $mon  = $parts[3] ?? date('m');
                    $baseWebp = __DIR__ . '/../uploads/webp/' . $year . '/' . $mon;
                    ensure_dir($baseWebp);
                    $webpName = pathinfo($origAbs, PATHINFO_FILENAME) . '.webp';
                    $destWebp = $baseWebp . '/' . $webpName;

                    [$ok, $err] = create_webp($origAbs, $destWebp, $mime);
                    if ($ok) {
                        $webpRel = 'uploads/webp/' . $year . '/' . $mon . '/' . $webpName;
                        $up = $koneksi->prepare("UPDATE media SET webp_path=? WHERE id=?");
                        $up->bind_param('si', $webpRel, $id);
                        $up->execute();
                        $up->close();
                        $flash = 'WebP berhasil dibuat ulang.';
                        write_log($koneksi, "Regen WebP media #$id");
                    } else {
                        $errors[] = 'Gagal membuat WebP: ' . $err;
                    }
                }
            }
        }
    }
}

// DELETE
if (($_POST['act'] ?? '') === 'delete') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $errors[] = 'ID tidak valid.';
        } else {
            // cek referensi
            $ref = $koneksi->prepare("SELECT 
                    SUM(CASE WHEN cover_media_id=? THEN 1 ELSE 0 END) AS used_cover,
                    SUM(CASE WHEN og_image_media_id=? THEN 1 ELSE 0 END) AS used_og
                FROM posts LIMIT 1");
            $ref->bind_param('ii', $id, $id);
            $ref->execute();
            $refc = $ref->get_result()->fetch_assoc();
            $ref->close();
            $used = (int)($refc['used_cover'] ?? 0) + (int)($refc['used_og'] ?? 0);
            if ($used > 0) {
                $errors[] = "Tidak dapat menghapus: media dipakai oleh {$used} referensi post.";
            } else {
                // ambil path untuk hapus file
                $rs = $koneksi->prepare("SELECT original_path, webp_path FROM media WHERE id=?");
                $rs->bind_param('i', $id);
                $rs->execute();
                $row = $rs->get_result()->fetch_assoc();
                $rs->close();

                $stmt = $koneksi->prepare("DELETE FROM media WHERE id=?");
                if ($stmt) {
                    $stmt->bind_param('i', $id);
                    if ($stmt->execute()) {
                        // hapus file fisik (optional, aman if missing)
                        if (!empty($row['original_path'])) {
                            @unlink(__DIR__ . '/../' . $row['original_path']);
                        }
                        if (!empty($row['webp_path'])) {
                            @unlink(__DIR__ . '/../' . $row['webp_path']);
                        }
                        $flash = 'Media dihapus.';
                        write_log($koneksi, "Hapus media #$id");
                    } else {
                        $errors[] = 'Gagal menghapus media dari database.';
                    }
                    $stmt->close();
                } else {
                    $errors[] = 'Gagal menyiapkan query delete.';
                }
            }
        }
    }
}

// ---------- Query List (search + pagination + sort) ----------
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

$where = '';
$params = [];
$types = '';
if ($q !== '') {
    $where = "WHERE original_path LIKE CONCAT('%', ?, '%') 
              OR COALESCE(webp_path,'') LIKE CONCAT('%', ?, '%')
              OR COALESCE(alt_text,'') LIKE CONCAT('%', ?, '%')
              OR mime LIKE CONCAT('%', ?, '%')";
    $params = [$q, $q, $q, $q];
    $types = 'ssss';
}

// total
if ($where) {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM media {$where}");
    $stmt->bind_param($types, ...$params);
} else {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM media");
}
$stmt->execute();
$total = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
$stmt->close();

$pages = max(1, (int)ceil($total / $perPage));

// data
$order = "ORDER BY created_at DESC";
if ($where) {
    $stmt = $koneksi->prepare("SELECT id,original_path,webp_path,mime,width,height,alt_text,created_at 
                             FROM media {$where} {$order} LIMIT ? OFFSET ?");
    $types2 = $types . 'ii';
    $params2 = $params;
    $params2[] = $perPage;
    $params2[] = $offset;
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt = $koneksi->prepare("SELECT id,original_path,webp_path,mime,width,height,alt_text,created_at 
                             FROM media {$order} LIMIT ? OFFSET ?");
    $stmt->bind_param('ii', $perPage, $offset);
}
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Media | Everydo CMS</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="./style.css">
    <style>
        .grid2 {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 18px
        }

        @media(max-width:1100px) {
            .grid2 {
                grid-template-columns: 1fr
            }
        }

        .media-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(3, minmax(0, 1fr))
        }

        @media(max-width:1200px) {
            .media-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr))
            }
        }

        @media(max-width:640px) {
            .media-grid {
                grid-template-columns: 1fr
            }
        }

        .media-card {
            background: var(--elev);
            border: 1px solid var(--hair);
            border-radius: 16px;
            box-shadow: var(--shadow);
            overflow: hidden;
            display: flex;
            flex-direction: column
        }

        .media-thumb {
            aspect-ratio: 16/9;
            display: block;
            background: #f3f5f9;
            object-fit: cover;
            width: 100%
        }

        .media-body {
            padding: 12px 14px;
            display: grid;
            gap: 8px
        }

        .pill {
            display: inline-block;
            padding: .3rem .6rem;
            border-radius: 999px;
            border: 1px solid var(--outline);
            background: #fff;
            font-size: 12px
        }

        .muted {
            color: var(--muted)
        }

        .row-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap
        }

        .alert {
            padding: 12px 14px;
            border: 1px solid var(--hair);
            border-radius: 12px;
            background: #fff;
            margin-bottom: 14px
        }

        .alert.ok {
            border-color: var(--gold-2);
            box-shadow: inset 0 0 0 1px rgba(230, 195, 107, .28)
        }

        .pagination {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap
        }

        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid var(--hair);
            border-radius: 10px;
            background: #fff
        }

        .pagination .active {
            border-color: var(--gold-2);
            box-shadow: inset 0 0 0 1px rgba(230, 195, 107, .35)
        }

        .table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: var(--elev);
            border: 1px solid var(--hair);
            border-radius: 16px;
            box-shadow: var(--shadow);
            overflow: hidden
        }

        .table th,
        .table td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--hair);
            text-align: left
        }

        .table th {
            background: linear-gradient(180deg, #fff, #fbfbfd);
            font-weight: 800;
            font-size: 13px
        }

        .thumb-mini {
            width: 84px;
            height: 56px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--hair);
            background: #f3f5f9
        }

        .flex {
            display: flex;
            gap: 10px;
            align-items: center
        }
    </style>
</head>

<body>
    <div class="app-shell">
        <?php
        // di atas file (sudah ada session), siapkan nama & inisial
        $adminName  = $_SESSION['name'] ?? 'Admin';
        $adminRole  = $_SESSION['role'] ?? 'admin';
        $adminAvatar = $_SESSION['avatar'] ?? null; // opsional: set saat login kalau ada
        $parts = preg_split('/\s+/', trim($adminName));
        $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? '', 0, 1));
        ?>
        <style>
            /* Sidebar jadi kolom fleksibel agar footer nempel bawah */
            .app-sidebar {
                display: flex;
                flex-direction: column;
            }

            .nav-block {
                flex: 1 1 auto;
            }

            .sidebar-footer {
                margin-top: auto;
            }

            /* Profile card */
            .profile-card {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 12px;
                margin: 12px 0 14px;
                border-radius: 14px;
                background: linear-gradient(180deg, #fff 0%, #fbfbfd 100%) padding-box,
                    linear-gradient(135deg, rgba(237, 208, 122, .22), rgba(237, 208, 122, .10)) border-box;
                border: 1px solid transparent;
                box-shadow: var(--shadow);
            }

            .profile-avatar {
                width: 46px;
                height: 46px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                background: linear-gradient(135deg, var(--gold-2), var(--gold-3));
                color: #10131a;
                font-weight: 600;
                font-size: 14px;
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, .6), 0 6px 16px rgba(185, 146, 59, .20);
                overflow: hidden;
            }

            .profile-avatar img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                display: block;
            }

            .profile-meta {
                display: grid;
                gap: 2px;
            }

            .profile-name {
                font-weight: 600;
                color: #141a24;
                line-height: 1.1;
            }

            .profile-role {
                font-size: 12.5px;
                color: var(--muted);
            }

            /* Saat sidebar compact, tampilkan avatar saja */
            @media (max-width:1124px) {
                .profile-card {
                    justify-content: center;
                }

                .profile-meta {
                    display: none;
                }

                .sidebar-footer .btn span {
                    display: none;
                }
            }
        </style>
        <!-- Sidebar -->
        <aside class="app-sidebar">
            <div class="brand-mini mb-4" aria-label="Everydo CMS" title="Everydo CMS">
                <svg class="cms-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <rect x="3" y="3" width="8" height="8" rx="2" fill="#10131a" />
                    <rect x="13" y="3" width="8" height="5" rx="2" fill="#10131a" opacity=".9" />
                    <rect x="13" y="10" width="8" height="5" rx="2" fill="#10131a" opacity=".9" />
                    <rect x="3" y="13" width="8" height="8" rx="2" fill="#10131a" opacity=".95" />
                    <rect x="13" y="17" width="8" height="4" rx="2" fill="#10131a" opacity=".95" />
                </svg>
                <b style="font-weight: 600; margin-left: 10px; font-size: 18px;">EVERYDO CMS</b>
            </div>

            <div class="nav-block">
                <a class="nav-item " href="index.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
                <a class="nav-item" href="posts.php"><i class="fa-solid fa-pen"></i><span>Kelola Artikel</span></a>
                <a class="nav-item" href="users.php"><i class="fa-solid fa-users"></i><span>Manajemen User</span></a>
                <a class="nav-item" href="seo.php"><i class="fa-solid fa-chart-line"></i><span>Pengaturan SEO</span></a>
                <a class="nav-item active" href="media.php"><i class="fa-solid fa-image"></i><span>Media</span></a>
                <a class="nav-item " href="categories.php"><i class="fa-solid fa-folder-tree"></i><span>Kategori</span></a>
                <a class="nav-item" href="tags.php"><i class="fa-solid fa-tags"></i><span>Tag</span></a>
            </div>
            <!-- Profile Admin -->
            <div class="profile-card" title="<?= htmlspecialchars($adminName) ?>">
                <div class="profile-avatar">
                    <?php if (!empty($adminAvatar)): ?>
                        <img src="/<?= htmlspecialchars($adminAvatar) ?>" alt="<?= htmlspecialchars($adminName) ?>">
                    <?php else: ?>
                        <span><?= htmlspecialchars($initials) ?></span>
                    <?php endif; ?>
                </div>
                <div class="profile-meta">
                    <div class="profile-name"><?= htmlspecialchars($adminName) ?></div>
                    <div class="profile-role"><?= htmlspecialchars(ucfirst($adminRole)) ?></div>
                </div>
            </div>


            <!-- Footer: Logout selalu di bawah -->
            <div class="sidebar-footer">
                <a class="btn btn-primary w-100" href="logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i> <span>Logout</span>
                </a>
            </div>
        </aside>

        <!-- Content -->
        <main class="app-content">
            <!-- Topbar -->
            <div class="topbar">
                <h1 class="page-title">Media</h1>
                <div class="flex">
                    <span class="pill">Total: <b><?= number_format($total) ?></b></span>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="toolbar">
                <form class="search" method="get" action="">
                    <input type="search" class="form-control" name="q" value="<?= esc($q) ?>" placeholder="Cari path, alt, atau MIME…">
                    <button class="btn btn-outline-secondary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
                <div></div>
                <div class="toolbar__action">
                    <a class="btn btn-new" href="#upload" onclick="document.getElementById('file').click()"><i class="fa-solid fa-cloud-arrow-up"></i> Upload</a>
                </div>
            </div>

            <?php if ($flash): ?><div class="alert ok"><i class="fa-regular fa-circle-check"></i> <?= esc($flash) ?></div><?php endif; ?>
            <?php if ($warn): ?><div class="alert"><i class="fa-regular fa-circle-exclamation"></i> <?= esc($warn) ?></div><?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert">
                    <b>Terjadi kesalahan:</b>
                    <ul style="margin:6px 0 0 18px"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <div class="grid2">
                <!-- List (tabel) -->
                <section>
                    <?php if (empty($rows)): ?>
                        <div class="card empty-state">
                            <div class="empty-state__title">Belum ada media</div>
                            <div class="empty-state__desc">Unggah gambar di panel kanan.</div>
                        </div>
                    <?php else: ?>
                        <div class="table">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Preview</th>
                                        <th>Path</th>
                                        <th style="width:160px">MIME</th>
                                        <th style="width:120px">Size</th>
                                        <th style="width:180px">Created</th>
                                        <th style="width:260px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $r):
                                        $thumb = $r['webp_path'] ?: $r['original_path'];
                                        $size  = ($r['width'] && $r['height']) ? ($r['width'] . '×' . $r['height']) : '—';
                                    ?>
                                        <tr>
                                            <td>
                                                <?php if ($thumb): ?>
                                                    <img class="thumb-mini" src="/<?= esc($thumb) ?>" alt="<?= esc($r['alt_text'] ?: '') ?>">
                                                <?php else: ?>
                                                    <div class="thumb-mini"></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-weight:800"><?= esc(basename($r['original_path'])) ?></div>
                                                <div class="muted" style="font-size:12px">/<?= esc($r['original_path']) ?></div>
                                                <?php if ($r['webp_path']): ?>
                                                    <div class="muted" style="font-size:12px">/<?= esc($r['webp_path']) ?></div>
                                                <?php endif; ?>
                                                <div class="muted" style="font-size:12px">Alt: <?= $r['alt_text'] ? esc($r['alt_text']) : '<i>(kosong)</i>' ?></div>
                                            </td>
                                            <td><span class="pill"><?= esc($r['mime']) ?></span></td>
                                            <td><?= esc($size) ?></td>
                                            <td><?= esc($r['created_at']) ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <!-- Edit alt -->
                                                    <button class="btn btn-outline-secondary btn-sm" onclick="openAlt(<?= (int)$r['id'] ?>,'<?= esc($r['alt_text'] ?? '') ?>')">
                                                        <i class="fa-solid fa-pen-to-square"></i> Alt
                                                    </button>
                                                    <!-- Regenerate webp -->
                                                    <form method="post" onsubmit="return confirm('Buat ulang WebP untuk media ini?')">
                                                        <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                                                        <input type="hidden" name="act" value="regen">
                                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                        <button class="btn btn-outline-secondary btn-sm" type="submit">
                                                            <i class="fa-solid fa-wand-magic-sparkles"></i> WebP
                                                        </button>
                                                    </form>
                                                    <!-- Hapus -->
                                                    <form method="post" onsubmit="return confirm('Hapus media ini dari database dan file?')">
                                                        <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                                                        <input type="hidden" name="act" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                        <button class="btn btn-outline-secondary btn-sm" type="submit">
                                                            <i class="fa-solid fa-trash"></i> Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div class="pagination" style="margin-top:14px">
                            <?php
                            $base = '?' . http_build_query(array_filter(['q' => $q ?: null]));
                            for ($i = 1; $i <= $pages; $i++):
                                $link = $base . ($base === '?' ? '' : '&') . 'page=' . $i;
                                $active = $i === $page;
                            ?>
                                <?php if ($active): ?><span class="active"><b><?= $i ?></b></span>
                                <?php else: ?><a href="<?= esc($link) ?>"><?= $i ?></a><?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Panel Upload + Edit Alt -->
                <aside id="upload">
                    <div class="card" style="padding:16px">
                        <h3 style="margin:4px 0 10px 0">Upload Media</h3>
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="upload">

                            <div class="mb-2">
                                <label class="form-label">Berkas (JPEG/PNG/WEBP)</label>
                                <input id="file" type="file" class="form-control" name="file" accept="image/jpeg,image/png,image/webp" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Alt Text (opsional)</label>
                                <input type="text" class="form-control" name="alt_text" placeholder="Deskripsi gambar…">
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-cloud-arrow-up"></i> Upload</button>
                            </div>
                            <div class="muted" style="margin-top:8px;font-size:12px">
                                File akan disimpan ke <code>uploads/original/YYYY/MM</code> dan WebP ke <code>uploads/webp/YYYY/MM</code>.
                            </div>
                        </form>
                    </div>

                    <div class="card" style="padding:16px; margin-top:18px">
                        <h3 style="margin:4px 0 10px 0">Edit Alt Text</h3>
                        <form id="form-alt" method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="update">
                            <input type="hidden" name="id" id="alt-id" value="">
                            <div class="mb-2">
                                <label class="form-label">Alt Text</label>
                                <input type="text" class="form-control" name="alt_text" id="alt-text" placeholder="Deskripsi gambar…">
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Simpan</button>
                            </div>
                        </form>
                        <div class="muted" style="margin-top:8px;font-size:12px">Alt text membantu SEO & aksesibilitas.</div>
                    </div>
                </aside>
            </div>
        </main>
    </div>

    <script>
        function openAlt(id, alt) {
            document.getElementById('alt-id').value = id;
            document.getElementById('alt-text').value = alt || '';
            document.getElementById('form-alt').scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    </script>
</body>

</html>