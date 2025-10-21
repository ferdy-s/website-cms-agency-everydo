<?php
session_start();
function require_login()
{
    if (empty($_SESSION['uid'])) {
        header('Location: /admin/login.php');
        exit;
    }
}
function is_admin()
{
    return ($_SESSION['role'] ?? '') === 'admin';
}
