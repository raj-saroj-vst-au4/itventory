<?php
require_once '../config.php';
requireLogin();

$page_title = 'Asset Assignments';

// Get filters and search
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$user_type = $_GET['user_type'] ?? '';
$asset_type = $_GET['asset_type'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(u.name LIKE ? OR u.email LIKE ? OR ia.name LIKE ? OR ai.serial_num LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if (!empty($status)) {
    $where_conditions[] = "aa.status = ?";
    $params[] = $status;
}

if (!empty($user_type)) {
    $where_conditions[] = "u.user_type = ?";
    $params[] = $user_type;
}

if (!empty($asset_type)) {
    $where_conditions[] = "ia.asset_type = ?";
    $params[] = $asset_type;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get assignments
    $sql = "
        SELECT aa.*, 
               ai.serial_num, ai.barcode as item_barcode,
               ia.name as asset_name, ia.brand, ia.asset_type, ia.barcode as asset_barcode,
               u.name as user_name, u.email as user_email, u.user_type, u.status as user_status,
               DATEDIFF(CURDATE(), aa.assignment_date) as days_assigned
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN users u ON aa.user_id = u.id
        $where_clause
        ORDER BY aa.assignment_date DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assignments = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "
        SELECT COUNT(*) as total 
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN users u ON aa.user_id = u.id
        $where_clause
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get assignment statistics
    $stmt = $pdo->query("
        SELECT 
            aa.status,
            COUNT(*) as count,
            AVG(DATEDIFF(CURDATE(), aa.assignment_date)) as avg_days
        FROM asset_assignments aa
        GROUP BY aa.status
    ");
    $assignment_stats = $stmt->fetchAll();

    // Get users for filter
    $stmt = $pdo->query("SELECT DISTINCT user_type FROM users WHERE status = 'active' ORDER BY user_type");
    $user_types = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Assignments index error: " . $e->getMessage());
    $assignments = [];
    $assignment_stats = [];
    $user_types = [];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Assignments</h1>
    </div>
    <div class="flex space-x-3">
        <a href="add.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-plus mr-2"></i>
            New 
        </a>
        <button onclick="window.print()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-print mr-2"></i>
            Print
        </button>
    </div>
</div>

<!-- Assignment Statistics -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <?php
    $stats_summary = ['active' => 0, 'returned' => 0, 'total' => 0, 'avg_days' => 0];
    foreach ($assignment_stats as $stat) {
        $stats_summary[$stat['status']] = $stat['count'];
        $stats_summary['total'] += $stat['count'];
        if ($stat['status'] === 'active') {
            $stats_summary['avg_days'] = round($stat['avg_days']);
        }
    }
    ?>
    
    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['active']); ?></div>
        <div class="text-sm opacity-90">Active Assignments</div>
    </div>
    
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['returned']); ?></div>
        <div class="text-sm opacity-90">Returned Assets</div>
    </div>
    
    <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['total']); ?></div>
        <div class="text-sm opacity-90">Total Assignments</div>
    </div>
    
    <div class="bg-gradient-to-r from-orange-500 to-orange-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo $stats_summary['avg_days']; ?></div>
        <div class="text-sm opacity-90">Avg Days Assigned</div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-6 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" 
                   placeholder="User, asset, serial..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="returned" <?php echo $status === 'returned' ? 'selected' : ''; ?>>Returned</option>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">User Type</label>
            <select name="user_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Types</option>
                <?php foreach ($user_types as $type): ?>
                <option value="<?php echo $type['user_type']; ?>" <?php echo $user_type === $type['user_type'] ? 'selected' : ''; ?>>
                    <?php echo ucfirst(str_replace('_', ' ', $type['user_type'])); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Asset Type</label>
            <select name="asset_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Assets</option>
                <option value="hardware_asset" <?php echo $asset_type === 'hardware_asset' ? 'selected' : ''; ?>>Hardware Asset</option>
                <option value="hardware_consumable" <?php echo $asset_type === 'hardware_consumable' ? 'selected' : ''; ?>>Hardware Consumable</option>
                <option value="software_onetime" <?php echo $asset_type === 'software_onetime' ? 'selected' : ''; ?>>Software One-time</option>
                <option value="software_subscription" <?php echo $asset_type === 'software_subscription' ? 'selected' : ''; ?>>Software Subscription</option>
            </select>
        </div>
        
        <div class="flex items-end space-x-2">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">
                <i class="fas fa-search mr-2"></i>Filter
            </button>
            <a href="index.php" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-md">
                <i class="fas fa-times mr-2"></i>Clear
            </a>
        </div>
        
        <div class="text-right">
            <p class="text-sm text-gray-600 mt-2">
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> assignments
            </p>
        </div>
    </form>
</div>

<!-- Assignments List -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($assignments)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Asset</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned To</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assignment</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Duration</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($assignments as $assignment): ?>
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
                                    SN: <?php echo sanitize($assignment['serial_num']); ?>
                                    <?php if ($assignment['brand']): ?>
                                    • <?php echo sanitize($assignment['brand']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($assignment['user_id']): ?>
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user text-gray-600 text-sm"></i>
                                </div>
                            </div>
                            <div class="ml-3">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($assignment['user_name']); ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?php echo sanitize($assignment['user_email']); ?>
                                </div>
                            </div>
                        </div>
                        <?php elseif ($assignment['assigned_to_place']): ?>
                        <div class="flex items-center">
                            <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                            <div>
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($assignment['assigned_to_place']); ?>
                                </div>
                                <div class="text-sm text-gray-500">Location</div>
                            </div>
                        </div>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">No assignment target</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <div><?php echo formatDate($assignment['assignment_date']); ?></div>
                        <?php if ($assignment['return_date']): ?>
                        <div class="text-gray-500">to <?php echo formatDate($assignment['return_date']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php if ($assignment['status'] === 'active'): ?>
                        <div class="font-medium"><?php echo $assignment['days_assigned']; ?> days</div>
                        <div class="text-gray-500 text-xs">ongoing</div>
                        <?php else: ?>
                        <?php 
                        $duration = (strtotime($assignment['return_date']) - strtotime($assignment['assignment_date'])) / (60 * 60 * 24);
                        ?>
                        <div class="font-medium"><?php echo ceil($duration); ?> days</div>
                        <div class="text-gray-500 text-xs">total</div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $assignment['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                            <?php echo ucfirst($assignment['status']); ?>
                        </span>
                        <?php if ($assignment['user_status'] === 'disabled'): ?>
                        <div class="text-xs text-yellow-600 mt-1">
                            <i class="fas fa-exclamation-triangle mr-1"></i>User disabled
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                        <a href="view.php?id=<?php echo $assignment['id']; ?>" 
                           class="text-blue-600 hover:text-blue-900" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php if ($assignment['status'] === 'active'): ?>
                        <a href="return.php?id=<?php echo $assignment['id']; ?>" 
                           class="text-green-600 hover:text-green-900" title="Return Asset">
                            <i class="fas fa-undo"></i>
                        </a>
                        <?php endif; ?>
                        <a href="edit.php?id=<?php echo $assignment['id']; ?>" 
                           class="text-yellow-600 hover:text-yellow-900" title="Edit Assignment">
                            <i class="fas fa-edit"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="bg-white px-4 py-3 flex items-center justify-between border-t border-gray-200">
        <div class="flex-1 flex justify-between sm:hidden">
            <?php if ($page > 1): ?>
            <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query(array_filter($_GET, fn($k) => $k !== 'page', ARRAY_FILTER_USE_KEY)); ?>" 
               class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                Previous
            </a>
            <?php endif; ?>
            <?php if ($page < $total_pages): ?>
            <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query(array_filter($_GET, fn($k) => $k !== 'page', ARRAY_FILTER_USE_KEY)); ?>" 
               class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                Next
            </a>
            <?php endif; ?>
        </div>
        <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-gray-700">
                    Showing <span class="font-medium"><?php echo $offset + 1; ?></span> to 
                    <span class="font-medium"><?php echo min($offset + $limit, $total_records); ?></span> of 
                    <span class="font-medium"><?php echo number_format($total_records); ?></span> results
                </p>
            </div>
            <div>
                <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                    <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                    <a href="?page=<?php echo $i; ?>&<?php echo http_build_query(array_filter($_GET, fn($k) => $k !== 'page', ARRAY_FILTER_USE_KEY)); ?>" 
                       class="relative inline-flex items-center px-4 py-2 border text-sm font-medium
                              <?php echo $i === $page ? 'z-10 bg-blue-50 border-blue-500 text-blue-600' : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'; ?>">
                        <?php echo $i; ?>
                    </a>
                    <?php endfor; ?>
                </nav>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php else: ?>
    <div class="text-center py-12">
        <i class="fas fa-user-tag text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No assignments found</h3>
        <p class="text-gray-500 mb-4">Get started by creating your first asset assignment.</p>
        <a href="add.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus mr-2"></i>
            Create First Assignment
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
// Auto-submit search form on input change (with debounce)
let searchTimeout;
document.querySelector('input[name="search"]').addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        this.form.submit();
    }, 500);
});

// Auto-submit form on select changes
document.querySelectorAll('select[name="status"], select[name="user_type"], select[name="asset_type"]').forEach(select => {
    select.addEventListener('change', function() {
        this.form.submit();
    });
});
</script>

<?php include '../footer.php'; ?>