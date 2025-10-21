<?php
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

// Proteksi: hanya admin boleh masuk
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$namaAdmin = $_SESSION['name'] ?? "Admin";

// Helper: cek apakah tabel ada
function table_exists(mysqli $db, string $table): bool
{
    $res = $db->query("SHOW TABLES LIKE '{$db->real_escape_string($table)}'");
    return $res && $res->num_rows > 0;
}

// ====== Aggregate angka ======
$counts = [
    'posts'      => 0,
    'posts_pub'  => 0,
    'posts_drf'  => 0,
    'posts_sch'  => 0,
    'users'      => 0,
    'categories' => 0,
    'media'      => 0,
];
if ($q = $koneksi->query("SELECT COUNT(*) c FROM posts")) {
    $counts['posts']      = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM posts WHERE status='published'")) {
    $counts['posts_pub']  = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM posts WHERE status='draft'")) {
    $counts['posts_drf']  = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM posts WHERE status='scheduled'")) {
    $counts['posts_sch']  = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM users")) {
    $counts['users']      = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM categories")) {
    $counts['categories'] = (int)($q->fetch_assoc()['c'] ?? 0);
}
if ($q = $koneksi->query("SELECT COUNT(*) c FROM media")) {
    $counts['media']      = (int)($q->fetch_assoc()['c'] ?? 0);
}

// ====== Data daftar posting terbaru ======
$recentPosts = [];
if ($rs = $koneksi->query("
    SELECT p.id, p.title, p.slug, p.status, p.published_at, p.updated_at, u.name AS author
    FROM posts p
    LEFT JOIN users u ON u.id = p.author_id
    ORDER BY COALESCE(p.updated_at, p.created_at) DESC
    LIMIT 9
")) {
    while ($row = $rs->fetch_assoc()) {
        $recentPosts[] = $row;
    }
}

// ====== Aktivitas terbaru (log_aktivitas jika ada; jika tidak, fallback ke posts) ======
$activities = [];
if (table_exists($koneksi, 'log_aktivitas')) {
    if ($rs = $koneksi->query("SELECT aksi, created_at FROM log_aktivitas ORDER BY created_at DESC LIMIT 8")) {
        while ($row = $rs->fetch_assoc()) {
            $activities[] = [
                'aksi' => $row['aksi'],
                'waktu' => $row['created_at'],
            ];
        }
    }
} else {
    // Fallback: sintetis dari posting terakhir
    foreach ($recentPosts as $rp) {
        $label = strtoupper($rp['status']) === 'PUBLISHED' ? 'Publikasi' : 'Pembaruan';
        $activities[] = [
            'aksi'  => "{$label} artikel: \"{$rp['title']}\"",
            'waktu' => $rp['updated_at'] ?? $rp['published_at'] ?? '',
        ];
    }
}
?>
<?php
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$CSRF = $_SESSION['csrf'];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <title>Admin Dashboard | Everydo CMS</title>
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <!-- Ikon & font -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <!-- Gaya utama (punyamu) -->
    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="./style.css">
    <!-- Sedikit utilitas grid bawaan (opsional) -->
    <style>
        .stats-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        @media(max-width:1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width:640px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .stat-card {
            padding: 18px;
            border-radius: 16px;
            background: var(--elev);
            border: 1px solid var(--hair);
            box-shadow: var(--shadow);
            display: grid;
            gap: 8px
        }

        .stat-big {
            font-size: 28px;
            font-weight: 900;
            line-height: 1
        }

        .muted {
            color: var(--muted)
        }

        .list {
            display: grid;
            gap: 12px
        }

        .activity-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid var(--hair);
            border-radius: 12px;
            background: #fff
        }

        .activity-item small {
            color: var(--muted)
        }

        .toolbar .search {
            display: flex;
            gap: 8px
        }

        .search input {
            flex: 1
        }

        .post-status .chip {
            font-size: 12px
        }

        .brand-mini b {
            letter-spacing: 0.5px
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
                <a class="nav-item active" href="index.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
                <a class="nav-item" href="posts.php"><i class="fa-solid fa-pen"></i><span>Kelola Artikel</span></a>
                <a class="nav-item" href="users.php"><i class="fa-solid fa-users"></i><span>Manajemen User</span></a>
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
            <div class="topbar" style="margin-top: 5px;">
                <h2 class="activity-title">Dashboard</h2>
                <span class="activity-live"><span class="dot"></span> Live feed</span>
            </div>
            <!-- Stats -->
            <section class="stats-grid" style="margin-top: 7px;">
                <div class="stat-card">
                    <div class="chip chip--gold"><i class="fa-solid fa-newspaper"></i> Artikel</div>
                    <div class="stat-big"><?= number_format($counts['posts']) ?></div>
                    <div class="muted">Published: <?= number_format($counts['posts_pub']) ?> • Draft: <?= number_format($counts['posts_drf']) ?> • Scheduled: <?= number_format($counts['posts_sch']) ?></div>
                </div>
                <div class="stat-card">
                    <div class="chip chip--gold"><i class="fa-solid fa-users"></i> Pengguna</div>
                    <div class="stat-big"><?= number_format($counts['users']) ?></div>
                    <div class="muted">Admin • Editor • Author</div>
                </div>
                <div class="stat-card">
                    <div class="chip chip--gold"><i class="fa-solid fa-folder-tree"></i> Kategori</div>
                    <div class="stat-big"><?= number_format($counts['categories']) ?></div>
                    <div class="muted">Struktur konten</div>
                </div>
                <div class="stat-card">
                    <div class="chip chip--gold"><i class="fa-solid fa-image"></i> Media</div>
                    <div class="stat-big"><?= number_format($counts['media']) ?></div>
                    <div class="muted">Gambar & aset</div>
                </div>
            </section>


            <!-- Grid posting terbaru -->
            <!-- Toolbar -->
            <div class="toolbar" style="margin-top: 15px;">
                <div class="search">
                    <input type="search" class="form-control" placeholder="Cari judul/slug…" onkeydown="if(event.key==='Enter'){window.location='posts.php?q='+encodeURIComponent(this.value)}">
                    <button class="btn btn-outline-secondary" onclick="const el=this.previousElementSibling;window.location='posts.php?q='+encodeURIComponent(el.value)"><i class="fa-solid fa-magnifying-glass"></i></button>
                </div>
                <select class="form-select" onchange="window.location='posts.php?status='+this.value">
                    <option value="">Filter Status</option>
                    <option value="published">Published (<?= $counts['posts_pub'] ?>)</option>
                    <option value="scheduled">Scheduled (<?= $counts['posts_sch'] ?>)</option>
                    <option value="draft">Draft (<?= $counts['posts_drf'] ?>)</option>
                </select>
                <div class="toolbar__action">
                    <a class="btn btn-new" href="posts_new.php"><i class="fa-solid fa-feather-pointed"></i> Buat Artikel Baru</a>
                </div>
            </div>
            <?php if (empty($recentPosts)): ?>
                <div class="card empty-state">
                    <div class="empty-state__title">Belum ada konten</div>
                    <div class="empty-state__desc">Mulai dengan membuat artikel baru.</div>
                </div>
            <?php else: ?>
                <!-- Clamp judul & slug (maks 2 baris) -->
                <style>
                    .post-title,
                    .post-slug {
                        display: -webkit-box;
                        -webkit-line-clamp: 2;
                        /* WebKit */
                        line-clamp: 2;
                        /* Modern */
                        -webkit-box-orient: vertical;
                        overflow: hidden;
                    }

                    .post-slug {
                        overflow-wrap: anywhere;
                    }
                </style>

                <div class="post-grid">
                    <?php foreach (array_slice($recentPosts, 0, 6) as $p): // tampilkan maksimal 6 
                    ?>
                        <article class="post-card">
                            <div class="post-card__header">
                                <div>
                                    <a class="post-title" href="posts_edit.php?id=<?= (int)$p['id'] ?>">
                                        <?= htmlspecialchars($p['title']) ?>
                                    </a>
                                </div>

                                <div class="post-status">
                                    <?php
                                    $status = $p['status'];
                                    $icon = 'fa-pen';
                                    if ($status === 'published') $icon = 'fa-circle-check';
                                    if ($status === 'scheduled') $icon = 'fa-clock';
                                    ?>
                                    <span class="chip"><i class="fa-solid <?= $icon ?>"></i><?= ucfirst($status) ?></span>
                                </div>
                            </div>

                            <div class="post-card__meta">
                                <div class="meta-box">
                                    <div class="meta-label">Penulis</div>
                                    <div class="meta-value"><?= htmlspecialchars($p['author'] ?? '—') ?></div>
                                </div>
                                <div class="meta-box">
                                    <div class="meta-label"><?= $p['status'] === 'published' ? 'Dipublikasikan' : 'Diupdate' ?></div>
                                    <div class="meta-value">
                                        <?php
                                        $t = $p['status'] === 'published'
                                            ? ($p['published_at'] ?? $p['updated_at'])
                                            : $p['updated_at'];
                                        echo $t ? htmlspecialchars($t) : '—';
                                        ?>
                                    </div>
                                </div>
                            </div>

                            <div class="post-card__footer">
                                <div class="post-author"><i class="fa-regular fa-user"></i> <?= htmlspecialchars($p['author'] ?? '—') ?></div>
                                <div class="post-actions">
                                    <form method="post" action="posts_delete.php"
                                        onsubmit="return confirm('Hapus artikel ini? Tindakan tidak bisa dibatalkan.');"
                                        style="display:inline">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($CSRF) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm" type="submit">
                                            <i class="fa-solid fa-trash"></i> Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>
            <!-- Aktivitas terbaru -->
            <div class="topbar" style="margin-top: 15px;">
                <h2 class="activity-title">Aktivitas Terbaru</h2>
                <span class="activity-live"><span class="dot"></span> Live feed</span>
            </div>

            <?php if (empty($activities)): ?>
                <div class="activity-empty card">
                    <div class="ring"></div>
                    <div>
                        <div class="title">Belum ada aktivitas</div>
                        <div class="desc">Aktivitas sistem akan muncul di sini.</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="act-grid" style="margin-bottom: 25px;">
                    <?php foreach ($activities as $i => $a): ?>
                        <article class="act-card <?= $i === 0 ? 'act-card--hot' : '' ?>">
                            <div class="act-icon" aria-hidden="true">
                                <i class="fa-regular fa-clock"></i>
                            </div>
                            <div class="act-main">
                                <div class="act-title"><?= htmlspecialchars($a['aksi']) ?></div>
                                <div class="act-meta"><?= htmlspecialchars($a['waktu'] ?? '') ?></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <style>
                /* ===== Activity Deck — Clean Hi-Tech Gold ===== */

                /* Header */
                .activity-head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    margin-bottom: 12px;
                }

                .activity-title {
                    margin: 0;
                    font-size: 18px;
                    font-weight: 600;
                    color: #1c2330;
                }

                .activity-live {
                    display: inline-flex;
                    align-items: center;
                    gap: 8px;
                    padding: 6px 10px;
                    border-radius: 999px;
                    background: #fff;
                    border: 1px solid var(--outline);
                    font-size: 12.5px;
                    color: #333;
                    font-weight: 600;
                    box-shadow: var(--shadow);
                }

                .activity-live .dot {
                    width: 8px;
                    height: 8px;
                    border-radius: 50%;
                    background: linear-gradient(180deg, #78e6b8, #1fb57a);
                    box-shadow: 0 0 0 0 rgba(31, 181, 122, .45);
                    animation: pulse 2.2s ease-out infinite;
                }

                /* Grid: isi ruang dengan kartu responsif */
                .act-grid {
                    display: grid;
                    grid-template-columns: repeat(3, minmax(260px, 1fr));
                    gap: 14px;
                }

                @media (max-width:1200px) {
                    .act-grid {
                        grid-template-columns: repeat(2, minmax(240px, 1fr));
                    }
                }

                @media (max-width:640px) {
                    .act-grid {
                        grid-template-columns: 1fr;
                    }
                }

                /* Card */
                .act-card {
                    position: relative;
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    padding: 12px 14px;
                    border-radius: 14px;
                    background: #fff;
                    border: 1px solid var(--hair);
                    box-shadow: var(--shadow);
                    transition: transform .12s ease, box-shadow .18s ease;
                }

                .act-card::before {
                    /* garis aksen emas di kiri */
                    content: "";
                    position: absolute;
                    left: 0;
                    top: 0;
                    bottom: 0;
                    width: 3px;
                    border-radius: 14px 0 0 14px;
                    background: linear-gradient(180deg, var(--gold-1), var(--gold-3));
                    opacity: .55;
                }

                .act-card:hover {
                    transform: translateY(-1px);
                    box-shadow: var(--shadow-lg);
                }

                /* Icon ring */
                .act-icon {
                    position: relative;
                    flex: 0 0 36px;
                    width: 36px;
                    height: 36px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: #fff;
                    box-shadow: inset 0 0 0 1px var(--hair);
                }

                .act-icon::before {
                    content: "";
                    position: absolute;
                    inset: -3px;
                    border-radius: 50%;
                    background: conic-gradient(var(--gold-1), var(--gold-3), var(--gold-1));
                    -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 0);
                    mask: radial-gradient(farthest-side, transparent calc(100% - 3px), #000 0);
                    opacity: .9;
                }

                .act-icon i {
                    font-size: 14px;
                    color: #1f2937;
                }

                .act-card--hot .act-icon::before {
                    animation: spin 6s linear infinite;
                }

                /* item terbaru berputar halus */

                .act-main {
                    display: grid;
                    gap: 2px;
                    min-width: 0;
                }

                .act-title {
                    font-weight: 600;
                    color: #1c2330;
                    line-height: 1.25;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }

                .act-meta {
                    font-size: 12.5px;
                    color: var(--muted);
                    font-variant-numeric: tabular-nums;
                }

                /* Empty state */
                .activity-empty {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                    padding: 20px;
                    border-radius: 14px;
                    background: #fff;
                    border: 1px solid var(--hair);
                    box-shadow: var(--shadow);
                }

                .activity-empty .ring {
                    width: 40px;
                    height: 40px;
                    border-radius: 50%;
                    background: conic-gradient(var(--gold-1), var(--gold-3), var(--gold-1));
                    -webkit-mask: radial-gradient(circle at center, transparent 56%, #000 56%);
                    mask: radial-gradient(circle at center, transparent 56%, #000 56%);
                    animation: spin 8s linear infinite;
                    opacity: .9;
                }

                .activity-empty .title {
                    font-weight: 600;
                }

                .activity-empty .desc {
                    color: var(--muted);
                    font-size: 13px;
                }

                /* Animations */
                @keyframes spin {
                    to {
                        transform: rotate(1turn);
                    }
                }

                @keyframes pulse {
                    0% {
                        box-shadow: 0 0 0 0 rgba(31, 181, 122, .45)
                    }

                    70% {
                        box-shadow: 0 0 0 8px rgba(31, 181, 122, 0)
                    }

                    100% {
                        box-shadow: 0 0 0 0 rgba(31, 181, 122, 0)
                    }
                }
            </style>
        </main>
    </div>
</body>

</html>