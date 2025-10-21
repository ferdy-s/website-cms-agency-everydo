<?php

/** Escape HTML */
function esc($s)
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/** Slugify aman dengan fallback jika iconv tidak tersedia */
function slugify($text)
{
    $text = (string)$text;

    // Transliterate ke ASCII jika bisa
    if (function_exists('iconv')) {
        $tmp = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($tmp !== false) $text = $tmp;
    }

    // Ganti non huruf/angka dengan dash
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // Hapus karakter non slug
    $text = preg_replace('~[^-\w]+~', '', $text);
    // Rapikan dash
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);

    $text = strtolower($text);
    if ($text === '' || $text === null) {
        // fallback acak pendek
        $text = substr(bin2hex(random_bytes(3)), 0, 6);
    }
    return $text;
}

/** Pastikan slug unik pada tabel tertentu */
function unique_slug(mysqli $db, $table, $slug, $excludeId = null)
{
    $base = $slug;
    $i = 1;
    while (true) {
        $s = $db->real_escape_string($slug);
        $q = "SELECT id FROM `{$table}` WHERE slug='{$s}' " . ($excludeId ? "AND id!=" . (int)$excludeId : "") . " LIMIT 1";
        $r = $db->query($q);
        if ($r && $r->num_rows === 0) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/** Buat excerpt aman (fallback kalau mbstring tidak ada) */
function excerpt($html, $len = 180)
{
    $t = trim(strip_tags((string)$html));
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($t, 'UTF-8') <= $len) return $t;
        return mb_substr($t, 0, $len - 3, 'UTF-8') . '...';
    } else {
        if (strlen($t) <= $len) return $t;
        return substr($t, 0, $len - 3) . '...';
    }
}

/** ISO date */
function date_iso($dt)
{
    // DATE_ATOM lebih modern; DATE_ISO8601 deprecated di versi terbaru
    return date(DATE_ATOM, strtotime($dt));
}

/** Base folder penyimpanan (absolute & relative) */
function save_dir($base = 'uploads')
{
    $ym = date('Y/m');
    $abs = realpath(__DIR__ . '/..'); // root project
    if ($abs === false) $abs = __DIR__ . '/..';
    $dirAbs = rtrim($abs, '/\\') . '/' . trim($base, '/\\') . '/' . $ym;
    if (!is_dir($dirAbs)) {
        @mkdir($dirAbs, 0775, true);
    }
    return [$dirAbs, trim($base, '/\\') . '/' . $ym]; // [abs, rel]
}

/** Konversi gambar ke WebP (jika GD support) */
function image_to_webp($srcPath, $mime, $quality = 82)
{
    if (!function_exists('imagewebp')) return [null, null, null, null];

    // Buka sumber sesuai mime
    switch ($mime) {
        case 'image/jpeg':
            if (!function_exists('imagecreatefromjpeg')) return [null, null, null, null];
            $im = @imagecreatefromjpeg($srcPath);
            break;
        case 'image/png':
            if (!function_exists('imagecreatefrompng')) return [null, null, null, null];
            $im = @imagecreatefrompng($srcPath);
            if ($im) {
                if (function_exists('imagepalettetotruecolor')) @imagepalettetotruecolor($im);
                @imagealphablending($im, true);
                @imagesavealpha($im, true);
            }
            break;
        case 'image/gif':
            if (!function_exists('imagecreatefromgif')) return [null, null, null, null];
            $im = @imagecreatefromgif($srcPath);
            break;
        default:
            return [null, null, null, null];
    }
    if (!$im) return [null, null, null, null];

    $w = imagesx($im);
    $h = imagesy($im);

    list($absDir, $relDir) = save_dir('uploads/webp');
    $name = pathinfo($srcPath, PATHINFO_FILENAME);

    // Jaga-jaga jika nama sama, tambahkan hash pendek
    $outAbs = $absDir . '/' . $name . '.webp';
    if (file_exists($outAbs)) {
        $name .= '-' . substr(sha1($srcPath . microtime(true)), 0, 6);
        $outAbs = $absDir . '/' . $name . '.webp';
    }

    @imagewebp($im, $outAbs, $quality);
    imagedestroy($im);

    $outRel = $relDir . '/' . $name . '.webp';
    return [$outAbs, $outRel, $w, $h];
}

/** Upload handler + auto-convert ke webp */
function handle_image_upload(array $file)
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception('Upload gagal');
    }

    // Deteksi MIME yang aman
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
        throw new Exception('Format harus JPG/PNG/GIF');
    }

    list($abs, $rel) = save_dir('uploads/original');
    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $basename = pathinfo($file['name'], PATHINFO_FILENAME);
    $safe     = slugify($basename) . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;

    $destAbs = $abs . '/' . $safe;
    $destRel = $rel . '/' . $safe;

    if (!@move_uploaded_file($file['tmp_name'], $destAbs)) {
        throw new Exception('Tidak bisa menyimpan file');
    }

    list($webpAbs, $webpRel, $w, $h) = image_to_webp($destAbs, $mime);

    // Jika konversi gagal, tetap isi width/height dari file asli
    if (($w === null || $h === null) && function_exists('getimagesize')) {
        $info = @getimagesize($destAbs);
        if ($info) {
            $w = $info[0];
            $h = $info[1];
        }
    }

    return [
        'original_abs' => $destAbs,
        'original_rel' => $destRel,
        'webp_abs'     => $webpAbs,
        'webp_rel'     => $webpRel,
        'mime'         => $mime,
        'width'        => $w,
        'height'       => $h
    ];
}

/** URL halaman saat ini (dipakai untuk canonical/OG) */
function current_url()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $uri    = $_SERVER['REQUEST_URI'] ?? '/';
    return $scheme . '://' . $host . $uri;
}
