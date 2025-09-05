<?php
require_once '../config.php';
requireLogin();

$page_title = 'User Details';

$user_id = $_GET['id'] ?? null;
if (!$user_id || !is_numeric($user_id)) {
    $_SESSION['error'] = 'Invalid user ID.';
    redirect('users/index.php');
}

try {
    // Get user details
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $_SESSION['error'] = 'User not found.';
        redirect('users/index.php');
    }

    // Get user's active assignments
    $stmt = $pdo->prepare("
        SELECT aa.*, ai.serial_num, ai.barcode, ia.name as asset_name, ia.brand, ia.asset_type
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE aa.user_id = ? AND aa.status = 'active'
        ORDER BY aa.assignment_date DESC
    ");
    $stmt->execute([$user_id]);
    $active_assignments = $stmt->fetchAll();

    // Get user's assignment history
    $stmt = $pdo->prepare("
        SELECT aa.*, ai.serial_num, ai.barcode, ia.name as asset_name, ia.brand, ia.asset_type
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE aa.user_id = ?
        ORDER BY aa.assignment_date DESC
        LIMIT 20
    ");
    $stmt->execute([$user_id]);
    $assignment_history = $stmt->fetchAll();

    // Get summary statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(CASE WHEN aa.status = 'active' THEN 1 END) as active_count,
            COUNT(*) as total_assignments,
            MIN(aa.assignment_date) as first_assignment,
            MAX(aa.assignment_date) as last_assignment
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        WHERE aa.user_id = ?
    ");
    $stmt->execute([$user_id]);
    $stats = $stmt->fetch();

} catch (Exception $e) {
    logError("User view error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading user details.';
    redirect('users/index.php');
}

include '../header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 space-y-4 md:space-y-0">
        <div>
            <div class="flex items-center space-x-3 mb-2">
                <div class="flex-shrink-0">
                    <div class="w-16 h-16 bg-gradient-to-br from-blue-500 to-purple-600 rounded-full flex items-center justify-center">
                        <span class="text-white text-xl font-bold">
                            <?php echo strtoupper(substr($user['name'], 0, 2)); ?>
                        </span>
                    </div>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800"><?php echo sanitize($user['name']); ?></h1>
                    <div class="flex items-center space-x-4 text-sm text-gray-600">
                        <span><i class="fas fa-envelope mr-1"></i><?php echo sanitize($user['email']); ?></span>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php 
                            switch($user['user_type']) {
                                case 'faculty': echo 'bg-blue-100 text-blue-800'; break;
                                case 'phd_student': echo 'bg-green-100 text-green-800'; break;
                                case 'staff': echo 'bg-purple-100 text-purple-800'; break;
                                case 'mba_student': echo 'bg-yellow-100 text-yellow-800'; break;
                                case 'ra': echo 'bg-red-100 text-red-800'; break;
                                default: echo 'bg-gray-100 text-gray-800';
                            }
                            ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $user['user_type'])); ?>
                        </span>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $user['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <?php echo ucfirst($user['status']); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <a href="edit.php?id=<?php echo $user['id']; ?>" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-edit mr-2"></i>
                Edit User
            </a>
            <a href="../assignments/add.php?user_id=<?php echo $user['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-plus mr-2"></i>
                Assign Asset
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
            </a>
        </div>
    </div>

    <!-- User Information Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-8">
        <!-- Active Assets -->
        <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-laptop text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Active Assets</h3>
                    <p class="text-3xl font-bold"><?php echo $stats['active_count'] ?? 0; ?></p>
                </div>
            </div>
        </div>

        <!-- Total Assignments -->
        <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-history text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Total History</h3>
                    <p class="text-3xl font-bold"><?php echo $stats['total_assignments'] ?? 0; ?></p>
                </div>
            </div>
        </div>

        <!-- Member Since -->
        <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-calendar text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Member Since</h3>
                    <p class="text-lg font-bold"><?php echo formatDate($user['created_at']); ?></p>
                </div>
            </div>
        </div>

        <!-- Last Activity -->
        <div class="bg-gradient-to-r from-orange-500 to-orange-600 text-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-white bg-opacity-20 rounded-full">
                    <i class="fas fa-clock text-2xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-lg font-semibold">Last Assignment</h3>
                    <p class="text-lg font-bold"><?php echo $stats['last_assignment'] ? formatDate($stats['last_assignment']) : 'Never'; ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Assignments -->
    <div class="bg-white rounded-lg shadow mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-laptop text-blue-500 mr-2"></i>
                Active Asset Assignments (<?php echo count($active_assignments); ?>)
            </h3>
        </div>
        <div class="overflow-x-auto">
            <?php if (!empty($active_assignments)): ?>
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Asset</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Serial Number</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned Date</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Notes</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($active_assignments as $assignment): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <?php 
                                    $icon = 'fa-laptop';
                                    $color = 'text-blue-500';
                                    if (strpos($assignment['asset_type'], 'software') !== false) {
                                        $icon = 'fa-code';
                                        $color = 'text-green-500';
                                    } elseif ($assignment['asset_type'] === 'hardware_consumable') {
                                        $icon = 'fa-boxes';
                                        $color = 'text-yellow-500';
                                    }
                                    ?>
                                    <i class="fas <?php echo $icon . ' ' . $color; ?> text-xl"></i>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-gray-900">
                                        <?php echo sanitize($assignment['asset_name']); ?>
                                    </div>
                                    <div class="text-sm text-gray-500">
                                        <?php echo sanitize($assignment['brand'] ?? 'No brand'); ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($assignment['asset_type']) {
                                    case 'hardware_asset': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'hardware_consumable': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'software_onetime': echo 'bg-green-100 text-green-800'; break;
                                    case 'software_subscription': echo 'bg-purple-100 text-purple-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $assignment['asset_type'])); ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900">
                                <?php echo sanitize($assignment['serial_num']); ?>
                            </div>
                            <?php if ($assignment['barcode']): ?>
                            <div class="text-xs text-gray-500">
                                <?php echo sanitize($assignment['barcode']); ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php echo formatDate($assignment['assignment_date']); ?>
                            <div class="text-xs text-gray-500">
                                <?php 
                                $days = (time() - strtotime($assignment['assignment_date'])) / (60 * 60 * 24);
                                echo ceil($days) . ' days ago';
                                ?>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm text-gray-900">
                                <?php echo $assignment['notes'] ? sanitize($assignment['notes']) : 'No notes'; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <a href="../assignments/return.php?id=<?php echo $assignment['id']; ?>" 
                               class="text-green-600 hover:text-green-900 flex items-center">
                                <i class="fas fa-undo mr-1"></i>
                                Return
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="text-center py-12">
                <i class="fas fa-laptop text-gray-400 text-4xl mb-4"></i>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No Active Assignments</h3>
                <p class="text-gray-500 mb-4">This user currently has no assets assigned to them.</p>
                <a href="../assignments/add.php?user_id=<?php echo $user['id']; ?>" 
                   class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-plus mr-2"></i>
                    Assign First Asset
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Assignment History -->
    <div class="bg-white rounded-lg shadow">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-history text-green-500 mr-2"></i>
                Assignment History
            </h3>
        </div>
        <div class="p-6">
            <?php if (!empty($assignment_history)): ?>
            <div class="space-y-4">
                <?php foreach ($assignment_history as $assignment): ?>
                <div class="flex items-start space-x-4 p-4 border border-gray-200 rounded-lg">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center
                            <?php echo $assignment['status'] === 'active' ? 'bg-green-100' : 'bg-gray-100'; ?>">
                            <i class="fas <?php echo $assignment['status'] === 'active' ? 'fa-check text-green-600' : 'fa-history text-gray-600'; ?>"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-gray-900">
                                <?php echo sanitize($assignment['asset_name']); ?>
                                <?php if ($assignment['brand']): ?>
                                <span class="text-gray-500">(<?php echo sanitize($assignment['brand']); ?>)</span>
                                <?php endif; ?>
                            </h4>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php echo $assignment['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                <?php echo ucfirst($assignment['status']); ?>
                            </span>
                        </div>
                        <div class="mt-1">
                            <p class="text-sm text-gray-700">
                                Serial: <?php echo sanitize($assignment['serial_num']); ?>
                            </p>
                            <p class="text-xs text-gray-500 mt-1">
                                Assigned: <?php echo formatDate($assignment['assignment_date']); ?>
                                <?php if ($assignment['return_date']): ?>
                                • Returned: <?php echo formatDate($assignment['return_date']); ?>
                                <?php endif; ?>
                            </p>
                            <?php if ($assignment['notes']): ?>
                            <p class="text-sm text-gray-600 mt-2 italic">
                                "<?php echo sanitize($assignment['notes']); ?>"
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (count($assignment_history) >= 20): ?>
            <div class="text-center mt-6">
                <p class="text-sm text-gray-500">Showing latest 20 assignments</p>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-history text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No assignment history found</p>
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
    
    // Auto-refresh every 5 minutes to show updated assignment status
    setTimeout(function() {
        location.reload();
    }, 300000); // 5 minutes
});
</script>

<?php include '../footer.php'; ?>