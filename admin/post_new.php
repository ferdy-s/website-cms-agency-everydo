<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/auth.php';
require_login();
require_once __DIR__ . '/../core/helpers.php';

$cats = $koneksi->query("SELECT id,name FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$tagsAll = $koneksi->query("SELECT id,name FROM tags ORDER BY name")->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title'] ?? '');
    $slug    = unique_slug($koneksi, 'posts', slugify($title));
    $excerpt = trim($_POST['excerpt'] ?? '');
    $content = $_POST['content'] ?? '';
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $status  = $_POST['status'] ?? 'draft';
    $published_at = !empty($_POST['published_at']) ? $_POST['published_at'] : null;

    $meta_title = $_POST['meta_title'] ?: mb_substr($title, 0, 70);
    $meta_description = $_POST['meta_description'] ?: mb_substr(excerpt($content, 155), 0, 160);
    $canonical_url = $_POST['canonical_url'] ?: null;

    // Upload cover (opsional)
    $cover_id = null;
    if (!empty($_FILES['cover']['name'] ?? '')) {
        try {
            $up = handle_image_upload($_FILES['cover']);
            $alt = $_POST['cover_alt'] ?? '';
            // width/height cast ke string agar aman di bind "s" (sederhana)
            $w = (string)($up['width'] ?? '');
            $h = (string)($up['height'] ?? '');
            $stmt = $koneksi->prepare("INSERT INTO media(original_path,webp_path,mime,width,height,alt_text) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param('ssssss', $up['original_rel'], $up['webp_rel'], $up['mime'], $w, $h, $alt);
            $stmt->execute();
            $cover_id = $stmt->insert_id;
        } catch (Exception $e) {
            $err = $e->getMessage();
        }
    }

    $stmt = $koneksi->prepare("INSERT INTO posts(title,slug,excerpt,content,cover_media_id,category_id,author_id,status,published_at,meta_title,meta_description,canonical_url) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $author_id = $_SESSION['uid'];
    // cover_media_id & category_id bisa null => gunakan iisi? gunakan "ii" tetap, mysqli akan handle 0/null; biarkan apa adanya
    $stmt->bind_param('ssssiiisssss', $title, $slug, $excerpt, $content, $cover_id, $category_id, $author_id, $status, $published_at, $meta_title, $meta_description, $canonical_url);
    $stmt->execute();
    $post_id = $stmt->insert_id;

    // Tags
    $tag_ids = $_POST['tags'] ?? [];
    if ($tag_ids) {
        $ins = $koneksi->prepare("INSERT INTO post_tags(post_id,tag_id) VALUES (?,?)");
        foreach ($tag_ids as $tid) {
            $t = (int)$tid;
            $ins->bind_param('ii', $post_id, $t);
            $ins->execute();
        }
    }

    header('Location: ../admin/post_edit.php?id=' . $post_id . '&ok=1');
    exit;
}
?>
<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>New Post</title>
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="../admin/style.css">
</head>

<body class="p-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="page-title">Buat Artikel</h3>
            <div class="text-muted small">Tulis artikel dengan editor rich text. Simpan otomatis berjalan lokal.</div>
        </div>
        <a href="../admin/posts.php" class="btn btn-outline-secondary">Kembali</a>
    </div>

    <?php if (!empty($err)): ?>
        <div class="alert alert-danger"><?= esc($err) ?></div>
    <?php endif; ?>

    <form id="postForm" method="post" enctype="multipart/form-data">
        <div class="row g-3">

            <!-- LEFT: Content -->
            <div class="col-lg-8">
                <!-- Card: Judul + Excerpt -->
                <div class="card p-3">
                    <label class="fw-semibold">Judul <span class="text-muted small" id="titleCount">0/70</span></label>
                    <input class="form-control" id="titleInput" name="title" maxlength="140" required>

                    <div class="mt-3 d-flex align-items-center justify-content-between">
                        <label class="fw-semibold m-0">Excerpt (opsional)</label>
                        <span class="text-muted small" id="excerptCount">0/180</span>
                    </div>
                    <textarea class="form-control" id="excerptInput" name="excerpt" rows="3" maxlength="260" placeholder="Ringkasan singkat artikel..."></textarea>
                </div>

                <!-- Card: Rich Editor -->
                <div class="card p-0 mt-3">
                    <!-- Toolbar -->
                    <div class="topbar" style="border-radius: var(--radius) var(--radius) 0 0;">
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
                        <p><br></p>
                    </div>
                    <!-- Hidden textarea to submit -->
                    <textarea id="contentField" name="content" class="d-none"></textarea>
                </div>
            </div>

            <!-- RIGHT: Meta / Cover / Publish -->
            <div class="col-lg-4">
                <!-- Card: Publish -->
                <div class="card p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="fw-semibold m-0">Status</label>
                        <span class="chip"><span class="dot ok"></span>Draft/Schedule/Publish</span>
                    </div>
                    <select name="status" id="statusSel" class="form-select mt-2">
                        <option value="draft">Draft</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="published">Published</option>
                    </select>
                    <label class="mt-2">Tanggal Publish (jika scheduled/published)</label>
                    <input type="datetime-local" class="form-control" name="published_at">
                    <button class="btn btn-primary mt-3 w-100 btn-new">Simpan</button>
                </div>

                <!-- Card: Kategori & Tag -->
                <div class="card p-3 mt-3">
                    <label class="fw-semibold">Kategori</label>
                    <select name="category_id" class="form-select">
                        <option value="">—</option>
                        <?php foreach ($cats as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= esc($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="fw-semibold mt-3">Tag</label>
                    <select name="tags[]" class="form-select" multiple size="6">
                        <?php foreach ($tagsAll as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= esc($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Card: Cover -->
                <div class="card p-3 mt-3">
                    <label class="fw-semibold">Cover Image</label>
                    <div id="dropzone" class="round shadow-gold" style="border:1px dashed var(--outline); background:var(--bg-soft); padding:14px; text-align:center; cursor:pointer;">
                        <div class="text-muted">Drag & drop atau klik untuk pilih gambar…</div>
                        <img id="coverPreview" alt="" class="mt-2 round d-none" />
                    </div>
                    <input type="file" class="form-control mt-2" id="coverInput" name="cover" accept="image/*" hidden>
                    <input type="text" class="form-control mt-2" name="cover_alt" placeholder="Alt text (aksesibilitas)">
                </div>

                <!-- Card: SEO -->
                <div class="card p-3 mt-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h6 class="m-0 fw-bold">SEO</h6>
                        <span class="chip"><i>🔍</i> Helper</span>
                    </div>
                    <label class="mt-2">Meta Title <span class="text-muted small" id="mtCount">0/70</span></label>
                    <input class="form-control" id="metaTitle" name="meta_title" maxlength="70" placeholder="Judul SEO (≤ 70)">

                    <label class="mt-2">Meta Description <span class="text-muted small" id="mdCount">0/160</span></label>
                    <textarea class="form-control" id="metaDesc" name="meta_description" maxlength="160" placeholder="Deskripsi SEO (≤ 160)"></textarea>

                    <label class="mt-2">Canonical URL (opsional)</label>
                    <input class="form-control" id="canon" name="canonical_url" placeholder="https://example.com/blog/slug">
                    <div class="text-muted small mt-2">Slug preview: <span class="chip" id="slugPrev">—</span></div>
                </div>
            </div>
        </div>
    </form>

    <script>
        // ---------- Helpers ----------
        const $ = (s, el = document) => el.querySelector(s);
        const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
        const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
        const toSlug = (t) => t
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-zA-Z0-9\s-]/g, '')
            .trim().replace(/\s+/g, '-').replace(/-+/g, '-').toLowerCase();

        // ---------- Title / Excerpt counters + slug preview ----------
        const titleInput = $('#titleInput');
        const excerptInput = $('#excerptInput');
        const titleCount = $('#titleCount');
        const excerptCount = $('#excerptCount');
        const slugPrev = $('#slugPrev');
        const metaTitle = $('#metaTitle');
        const metaDesc = $('#metaDesc');
        const mtCount = $('#mtCount');
        const mdCount = $('#mdCount');

        const updateCounts = () => {
            titleCount.textContent = `${clamp(titleInput.value.length,0,70)}/70`;
            excerptCount.textContent = `${excerptInput.value.length}/180`;
            mtCount.textContent = `${metaTitle.value.length}/70`;
            mdCount.textContent = `${metaDesc.value.length}/160`;
            slugPrev.textContent = toSlug(titleInput.value || 'slug-preview');
        };

        titleInput.addEventListener('input', () => {
            // Auto-fill meta title jika kosong
            if (!metaTitle.value.trim()) metaTitle.value = titleInput.value.slice(0, 70);
            updateCounts();
        });
        [excerptInput, metaTitle, metaDesc].forEach(el => el.addEventListener('input', updateCounts));
        updateCounts();

        // ---------- Rich Editor ----------
        const editor = $('#editor');
        const contentField = $('#contentField');

        // Exec command wrapper
        const exec = (cmd, val = null) => document.execCommand(cmd, false, val);

        // Toolbar bind (generic buttons)
        $$('.pill[data-cmd]').forEach(btn => {
            btn.addEventListener('click', () => {
                const cmd = btn.getAttribute('data-cmd');
                const val = btn.getAttribute('data-val');
                if (cmd === 'formatBlock') {
                    exec(cmd, `<${val}>`);
                } else {
                    exec(cmd, val);
                }
                editor.focus();
                sync();
            });
        });

        // Quote
        $('#quoteBtn').addEventListener('click', () => {
            exec('formatBlock', '<BLOCKQUOTE>');
            editor.focus();
            sync();
        });

        // Inline code / code block toggle
        $('#codeBtn').addEventListener('click', () => {
            // if selection collapsed, insert inline code
            const sel = window.getSelection();
            if (sel && !sel.isCollapsed) {
                document.execCommand('insertHTML', false, `<code>${sel.toString()}</code>`);
            } else {
                document.execCommand('formatBlock', false, '<pre>');
            }
            editor.focus();
            sync();
        });

        // Link / Unlink
        $('#linkBtn').addEventListener('click', () => {
            const url = prompt('Masukkan URL (https://...)');
            if (url) exec('createLink', url);
            editor.focus();
            sync();
        });
        $('#unlinkBtn').addEventListener('click', () => {
            exec('unlink');
            editor.focus();
            sync();
        });

        // Undo/Redo
        $('#undoBtn').addEventListener('click', () => exec('undo'));
        $('#redoBtn').addEventListener('click', () => exec('redo'));

        // Word count + autosync
        const wcSpan = $('#wc');
        const wordCount = (html) => {
            const text = html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
            return text ? text.split(' ').length : 0;
        };
        const sync = () => {
            contentField.value = editor.innerHTML;
            wcSpan.textContent = wordCount(contentField.value);
            // Auto fill meta desc jika kosong
            if (!metaDesc.value.trim()) {
                const plain = editor.innerText.replace(/\s+/g, ' ').trim();
                metaDesc.value = plain.slice(0, 160);
                updateCounts();
            }
            // autosave local
            autosave();
        };
        editor.addEventListener('input', sync);
        editor.addEventListener('keyup', (e) => {
            if (e.key === 'Tab') {
                e.preventDefault();
                exec('insertText', '\t');
            }
        });

        // ---------- Autosave (localStorage) ----------
        const KEY = 'everydo:newpost:draft';
        const autosave = () => {
            const data = {
                title: titleInput.value,
                excerpt: excerptInput.value,
                content: editor.innerHTML,
                metaTitle: metaTitle.value,
                metaDesc: metaDesc.value
            };
            try {
                localStorage.setItem(KEY, JSON.stringify(data));
            } catch (e) {}
        };
        const restore = () => {
            try {
                const raw = localStorage.getItem(KEY);
                if (!raw) return;
                const d = JSON.parse(raw);
                if (d.title) titleInput.value = d.title;
                if (d.excerpt) excerptInput.value = d.excerpt;
                if (d.content) editor.innerHTML = d.content;
                if (d.metaTitle) metaTitle.value = d.metaTitle;
                if (d.metaDesc) metaDesc.value = d.metaDesc;
                updateCounts();
                sync();
            } catch (e) {}
        };
        restore();

        // Clear autosave saat submit sukses (server redirect)
        $('#postForm').addEventListener('submit', () => {
            contentField.value = editor.innerHTML;
            try {
                localStorage.removeItem(KEY);
            } catch (e) {}
        });

        // ---------- Dropzone cover ----------
        const dz = $('#dropzone');
        const coverInput = $('#coverInput');
        const coverPreview = $('#coverPreview');

        const showPreview = (file) => {
            const reader = new FileReader();
            reader.onload = e => {
                coverPreview.src = e.target.result;
                coverPreview.classList.remove('d-none');
                coverPreview.style.maxHeight = '180px';
                coverPreview.style.marginInline = 'auto';
            };
            reader.readAsDataURL(file);
        };

        dz.addEventListener('click', () => coverInput.click());
        dz.addEventListener('dragover', e => {
            e.preventDefault();
            dz.style.borderColor = getComputedStyle(document.documentElement).getPropertyValue('--gold-1');
        });
        dz.addEventListener('dragleave', () => {
            dz.style.borderColor = 'var(--outline)';
        });
        dz.addEventListener('drop', e => {
            e.preventDefault();
            dz.style.borderColor = 'var(--outline)';
            const f = e.dataTransfer.files?.[0];
            if (f && f.type.startsWith('image/')) {
                coverInput.files = e.dataTransfer.files;
                showPreview(f);
            }
        });
        coverInput.addEventListener('change', () => {
            const f = coverInput.files?.[0];
            if (f) showPreview(f);
        });

        // ---------- Initial sync ----------
        sync();
    </script>
</body>

</html>