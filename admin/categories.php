<?php
// admin/categories.php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

// Normalisasi koneksi ($koneksi atau $conn)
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

function slugify($text)
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $text = preg_replace('~[^\\pL\\d]+~u', '-', $text);
    $text = trim($text, '-');
    $text = strtolower($text);
    $text = preg_replace('~[^-a-z0-9]+~', '', $text);
    return $text ?: 'kategori';
}

function unique_slug(mysqli $db, $base, $excludeId = null)
{
    $slug = slugify($base);
    $try = $slug;
    $i = 1;

    $sql = "SELECT id FROM categories WHERE slug = ?" . ($excludeId ? " AND id <> ?" : "") . " LIMIT 1";
    $stmt = $db->prepare($sql);

    while (true) {
        if ($excludeId) {
            $stmt->bind_param("si", $try, $excludeId);
        } else {
            $stmt->bind_param("s", $try);
        }
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 0) {
            $stmt->close();
            return $try;
        }
        $i++;
        $try = $slug . "-" . $i;
        $stmt->free_result();
    }
}

// optional: tulis log bila tabel tersedia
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

// ---------- Actions ----------
$errors = [];
$flash  = null;

// CREATE
if (($_POST['act'] ?? '') === 'create') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');

        if ($name === '') $errors[] = 'Nama kategori wajib diisi.';
        if (!$errors) {
            $slug = $slug !== '' ? slugify($slug) : unique_slug($koneksi, $name);
            // pastikan unik
            $slug = unique_slug($koneksi, $slug);

            $stmt = $koneksi->prepare("INSERT INTO categories (name, slug, created_at) VALUES (?, ?, NOW())");
            if (!$stmt) {
                $errors[] = 'Gagal menyiapkan query.';
            } else {
                $stmt->bind_param("ss", $name, $slug);
                if ($stmt->execute()) {
                    $flash = 'Kategori berhasil ditambahkan.';
                    write_log($koneksi, "Tambah kategori: {$name}");
                } else {
                    // Kemungkinan duplicate slug (index unik)
                    if ($koneksi->errno == 1062) {
                        $errors[] = 'Slug sudah digunakan. Coba nama/slug lain.';
                    } else {
                        $errors[] = 'Gagal menyimpan kategori.';
                    }
                }
                $stmt->close();
            }
        }
    }
}

// UPDATE
if (($_POST['act'] ?? '') === 'update') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');

        if ($id <= 0) $errors[] = 'ID tidak valid.';
        if ($name === '') $errors[] = 'Nama kategori wajib diisi.';

        if (!$errors) {
            // buat slug unik kecuali id sendiri
            $slug = $slug !== '' ? slugify($slug) : slugify($name);
            $slug = unique_slug($koneksi, $slug, $id);

            $stmt = $koneksi->prepare("UPDATE categories SET name=?, slug=? WHERE id=?");
            if (!$stmt) {
                $errors[] = 'Gagal menyiapkan query.';
            } else {
                $stmt->bind_param("ssi", $name, $slug, $id);
                if ($stmt->execute()) {
                    $flash = 'Kategori berhasil diperbarui.';
                    write_log($koneksi, "Ubah kategori #{$id}: {$name}");
                } else {
                    if ($koneksi->errno == 1062) {
                        $errors[] = 'Slug sudah digunakan. Coba nama/slug lain.';
                    } else {
                        $errors[] = 'Gagal memperbarui kategori.';
                    }
                }
                $stmt->close();
            }
        }
    }
}

// DELETE
if (($_POST['act'] ?? '') === 'delete') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $errors[] = 'ID tidak valid.';
        } else {
            // Cek referensi di posts
            $ref = $koneksi->prepare("SELECT COUNT(*) c FROM posts WHERE category_id = ?");
            $ref->bind_param("i", $id);
            $ref->execute();
            $c = $ref->get_result()->fetch_assoc()['c'] ?? 0;
            $ref->close();

            if ($c > 0) {
                $errors[] = "Kategori dipakai oleh {$c} artikel. Tidak bisa dihapus.";
            } else {
                $stmt = $koneksi->prepare("DELETE FROM categories WHERE id=?");
                if ($stmt) {
                    $stmt->bind_param("i", $id);
                    if ($stmt->execute()) {
                        $flash = 'Kategori berhasil dihapus.';
                        write_log($koneksi, "Hapus kategori #{$id}");
                    } else {
                        $errors[] = 'Gagal menghapus kategori.';
                    }
                    $stmt->close();
                } else {
                    $errors[] = 'Gagal menyiapkan query.';
                }
            }
        }
    }
}

// ---------- Query List (search + pagination) ----------
$q = trim($_GET['q'] ?? '');
$where = '';
$params = [];
$types  = '';

if ($q !== '') {
    $where = "WHERE name LIKE CONCAT('%', ?, '%') OR slug LIKE CONCAT('%', ?, '%')";
    $params = [$q, $q];
    $types  = "ss";
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

// total
if ($where) {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM categories {$where}");
    $stmt->bind_param($types, ...$params);
} else {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM categories");
}
$stmt->execute();
$total = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
$stmt->close();

$pages = max(1, (int)ceil($total / $perPage));

// data
if ($where) {
    $stmt = $koneksi->prepare("SELECT id, name, slug, created_at FROM categories {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?");
    // bind dynamic: existing ss + ii
    $types2 = $types . "ii";
    $params2 = $params;
    $params2[] = $perPage;
    $params2[] = $offset;
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt = $koneksi->prepare("SELECT id, name, slug, created_at FROM categories ORDER BY created_at DESC LIMIT ? OFFSET ?");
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
    <title>Kategori | Everydo CMS</title>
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

        .pill {
            display: inline-block;
            padding: .3rem .6rem;
            border-radius: 999px;
            border: 1px solid var(--outline);
            background: #fff;
            font-size: 12px
        }

        .row-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap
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
        <!-- Sidebar -->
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
                <a class="nav-item" href="media.php"><i class="fa-solid fa-image"></i><span>Media</span></a>
                <a class="nav-item active" href="categories.php"><i class="fa-solid fa-folder-tree"></i><span>Kategori</span></a>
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
                <h1 class="page-title">KATEGORI</h1>
                <div class="flex">
                    <span class="pill">Total: <b><?= number_format($total) ?></b></span>
                    <a class="btn btn-primary" href="#form-create" onclick="document.getElementById('name').focus()">
                        <i class="fa-solid fa-plus"></i> Kategori Baru
                    </a>
                </div>
            </div>

            <!-- Toolbar: search -->
            <div class="toolbar">
                <form class="search" method="get" action="">
                    <input type="search" class="form-control" name="q" value="<?= esc($q) ?>" placeholder="Cari nama atau slug…">
                    <button class="btn btn-outline-secondary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
                <div></div>
                <div class="toolbar__action">
                    <a class="btn btn-new" href="#form-create" onclick="document.getElementById('name').focus()"><i class="fa-solid fa-folder-plus"></i> Tambah</a>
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
                <!-- List Kategori -->
                <section>
                    <?php if (empty($rows)): ?>
                        <div class="card empty-state">
                            <div class="empty-state__title">Belum ada kategori</div>
                            <div class="empty-state__desc">Buat kategori baru di panel kanan.</div>
                        </div>
                    <?php else: ?>
                        <div class="table">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th style="width:70px">ID</th>
                                        <th>Nama</th>
                                        <th>Slug</th>
                                        <th style="width:180px">Dibuat</th>
                                        <th style="width:220px">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $r): ?>
                                        <tr>
                                            <td>#<?= (int)$r['id'] ?></td>
                                            <td><?= esc($r['name']) ?></td>
                                            <td><span class="pill"><?= esc($r['slug']) ?></span></td>
                                            <td><?= esc($r['created_at']) ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <!-- Form Edit (inline modal sederhana) -->
                                                    <button class="btn btn-outline-secondary btn-sm" onclick="openEdit(<?= (int)$r['id'] ?>,'<?= esc($r['name']) ?>','<?= esc($r['slug']) ?>')">
                                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                                    </button>
                                                    <!-- Hapus -->
                                                    <form method="post" onsubmit="return confirm('Hapus kategori ini?');">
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
                                $isActive = $i === $page;
                            ?>
                                <?php if ($isActive): ?>
                                    <span class="active"><b><?= $i ?></b></span>
                                <?php else: ?>
                                    <a href="<?= esc($link) ?>"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Form Create / Edit -->
                <aside id="form-create">
                    <div class="card" style="padding:16px">
                        <h3 style="margin:4px 0 12px 0">Tambah Kategori</h3>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="create">
                            <div class="mb-2">
                                <label class="form-label">Nama</label>
                                <input id="name" type="text" class="form-control" name="name" placeholder="Misal: Berita" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Slug (opsional)</label>
                                <input type="text" class="form-control" name="slug" placeholder="berita">
                                <div class="muted" style="font-size:12px;margin-top:6px">Kosongkan untuk digenerate otomatis & unik.</div>
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Simpan</button>
                            </div>
                        </form>
                    </div>

                    <div class="card" style="padding:16px;margin-top:18px">
                        <h3 style="margin:4px 0 12px 0">Edit Kategori</h3>
                        <form id="form-edit" method="post">
                            <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                            <input type="hidden" name="act" value="update">
                            <input type="hidden" name="id" id="edit-id" value="">
                            <div class="mb-2">
                                <label class="form-label">Nama</label>
                                <input type="text" class="form-control" id="edit-name" name="name" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Slug</label>
                                <input type="text" class="form-control" id="edit-slug" name="slug" placeholder="otomatis jika dikosongkan">
                            </div>
                            <div class="flex" style="justify-content:flex-end">
                                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Perbarui</button>
                            </div>
                        </form>
                    </div>
                </aside>
            </div>
        </main>
    </div>

    <script>
        function openEdit(id, name, slug) {
            document.getElementById('edit-id').value = id;
            document.getElementById('edit-name').value = name;
            document.getElementById('edit-slug').value = slug;
            // scroll ke form edit
            document.getElementById('form-edit').scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    </script>
</body>

</html>