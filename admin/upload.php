<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/helpers.php';

header('Content-Type: application/json');
try {
    if (empty($_FILES['file'])) throw new Exception('No file');
    $up = handle_image_upload($_FILES['file']);
    // simpan media
    $stmt = $koneksi->prepare("INSERT INTO media(original_path,webp_path,mime,width,height) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sssss', $up['original_rel'], $up['webp_rel'], $up['mime'], $up['width'], $up['height']);
    $stmt->execute();
    $id = $stmt->insert_id;

    // lokasi yang dipakai editor → prefer webp
    $location = $up['webp_rel'] ?: $up['original_rel'];
    echo json_encode(['location' => '/' . $location]); // TinyMCE expects {location:url}
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
