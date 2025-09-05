<?php
require_once 'config.php';
requireLogin();

$page_title = 'Dashboard';

// Get dashboard statistics
try {
    // Total assets
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM it_assets");
    $totalAssets = $stmt->fetch()['total'];

    // Total users
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE status = 'active'");
    $totalUsers = $stmt->fetch()['total'];

    // Total vendors
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM vendors WHERE status = 'active'");
    $totalVendors = $stmt->fetch()['total'];

    // Active assignments
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM asset_assignments WHERE status = 'active'");
    $activeAssignments = $stmt->fetch()['total'];

    // Assets by type
    $stmt = $pdo->query("
        SELECT asset_type, COUNT(*) as count 
        FROM it_assets 
        GROUP BY asset_type
        ORDER BY count DESC
    ");
    $assetsByType = $stmt->fetchAll();

    // Recent activity
    $stmt = $pdo->prepare("
        SELECT al.*, a.username 
        FROM activity_logs al
        JOIN admins a ON al.admin_id = a.id
        ORDER BY al.created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $recentActivity = $stmt->fetchAll();

    // Assets needing attention (warranty expiring, repairs needed)
    $stmt = $pdo->query("
        SELECT ia.name, ia.warranty_end_date, v.name as vendor_name
        FROM it_assets ia
        LEFT JOIN vendors v ON ia.vendor_id = v.id
        WHERE ia.warranty_end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY ia.warranty_end_date ASC
        LIMIT 5
    ");
    $expiringWarranties = $stmt->fetchAll();

    // Pending repairs
    $stmt = $pdo->query("
        SELECT r.*, ia.name as asset_name, ai.serial_num
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE r.status IN ('pending', 'in_progress')
        ORDER BY r.repair_date ASC
        LIMIT 5
    ");
    $pendingRepairs = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Dashboard data error: " . $e->getMessage());
    $totalAssets = $totalUsers = $totalVendors = $activeAssignments = 0;
    $assetsByType = $recentActivity = $expiringWarranties = $pendingRepairs = [];
}

include 'header.php';
?>

<!-- Dashboard Stats Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-6 rounded-lg shadow-lg">
        <div class="flex items-center">
            <div class="p-3 bg-white bg-opacity-20 rounded-full">
                <i class="fas fa-laptop text-2xl"></i>
            </div>
            <div class="ml-4">
                <h3 class="text-lg font-semibold">Total Assets</h3>
                <p class="text-3xl font-bold"><?php echo number_format($totalAssets); ?></p>
            </div>
        </div>
        <div class="mt-4">
            <a href="<?php echo BASE_URL; ?>/assets/index.php" class="text-blue-100 hover:text-white text-sm flex items-center">
                View all assets <i class="fas fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>

    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-6 rounded-lg shadow-lg">
        <div class="flex items-center">
            <div class="p-3 bg-white bg-opacity-20 rounded-full">
                <i class="fas fa-users text-2xl"></i>
            </div>
            <div class="ml-4">
                <h3 class="text-lg font-semibold">Active Users</h3>
                <p class="text-3xl font-bold"><?php echo number_format($totalUsers); ?></p>
            </div>
        </div>
        <div class="mt-4">
            <a href="<?php echo BASE_URL; ?>/users/index.php" class="text-green-100 hover:text-white text-sm flex items-center">
                Manage users <i class="fas fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>

    <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-6 rounded-lg shadow-lg">
        <div class="flex items-center">
            <div class="p-3 bg-white bg-opacity-20 rounded-full">
                <i class="fas fa-building text-2xl"></i>
            </div>
            <div class="ml-4">
                <h3 class="text-lg font-semibold">Vendors</h3>
                <p class="text-3xl font-bold"><?php echo number_format($totalVendors); ?></p>
            </div>
        </div>
        <div class="mt-4">
            <a href="<?php echo BASE_URL; ?>/vendors/index.php" class="text-purple-100 hover:text-white text-sm flex items-center">
                View vendors <i class="fas fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>

    <div class="bg-gradient-to-r from-orange-500 to-orange-600 text-white p-6 rounded-lg shadow-lg">
        <div class="flex items-center">
            <div class="p-3 bg-white bg-opacity-20 rounded-full">
                <i class="fas fa-user-tag text-2xl"></i>
            </div>
            <div class="ml-4">
                <h3 class="text-lg font-semibold">Assignments</h3>
                <p class="text-3xl font-bold"><?php echo number_format($activeAssignments); ?></p>
            </div>
        </div>
        <div class="mt-4">
            <a href="<?php echo BASE_URL; ?>/assignments/index.php" class="text-orange-100 hover:text-white text-sm flex items-center">
                View assignments <i class="fas fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
    <!-- Assets by Type Chart -->
    <div class="bg-white p-6 rounded-lg shadow-lg">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-chart-pie mr-2 text-blue-500"></i>
            Assets by Type
        </h3>
        <?php if (!empty($assetsByType)): ?>
        <div class="space-y-3">
            <?php 
            $colors = ['bg-blue-500', 'bg-green-500', 'bg-yellow-500', 'bg-red-500', 'bg-purple-500'];
            $colorIndex = 0;
            foreach ($assetsByType as $type): 
                $percentage = $totalAssets > 0 ? ($type['count'] / $totalAssets) * 100 : 0;
            ?>
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <div class="w-4 h-4 <?php echo $colors[$colorIndex % count($colors)]; ?> rounded mr-3"></div>
                    <span class="text-sm font-medium text-gray-600">
                        <?php echo ucfirst(str_replace('_', ' ', $type['asset_type'])); ?>
                    </span>
                </div>
                <div class="flex items-center space-x-2">
                    <span class="text-sm text-gray-500"><?php echo $type['count']; ?></span>
                    <div class="w-20 bg-gray-200 rounded-full h-2">
                        <div class="<?php echo $colors[$colorIndex % count($colors)]; ?> h-2 rounded-full" 
                             style="width: <?php echo $percentage; ?>%"></div>
                    </div>
                </div>
            </div>
            <?php $colorIndex++; endforeach; ?>
        </div>
        <?php else: ?>
        <p class="text-gray-500 text-center py-8">No assets found</p>
        <?php endif; ?>
    </div>

    <!-- Recent Activity -->
    <div class="bg-white p-6 rounded-lg shadow-lg">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-history mr-2 text-green-500"></i>
            Recent Activity
        </h3>
        <?php if (!empty($recentActivity)): ?>
        <div class="space-y-3 max-h-64 overflow-y-auto">
            <?php foreach ($recentActivity as $activity): ?>
            <div class="flex items-start space-x-3 pb-3 border-b border-gray-100 last:border-b-0">
                <div class="flex-shrink-0">
                    <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-blue-600 text-xs"></i>
                    </div>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-800">
                        <strong><?php echo sanitize($activity['username']); ?></strong>
                        <?php echo sanitize($activity['action']); ?>
                    </p>
                    <p class="text-xs text-gray-500">
                        <?php echo date('M d, Y g:i A', strtotime($activity['created_at'])); ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 text-center">
            <a href="<?php echo BASE_URL; ?>/reports/activity.php" 
               class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                View all activity <i class="fas fa-arrow-right ml-1"></i>
            </a>
        </div>
        <?php else: ?>
        <p class="text-gray-500 text-center py-8">No recent activity</p>
        <?php endif; ?>
    </div>
</div>

<!-- Alerts and Notifications -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
    <!-- Expiring Warranties -->
    <div class="bg-white p-6 rounded-lg shadow-lg">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-exclamation-triangle mr-2 text-yellow-500"></i>
            Expiring Warranties (30 days)
        </h3>
        <?php if (!empty($expiringWarranties)): ?>
        <div class="space-y-3">
            <?php foreach ($expiringWarranties as $asset): ?>
            <div class="flex justify-between items-center p-3 bg-yellow-50 rounded-lg">
                <div>
                    <h4 class="font-medium text-gray-800"><?php echo sanitize($asset['name']); ?></h4>
                    <p class="text-sm text-gray-600">
                        Vendor: <?php echo sanitize($asset['vendor_name'] ?? 'N/A'); ?>
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-sm font-medium text-yellow-600">
                        <?php echo formatDate($asset['warranty_end_date']); ?>
                    </p>
                    <p class="text-xs text-gray-500">
                        <?php 
                        $days = (strtotime($asset['warranty_end_date']) - time()) / (60 * 60 * 24);
                        echo ceil($days) . ' days left';
                        ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="text-gray-500 text-center py-8">No warranties expiring soon</p>
        <?php endif; ?>
    </div>

    <!-- Pending Repairs -->
    <div class="bg-white p-6 rounded-lg shadow-lg">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-tools mr-2 text-red-500"></i>
            Pending Repairs
        </h3>
        <?php if (!empty($pendingRepairs)): ?>
        <div class="space-y-3">
            <?php foreach ($pendingRepairs as $repair): ?>
            <div class="flex justify-between items-center p-3 bg-red-50 rounded-lg">
                <div>
                    <h4 class="font-medium text-gray-800"><?php echo sanitize($repair['asset_name']); ?></h4>
                    <p class="text-sm text-gray-600">
                        SN: <?php echo sanitize($repair['serial_num']); ?>
                    </p>
                </div>
                <div class="text-right">
                    <span class="inline-block px-2 py-1 text-xs font-semibold rounded-full <?php echo $repair['status'] == 'pending' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                        <?php echo ucfirst($repair['status']); ?>
                    </span>
                    <p class="text-xs text-gray-500 mt-1">
                        <?php echo formatDate($repair['repair_date']); ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 text-center">
            <a href="<?php echo BASE_URL; ?>/repairs/index.php" 
               class="text-red-600 hover:text-red-800 text-sm font-medium">
                View all repairs <i class="fas fa-arrow-right ml-1"></i>
            </a>
        </div>
        <?php else: ?>
        <p class="text-gray-500 text-center py-8">No pending repairs</p>
        <?php endif; ?>
    </div>
</div>

<!-- Quick Actions -->
<div class="bg-white p-6 rounded-lg shadow-lg mt-8">
    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
        <i class="fas fa-bolt mr-2 text-purple-500"></i>
        Quick Actions
    </h3>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <a href="<?php echo BASE_URL; ?>/assets/add.php" 
           class="flex flex-col items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-200 transition-colors">
            <i class="fas fa-plus-circle text-blue-500 text-2xl mb-2"></i>
            <span class="text-sm font-medium text-gray-700">Add Asset</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/users/add.php" 
           class="flex flex-col items-center p-4 bg-green-50 rounded-lg hover:bg-green-200 transition-colors">
            <i class="fas fa-user-plus text-green-500 text-2xl mb-2"></i>
            <span class="text-sm font-medium text-gray-700">Add User</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/assignments/add.php" 
           class="flex flex-col items-center p-4 bg-yellow-50 rounded-lg hover:bg-yellow-100 transition-colors">
            <i class="fas fa-hand-paper text-yellow-500 text-2xl mb-2"></i>
            <span class="text-sm font-medium text-gray-700">Assign Asset</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/reports/assets.php" 
           class="flex flex-col items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors">
            <i class="fas fa-chart-line text-purple-500 text-2xl mb-2"></i>
            <span class="text-sm font-medium text-gray-700">View Reports</span>
        </a>
    </div>
</div>

<script>
// Auto-refresh dashboard data every 5 minutes
setTimeout(function() {
    location.reload();
}, 300000); // 5 minutes

// Add click animation to quick action cards
document.addEventListener('DOMContentLoaded', function() {
    const quickActions = document.querySelectorAll('[href*="add.php"], [href*="reports"]');
    quickActions.forEach(function(action) {
        action.addEventListener('click', function(e) {
            const icon = this.querySelector('i');
            icon.style.transform = 'scale(1.2)';
            setTimeout(function() {
                icon.style.transform = 'scale(1)';
            }, 150);
        });
    });
});
</script>

<?php include 'footer.php'; ?>