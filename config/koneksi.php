<?php
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'everydo_blog';
$koneksi = new mysqli($host, $user, $pass, $db);
if ($koneksi->connect_errno) {
    die('DB error: ' . $koneksi->connect_error);
}
$koneksi->set_charset('utf8mb4');
