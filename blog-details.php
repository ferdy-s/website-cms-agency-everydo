<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/core/helpers.php'; // esc(), slugify(), dll

// -------- Helpers lokal --------
function cover_src($pathRaw)
{
  if (!$pathRaw) return 'assets/img/post_5.jpeg';
  if (preg_match('/\.webp$/i', $pathRaw)) return $pathRaw;
  $ext  = pathinfo($pathRaw, PATHINFO_EXTENSION);
  $webp = preg_replace('/\.' . preg_quote($ext, '/') . '$/i', '.webp', $pathRaw);
  if ($webp && @is_file(__DIR__ . '/' . $webp)) return $webp;
  return $pathRaw;
}
function dt($ts)
{
  if (!$ts) return '';
  return date('d M Y', strtotime($ts));
}
if (!function_exists('current_url')) {
  function current_url()
  {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $uri    = $_SERVER['REQUEST_URI'] ?? '/blog-details.php';
    return "{$scheme}://{$host}{$uri}";
  }
}

// -------- Ambil slug --------
$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
  http_response_code(404);
  die('Post not found');
}

// -------- Ambil detail post --------
$sql = "SELECT p.*, 
               COALESCE(m.webp_path, m.original_path) AS cover_url,
               COALESCE(p.published_at, p.created_at) AS pubdate,
               c.name AS category_name, c.slug AS category_slug
        FROM posts p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN media m ON m.id = p.cover_media_id
        WHERE p.slug = ? AND p.status='published'
        LIMIT 1";

$stmt = $koneksi->prepare($sql);
$stmt->bind_param('s', $slug);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();

if (!$post) {
  http_response_code(404);
  die('Post not found');
}

// -------- Galeri opsional --------
$gallery = [];
if ($koneksi->query("SHOW TABLES LIKE 'post_images'")->num_rows > 0) {
  $stmtG = $koneksi->prepare("SELECT path FROM post_images WHERE post_id=? ORDER BY sort_order ASC, id ASC");
  $stmtG->bind_param('i', $post['id']);
  $stmtG->execute();
  $gallery = $stmtG->get_result()->fetch_all(MYSQLI_ASSOC);
}

// -------- Sidebar data --------
$cats = $koneksi->query("SELECT name, slug FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$recent = $koneksi->query("
  SELECT title, slug,
         COALESCE(cover_webp, cover_original) AS cover_url,
         COALESCE(published_at, created_at)   AS published_at
  FROM posts
  WHERE status='published' AND id <> " . (int)$post['id'] . "
  ORDER BY COALESCE(published_at, created_at) DESC
  LIMIT 4
")->fetch_all(MYSQLI_ASSOC);

// -------- SEO meta --------
$bodyHtml = $post['content_html'] ?? $post['content'] ?? '';
$seoTitle = $post['title'] . ' — Everydo';
$seoDesc  = $post['excerpt'] ?: mb_substr(strip_tags($bodyHtml), 0, 160);
$seoImage = cover_src($post['cover_url']);
$canonical = current_url();

// JSON-LD Article
$ld = [
  "@context" => "https://schema.org",
  "@type"    => "Article",
  "headline" => $post['title'],
  "datePublished" => $post['published_at'] ?: $post['created_at'],
  "dateModified"  => $post['updated_at'] ?: $post['published_at'] ?: $post['created_at'],
  "image" => [$seoImage],
  "author" => [
    "@type" => "Organization",
    "name"  => "Everydo Agency"
  ],
  "publisher" => [
    "@type" => "Organization",
    "name"  => "Everydo Agency",
    "logo"  => ["@type" => "ImageObject", "url" => "assets/img/logo.png"]
  ],
  "description" => $seoDesc
];
?>
<!DOCTYPE html>
<html class="no-js" lang="en">

<head>
  <!-- Meta Tags -->
  <meta charset="utf-8">
  <meta http-equiv="x-ua-compatible" content="ie=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="author" content="Everydo">

  <!-- Favicon Icon -->
  <link rel="icon" href="assets/img/title.png">

  <!-- Site Title -->
  <title><?= esc($seoTitle) ?></title>
  <meta name="description" content="<?= esc($seoDesc) ?>">
  <link rel="canonical" href="<?= esc($canonical) ?>">

  <!-- Open Graph / Twitter -->
  <meta property="og:type" content="article">
  <meta property="og:title" content="<?= esc($post['title']) ?>">
  <meta property="og:description" content="<?= esc($seoDesc) ?>">
  <meta property="og:image" content="<?= esc($seoImage) ?>">
  <meta property="og:url" content="<?= esc($canonical) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <script type="application/ld+json">
    <?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  </script>

  <!-- Styles -->
  <link rel="stylesheet" href="assets/css/plugins/bootstrap.min.css">
  <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css">
  <link rel="stylesheet" href="assets/css/plugins/slick.css">
  <link rel="stylesheet" href="assets/css/plugins/lightgallery.min.css">
  <link rel="stylesheet" href="assets/css/plugins/animate.css">
  <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
  <div class="cs-preloader cs-center">
    <div class="cs-preloader_in"></div>
  </div>

  <!-- ===== Header (inline) ===== -->
  <header class="cs-site_header cs-style1 text-uppercase cs-sticky_header">
    <div class="cs-main_header">
      <div class="container">
        <div class="cs-main_header_in">
          <div class="cs-main_header_left">
            <a class="cs-site_branding" href="index.html">
              <img src="assets/img/logo.png" alt="Logo">
            </a>
          </div>
          <div class="cs-main_header_center">
            <div class="cs-nav cs-primary_font cs-medium">
              <ul class="cs-nav_list">
                <li class="menu-item- cs-mega_menu"><a href="index.html" data-key="home">Home</a></li>
                <li><a href="about.html" data-key="about">About</a></li>
                <li class="menu-item-has-children">
                  <a href="#" data-key="services">Services</a>
                  <ul>
                    <li><a href="web.html">Website Development</a></li>
                    <li><a href="app.html">Application Development</a></li>
                    <li><a href="branding.html">Branding</a></li>
                    <li><a href="photo.html">Photography & Videography</a></li>
                    <li><a href="digmar.html">Digital Marketing</a></li>
                  </ul>
                </li>
                <li class="menu-item-">
                  <a href="portfolio.html" data-key="portfolio">Portfolio</a>
                </li>
                <li class="menu-item-">
                  <a href="blog.php" data-key="blog">Blog</a>
                </li>
                <li><a href="contact.html" id="translate-btn" class="menu-item-">Contact</a></li>
              </ul>
            </div>
          </div>
          <div class="cs-main_header_right">
            <div class="cs-toolbox">
              <span class="cs-icon_btn"><span class="cs-icon_btn_in"><span></span><span></span><span></span><span></span></span></span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </header>
  <!-- /Header -->

  <!-- ===== Hero ===== -->
  <div class="cs-page_heading cs-style1 cs-center text-center cs-bg" data-src="assets/img/web_hero.jpg">
    <div class="container">
      <div class="cs-page_heading_in">
        <h1 class="cs-page_title cs-font_50 cs-white_color">Blog</h1>
        <ol class="breadcrumb text-uppercase">
          <li class="breadcrumb-item"><a href="index.html">Home</a></li>
          <li class="breadcrumb-item active">Detail Blog</li>
        </ol>
      </div>
    </div>
  </div>

  <div class="cs-height_150 cs-height_lg_80"></div>

  <!-- ===== Blog Detail ===== -->
  <section>
    <div class="container">
      <div class="row">
        <!-- Konten -->
        <div class="col-lg-8">
          <div class="cs-post cs-style2">
            <div class="cs-post_thumb cs-radius_15">
              <img src="<?= esc(cover_src($post['cover_url'])) ?>" alt="<?= esc($post['title']) ?>" class="w-100 cs-radius_15" loading="lazy">
            </div>
            <div class="cs-post_info">
              <div class="cs-post_meta cs-style1 cs-ternary_color cs-semi_bold cs-primary_font" style="text-transform: uppercase;">
                <span class="cs-posted_by"><?= esc(dt($post['pubdate'])) ?></span>
                <?php if (!empty($post['category_name'])): ?>
                  <a href="blog.php?cat=<?= urlencode($post['category_slug'] ?: slugify($post['category_name'])) ?>" class="cs-post_avatar">
                    <?= esc($post['category_name']) ?>
                  </a>
                <?php endif; ?>
              </div>

              <h2 class="cs-post_title"><?= esc($post['title']) ?></h2>

              <?php if (!empty($post['excerpt'])): ?>
                <p><?= esc($post['excerpt']) ?></p>
              <?php endif; ?>

              <div class="cs-post_content">
                <?= $bodyHtml /* HTML dari CMS (pastikan sudah tersanitasi saat save) */ ?>
              </div>

              <?php if (!empty($gallery)): ?>
                <div class="row mt-3">
                  <?php foreach ($gallery as $i => $g): if ($i >= 2) break; ?>
                    <div class="col-md-6">
                      <img src="<?= esc(cover_src($g['path'])) ?>" alt="Blog Details Image" class="cs-radius_15 w-100" loading="lazy">
                      <div class="cs-height_45 cs-height_lg_45"></div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if (!empty($post['excerpt'])): ?>
                <h3><?= esc($post['title']) ?></h3>
                <p><?= esc($post['excerpt']) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- Komentar (statis) -->
          <!-- ===== Bagikan artikel (ikon + responsif, full inline style) ===== -->


        </div>

        <!-- Sidebar -->
        <div class="col-xl-3 col-lg-4 offset-xl-1">
          <div class="cs-height_0 cs-height_lg_80"></div>
          <div class="cs-sidebar cs-right_sidebar cs-accent_5_bg_2">
            <div class="cs-sidebar_item author_search text-center">
              <div class="cs-author_card">
                <img src="assets/img/avatar_1.png" alt="Author">
                <h3>Everydo News</h3>
                <p>Informasi terbaru dan terupdate seputar perkembangan dunia teknologi dan kreatif.</p>
              </div>
            </div>

            <div class="cs-sidebar_item widget_search">
              <h4 class="cs-sidebar_widget_title">Search</h4>
              <form class="cs-sidebar_search" action="blog.php" method="get">
                <input type="text" name="q" placeholder="Search...">
                <button class="cs-sidebar_search_btn" aria-label="Search">
                  <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M11.4351 10.0629H10.7124L10.4563 9.81589C11.3528 8.77301 11.8925 7.4191 11.8925 5.94625C11.8925 2.66209 9.23042 0 5.94625 0C2.66209 0 0 2.66209 0 5.94625C0 9.23042 2.66209 11.8925 5.94625 11.8925C7.4191 11.8925 8.77301 11.3528 9.81589 10.4563L10.0629 10.7124V11.4351L14.6369 16L16 14.6369L11.4351 10.0629ZM5.94625 10.0629C3.66838 10.0629 1.82962 8.22413 1.82962 5.94625C1.82962 3.66838 3.66838 1.82962 5.94625 1.82962C8.22413 1.82962 10.0629 3.66838 10.0629 5.94625C10.0629 8.22413 8.22413 10.0629 5.94625 10.0629Z" fill="currentColor" />
                  </svg>
                </button>
              </form>
            </div>

            <div class="cs-sidebar_item widget_categories">
              <h4 class="cs-sidebar_widget_title">Categories</h4>
              <ul>
                <?php foreach ($cats as $c): ?>
                  <li class="cat-item"><a href="blog.php?cat=<?= urlencode($c['slug']) ?>"><?= esc($c['name']) ?></a></li>
                <?php endforeach; ?>
              </ul>
            </div>
            <?php
            // Ambil 5 posting terbaru yang published, join ke media
            $sql = "
  SELECT
    p.title,
    p.slug,
    p.published_at,
    -- urutan prioritas cover: media.webp -> post.cover_webp -> media.original -> post.cover_original
    COALESCE(m.webp_path, p.cover_webp, m.original_path, p.cover_original) AS cover_path,
    COALESCE(NULLIF(m.alt_text, ''), p.title) AS alt_text
  FROM posts p
  LEFT JOIN media m ON m.id = p.cover_media_id
  WHERE p.status = 'published'
  ORDER BY p.published_at DESC, p.id DESC
  LIMIT 5
";

            $res = $koneksi->query($sql);
            $recent = [];
            if ($res) {
              while ($row = $res->fetch_assoc()) {
                $recent[] = $row;
              }
            }
            ?>

            <div class="cs-sidebar_item">
              <h4 class="cs-sidebar_widget_title">Recent Posts</h4>
              <ul class="cs-recent_posts">
                <?php foreach ($recent as $r): ?>
                  <li>
                    <div class="cs-recent_post">
                      <a href="blog-details.php?slug=<?= urlencode($r['slug']) ?>" class="cs-recent_post_thumb" aria-label="<?= esc($r['title']) ?>">
                        <div
                          class="cs-recent_post_thumb_in cs-bg"
                          data-src="<?= esc(cover_src($r['cover_path'])) ?>"
                          role="img"
                          aria-label="<?= esc($r['alt_text']) ?>">
                        </div>
                      </a>
                      <div class="cs-recent_post_info">
                        <h3 class="cs-recent_post_title">
                          <a href="blog-details.php?slug=<?= urlencode($r['slug']) ?>"><?= esc($r['title']) ?></a>
                        </h3>
                        <div class="cs-recent_post_date cs-primary_40_color"><?= esc(dt($r['published_at'])) ?></div>
                      </div>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <style>
              .cs-recent_post_title {
                font-size: 14px;
                /* sesuaikan */
                line-height: 1.4;
                /* biar rapi */
                display: -webkit-box;
                -webkit-line-clamp: 2;
                line-clamp: 2;
                /* paksa jadi max 2 baris */
                -webkit-box-orient: vertical;
                overflow: hidden;
                text-overflow: ellipsis;
                min-height: calc(1.4em * 2);
                /* jaga tinggi tetap 2 baris meski teks pendek */
              }
            </style>
            <?php
            /* --- TAGS (TOP/POPULAR) --- */
            /* Jika $tags belum disiapkan, ambil dari DB */
            if (!isset($tags) || !is_array($tags)) {
              $tags = [];
              $sql = "
        SELECT t.id, t.name, t.slug, COUNT(pt.post_id) AS posts_count
        FROM tags t
        JOIN post_tags pt ON pt.tag_id = t.id
        JOIN posts p      ON p.id = pt.post_id
        WHERE p.status = 'published'
          AND (p.published_at IS NULL OR p.published_at <= NOW())
        GROUP BY t.id, t.name, t.slug
        ORDER BY posts_count DESC, t.name ASC
        LIMIT 16
    ";
              if ($res = $koneksi->query($sql)) {
                while ($row = $res->fetch_assoc()) {
                  $tags[] = $row;
                }
              }
            }
            ?>

            <!-- Sidebar: Tag Cloud -->
            <div class="cs-sidebar_item">
              <h4 class="cs-sidebar_widget_title">Tags</h4>
              <ul class="cs-tag_cloud">
                <?php foreach ($tags as $t): ?>
                  <li>
                    <a class="cs-tag"
                      href="blog.php?tag=<?= urlencode($t['slug']) // ganti rute jika pakai path lain 
                                          ?>"
                      title="<?= esc($t['name']) ?>">
                      <i class="fa-solid fa-hashtag" aria-hidden="true"></i>
                      <span><?= esc($t['name']) ?></span>
                      <span class="cs-tag_count"><?= (int)$t['posts_count'] ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div style="margin-top:28px;padding:22px;">
              <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:stretch;">
                <!-- Facebook -->
                <a aria-label="Bagikan ke Facebook" target="_blank" rel="noopener"
                  href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($shareUrl) ?>"
                  onmouseover="this.style.background='#1778F2';this.style.borderColor='transparent';this.style.color='#fff'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;">
                  <i class="fa-brands fa-facebook-f" style="font-size:18px;line-height:1;"></i>
                  <span style="line-height:1;">Facebook</span>
                </a>

                <!-- X (Twitter) -->
                <a aria-label="Bagikan ke X" target="_blank" rel="noopener"
                  href="https://twitter.com/intent/tweet?url=<?= urlencode($shareUrl) ?>&text=<?= urlencode($post['title']) ?>"
                  onmouseover="this.style.background='#000';this.style.borderColor='transparent';this.style.color='#fff'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;">
                  <i class="fa-brands fa-x-twitter" style="font-size:18px;line-height:1;"></i>
                  <span style="line-height:1;">X</span>
                </a>

                <!-- LinkedIn -->
                <a aria-label="Bagikan ke LinkedIn" target="_blank" rel="noopener"
                  href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($shareUrl) ?>"
                  onmouseover="this.style.background='#0A66C2';this.style.borderColor='transparent';this.style.color='#fff'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;">
                  <i class="fa-brands fa-linkedin-in" style="font-size:18px;line-height:1;"></i>
                  <span style="line-height:1;">LinkedIn</span>
                </a>

                <!-- WhatsApp -->
                <a aria-label="Bagikan ke WhatsApp" target="_blank" rel="noopener"
                  href="https://api.whatsapp.com/send?text=<?= urlencode($post['title'] . ' ' . $shareUrl) ?>"
                  onmouseover="this.style.background='#25D366';this.style.borderColor='transparent';this.style.color='#001'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;">
                  <i class="fa-brands fa-whatsapp" style="font-size:19px;line-height:1;"></i>
                  <span style="line-height:1;">WhatsApp</span>
                </a>

                <!-- Telegram -->
                <a aria-label="Bagikan ke Telegram" target="_blank" rel="noopener"
                  href="https://t.me/share/url?url=<?= urlencode($shareUrl) ?>&text=<?= urlencode($post['title']) ?>"
                  onmouseover="this.style.background='#229ED9';this.style.borderColor='transparent';this.style.color='#fff'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;">
                  <i class="fa-brands fa-telegram" style="font-size:18px;line-height:1;"></i>
                  <span style="line-height:1;">Telegram</span>
                </a>

                <!-- Salin link -->
                <button type="button" aria-label="Salin tautan artikel"
                  onclick="navigator.clipboard.writeText('<?= $shareUrl ?>'); this.querySelector('span').textContent='Tersalin!'; setTimeout(()=>this.querySelector('span').textContent='Salin Link',1600)"
                  onmouseover="this.style.background='#9b5eff';this.style.borderColor='transparent';this.style.color='#0b0f1a'"
                  onmouseout="this.style.background='#0f131a';this.style.borderColor='rgba(255,255,255,.08)';this.style.color='#e9e9ee'"
                  style="flex:1 1 160px;display:flex;align-items:center;justify-content:center;gap:10px;padding:12px 16px;min-height:48px;border-radius:14px;border:1px solid rgba(255,255,255,.08);background:#0f131a;color:#e9e9ee;text-decoration:none;font-weight:800;cursor:pointer;">
                  <i class="fa-solid fa-link" style="font-size:18px;line-height:1;"></i>
                  <span style="line-height:1;">Salin Link</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="cs-height_150 cs-height_lg_80"></div>

  <!-- ===== CTA (inline) ===== -->
  <section>
    <div class="container">
      <div class="cs-cta cs-style1 cs-bg text-center cs-shape_wrap_1 cs-position_1" data-src="assets/img/cta_bg.jpeg">
        <div class="cs-shape_1"></div>
        <div class="cs-shape_1"></div>
        <div class="cs-shape_1"></div>
        <div class="cs-cta_in">
          <h2 class="cs-cta_title cs-semi_bold cs-m0">Let's discuss and <br>create something <i>great</i> together</h2>
          <div class="cs-height_70 cs-height_lg_30"></div>
          <a href="contact.html" class="cs-text_btn">
            <span>Schedule a Meeting Now</span>
            <svg width="26" height="12" viewBox="0 0 26 12" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M25.5307 6.53033C25.8236 6.23744 25.8236 5.76256 25.5307 5.46967L20.7577 0.696699C20.4648 0.403806 19.99 0.403806 19.6971 0.696699C19.4042 0.989593 19.4042 1.46447 19.6971 1.75736L23.9397 6L19.6971 10.2426C19.4042 10.5355 19.4042 11.0104 19.6971 11.3033C19.99 11.5962 20.4648 11.5962 20.7577 11.3033L25.5307 6.53033ZM0.000366211 6.75H25.0004V5.25H0.000366211V6.75Z" fill="currentColor" />
            </svg>
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- ===== Footer (inline) ===== -->
  <footer class="cs-fooer">
    <div class="cs-fooer_main">
      <div class="container">
        <div class="row">
          <div class="col-lg-3 col-sm-6">
            <div class="cs-footer_item">
              <div class="cs-text_widget">
                <h2 class="cs-widget_title">About</h2>
                <p> <b>Welcome to Everydo Agency</b>
                  your trusted partner in digital innovation. We specialize in building websites, mobile apps, branding, and creative strategies that help businesses grow and stand out.
                </p>
              </div>
              <div class="cs-social_btns cs-style1">
                <a href="#" class="cs-center">
                  <svg width="15" height="15" viewBox="0 0 15 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M4.04799 13.7497H1.45647V5.4043H4.04799V13.7497ZM2.75084 4.2659C1.92215 4.2659 1.25 3.57952 1.25 2.75084C1.25 2.35279 1.40812 1.97105 1.68958 1.68958C1.97105 1.40812 2.35279 1.25 2.75084 1.25C3.14888 1.25 3.53063 1.40812 3.81209 1.68958C4.09355 1.97105 4.25167 2.35279 4.25167 2.75084C4.25167 3.57952 3.57924 4.2659 2.75084 4.2659ZM13.7472 13.7497H11.1613V9.68722C11.1613 8.71903 11.1417 7.4774 9.81389 7.4774C8.46652 7.4774 8.26004 8.5293 8.26004 9.61747V13.7497H5.67132V5.4043H8.15681V6.54269H8.19308C8.53906 5.887 9.38421 5.19503 10.6451 5.19503C13.2679 5.19503 13.75 6.92215 13.75 9.16546V13.7497H13.7472Z" fill="white" />
                  </svg>
                </a>
                <a href="#" class="cs-center">
                  <svg width="13" height="11" viewBox="0 0 13 11" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M11.4651 2.95396C11.4731 3.065 11.4731 3.17606 11.4731 3.2871C11.4731 6.67383 8.89535 10.5761 4.18402 10.5761C2.73255 10.5761 1.38421 10.1557 0.25 9.42608C0.456226 9.44986 0.654494 9.4578 0.868655 9.4578C2.06629 9.4578 3.16879 9.0533 4.04918 8.36326C2.92291 8.33946 1.97906 7.60183 1.65386 6.5866C1.81251 6.61038 1.97112 6.62624 2.1377 6.62624C2.36771 6.62624 2.59774 6.59451 2.81188 6.53901C1.63802 6.30105 0.757595 5.26996 0.757595 4.02472V3.99301C1.09864 4.18336 1.49524 4.30233 1.91558 4.31818C1.22554 3.85814 0.773464 3.07294 0.773464 2.1846C0.773464 1.70872 0.900344 1.27249 1.12244 0.891774C2.38355 2.44635 4.27919 3.46156 6.40481 3.57262C6.36516 3.38226 6.34136 3.184 6.34136 2.9857C6.34136 1.57388 7.4835 0.423828 8.90323 0.423828C9.64086 0.423828 10.3071 0.733156 10.7751 1.23284C11.354 1.1218 11.9093 0.907643 12.401 0.614185C12.2106 1.20906 11.8061 1.70875 11.2748 2.02598C11.7903 1.97049 12.29 1.82769 12.75 1.62942C12.4011 2.13702 11.9648 2.5891 11.4651 2.95396V2.95396Z" fill="white" />
                  </svg>
                </a>
                <a href="#" class="cs-center">
                  <svg width="13" height="9" viewBox="0 0 13 9" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12.4888 1.48066C12.345 0.939353 11.9215 0.513038 11.3837 0.368362C10.4089 0.105469 6.5 0.105469 6.5 0.105469C6.5 0.105469 2.59116 0.105469 1.61633 0.368362C1.07853 0.513061 0.65496 0.939353 0.5112 1.48066C0.25 2.4618 0.25 4.50887 0.25 4.50887C0.25 4.50887 0.25 6.55595 0.5112 7.53709C0.65496 8.0784 1.07853 8.48695 1.61633 8.63163C2.59116 8.89452 6.5 8.89452 6.5 8.89452C6.5 8.89452 10.4088 8.89452 11.3837 8.63163C11.9215 8.48695 12.345 8.0784 12.4888 7.53709C12.75 6.55595 12.75 4.50887 12.75 4.50887C12.75 4.50887 12.75 2.4618 12.4888 1.48066V1.48066ZM5.22158 6.36746V2.65029L8.48861 4.50892L5.22158 6.36746V6.36746Z" fill="white" />
                  </svg>
                </a>
                <a href="#" class="cs-center">
                  <svg width="13" height="13" viewBox="0 0 13 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M2.87612 8.149C2.87612 8.87165 2.28571 9.46205 1.56306 9.46205C0.840402 9.46205 0.25 8.87165 0.25 8.149C0.25 7.42634 0.840402 6.83594 1.56306 6.83594H2.87612V8.149ZM3.53795 8.149C3.53795 7.42634 4.12835 6.83594 4.851 6.83594C5.57366 6.83594 6.16406 7.42634 6.16406 8.149V11.4369C6.16406 12.1596 5.57366 12.75 4.851 12.75C4.12835 12.75 3.53795 12.1596 3.53795 11.4369V8.149ZM4.851 2.87612C4.12835 2.87612 3.53795 2.28571 3.53795 1.56306C3.53795 0.840402 4.12835 0.25 4.851 0.25C5.57366 0.25 6.16406 0.840402 6.16406 1.56306V2.87612H4.851V2.87612ZM4.851 3.53795C5.57366 3.53795 6.16406 4.12835 6.16406 4.851C6.16406 5.57366 5.57366 6.16406 4.851 6.16406H1.56306C0.840402 6.16406 0.25 5.57366 0.25 4.851C0.25 4.12835 0.840402 3.53795 1.56306 3.53795H4.851V3.53795ZM10.1239 4.851C10.1239 4.12835 10.7143 3.53795 11.4369 3.53795C12.1596 3.53795 12.75 4.12835 12.75 4.851C12.75 5.57366 12.1596 6.16406 11.4369 6.16406H10.1239V4.851V4.851ZM9.46205 4.851C9.46205 5.57366 8.87165 6.16406 8.149 6.16406C7.42634 6.16406 6.83594 5.57366 6.83594 4.851V1.56306C6.83594 0.840402 7.42634 0.25 8.149 0.25C8.87165 0.25 9.46205 0.840402 9.46205 1.56306V4.851V4.851ZM8.149 10.1239C8.87165 10.1239 9.46205 10.7143 9.46205 11.4369C9.46205 12.1596 8.87165 12.75 8.149 12.75C7.42634 12.75 6.83594 12.1596 6.83594 11.4369V10.1239H8.149ZM8.149 9.46205C7.42634 9.46205 6.83594 8.87165 6.83594 8.149C6.83594 7.42634 7.42634 6.83594 8.149 6.83594H11.4369C12.1596 6.83594 12.75 7.42634 12.75 8.149C12.75 8.87165 12.1596 9.46205 11.4369 9.46205H8.149Z" fill="white" />
                  </svg>
                </a>
              </div>
            </div>
          </div>
          <div class="col-lg-2 col-sm-6">
            <div class="cs-footer_item">
              <h2 class="cs-widget_title">Services</h2>
              <ul class="cs-menu_widget cs-mp0">
                <li>
                  <a href="branding.html">Branding</a>
                </li>
                <li>
                  <a href="web.html">Web Development</a>
                </li>
                <li>
                  <a href="app.html">App Development</a>
                </li>
                <li>
                  <a href="digmar.html">Digital Marketing</a>
                </li>
                <li>
                  <a href="photo.html">Photography & Videography</a>
                </li>
              </ul>
            </div>
          </div>
          <div class="col-lg-4 col-sm-9">
            <div class="cs-footer_item">
              <h2 class="cs-widget_title">Contact Us</h2>
              <ul class="cs-menu_widget cs-mp0">
                <li><b>Alamat :</b> Ruko 92 Avenix Blok F No. 5, Kabupaten Tangerang, Banten 15339</li>
                <li><b>No Telepon :</b> 0882-93295317</li>
                <li><b>Email :</b> everydo@rftdigitalsolution.com</li>
              </ul>
            </div>
          </div>
          <div class="col-lg-3 col-sm-6">
            <div class="cs-footer_item">
              <h2 class="cs-widget_title">Direct Messages</h2>
              <div class="cs-newsletter cs-style1">
                <form action="#" class="cs-newsletter_form">
                  <input type="email" class="cs-newsletter_input" placeholder="example@gmail.com">
                  <button class="cs-newsletter_btn">
                    <span>Send</span>
                  </button>
                </form>
                <div class="cs-newsletter_text"> Feel free to send us a direct message — we are ready to assist you with any questions or project needs.
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="container">
      <div class="cs-bottom_footer">
        <div class="cs-bottom_footer_left">
          <div class="cs-copyright">Copyright © 2025 Everydo Agency.</div>
        </div>
        <div class="cs-bottom_footer_right">
          <ul class="cs-footer_links cs-mp0">
            <li>
              <a href="">Terms of Use</a>
            </li>
            <li>
              <a href="">Privacy Policy</a>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </footer>

  <span class="cs-scrollup">
    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
      <path d="M0 10L1.7625 11.7625L8.75 4.7875V20H11.25V4.7875L18.225 11.775L20 10L10 0L0 10Z" fill="currentColor" />
    </svg>
  </span>

  <!-- Scripts -->
  <script src="assets/js/plugins/jquery-3.6.0.min.js"></script>
  <script src="assets/js/plugins/isotope.pkg.min.js"></script>
  <script src="assets/js/plugins/jquery.slick.min.js"></script>
  <script src="assets/js/plugins/jquery.counter.min.js"></script>
  <script src="assets/js/plugins/lightgallery.min.js"></script>
  <script src="assets/js/plugins/wow.min.js"></script>
  <script src="assets/js/plugins/gsap.min.js"></script>
  <script src="assets/js/main.js"></script>
</body>

</html>