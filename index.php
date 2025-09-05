<?php
/**
 * IT Asset Management System - Entry Point
 * 
 * This file serves as the main entry point for the application.
 * It redirects users to the appropriate page based on their login status.
 */

require_once 'config.php';

// Check if user is logged in
if (isLoggedIn()) {
    // Redirect to dashboard
    redirect('dashboard.php');
} else {
    // Redirect to login page
    redirect('login.php');
}
?>