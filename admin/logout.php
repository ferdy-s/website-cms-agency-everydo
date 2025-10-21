<?php
// admin/logout.php
// Pastikan sesi dibuka sebelum dihancurkan
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// kosongkan data sesi
$_SESSION = [];

// hapus cookie sesi (jika ada)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// hancurkan sesi
session_destroy();

// Redirect DINAMIS ke login.php di folder yang sama (admin)
$base = rtrim(dirname($_SERVER['PHP_SELF']), '/\\'); // contoh: /everydo/admin
header('Location: ' . $base . '/login.php');
exit;
