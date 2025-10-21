<?php
// admin/users.php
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

$me_id    = (int)($_SESSION['id'] ?? 0);
$me_name  = $_SESSION['name'] ?? 'Admin';

// CSRF
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$CSRF = $_SESSION['csrf'];

// Utils
function esc($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function write_log(mysqli $db, $aksi)
{
    $res = $db->query("SHOW TABLES LIKE 'log_aktivitas'");
    if ($res && $res->num_rows > 0) {
        $stmt = $db->prepare("INSERT INTO log_aktivitas (aksi, created_at) VALUES (?, NOW())");
        if ($stmt) {
            $stmt->bind_param("s", $aksi);
            $stmt->execute();
            $stmt->close();
        }
    }
}

function count_admins(mysqli $db): int
{
    $q = $db->query("SELECT COUNT(*) c FROM users WHERE role='admin'");
    return (int)($q->fetch_assoc()['c'] ?? 0);
}

$errors = [];
$flash  = null;

// ====== CREATE ======
if (($_POST['act'] ?? '') === 'create') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role  = $_POST['role'] ?? 'author';
        $pass  = (string)($_POST['password'] ?? '');

        if ($name === '')  $errors[] = 'Nama wajib diisi.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
        if (!in_array($role, ['admin', 'editor', 'author'], true)) $errors[] = 'Role tidak valid.';
        if (strlen($pass) < 6) $errors[] = 'Password minimal 6 karakter.';

        // Cek unik email
        $stmt = $koneksi->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) $errors[] = 'Email sudah terdaftar.';
        $stmt->close();

        if (!$errors) {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $stmt = $koneksi->prepare("INSERT INTO users (name,email,password_hash,role,created_at) VALUES (?,?,?,?,NOW())");
            if ($stmt) {
                $stmt->bind_param("ssss", $name, $email, $hash, $role);
                if ($stmt->execute()) {
                    $flash = 'User berhasil ditambahkan.';
                    write_log($koneksi, "Tambah user: {$name} ({$role})");
                } else {
                    $errors[] = 'Gagal menambahkan user.';
                }
                $stmt->close();
            } else {
                $errors[] = 'Gagal menyiapkan query.';
            }
        }
    }
}

// ====== UPDATE (nama/email/role) ======
if (($_POST['act'] ?? '') === 'update') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role  = $_POST['role'] ?? 'author';

        if ($id <= 0) $errors[] = 'ID tidak valid.';
        if ($name === '')  $errors[] = 'Nama wajib diisi.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
        if (!in_array($role, ['admin', 'editor', 'author'], true)) $errors[] = 'Role tidak valid.';

        // Cek unik email (kecuali milik sendiri)
        $stmt = $koneksi->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
        $stmt->bind_param("si", $email, $id);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) $errors[] = 'Email sudah digunakan user lain.';
        $stmt->close();

        // Proteksi: jangan biarkan tidak ada admin tersisa
        if (!$errors) {
            // Cari role sekarang
            $curr = $koneksi->prepare("SELECT role FROM users WHERE id=?");
            $curr->bind_param("i", $id);
            $curr->execute();
            $currRole = $curr->get_result()->fetch_assoc()['role'] ?? null;
            $curr->close();

            if ($currRole === 'admin' && $role !== 'admin') {
                $admins = count_admins($koneksi);
                if ($admins <= 1) {
                    $errors[] = 'Tidak bisa menurunkan role: harus ada minimal satu admin.';
                }
            }
        }

        if (!$errors) {
            $stmt = $koneksi->prepare("UPDATE users SET name=?, email=?, role=? WHERE id=?");
            if ($stmt) {
                $stmt->bind_param("sssi", $name, $email, $role, $id);
                if ($stmt->execute()) {
                    $flash = 'User berhasil diperbarui.';
                    write_log($koneksi, "Ubah user #{$id}: {$name} ({$role})");
                    // Jika user yang diubah adalah diri sendiri dan role berubah, sinkronkan sesi
                    if ($id === $me_id) {
                        $_SESSION['name'] = $name;
                        $_SESSION['role'] = $role;
                    }
                } else {
                    $errors[] = 'Gagal memperbarui user.';
                }
                $stmt->close();
            } else {
                $errors[] = 'Gagal menyiapkan query.';
            }
        }
    }
}

// ====== RESET PASSWORD ======
if (($_POST['act'] ?? '') === 'reset_pass') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $id   = (int)($_POST['id'] ?? 0);
        $pass = (string)($_POST['password'] ?? '');

        if ($id <= 0) $errors[] = 'ID tidak valid.';
        if (strlen($pass) < 6) $errors[] = 'Password minimal 6 karakter.';

        if (!$errors) {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $stmt = $koneksi->prepare("UPDATE users SET password_hash=? WHERE id=?");
            if ($stmt) {
                $stmt->bind_param("si", $hash, $id);
                if ($stmt->execute()) {
                    $flash = 'Password berhasil direset.';
                    write_log($koneksi, "Reset password user #{$id}");
                    // Jika reset milik sendiri, tetap biarkan sesi berjalan
                } else {
                    $errors[] = 'Gagal mereset password.';
                }
                $stmt->close();
            } else {
                $errors[] = 'Gagal menyiapkan query.';
            }
        }
    }
}

// ====== DELETE ======
if (($_POST['act'] ?? '') === 'delete') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $errors[] = 'ID tidak valid.';
        } else {
            if ($id === $me_id) {
                $errors[] = 'Tidak bisa menghapus akun milik sendiri.';
            } else {
                // Cek role target
                $curr = $koneksi->prepare("SELECT role,name FROM users WHERE id=?");
                $curr->bind_param("i", $id);
                $curr->execute();
                $row = $curr->get_result()->fetch_assoc();
                $curr->close();

                if (!$row) {
                    $errors[] = 'User tidak ditemukan.';
                } else {
                    if ($row['role'] === 'admin') {
                        $admins = count_admins($koneksi);
                        if ($admins <= 1) {
                            $errors[] = 'Tidak bisa menghapus admin terakhir.';
                        }
                    }
                    if (!$errors) {
                        $stmt = $koneksi->prepare("DELETE FROM users WHERE id=?");
                        if ($stmt) {
                            $stmt->bind_param("i", $id);
                            if ($stmt->execute()) {
                                $flash = 'User berhasil dihapus.';
                                write_log($koneksi, "Hapus user #{$id}: {$row['name']}");
                            } else {
                                $errors[] = 'Gagal menghapus user.';
                            }
                            $stmt->close();
                        } else {
                            $errors[] = 'Gagal menyiapkan query.';
                        }
                    }
                }
            }
        }
    }
}

// ====== LIST (search + pagination) ======
$q = trim($_GET['q'] ?? '');
$where = '';
$params = [];
$types  = '';

if ($q !== '') {
    $where = "WHERE name LIKE CONCAT('%', ?, '%') OR email LIKE CONCAT('%', ?, '%') OR role = ?";
    $params = [$q, $q, $q];
    $types  = "sss";
}

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset  = ($page - 1) * $perPage;

// total
if ($where) {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM users {$where}");
    $stmt->bind_param($types, ...$params);
} else {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM users");
}
$stmt->execute();
$total = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
$stmt->close();

$pages = max(1, (int)ceil($total / $perPage));

// data
if ($where) {
    $stmt = $koneksi->prepare("SELECT id,name,email,role,created_at FROM users {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $types2  = $types . "ii";
    $params2 = $params;
    $params2[] = $perPage;
    $params2[] = $offset;
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt = $koneksi->prepare("SELECT id,name,email,role,created_at FROM users ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $perPage, $offset);
}
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Manajemen User | Everydo CMS</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="./style.css">
    <style>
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
            padding: 12px 14px;
            text-align: left;
            border-bottom: 1px solid var(--hair)
        }

        .table th {
            background: linear-gradient(180deg, #fff, #fbfbfd);
            font-weight: 800;
            font-size: 13px;
            color: #1d2430
        }

        .table tr:last-child td {
            border-bottom: 0
        }

        .row-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap
        }

        .pill {
            display: inline-block;
            padding: .3rem .6rem;
            border-radius: 999px;
            border: 1px solid var(--outline);
            background: #fff;
            font-size: 12px
        }

        .pill.admin {
            box-shadow: inset 0 0 0 1px rgba(230, 195, 107, .35);
            border-color: var(--gold-2)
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

        .alert {
            padding: 12px 14px;
            border: 1px solid var(--hair);
            border-radius: 12px;
            background: #fff
        }

        .alert.ok {
            border-color: var(--gold-2);
            box-shadow: inset 0 0 0 1px rgba(230, 195, 107, .28)
        }

        .flex {
            display: flex;
            gap: 12px;
            align-items: center
        }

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
                <a class="nav-item active" href="users.php"><i class="fa-solid fa-users"></i><span>Manajemen User</span></a>
                <a class="nav-item" href="seo.php"><i class="fa-solid fa-chart-line"></i><span>Pengaturan SEO</span></a>
                <a class="nav-item" href="media.php"><i class="fa-solid fa-image"></i><span>Media</span></a>
                <a class="nav-item" href="categories.php"><i class="fa-solid fa-folder-tree"></i><span>Kategori</span></a>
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
                <h1 class="page-title">Manajemen User</h1>
                <div class="flex">
                    <span class="pill">Total: <b><?= number_format($total) ?></b></span>
                    <a class="btn btn-primary" href="#form-create" onclick="document.getElementById('c-name').focus()"><i class="fa-solid fa-user-plus"></i> User Baru</a>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="toolbar">
                <form class="search" method="get" action="">
                    <input type="search" class="form-control" name="q" value="<?= esc($q) ?>" placeholder="Cari nama / email / role…">
                    <button class="btn btn-outline-secondary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
                <div></div>
                <div class="toolbar__action">
                    <a class="btn btn-new" href="#form-create" onclick="document.getElementById('c-name').focus()"><i class="fa-solid fa-plus"></i> Tambah</a>
                </div>
            </div>

            <?php if ($flash): ?>
                <div class="alert ok" style="margin-bottom:14px"><i class="fa-regular fa-circle-check"></i> <?= esc($flash) ?></div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert" style="margin-bottom:14px">
                    <b>Terjadi kesalahan:</b>
                    <ul style="margin:6px 0 0 18px">
                        <?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="grid2">
                <!-- List Users -->
                <section>
                    <?php if (empty($rows)): ?>
                        <div class="card empty-state">
                            <div class="empty-state__title">Belum ada user</div>
                            <div class="empty-state__desc">Tambahkan user baru di panel kanan.</div>
                        </div>
                    <?php else: ?>
                        <div class="table">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th style="width:70px">ID</th>
                                        <th>Nama</th>
                                        <th>Email</th>
                                        <th style="width:130px">Role</th>
                                        <th style="width:180px">Dibuat</th>
                                        <th style="width:320px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $u): ?>
                                        <tr>
                                            <td>#<?= (int)$u['id'] ?></td>
                                            <td><?= esc($u['name']) ?></td>
                                            <td><a href="mailto:<?= esc($u['email']) ?>"><?= esc($u['email']) ?></a></td>
                                            <td>
                                                <span class="pill <?= $u['role'] === 'admin' ? 'admin' : '' ?>">
                                                    <i class="fa-solid fa-user-shield"></i> <?= esc(ucfirst($u['role'])) ?>
                                                </span>
                                            </td>
                                            <td><?= esc($u['created_at']) ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <!-- Edit -->
                                                    <button class="btn btn-outline-secondary btn-sm"
                                                        onclick="openEdit(<?= (int)$u['id'] ?>,'<?= esc($u['name']) ?>','<?= esc($u['email']) ?>','<?= esc($u['role']) ?>')">
                                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                                    </button>

                                                    <!-- Reset Password -->
                                                    <button class="btn btn-outline-secondary btn-sm"
                                                        onclick="openReset(<?= (int)$u['id'] ?>,'<?= esc($u['name']) ?>')">
                                                        <i class="fa-solid fa-key"></i> Reset Password
                                                    </button>

                                                    <!-- Hapus -->
                                                    <form method="post" onsubmit="return confirm('Hapus user ini?');" style="display:inline">
                                                        <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                                                        <input type="hidden" name="act" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                        <button class="btn btn-outline-secondary btn-sm" type="submit" <?= ($u['id'] === $me_id) ? 'disabled title="Tidak bisa menghapus akun sendiri"' : '' ?>>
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
                                $isActive = $i === $page;
                                if ($isActive): ?>
                                    <span class="active"><b><?= $i ?></b></span>
                                <?php else: ?>
                                    <a href="<?= esc($link) ?>"><?= $i ?></a>
                            <?php endif;
                            endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Panel kanan: Create / Edit / Reset -->
                <aside id="form-create">
                    <!-- Create -->
                    <div class="card" style="padding:16px">
                        <h3 style="margin:4px 0 12px 0">Tambah User</h3>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="create">
                            <div class="mb-2">
                                <label class="form-label">Nama</label>
                                <input id="c-name" type="text" class="form-control" name="name" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Role</label>
                                <select class="form-select" name="role" required>
                                    <option value="author">Author</option>
                                    <option value="editor">Editor</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Password</label>
                                <input type="password" class="form-control" name="password" minlength="6" required>
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Simpan</button>
                            </div>
                        </form>
                    </div>

                    <!-- Edit -->
                    <div class="card" style="padding:16px;margin-top:18px">
                        <h3 style="margin:4px 0 12px 0">Edit User</h3>
                        <form id="form-edit" method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="update">
                            <input type="hidden" name="id" id="e-id" value="">
                            <div class="mb-2">
                                <label class="form-label">Nama</label>
                                <input type="text" class="form-control" id="e-name" name="name" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" id="e-email" name="email" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Role</label>
                                <select class="form-select" id="e-role" name="role" required>
                                    <option value="author">Author</option>
                                    <option value="editor">Editor</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Perbarui</button>
                            </div>
                        </form>
                    </div>

                    <!-- Reset Password -->
                    <div class="card" style="padding:16px;margin-top:18px">
                        <h3 style="margin:4px 0 12px 0">Reset Password</h3>
                        <form id="form-reset" method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="reset_pass">
                            <input type="hidden" name="id" id="r-id" value="">
                            <div class="mb-2">
                                <label class="form-label">User</label>
                                <input type="text" class="form-control" id="r-name" value="" readonly>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Password Baru</label>
                                <input type="password" class="form-control" name="password" minlength="6" required>
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-key"></i> Reset</button>
                            </div>
                        </form>
                    </div>
                </aside>
            </div>
        </main>
    </div>

    <script>
        function openEdit(id, name, email, role) {
            document.getElementById('e-id').value = id;
            document.getElementById('e-name').value = name;
            document.getElementById('e-email').value = email;
            document.getElementById('e-role').value = role;
            document.getElementById('form-edit').scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }

        function openReset(id, name) {
            document.getElementById('r-id').value = id;
            document.getElementById('r-name').value = name;
            document.getElementById('form-reset').scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    </script>
</body>

</html>