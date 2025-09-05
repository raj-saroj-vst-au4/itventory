<?php
require_once __DIR__ . '/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' . APP_NAME : APP_NAME; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
    <style>
        .sidebar {
            transition: transform 0.3s ease-in-out;
        }
        .sidebar-closed {
            transform: translateX(-100%);
        }
        @media (min-width: 768px) {
            .sidebar {
                transform: translateX(0) !important;
            }
            .sidebar-closed {
                transform: translateX(0) !important;
            }
        }
        .qr-scanner {
            border: 2px dashed #3b82f6;
            border-radius: 8px;
        }
        .loading {
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        /* Ensure proper layout on desktop */
        @media (min-width: 768px) {
            .main-content {
                margin-left: 16rem; /* 256px sidebar width */
            }
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen">
    <?php if (isLoggedIn()): ?>
    <!-- Mobile Header -->
    <div class="md:hidden bg-blue-600 text-white p-4 flex justify-between items-center fixed top-0 left-0 right-0 z-50">
        <button onclick="document.getElementById('sidebar').classList.toggle('sidebar-closed')" class="text-white hover:bg-blue-700 p-2 rounded">
            <i class="fas fa-bars text-xl"></i>
        </button>
        <h1 class="text-lg font-semibold"><?php echo APP_NAME; ?></h1>
        <button id="scan-toggle" type="button" class="text-white hover:bg-blue-700 p-2 rounded">
        <i class="fas fa-qrcode text-xl"></i>
        </button>

    </div>
    
    <!-- Mobile spacer -->
    <div class="md:hidden h-16"></div>
    <?php endif; ?>

    <!-- QR Scanner Modal -->
    <div id="scanner-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg w-full max-w-md">
                <div class="p-4 border-b flex justify-between items-center">
                    <h3 class="text-lg font-semibold">Scan Asset Code</h3>
                    <button id="close-scanner" class="text-gray-500 hover:text-gray-700 p-1">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="p-4">
                    <div id="qr-reader" class="qr-scanner mb-4"></div>
                    <div id="scanner-result" class="hidden">
                        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                            <strong>Scanned Code:</strong> <span id="scanned-code"></span>
                        </div>
                        <button id="view-asset" class="w-full bg-blue-500 text-white py-2 px-4 rounded hover:bg-blue-600 transition-colors">
                            View Asset Details
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <?php if (isLoggedIn()): ?>
    <div id="sidebar" class="sidebar sidebar-closed fixed inset-y-0 left-0 z-40 w-64 bg-gray-800 text-white">
        <div class="flex flex-col h-full">
            <!-- Sidebar Header -->
            <div class="p-4 border-b border-gray-700">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-bold"><?php echo APP_NAME; ?></h2>
                    <button id="sidebar-close" class="md:hidden text-gray-400 hover:text-white">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            
            <!-- Navigation -->
            <div class="flex-1 overflow-y-auto py-8">
                <nav class="space-y-2 px-4">
                    <a href="<?php echo BASE_URL; ?>/dashboard.php" 
                       class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'bg-gray-700' : ''; ?>">
                        <i class="fas fa-tachometer-alt mr-3"></i>
                        <span>Dashboard</span>
                    </a>
                    
                    <div class="mt-6">
                        <h3 class="text-gray-400 text-sm font-semibold uppercase tracking-wide px-3 mb-3">Assets</h3>
                        <a href="<?php echo BASE_URL; ?>/assets/index.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'assets') !== false ? 'bg-gray-700' : ''; ?>">
                            <i class="fas fa-laptop mr-3"></i>
                            <span>IT Assets</span>
                        </a>
                        <a href="<?php echo BASE_URL; ?>/assignments/index.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'assignments') !== false ? 'bg-gray-700' : ''; ?>">
                            <i class="fas fa-user-tag mr-3"></i>
                            <span>Assignments</span>
                        </a>
                        <a href="<?php echo BASE_URL; ?>/repairs/index.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'repairs') !== false ? 'bg-gray-700' : ''; ?>">
                            <i class="fas fa-tools mr-3"></i>
                            <span>Repairs</span>
                        </a>
                    </div>
                    
                    <div class="mt-6">
                        <h3 class="text-gray-400 text-sm font-semibold uppercase tracking-wide px-3 mb-3">Management</h3>
                        <a href="<?php echo BASE_URL; ?>/users/index.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'users') !== false ? 'bg-gray-700' : ''; ?>">
                            <i class="fas fa-users mr-3"></i>
                            <span>Users</span>
                        </a>
                        <a href="<?php echo BASE_URL; ?>/vendors/index.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors <?php echo strpos($_SERVER['PHP_SELF'], 'vendors') !== false ? 'bg-gray-700' : ''; ?>">
                            <i class="fas fa-building mr-3"></i>
                            <span>Vendors</span>
                        </a>
                    </div>
                    
                    <div class="mt-6">
                        <h3 class="text-gray-400 text-sm font-semibold uppercase tracking-wide px-3 mb-3">Reports</h3>
                        <a href="<?php echo BASE_URL; ?>/reports/activity.php" 
                           class="flex items-center px-3 py-2 rounded-lg hover:bg-gray-700 transition-colors">
                            <i class="fas fa-list mr-3"></i>
                            <span>Activity Logs</span>
                        </a>

                    </div>
                </nav>
            </div>
            
            <!-- User Menu -->
            <div class="p-4 border-t border-gray-700">
                <div class="flex items-center justify-between">
                    <div class="flex items-center min-w-0">
                        <i class="fas fa-user-circle text-gray-400 mr-2 flex-shrink-0"></i>
                        <span class="text-sm truncate"><?php echo sanitize($_SESSION['admin_username'] ?? 'Admin'); ?></span>
                    </div>
                    <a href="<?php echo BASE_URL; ?>/logout.php" 
                       class="text-red-400 hover:text-red-300 p-1 rounded transition-colors ml-2"
                       title="Logout">
                        <i class="fas fa-sign-out-alt"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar Overlay for mobile -->
    <div id="sidebar-overlay" class="fixed inset-0 bg-black opacity-50 z-30 hidden md:hidden"></div>
    <?php endif; ?>

    <!-- Main Content -->
    <div class="<?php echo isLoggedIn() ? 'main-content' : ''; ?>">
        <?php if (isLoggedIn()): ?>
        <!-- Desktop Header -->
        <div class="hidden md:block bg-white shadow-sm border-b border-gray-200">
            <div class="px-6 py-4 flex justify-between items-center">
                <div class="flex items-center space-x-4">
                    <h1 class="text-2xl font-semibold text-gray-800">
                        <?php echo isset($page_title) ? $page_title : 'Dashboard'; ?>
                    </h1>
                </div>
                <div class="flex items-center space-x-4">
                    <button id="desktop-scan" class="bg-blue-500 text-white px-4 py-2 rounded-lg hover:bg-blue-600 flex items-center transition-colors">
                        <i class="fas fa-qrcode mr-2"></i>
                        Scan Asset
                    </button>
                    <div class="relative">
                        <div class="flex items-center text-gray-700">
                            <i class="fas fa-user-circle text-xl mr-2"></i>
                            <span><?php echo sanitize($_SESSION['admin_username'] ?? 'Admin'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Page Content -->
        <main class="p-4 md:p-6">
            <!-- Flash Messages -->
            <?php if (isset($_SESSION['success'])): ?>
            <div class="notification bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                <i class="fas fa-check-circle mr-2"></i>
                <?php echo sanitize($_SESSION['success']); unset($_SESSION['success']); ?>
            </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
            <div class="notification bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                <i class="fas fa-exclamation-circle mr-2"></i>
                <?php echo sanitize($_SESSION['error']); unset($_SESSION['error']); ?>
            </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['info'])): ?>
            <div class="notification bg-blue-100 border border-blue-400 text-blue-700 px-4 py-3 rounded mb-4">
                <i class="fas fa-info-circle mr-2"></i>
                <?php echo sanitize($_SESSION['info']); unset($_SESSION['info']); ?>
            </div>
            <?php endif; ?>

