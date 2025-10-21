<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/auth.php';
require_login();
require_once __DIR__ . '/../core/helpers.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /admin/posts.php');
    exit;
}

$errors = [];
$info   = null;

/* ---------- Load reference data ---------- */
$cats = $koneksi->query("SELECT id,name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$tagsAll = $koneksi->query("SELECT id,name FROM tags ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

/* ---------- Load post (include author_id & SEO + cover) ---------- */
$stmt = $koneksi->prepare("SELECT id,title,slug,excerpt,content,category_id,status,published_at,author_id,meta_title,meta_description,canonical_url,cover_media_id FROM posts WHERE id=? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
if (!$post) {
    header('Location: /admin/posts.php');
    exit;
}

/* ---------- Authorization: author only own posts ---------- */
$uid  = (int)($_SESSION['uid']  ?? 0);
$role =        $_SESSION['role'] ?? 'author';
if ($role === 'author' && (int)$post['author_id'] !== $uid) {
    header('Location: /admin/posts.php');
    exit;
}

/* ---------- Load existing tags for this post ---------- */
$selTags = [];
$pt = $koneksi->prepare("SELECT tag_id FROM post_tags WHERE post_id=?");
$pt->bind_param('i', $id);
$pt->execute();
$resPT = $pt->get_result();
while ($row = $resPT->fetch_assoc()) {
    $selTags[] = (int)$row['tag_id'];
}

/* ---------- Handle submit ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title'] ?? '');
    $slugRaw = trim($_POST['slug'] ?? '');
    $excerpt = trim($_POST['excerpt'] ?? '');
    $content = trim($_POST['content'] ?? '');

    $catIdRaw = trim($_POST['category_id'] ?? '');
    $catId    = ($catIdRaw === '' ? null : (int)$catIdRaw);

    $status   = in_array($_POST['status'] ?? '', ['draft', 'scheduled', 'published'], true) ? $_POST['status'] : 'draft';
    $pubAt    = trim($_POST['published_at'] ?? '');

    $metaTitle = trim($_POST['meta_title'] ?? '');
    $metaDesc  = trim($_POST['meta_description'] ?? '');
    $canonUrl  = trim($_POST['canonical_url'] ?? '');
    $tagsSel   = array_map('intval', $_POST['tags'] ?? []);

    if ($title === '') $errors[] = 'Judul wajib diisi.';

    if ($slugRaw === '') $slugRaw = slugify($title);
    $slug = unique_slug($koneksi, 'posts', $slugRaw, $id);

    // validasi kategori
    if ($catId !== null) {
        $chk = $koneksi->prepare("SELECT 1 FROM categories WHERE id=?");
        $chk->bind_param('i', $catId);
        $chk->execute();
        if (!$chk->get_result()->fetch_row()) $catId = null;
    }

    // published_at
    $published_at = null;
    if ($status === 'published' || ($status === 'scheduled' && $pubAt !== '')) {
        $ts = strtotime($pubAt ?: 'now');
        if ($ts !== false) $published_at = date('Y-m-d H:i:s', $ts);
    }

    /* ---- Handle cover upload (optional) ---- */
    $cover_media_id = $post['cover_media_id']; // keep old by default
    if (!empty($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
        $tmp  = $_FILES['cover']['tmp_name'];

        // validate mime
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $mime = $fi->file($tmp);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

        if (!isset($allowed[$mime])) {
            $errors[] = 'Format gambar harus JPG/PNG/WEBP.';
        } else {
            // path: uploads/original/YYYY/mm/uniqid.ext
            $y = date('Y');
            $m = date('m');
            $dir = __DIR__ . "/../uploads/original/{$y}/{$m}";
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            $ext = $allowed[$mime];
            $fname = bin2hex(random_bytes(6)) . '.' . $ext;
            $diskPath = $dir . '/' . $fname;

            if (move_uploaded_file($tmp, $diskPath)) {
                $relPath = "uploads/original/{$y}/{$m}/{$fname}";

                // get dimension
                $w = $h = null;
                if ($dim = @getimagesize($diskPath)) {
                    $w = (int)$dim[0];
                    $h = (int)$dim[1];
                }

                // insert ke media
                $ms = $koneksi->prepare("
                INSERT INTO media (original_path, webp_path, mime, width, height, alt_text)
                VALUES (?,?,?,?,?,?)
            ");
                $webp = null;
                $alt  = trim($_POST['cover_alt'] ?? '');
                //            s        s      s     i     i     s   => 'sssiis'
                $ms->bind_param('sssiis', $relPath, $webp, $mime, $w, $h, $alt);

                if ($ms->execute()) {
                    $cover_media_id = $ms->insert_id;
                } else {
                    $errors[] = 'Gagal menyimpan media cover.';
                }
            } else {
                $errors[] = 'Gagal mengunggah file cover.';
            }
        }
    }


    // The previous bind above has spacing issue; fix by inserting correctly if we moved file
    if (isset($diskPath) && file_exists($diskPath) && empty($errors)) {
        $ms = $koneksi->prepare("INSERT INTO media (original_path, webp_path, mime, width, height, alt_text) VALUES (?,?,?,?,?,?)");
        $webp = null;
        $alt = trim($_POST['cover_alt'] ?? '');
        $ms->bind_param('sssiss', $relPath, $webp, $mime, $w, $h, $alt);
        if ($ms->execute()) {
            $cover_media_id = $ms->insert_id;
        }
    }

    if (!$errors) {
        // update main post
        $stmt = $koneksi->prepare("
            UPDATE posts
               SET title=?,
                   slug=?,
                   excerpt=?,
                   content=?,
                   category_id=?,
                   status=?,
                   published_at=?,
                   meta_title=?,
                   meta_description=?,
                   canonical_url=?,
                   cover_media_id=?,
                   updated_at=NOW()
             WHERE id=?
        ");
        $stmt->bind_param(
            'ssssisssssii',
            $title,
            $slug,
            $excerpt,
            $content,
            $catId,
            $status,
            $published_at,
            $metaTitle,
            $metaDesc,
            $canonUrl,
            $cover_media_id,
            $id
        );

        $ok = $stmt->execute();
        if (!$ok) {
            $errors[] = 'Gagal menyimpan perubahan.';
        } else {
            // sync tags
            $koneksi->begin_transaction();
            $del = $koneksi->prepare("DELETE FROM post_tags WHERE post_id=?");
            $del->bind_param('i', $id);
            $ok = $del->execute();
            if ($ok && $tagsSel) {
                $ins = $koneksi->prepare("INSERT INTO post_tags (post_id, tag_id) VALUES (?, ?)");
                foreach ($tagsSel as $tg) {
                    $ins->bind_param('ii', $id, $tg);
                    if (!$ins->execute()) {
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok) {
                $koneksi->commit();
            } else {
                $koneksi->rollback();
            }
        }

        if ($ok) {
            $info = 'Perubahan tersimpan.';
            // refresh $post and $selTags
            $post = array_merge($post, [
                'title' => $title,
                'slug'  => $slug,
                'excerpt' => $excerpt,
                'content' => $content,
                'category_id' => $catId,
                'status' => $status,
                'published_at' => $published_at,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDesc,
                'canonical_url' => $canonUrl,
                'cover_media_id' => $cover_media_id
            ]);
            $selTags = $tagsSel;
        }
    }
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Everydo CMS — Edit Post</title>
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="./style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
</head>

<body>

    <div class="app-shell">
        <!-- Sidebar -->
        <aside class="app-sidebar">
            <div class="brand-mini mb-3">ED</div>
            <nav class="nav-block">
                <a class="nav-item" href="../admin/dashboard.php"><i class="bi bi-speedometer2"></i><span>Dashboard</span></a>
                <a class="nav-item active" href="./posts.php"><i class="bi bi-file-earmark-text"></i><span>Posts</span></a>
                <a class="nav-item" href="./categories.php"><i class="bi bi-tag"></i><span>Kategori</span></a>
                <a class="nav-item" href="./users.php"><i class="bi bi-people"></i><span>Pengguna</span></a>
            </nav>
        </aside>

        <!-- Content -->
        <main class="app-content">
            <div class="topbar">
                <h1 class="page-title">Edit Post</h1>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" target="_blank" href="/blog-details.php?slug=<?= urlencode($post['slug']) ?>"><i class="bi bi-box-arrow-up-right"></i> Lihat</a>
                    <a class="btn btn-outline-secondary" href="../admin/posts.php"><i class="bi bi-arrow-left"></i> Kembali</a>
                </div>
            </div>

            <?php if (isset($_GET['created'])): ?>
                <div class="alert alert-success mb-3">Post berhasil dibuat. Silakan lanjutkan pengeditan.</div>
            <?php endif; ?>
            <?php if ($info): ?>
                <div class="alert alert-success mb-3"><?= esc($info) ?></div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert alert-danger mb-3"><?= esc(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <!-- ===== Editor Form (rich) ===== -->
            <form id="postForm" method="post" enctype="multipart/form-data">
                <div class="row g-3">

                    <!-- LEFT -->
                    <div class="col-lg-8">
                        <!-- Judul + Excerpt -->
                        <div class="card p-3">
                            <div class="d-flex align-items-center justify-content-between">
                                <label class="fw-semibold m-0">Judul</label>
                                <span class="text-muted small" id="titleCount">0/70</span>
                            </div>
                            <input class="form-control" id="titleInput" name="title" maxlength="140" required value="<?= esc($post['title']) ?>">

                            <div class="mt-3 d-flex align-items-center justify-content-between">
                                <label class="fw-semibold m-0">Excerpt (opsional)</label>
                                <span class="text-muted small" id="excerptCount">0/180</span>
                            </div>
                            <textarea class="form-control" id="excerptInput" name="excerpt" rows="3" maxlength="260" placeholder="Ringkasan singkat artikel..."><?= esc($post['excerpt']) ?></textarea>

                            <div class="mt-3">
                                <label class="form-label">Slug</label>
                                <input name="slug" class="form-control" id="slugInput" value="<?= esc($post['slug']) ?>">
                            </div>
                        </div>

                        <!-- Rich Editor -->
                        <div class="card p-0 mt-3">
                            <!-- Toolbar -->
                            <div class="topbar">
                                <div class="pills">
                                    <button type="button" class="pill" data-cmd="formatBlock" data-val="H1">H1</button>
                                    <button type="button" class="pill" data-cmd="formatBlock" data-val="H2">H2</button>
                                    <button type="button" class="pill" data-cmd="bold"><b>B</b></button>
                                    <button type="button" class="pill" data-cmd="italic"><i>I</i></button>
                                    <button type="button" class="pill" data-cmd="underline"><u>U</u></button>
                                    <button type="button" class="pill" data-cmd="insertUnorderedList">• List</button>
                                    <button type="button" class="pill" data-cmd="insertOrderedList">1. List</button>
                                    <button type="button" class="pill" id="quoteBtn">Quote</button>
                                    <button type="button" class="pill" id="codeBtn">&lt;/&gt;</button>
                                    <button type="button" class="pill" id="linkBtn">Link</button>
                                    <button type="button" class="pill" id="unlinkBtn">Unlink</button>
                                    <button type="button" class="pill" data-cmd="removeFormat">Clear</button>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="chip"><span id="wc">0</span> kata</span>
                                    <button type="button" class="btn-icon" id="undoBtn" title="Undo">⟲</button>
                                    <button type="button" class="btn-icon" id="redoBtn" title="Redo">⟳</button>
                                </div>
                            </div>

                            <!-- Editor Pane -->
                            <div id="editor" class="p-3" contenteditable="true" style="min-height:380px; outline:0;">
                                <?= $post['content'] !== '' ? $post['content'] : '<p><br></p>' ?>
                            </div>
                            <textarea id="contentField" name="content" class="d-none"></textarea>
                        </div>
                    </div>

                    <!-- RIGHT -->
                    <div class="col-lg-4">
                        <!-- Publish -->
                        <div class="card p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="fw-semibold m-0">Status</label>
                                <span class="chip"><span class="dot ok"></span>Draft/Schedule/Publish</span>
                            </div>
                            <select name="status" id="statusSel" class="form-select mt-2">
                                <option value="draft" <?= $post['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                <option value="scheduled" <?= $post['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="published" <?= $post['status'] === 'published' ? 'selected' : ''; ?>>Published</option>
                            </select>
                            <label class="mt-2">Tanggal Publish (jika scheduled/published)</label>
                            <input type="datetime-local" class="form-control" name="published_at" value="<?= $post['published_at'] ? esc(date('Y-m-d\TH:i', strtotime($post['published_at']))) : '' ?>">
                            <button class="btn btn-primary mt-3 w-100 btn-new">Simpan</button>
                        </div>

                        <!-- Kategori & Tag -->
                        <div class="card p-3 mt-3">
                            <label class="fw-semibold">Kategori</label>
                            <select name="category_id" class="form-select">
                                <option value="" <?= $post['category_id'] ? '' : 'selected' ?>>—</option>
                                <?php foreach ($cats as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= ((int)$post['category_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                                        <?= esc($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <label class="fw-semibold mt-3">Tag</label>
                            <select name="tags[]" class="form-select" multiple size="6">
                                <?php foreach ($tagsAll as $t): $tid = (int)$t['id']; ?>
                                    <option value="<?= $tid ?>" <?= in_array($tid, $selTags, true) ? 'selected' : '' ?>>
                                        <?= esc($t['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Cover -->
                        <div class="card p-3 mt-3">
                            <label class="fw-semibold">Cover Image</label>
                            <div id="dropzone" class="round shadow-gold" style="border:1px dashed var(--outline); background:var(--bg-soft); padding:14px; text-align:center; cursor:pointer;">
                                <div class="text-muted">Drag & drop atau klik untuk pilih gambar…</div>
                                <img id="coverPreview" alt="" class="mt-2 round <?= $post['cover_media_id'] ? '' : 'd-none' ?>"
                                    src="<?= $post['cover_media_id'] ? esc($koneksi->query("SELECT original_path FROM media WHERE id=" . (int)$post['cover_media_id'])->fetch_row()[0] ?? '') : '' ?>" />
                            </div>
                            <input type="file" class="form-control mt-2" id="coverInput" name="cover" accept="image/*" hidden>
                            <input type="text" class="form-control mt-2" name="cover_alt" placeholder="Alt text (aksesibilitas)">
                        </div>

                        <!-- SEO -->
                        <div class="card p-3 mt-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="m-0 fw-bold">SEO</h6>
                                <span class="chip"><i>🔍</i> Helper</span>
                            </div>
                            <label class="mt-2">Meta Title <span class="text-muted small" id="mtCount">0/70</span></label>
                            <input class="form-control" id="metaTitle" name="meta_title" maxlength="70" placeholder="Judul SEO (≤ 70)" value="<?= esc($post['meta_title']) ?>">

                            <label class="mt-2">Meta Description <span class="text-muted small" id="mdCount">0/160</span></label>
                            <textarea class="form-control" id="metaDesc" name="meta_description" maxlength="160" placeholder="Deskripsi SEO (≤ 160)"><?= esc($post['meta_description']) ?></textarea>

                            <label class="mt-2">Canonical URL (opsional)</label>
                            <input class="form-control" id="canon" name="canonical_url" placeholder="https://example.com/blog/slug" value="<?= esc($post['canonical_url']) ?>">
                            <div class="text-muted small mt-2">Slug preview: <span class="chip" id="slugPrev"><?= esc($post['slug']) ?></span></div>
                        </div>
                    </div>
                </div>
                <!-- hidden content gets filled on submit by JS -->
            </form>
        </main>
    </div>

    <!-- Minimal JS to power editor & helpers (tanpa CSS baru) -->
    <script>
        (function() {
            const $ = s => document.querySelector(s);

            // Counters
            const setCount = (el, counterEl, max) => {
                const len = (el.value || '').trim().length;
                counterEl.textContent = `${len}/${max}`;
            };
            const title = $('#titleInput'),
                tCount = $('#titleCount');
            const excerpt = $('#excerptInput'),
                eCount = $('#excerptCount');
            const mt = $('#metaTitle'),
                mtCount = $('#mtCount');
            const md = $('#metaDesc'),
                mdCount = $('#mdCount');
            [title, excerpt, mt, md].forEach(el => {
                if (!el) return;
                const max = parseInt(el.getAttribute('maxlength') || '0', 10) || (el === excerpt ? 180 : 70);
                const counter = el === title ? tCount : el === excerpt ? eCount : el === mt ? mtCount : mdCount;
                const refresh = () => setCount(el, counter, max);
                el.addEventListener('input', refresh);
                refresh();
            });

            // Slug preview (from slug field or title)
            const slugInput = $('#slugInput'),
                slugPrev = $('#slugPrev');

            function slugify(str) {
                return str.toString().toLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').replace(/--+/g, '-');
            }
            const updateSlugPrev = () => {
                const s = (slugInput.value || slugify(title.value || '')) || '—';
                slugPrev.textContent = s;
            };
            [slugInput, title].forEach(el => el && el.addEventListener('input', updateSlugPrev));
            updateSlugPrev();

            // Editor
            const editor = $('#editor');
            const contentField = $('#contentField');
            const wc = $('#wc');
            const countWords = html => {
                const text = (html || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                if (!text) return 0;
                return text.split(' ').length;
            };
            const syncContent = () => {
                contentField.value = editor.innerHTML;
                wc.textContent = countWords(contentField.value);
            };
            editor.addEventListener('input', syncContent);
            syncContent();

            // execCommand helpers
            document.querySelectorAll('.pills .pill[data-cmd]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const cmd = btn.dataset.cmd,
                        val = btn.dataset.val || null;
                    document.execCommand(cmd, false, val);
                    editor.focus();
                    syncContent();
                });
            });
            $('#quoteBtn')?.addEventListener('click', () => {
                document.execCommand('formatBlock', false, 'BLOCKQUOTE');
                editor.focus();
                syncContent();
            });
            $('#codeBtn')?.addEventListener('click', () => {
                // toggle code block by wrapping selection
                document.execCommand('formatBlock', false, 'PRE');
                editor.focus();
                syncContent();
            });
            $('#linkBtn')?.addEventListener('click', () => {
                const url = prompt('URL:', 'https://');
                if (url) {
                    document.execCommand('createLink', false, url);
                }
                editor.focus();
                syncContent();
            });
            $('#unlinkBtn')?.addEventListener('click', () => {
                document.execCommand('unlink');
                editor.focus();
                syncContent();
            });
            $('#undoBtn')?.addEventListener('click', () => document.execCommand('undo'));
            $('#redoBtn')?.addEventListener('click', () => document.execCommand('redo'));

            // Submit sync
            document.getElementById('postForm').addEventListener('submit', () => {
                syncContent();
            });

            // Cover dropzone
            const dropzone = document.getElementById('dropzone');
            const coverInput = document.getElementById('coverInput');
            const preview = document.getElementById('coverPreview');
            if (dropzone && coverInput) {
                const openPicker = () => coverInput.click();
                dropzone.addEventListener('click', openPicker);
                dropzone.addEventListener('dragover', e => {
                    e.preventDefault();
                });
                dropzone.addEventListener('drop', e => {
                    e.preventDefault();
                    if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                        coverInput.files = e.dataTransfer.files;
                        const f = e.dataTransfer.files[0];
                        const url = URL.createObjectURL(f);
                        preview.src = url;
                        preview.classList.remove('d-none');
                    }
                });
                coverInput.addEventListener('change', () => {
                    const f = coverInput.files[0];
                    if (f) {
                        const url = URL.createObjectURL(f);
                        preview.src = url;
                        preview.classList.remove('d-none');
                    }
                });
            }
        })();
    </script>

</body>

</html>