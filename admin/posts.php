<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/auth.php';
require_login();
require_once __DIR__ . '/../core/helpers.php';

$q       = trim($_GET['q'] ?? '');
$status  = trim($_GET['status'] ?? '');
$params  = [];
$types   = '';

// session dari auth.php
$uid  = (int)($_SESSION['uid']  ?? 0);
$role =        $_SESSION['role'] ?? 'author';

// query
$sql = "SELECT p.id, p.title, p.slug, p.status, p.published_at, p.author_id,
               COALESCE(c.name,'Uncategorized') AS cat, u.name AS author
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        JOIN users u ON u.id = p.author_id
        WHERE 1";

if ($q !== '') {
    $sql .= " AND (p.title LIKE CONCAT('%',?,'%') OR p.excerpt LIKE CONCAT('%',?,'%'))";
    $params[] = $q;
    $params[] = $q;
    $types .= 'ss';
}
if ($status !== '') {
    $sql .= " AND p.status=?";
    $params[] = $status;
    $types .= 's';
}
if ($role === 'author') {
    $sql .= " AND p.author_id=?";
    $params[] = $uid;
    $types .= 'i';
}

$sql .= " ORDER BY COALESCE(p.published_at,p.created_at) DESC LIMIT 200";

$stmt = $koneksi->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// chip status
function status_chip(string $s): string
{
    return '<span class="chip chip--gold"><i class="bi bi-bookmark-fill"></i>' . ucfirst($s) . '</span>';
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Everydo CMS — Posts</title>
    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="./style.css">
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
</head>

<body>

    <div class="app-shell">
        <!-- Sidebar -->
        <aside class="app-sidebar d-flex flex-column">
            <div class="brand-mini mb-3">E-CMS</div>

            <nav class="nav-block flex-grow-1" style="margin-top: 1rem;">
                <a class="nav-item active" href="./posts.php"><i class="bi bi-file-earmark-text"></i><span>Posts</span></a>
            </nav>

            <!-- Logout button -->
            <div class="nav-item mt-auto pt-3">
                <a href="./logout.php"
                    style="display:flex;align-items:center;gap:8px;
              font-weight:700;
              border-radius:12px;
              padding:10px 16px;
              background:linear-gradient(135deg,#e6c36b,#b9973d);
              color:#10131a;
              text-decoration:none;
              box-shadow:0 4px 12px rgba(185,151,61,0.25);
              transition:filter 0.18s ease,transform 0.08s ease;">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Logout</span>
                </a>
            </div>

        </aside>


        <!-- Content -->
        <main class="app-content">
            <!-- Topbar -->
            <div class="topbar">
                <h1 class="page-title">Posts</h1>
                <a href="../admin/post_new.php" class="btn btn-primary btn-new"><i class="bi bi-plus-lg"></i> New Post</a>
            </div>

            <!-- Toolbar -->
            <form class="toolbar" method="get">
                <div class="toolbar__search">
                    <input name="q" class="form-control" placeholder="Cari judul / excerpt" value="<?= esc($q) ?>">
                </div>
                <div class="toolbar__select">
                    <select name="status" class="form-select">
                        <option value="" <?= $status === '' ? 'selected' : '' ?>>Semua Status</option>
                        <?php foreach (['draft', 'scheduled', 'published'] as $s): ?>
                            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="toolbar__action">
                    <button class="btn btn-outline-secondary">Filter</button>
                </div>
            </form>

            <!-- Grid -->
            <?php if (!$rows): ?>
                <div class="card empty-state">
                    <div class="empty-state__title">Belum ada posting</div>
                    <div class="empty-state__desc">Klik <em>New Post</em> untuk mulai menulis.</div>
                </div>
            <?php else: ?>
                <section class="post-grid">
                    <?php foreach ($rows as $r): ?>
                        <?php $canEdit = ($role === 'admin' || $role === 'editor' || ($role === 'author' && (int)$r['author_id'] === $uid)); ?>
                        <article class="post-card">
                            <header class="post-card__header">
                                <div class="post-card__title">
                                    <a class="post-title" href="../admin/post_edit.php?id=<?= (int)$r['id'] ?>"><?= esc($r['title']) ?></a>
                                    <div class="post-slug">/blog/<?= esc($r['slug']) ?></div>
                                </div>
                                <div class="post-status"><?= status_chip($r['status']) ?></div>
                            </header>

                            <div class="post-card__meta">
                                <div class="meta-box">
                                    <div class="meta-label">Kategori</div>
                                    <div class="meta-value"><?= esc($r['cat']) ?></div>
                                </div>
                                <div class="meta-box">
                                    <div class="meta-label">Publikasi</div>
                                    <div class="meta-value">
                                        <?= $r['published_at'] ? esc(date('Y-m-d H:i', strtotime($r['published_at']))) : '—' ?>
                                    </div>
                                </div>
                            </div>

                            <div class="post-card__footer">
                                <div class="post-author">Penulis: <?= esc($r['author']) ?></div>
                                <div class="post-actions">
                                    <a class="btn btn-outline-secondary" target="_blank"
                                        href="/blog-details.php?slug=<?= urlencode($r['slug']) ?>">
                                        <i class="bi bi-box-arrow-up-right"></i> Lihat
                                    </a>
                                    <?php if ($canEdit): ?>
                                        <a class="btn btn-outline-secondary" href="../admin/post_edit.php?id=<?= (int)$r['id'] ?>">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>

</body>

</html>