<?php
// api/posts-latest.php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: max-age=60, public');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/helpers.php'; // jika perlu esc(), dll

/* ======================================================
   Helper URL/Path
   - project_base_url(): menghasilkan prefix subfolder project,
     contoh dari /Portfolio_Everydo/api/posts-latest.php -> /Portfolio_Everydo
   - media_url(): jadikan path relatif -> URL di bawah base project
   - cover_src(): pilih webp > original, validasi file lokal
====================================================== */
function project_base_url(): string
{
    // SCRIPT_NAME contoh: /Portfolio_Everydo/api/posts-latest.php
    $script = $_SERVER['SCRIPT_NAME'] ?? '/';
    $apiDir = rtrim(str_replace('\\', '/', dirname($script)), '/');   // /Portfolio_Everydo/api
    $base   = rtrim(str_replace('\\', '/', dirname($apiDir)), '/');   // /Portfolio_Everydo
    return $base === '' ? '/' : $base;
}

function media_url(string $rel): string
{
    if (preg_match('#^https?://#i', $rel)) return $rel;
    $rel = str_replace('\\', '/', ltrim($rel, '/'));
    return project_base_url() . '/' . $rel; // → /{project}/uploads/...
}

function norm(?string $p): ?string
{
    if (!$p) return null;
    if (preg_match('#^https?://#i', $p)) return $p;
    return ltrim(str_replace('\\', '/', trim($p)), '/');
}

function cover_src(?string $orig, ?string $webp = null): ?string
{
    $webp = norm($webp);
    $orig = norm($orig);

    if ($webp) {
        if (preg_match('#^https?://#i', $webp)) return $webp;
        $absW = __DIR__ . '/../' . $webp;
        if (is_file($absW)) return media_url($webp);
    }
    if ($orig) {
        if (preg_match('#^https?://#i', $orig)) return $orig;
        $absO = __DIR__ . '/../' . $orig;
        if (is_file($absO)) return media_url($orig);
    }
    return null;
}

/* ======================================================
   Params
====================================================== */
$limit = max(1, min(12, (int)($_GET['limit'] ?? 6)));
$cat   = trim($_GET['cat'] ?? '');
$q     = trim($_GET['q'] ?? '');

/* ======================================================
   Build WHERE
====================================================== */
$where  = "p.status='published'";
$params = [];
$types  = "";

if ($cat !== '') {
    $where   .= " AND c.slug = ?";
    $params[] = $cat;
    $types   .= "s";
}
if ($q !== '') {
    $where   .= " AND (p.title LIKE CONCAT('%', ?, '%') OR p.excerpt LIKE CONCAT('%', ?, '%'))";
    $params[] = $q;
    $params[] = $q;
    $types   .= "ss";
}

/* ======================================================
   Query
====================================================== */
$sql = "SELECT 
          p.id, p.title, p.slug, p.excerpt,
          COALESCE(p.published_at, p.created_at) AS pubdate,
          COALESCE(c.name,'Uncategorized') AS category_name,
          COALESCE(c.slug,'uncategorized') AS category_slug,
          m.webp_path      AS media_webp,
          m.original_path  AS media_orig,
          p.cover_webp     AS post_webp,
          p.cover_original AS post_orig
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN media m ON m.id = p.cover_media_id
        WHERE {$where}
        ORDER BY COALESCE(p.published_at, p.created_at) DESC
        LIMIT ?";

$stmt = $koneksi->prepare($sql);
if ($types !== "") {
    $types2  = $types . "i";
    $params2 = array_merge($params, [$limit]);
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt->bind_param("i", $limit);
}
$stmt->execute();
$res = $stmt->get_result();

/* ======================================================
   Build JSON
====================================================== */
$base = project_base_url();
$items = [];
while ($row = $res->fetch_assoc()) {
    $cover = cover_src(
        $row['media_orig'] ?: $row['post_orig'] ?: null,
        $row['media_webp'] ?: $row['post_webp'] ?: null
    );

    $items[] = [
        'title'         => $row['title'],
        'slug'          => $row['slug'],
        'url'           => $base . '/blog-details.php?slug=' . urlencode($row['slug']),
        'cover'         => $cover,
        'date'          => date('d M Y', strtotime($row['pubdate'])),
        'category_name' => $row['category_name'],
        'category_slug' => $row['category_slug'],
        'excerpt'       => $row['excerpt'],
    ];
}
$stmt->close();

/* ======================================================
   Output
====================================================== */
echo json_encode([
    'ok'    => true,
    'count' => count($items),
    'items' => $items,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
