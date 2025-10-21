<?php
// admin/seo.php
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
function table_exists(mysqli $db, string $t): bool
{
    $res = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($t) . "'");
    return $res && $res->num_rows > 0;
}
function write_log(mysqli $db, $aksi)
{
    if (table_exists($db, 'log_aktivitas')) {
        $stmt = $db->prepare("INSERT INTO log_aktivitas (aksi, created_at) VALUES (?, NOW())");
        if ($stmt) {
            $stmt->bind_param("s", $aksi);
            $stmt->execute();
            $stmt->close();
        }
    }
}

// ---------- Handle ACTIONS ----------
$errors = [];
$flash  = null;

// Update SETTINGS (global SEO)
if (($_POST['act'] ?? '') === 'save_settings') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman.';
    } else {
        $site_name    = trim($_POST['site_name'] ?? '');
        $site_tagline = trim($_POST['site_tagline'] ?? '');
        $base_url     = trim($_POST['base_url'] ?? '');
        $twitter_site = trim($_POST['twitter_site'] ?? '');
        $org_name     = trim($_POST['org_name'] ?? '');
        $org_logo     = trim($_POST['org_logo'] ?? '');

        if ($site_name === '') $errors[] = 'Site Name wajib diisi.';
        if ($base_url === '')  $errors[] = 'Base URL wajib diisi.';

        if (!$errors) {
            // pastikan baris id=1 ada
            $koneksi->query("INSERT IGNORE INTO settings (id, site_name, base_url) VALUES (1, '', '')");

            $stmt = $koneksi->prepare("UPDATE settings SET site_name=?, site_tagline=?, base_url=?, twitter_site=?, org_name=?, org_logo=? WHERE id=1");
            if (!$stmt) {
                $errors[] = 'Gagal menyiapkan query settings.';
            } else {
                $stmt->bind_param("ssssss", $site_name, $site_tagline, $base_url, $twitter_site, $org_name, $org_logo);
                if ($stmt->execute()) {
                    $flash = 'Pengaturan SEO global disimpan.';
                    write_log($koneksi, 'Update pengaturan SEO (settings)');
                } else {
                    $errors[] = 'Gagal menyimpan pengaturan.';
                }
                $stmt->close();
            }
        }
    }
}

// Bulk UPDATE per-post
if (($_POST['act'] ?? '') === 'save_post_seo') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman.';
    } else {
        $id  = (int)($_POST['id'] ?? 0);
        $mt  = trim($_POST['meta_title'] ?? '');
        $md  = trim($_POST['meta_description'] ?? '');
        $can = trim($_POST['canonical_url'] ?? '');
        $og  = $_POST['og_image_media_id'] === '' ? null : (int)$_POST['og_image_media_id'];

        if ($id <= 0) $errors[] = 'Post ID tidak valid.';

        if (!$errors) {
            $stmt = $koneksi->prepare("UPDATE posts SET meta_title=?, meta_description=?, canonical_url=?, og_image_media_id=? WHERE id=?");
            if (!$stmt) {
                $errors[] = 'Gagal menyiapkan query update post.';
            } else {
                // null untuk og_image_media_id
                if ($og === null) {
                    $null = null;
                    $stmt->bind_param("sssii", $mt, $md, $can, $null, $id);
                } else {
                    $stmt->bind_param("sssii", $mt, $md, $can, $og, $id);
                }
                if ($stmt->execute()) {
                    $flash = 'SEO post #' . $id . ' diperbarui.';
                    write_log($koneksi, 'Update SEO post #' . $id);
                } else {
                    $errors[] = 'Gagal menyimpan SEO post.';
                }
                $stmt->close();
            }
        }
    }
}

// ---------- FETCH SETTINGS ----------
$set = [
    'site_name'    => '',
    'site_tagline' => '',
    'base_url'     => '',
    'twitter_site' => '',
    'org_name'     => '',
    'org_logo'     => '',
];
if ($rs = $koneksi->query("SELECT site_name, site_tagline, base_url, twitter_site, org_name, org_logo FROM settings WHERE id=1 LIMIT 1")) {
    if ($row = $rs->fetch_assoc()) {
        $set = array_merge($set, $row);
    }
    $rs->close();
}

// ---------- MEDIA (untuk picker logo & OG) ----------
$latestMedia = [];
if ($rs = $koneksi->query("SELECT id, original_path, webp_path, alt_text, created_at FROM media ORDER BY id DESC LIMIT 20")) {
    while ($m = $rs->fetch_assoc()) $latestMedia[] = $m;
    $rs->close();
}
function media_url_row($row)
{
    // Gunakan webp jika tersedia
    $p = $row['webp_path'] ?: $row['original_path'];
    if (!$p) return '';
    // Pastikan path relatif (sesuai dump)
    return '/' . ltrim($p, '/');
}
function media_url_by_id(mysqli $db, $id)
{
    if (!$id) return '';
    $stmt = $db->prepare("SELECT original_path, webp_path FROM media WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $stmt->close();
    if (!$row) return '';
    $p = $row['webp_path'] ?: $row['original_path'];
    return '/' . ltrim((string)$p, '/');
}

// ---------- LIST POSTS (search + pagination) ----------
$q    = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset  = ($page - 1) * $perPage;

$types = '';
$params = [];
$where = '';
if ($q !== '') {
    $where = "WHERE p.title LIKE CONCAT('%', ?, '%') OR p.slug LIKE CONCAT('%', ?, '%')";
    $types = 'ss';
    $params = [$q, $q];
}

// total
if ($where) {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM posts p $where");
    $stmt->bind_param($types, ...$params);
} else {
    $stmt = $koneksi->prepare("SELECT COUNT(*) c FROM posts p");
}
$stmt->execute();
$totalPosts = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
$stmt->close();

$pages = max(1, (int)ceil($totalPosts / $perPage));

// data
if ($where) {
    $stmt = $koneksi->prepare("
        SELECT p.id, p.title, p.slug, p.meta_title, p.meta_description, p.canonical_url, p.og_image_media_id, p.status, p.updated_at, u.name AS author
        FROM posts p
        LEFT JOIN users u ON u.id = p.author_id
        $where
        ORDER BY COALESCE(p.updated_at, p.created_at) DESC
        LIMIT ? OFFSET ?
    ");
    $types2 = $types . "ii";
    $params2 = $params;
    $params2[] = $perPage;
    $params2[] = $offset;
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt = $koneksi->prepare("
        SELECT p.id, p.title, p.slug, p.meta_title, p.meta_description, p.canonical_url, p.og_image_media_id, p.status, p.updated_at, u.name AS author
        FROM posts p
        LEFT JOIN users u ON u.id = p.author_id
        ORDER BY COALESCE(p.updated_at, p.created_at) DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("ii", $perPage, $offset);
}
$stmt->execute();
$posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Pengaturan SEO | Everydo CMS</title>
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
            grid-template-columns: 1.1fr .9fr;
            gap: 18px
        }

        @media(max-width:1100px) {
            .grid2 {
                grid-template-columns: 1fr
            }
        }

        .card {
            padding: 16px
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

        .muted {
            color: var(--muted)
        }

        .media-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px
        }

        @media(max-width:900px) {
            .media-grid {
                grid-template-columns: repeat(3, 1fr)
            }
        }

        @media(max-width:640px) {
            .media-grid {
                grid-template-columns: repeat(2, 1fr)
            }
        }

        .media-item {
            border: 1px solid var(--hair);
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
            cursor: pointer
        }

        .media-item img {
            display: block;
            width: 100%;
            height: 90px;
            object-fit: cover
        }

        .media-item div {
            padding: 6px 8px;
            font-size: 12px
        }

        .pill {
            display: inline-block;
            padding: .3rem .6rem;
            border-radius: 999px;
            border: 1px solid var(--outline);
            background: #fff;
            font-size: 12px
        }

        .post-editor {
            display: grid;
            gap: 10px;
            border: 1px solid var(--hair);
            border-radius: 16px;
            background: #fff;
            padding: 14px
        }

        .post-editor h4 {
            margin: 0 0 6px 0;
            font-size: 16px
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

        .hr {
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--hair), transparent);
            border: 0;
            margin: 1.1rem 0
        }

        .flex {
            display: flex;
            gap: 10px;
            align-items: center
        }

        .form-note {
            font-size: 12px;
            color: var(--muted);
            margin-top: 4px
        }

        .img-preview {
            width: 100%;
            max-width: 420px;
            border-radius: 12px;
            border: 1px solid var(--hair)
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
                <a class="nav-item active" href="seo.php"><i class="fa-solid fa-chart-line"></i><span>Pengaturan SEO</span></a>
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
            <div class="topbar">
                <h1 class="page-title">Pengaturan SEO</h1>
            </div>

            <?php if ($flash): ?>
                <div class="alert ok"><i class="fa-regular fa-circle-check"></i> <?= esc($flash) ?></div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert">
                    <b>Terjadi kesalahan:</b>
                    <ul style="margin:6px 0 0 18px">
                        <?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="grid2">
                <!-- Kiri: Settings Global -->
                <section class="card">
                    <h2 class="page-title" style="font-size:22px;margin-bottom:10px">SEO Global</h2>
                    <form method="post" class="post-editor">
                        <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                        <input type="hidden" name="act" value="save_settings">

                        <div>
                            <label class="form-label">Site Name</label>
                            <input type="text" class="form-control" name="site_name" value="<?= esc($set['site_name']) ?>" required>
                        </div>
                        <div>
                            <label class="form-label">Site Tagline</label>
                            <input type="text" class="form-control" name="site_tagline" value="<?= esc($set['site_tagline']) ?>">
                            <div class="form-note">Opsional. Ditampilkan pada meta default halaman depan.</div>
                        </div>
                        <div>
                            <label class="form-label">Base URL</label>
                            <input type="url" class="form-control" name="base_url" value="<?= esc($set['base_url']) ?>" placeholder="https://domainmu.com" required>
                        </div>
                        <div>
                            <label class="form-label">Twitter Site (username)</label>
                            <input type="text" class="form-control" name="twitter_site" value="<?= esc($set['twitter_site']) ?>" placeholder="@namaakun">
                        </div>
                        <div>
                            <label class="form-label">Organization Name</label>
                            <input type="text" class="form-control" name="org_name" value="<?= esc($set['org_name']) ?>" placeholder="Nama organisasi/perusahaan">
                        </div>
                        <div>
                            <label class="form-label">Organization Logo (URL/path)</label>
                            <input type="text" class="form-control" name="org_logo" id="org_logo" value="<?= esc($set['org_logo']) ?>" placeholder="/uploads/logo.png">
                            <div class="form-note">Kamu bisa klik salah satu gambar di daftar media di kanan untuk mengisi otomatis.</div>
                        </div>

                        <div class="flex" style="justify-content:flex-end;margin-top:6px">
                            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Simpan Pengaturan</button>
                        </div>
                    </form>
                </section>

                <!-- Kanan: Media Picker cepat -->
                <aside class="card">
                    <h3 style="margin:0 0 10px 0">Media Terbaru</h3>
                    <?php if (empty($latestMedia)): ?>
                        <div class="muted">Belum ada media.</div>
                    <?php else: ?>
                        <div class="media-grid">
                            <?php foreach ($latestMedia as $m): $url = media_url_row($m); ?>
                                <div class="media-item" onclick="document.getElementById('org_logo').value='<?= esc($url) ?>'">
                                    <img src="<?= esc($url) ?>" alt="<?= esc($m['alt_text'] ?: '') ?>">
                                    <div>#<?= (int)$m['id'] ?> <?= esc(basename($url)) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </aside>
            </div>

            <div class="hr"></div>

            <!-- Bulk editor per-post -->
            <section class="card">
                <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:8px">
                    <h2 class="page-title" style="font-size:22px;margin:0">SEO Per-Post</h2>
                    <form method="get" class="flex" action="">
                        <input type="search" class="form-control" name="q" value="<?= esc($q) ?>" placeholder="Cari judul/slug…">
                        <button class="btn btn-outline-secondary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </form>
                </div>

                <?php if (empty($posts)): ?>
                    <div class="empty-state">
                        <div class="empty-state__title">Tidak ada data</div>
                        <div class="empty-state__desc">Coba ubah kata kunci pencarian.</div>
                    </div>
                <?php else: ?>
                    <div class="post-grid" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                        <?php foreach ($posts as $p):
                            $ogUrl = $p['og_image_media_id'] ? media_url_by_id($koneksi, (int)$p['og_image_media_id']) : '';
                        ?>
                            <form class="post-editor" method="post">
                                <input type="hidden" name="csrf" value="<?= esc($CSRF) ?>">
                                <input type="hidden" name="act" value="save_post_seo">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

                                <h4><i class="fa-regular fa-file-lines"></i> #<?= (int)$p['id'] ?> • <?= esc($p['title']) ?></h4>
                                <div class="muted">/<?= esc($p['slug']) ?> • <span class="pill"><?= esc(ucfirst($p['status'])) ?></span> • <?= esc($p['author'] ?? '—') ?></div>

                                <div>
                                    <label class="form-label">Meta Title</label>
                                    <input type="text" maxlength="70" class="form-control" name="meta_title" value="<?= esc($p['meta_title'] ?? '') ?>">
                                    <div class="form-note">Disarankan ≤ 60–70 karakter.</div>
                                </div>

                                <div>
                                    <label class="form-label">Meta Description</label>
                                    <textarea class="form-control" name="meta_description" rows="2" maxlength="160"><?= esc($p['meta_description'] ?? '') ?></textarea>
                                    <div class="form-note">Disarankan ≤ 150–160 karakter.</div>
                                </div>

                                <div>
                                    <label class="form-label">Canonical URL</label>
                                    <input type="url" class="form-control" name="canonical_url" value="<?= esc($p['canonical_url'] ?? '') ?>" placeholder="<?= esc(rtrim($set['base_url'], '/') . '/' . $p['slug']) ?>">
                                </div>

                                <div>
                                    <label class="form-label">OG Image (media_id)</label>
                                    <div class="flex">
                                        <input type="number" class="form-control" name="og_image_media_id" value="<?= esc($p['og_image_media_id'] ?? '') ?>" placeholder="ID dari tabel media (opsional)">
                                        <?php if ($ogUrl): ?>
                                            <a class="btn btn-outline-secondary" href="<?= esc($ogUrl) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Lihat</a>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($ogUrl): ?>
                                        <img src="<?= esc($ogUrl) ?>" class="img-preview" alt="">
                                    <?php endif; ?>
                                    <div class="form-note">Isi dengan ID dari tabel <b>media</b>. Kosongkan untuk menghapus OG image.</div>
                                </div>

                                <div class="flex" style="justify-content:flex-end">
                                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Simpan SEO</button>
                                </div>
                            </form>
                        <?php endforeach; ?>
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
        </main>
    </div>
</body>

</html>