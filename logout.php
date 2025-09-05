<?php
require_once 'config.php';

if (isLoggedIn()) {
    // Log logout activity
    logActivity($_SESSION['admin_id'], 'Admin Logout');
}

// Destroy session
session_destroy();

// Clear session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Redirect to login page
header('Location: ' . BASE_URL . '/login.php');
exit;
?>