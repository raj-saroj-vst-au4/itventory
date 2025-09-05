<?php
require_once '../config.php';
requireLogin();

$page_title = 'Vendor Details';

$vendor_id = $_GET['id'] ?? null;
if (!$vendor_id || !is_numeric($vendor_id)) {
    $_SESSION['error'] = 'Invalid vendor ID.';
    redirect('vendors/index.php');
}

try {
    // Get vendor details
    $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
    $stmt->execute([$vendor_id]);
    $vendor = $stmt->fetch();
    
    if (!$vendor) {
        $_SESSION['error'] = 'Vendor not found.';
        redirect('vendors/index.php');
    }

    // Get vendor's assets
    $stmt = $pdo->prepare("
        SELECT ia.*, 
               (SELECT COUNT(*) FROM asset_items ai WHERE ai.asset_id = ia.id) as total_items,
               (SELECT COUNT(*) FROM asset_items ai 
                JOIN asset_assignments aa ON ai.id = aa.asset_item_id 
                WHERE ai.asset_id = ia.id AND aa.status = 'active') as assigned_items
        FROM it_assets ia
        WHERE ia.vendor_id = ?
        ORDER BY ia.created_at DESC
    ");
    $stmt->execute([$vendor_id]);
    $vendor_assets = $stmt->fetchAll();

    // Get repair history
    $stmt = $pdo->prepare("
        SELECT r.*, ai.serial_num, ia.name as asset_name, ia.brand
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE ia.vendor_id = ? OR r.vendor_id = ?
        ORDER BY r.repair_date DESC
        LIMIT 10
    ");
    $stmt->execute([$vendor_id, $vendor_id]);
    $repair_history = $stmt->fetchAll();

    // Get summary statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT ia.id) as total_assets,
            SUM(ia.price) as total_asset_value,
            AVG(ia.price) as avg_asset_price,
            MIN(ia.procurement_date) as first_purchase,
            MAX(ia.procurement_date) as last_purchase,
            COUNT(DISTINCT r.id) as total_repairs,
            SUM(r.repair_cost) as total_repair_cost
        FROM it_assets ia
        LEFT JOIN asset_items ai ON ia.id = ai.asset_id
        LEFT JOIN repairs r ON ai.id = r.asset_item_id
        WHERE ia.vendor_id = ?
    ");
    $stmt->execute([$vendor_id]);
    $stats = $stmt->fetch();

    // Get asset type breakdown
    $stmt = $pdo->prepare("
        SELECT asset_type, COUNT(*) as count, SUM(price) as total_value
        FROM it_assets 
        WHERE vendor_id = ?
        GROUP BY asset_type
        ORDER BY count DESC
    ");
    $stmt->execute([$vendor_id]);
    $asset_breakdown = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Vendor view error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading vendor details.';
    redirect('vendors/index.php');
}

include '../header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 space-y-4 md:space-y-0">
        <div>
            <div class="flex items-center space-x-3 mb-2">
                <div class="flex-shrink-0">
                    <div class="w-16 h-16 bg-gradient-to-br from-purple-500 to-blue-600 rounded-lg flex items-center justify-center">
                        <i class="fas fa-building text-white text-2xl"></i>
                    </div>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800"><?php echo sanitize($vendor['name']); ?></h1>
                    <div class="flex items-center space-x-4 text-sm text-gray-600">
                        <span><i class="fas fa-id-card mr-1"></i><?php echo sanitize($vendor['vendor_id']); ?></span>
                        <?php if ($vendor['email']): ?>
                        <span><i class="fas fa-envelope mr-1"></i><?php echo sanitize($vendor['email']); ?></span>
                        <?php endif; ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $vendor['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <?php echo ucfirst($vendor['status']); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <a href="edit.php?id=<?php echo $vendor['id']; ?>" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-edit mr-2"></i>
                Edit Vendor
            </a>
            <?php if ($vendor['email']): ?>
            <a href="mailto:<?php echo sanitize($vendor['email']); ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-envelope mr-2"></i>
                Contact
            </a>
            <?php endif; ?>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
            </a>
        </div>
    </div>

    <!-- Vendor Statistics Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-8">
        <!-- Total Assets -->
        <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-laptop text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Total Assets</h3>
                    <p class="text-3xl font-bold"><?php echo $stats['total_assets'] ?? 0; ?></p>
                </div>
            </div>
        </div>

        <!-- Total Value -->
        <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-dollar-sign text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Total Value</h3>
                    <p class="text-2xl font-bold"><?php echo formatCurrency($stats['total_asset_value'] ?? 0); ?></p>
                </div>
            </div>
        </div>

        <!-- Average Price -->
        <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-chart-line text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Avg Price</h3>
                    <p class="text-2xl font-bold"><?php echo formatCurrency($stats['avg_asset_price'] ?? 0); ?></p>
                </div>
            </div>
        </div>

        <!-- Repair History -->
        <div class="bg-gradient-to-r from-orange-500 to-orange-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-tools text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Repairs</h3>
                    <p class="text-3xl font-bold"><?php echo $stats['total_repairs'] ?? 0; ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Vendor Information and Asset Breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Vendor Information -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-info-circle text-blue-500 mr-2"></i>
                Vendor Information
            </h3>
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-gray-500">Vendor ID</label>
                        <p class="text-gray-900 font-mono bg-gray-100 px-2 py-1 rounded">
                            <?php echo sanitize($vendor['vendor_id']); ?>
                        </p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-500">Status</label>
                        <div class="mt-1">
                            <span class="inline-flex px-3 py-1 text-sm font-semibold rounded-full
                                <?php echo $vendor['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                <?php echo ucfirst($vendor['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <div>
                    <label class="text-sm font-medium text-gray-500">Contact Email</label>
                    <?php if ($vendor['email']): ?>
                    <p class="text-gray-900">
                        <a href="mailto:<?php echo sanitize($vendor['email']); ?>" 
                           class="text-blue-600 hover:text-blue-800">
                            <?php echo sanitize($vendor['email']); ?>
                        </a>
                    </p>
                    <?php else: ?>
                    <p class="text-gray-400">No email provided</p>
                    <?php endif; ?>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-gray-500">First Purchase</label>
                        <p class="text-gray-900"><?php echo $stats['first_purchase'] ? formatDate($stats['first_purchase']) : 'N/A'; ?></p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-500">Last Purchase</label>
                        <p class="text-gray-900"><?php echo $stats['last_purchase'] ? formatDate($stats['last_purchase']) : 'N/A'; ?></p>
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-gray-500">Member Since</label>
                        <p class="text-gray-900"><?php echo formatDate($vendor['created_at']); ?></p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-500">Last Updated</label>
                        <p class="text-gray-900"><?php echo formatDate($vendor['updated_at']); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Asset Type Breakdown -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-chart-pie text-purple-500 mr-2"></i>
                Asset Type Breakdown
            </h3>
            <?php if (!empty($asset_breakdown)): ?>
            <div class="space-y-3">
                <?php 
                $colors = ['bg-blue-500', 'bg-green-500', 'bg-yellow-500', 'bg-red-500', 'bg-purple-500'];
                $colorIndex = 0;
                $total_count = array_sum(array_column($asset_breakdown, 'count'));
                foreach ($asset_breakdown as $breakdown): 
                    $percentage = $total_count > 0 ? ($breakdown['count'] / $total_count) * 100 : 0;
                ?>
                <div class="flex items-center justify-between">
                    <div class="flex items-center">
                        <div class="w-4 h-4 <?php echo $colors[$colorIndex % count($colors)]; ?> rounded mr-3"></div>
                        <span class="text-sm font-medium text-gray-600">
                            <?php echo ucfirst(str_replace('_', ' ', $breakdown['asset_type'])); ?>
                        </span>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-sm text-gray-500"><?php echo $breakdown['count']; ?> items</span>
                        <span class="text-sm font-medium text-gray-700">
                            <?php echo formatCurrency($breakdown['total_value'] ?? 0); ?>
                        </span>
                        <div class="w-20 bg-gray-200 rounded-full h-2">
                            <div class="<?php echo $colors[$colorIndex % count($colors)]; ?> h-2 rounded-full" 
                                 style="width: <?php echo $percentage; ?>%"></div>
                        </div>
                    </div>
                </div>
                <?php $colorIndex++; endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-chart-pie text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No assets found for this vendor</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Vendor Assets Table -->
    <div class="bg-white rounded-lg shadow mb-8">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-laptop text-blue-500 mr-2"></i>
                Assets from this Vendor (<?php echo count($vendor_assets); ?>)
            </h3>
            <a href="../assets/add.php?vendor_id=<?php echo $vendor['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm flex items-center">
                <i class="fas fa-plus mr-2"></i>
                Add Asset
            </a>
        </div>
        <div class="overflow-x-auto">
            <?php if (!empty($vendor_assets)): ?>
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Asset</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Price</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Items</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Purchased</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($vendor_assets as $asset): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <?php 
                                    $icon = 'fa-laptop';
                                    $color = 'text-blue-500';
                                    if (strpos($asset['asset_type'], 'software') !== false) {
                                        $icon = 'fa-code';
                                        $color = 'text-green-500';
                                    } elseif ($asset['asset_type'] === 'hardware_consumable') {
                                        $icon = 'fa-boxes';
                                        $color = 'text-yellow-500';
                                    }
                                    ?>
                                    <i class="fas <?php echo $icon . ' ' . $color; ?> text-xl"></i>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-gray-900">
                                        <?php echo sanitize($asset['name']); ?>
                                    </div>
                                    <div class="text-sm text-gray-500">
                                        <?php if ($asset['brand']): ?>
                                            <?php echo sanitize($asset['brand']); ?> • 
                                        <?php endif; ?>
                                        SN: <?php echo sanitize($asset['serial_num'] ?? 'N/A'); ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($asset['asset_type']) {
                                    case 'hardware_asset': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'hardware_consumable': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'software_onetime': echo 'bg-green-100 text-green-800'; break;
                                    case 'software_subscription': echo 'bg-purple-100 text-purple-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $asset['asset_type'])); ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?php echo $asset['price'] ? formatCurrency($asset['price']) : 'N/A'; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <div class="flex items-center space-x-2">
                                <span class="bg-blue-100 text-blue-800 text-xs px-2 py-1 rounded">
                                    <?php echo $asset['assigned_items']; ?>/<?php echo $asset['total_items']; ?>
                                </span>
                                <small class="text-gray-500">assigned</small>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php echo formatDate($asset['procurement_date']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <a href="../assets/view.php?id=<?php echo $asset['id']; ?>" 
                               class="text-blue-600 hover:text-blue-900">
                                <i class="fas fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="text-center py-12">
                <i class="fas fa-laptop text-gray-400 text-4xl mb-4"></i>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No assets from this vendor</h3>
                <p class="text-gray-500 mb-4">This vendor doesn't have any assets in the system yet.</p>
                <a href="../assets/add.php?vendor_id=<?php echo $vendor['id']; ?>" 
                   class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-plus mr-2"></i>
                    Add First Asset
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Repair History -->
    <div class="bg-white rounded-lg shadow">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-tools text-yellow-500 mr-2"></i>
                Repair History
            </h3>
        </div>
        <div class="p-6">
            <?php if (!empty($repair_history)): ?>
            <div class="space-y-4">
                <?php foreach ($repair_history as $repair): ?>
                <div class="flex items-start space-x-4 p-4 border border-gray-200 rounded-lg">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-tools text-yellow-600"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-gray-900">
                                <?php echo sanitize($repair['asset_name']); ?>
                                <?php if ($repair['brand']): ?>
                                <span class="text-gray-500">(<?php echo sanitize($repair['brand']); ?>)</span>
                                <?php endif; ?>
                            </h4>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($repair['status']) {
                                    case 'pending': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'in_progress': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'completed': echo 'bg-green-100 text-green-800'; break;
                                    case 'cancelled': echo 'bg-red-100 text-red-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $repair['status'])); ?>
                            </span>
                        </div>
                        <div class="mt-1">
                            <p class="text-sm text-gray-700">
                                <strong>Issue:</strong> <?php echo sanitize($repair['issue']); ?>
                            </p>
                            <p class="text-sm text-gray-600">
                                Serial: <?php echo sanitize($repair['serial_num']); ?>
                            </p>
                            <?php if ($repair['repair_cost']): ?>
                            <p class="text-sm text-gray-600">Cost: <?php echo formatCurrency($repair['repair_cost']); ?></p>
                            <?php endif; ?>
                            <p class="text-xs text-gray-500 mt-1">
                                Repair Date: <?php echo formatDate($repair['repair_date']); ?>
                                <?php if ($repair['warranty_covered']): ?>
                                <span class="ml-2 inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                                    Warranty Covered
                                </span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (count($repair_history) >= 10): ?>
            <div class="text-center mt-6">
                <a href="../repairs/index.php?vendor_id=<?php echo $vendor['id']; ?>" 
                   class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                    View all repairs <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-tools text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No repair history found</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Add some interactivity
document.addEventListener('DOMContentLoaded', function() {
    // Add tooltips to status badges
    const statusBadges = document.querySelectorAll('[class*="rounded-full"]');
    statusBadges.forEach(badge => {
        badge.setAttribute('title', badge.textContent.trim());
    });
});
</script>

<?php include '../footer.php'; ?>