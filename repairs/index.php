<?php
require_once '../config.php';
requireLogin();

$page_title = 'Repairs Management';

// Get filters and search
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$warranty_filter = $_GET['warranty'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(ia.name LIKE ? OR ai.serial_num LIKE ? OR r.issue LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

if (!empty($status)) {
    $where_conditions[] = "r.status = ?";
    $params[] = $status;
}

if (!empty($warranty_filter)) {
    if ($warranty_filter === 'covered') {
        $where_conditions[] = "r.warranty_covered = 1";
    } elseif ($warranty_filter === 'not_covered') {
        $where_conditions[] = "r.warranty_covered = 0";
    }
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get repairs with asset and vendor information
    $sql = "
        SELECT r.*, 
               ai.serial_num, ai.barcode as item_barcode,
               ia.name as asset_name, ia.brand, ia.asset_type,
               v.name as vendor_name,
               rv.name as repair_vendor_name,
               DATEDIFF(CURDATE(), r.repair_date) as days_since_repair
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN vendors v ON ia.vendor_id = v.id
        LEFT JOIN vendors rv ON r.vendor_id = rv.id
        $where_clause
        ORDER BY r.repair_date DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $repairs = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "
        SELECT COUNT(*) as total 
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        $where_clause
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get repair statistics
    $stmt = $pdo->query("
        SELECT 
            r.status,
            COUNT(*) as count,
            AVG(r.repair_cost) as avg_cost,
            SUM(CASE WHEN r.warranty_covered = 1 THEN 1 ELSE 0 END) as warranty_count
        FROM repairs r
        GROUP BY r.status
    ");
    $repair_stats = $stmt->fetchAll();

    // Get overall statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_repairs,
            AVG(repair_cost) as avg_repair_cost,
            SUM(CASE WHEN warranty_covered = 1 THEN 1 ELSE 0 END) as warranty_repairs,
            SUM(repair_cost) as total_repair_cost
        FROM repairs
        WHERE repair_cost IS NOT NULL
    ");
    $overall_stats = $stmt->fetch();

} catch (Exception $e) {
    logError("Repairs index error: " . $e->getMessage());
    $repairs = [];
    $repair_stats = [];
    $overall_stats = ['total_repairs' => 0, 'avg_repair_cost' => 0, 'warranty_repairs' => 0, 'total_repair_cost' => 0];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Repairs</h1>
    </div>
    <div class="flex space-x-3">
        <a href="add.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-plus mr-2"></i>
            Report
        </a>
        <button onclick="window.print()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-print mr-2"></i>
            Print
        </button>
    </div>
</div>

<!-- Repair Statistics -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <?php
    $stats_summary = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'cancelled' => 0];
    foreach ($repair_stats as $stat) {
        $stats_summary[$stat['status']] = $stat['count'];
    }
    ?>
    
    <div class="bg-gradient-to-r from-yellow-500 to-yellow-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['pending']); ?></div>
        <div class="text-sm opacity-90">Pending Repairs</div>
    </div>
    
    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['in_progress']); ?></div>
        <div class="text-sm opacity-90">In Progress</div>
    </div>
    
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['completed']); ?></div>
        <div class="text-sm opacity-90">Completed</div>
    </div>
    
    <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo formatCurrency($overall_stats['avg_repair_cost'] ?? 0); ?></div>
        <div class="text-sm opacity-90">Avg Repair Cost</div>
    </div>
</div>

<!-- Cost Summary -->
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
        <i class="fas fa-chart-line text-green-500 mr-2"></i>
        Repair Cost Summary
    </h3>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="text-center">
            <div class="text-3xl font-bold text-gray-900"><?php echo formatCurrency($overall_stats['total_repair_cost'] ?? 0); ?></div>
            <div class="text-sm text-gray-500">Total Repair Costs</div>
        </div>
        <div class="text-center">
            <div class="text-3xl font-bold text-green-600"><?php echo number_format($overall_stats['warranty_repairs'] ?? 0); ?></div>
            <div class="text-sm text-gray-500">Warranty Covered</div>
        </div>
        <div class="text-center">
            <div class="text-3xl font-bold text-blue-600">
                <?php 
                $warranty_percentage = $overall_stats['total_repairs'] > 0 ? 
                    ($overall_stats['warranty_repairs'] / $overall_stats['total_repairs']) * 100 : 0;
                echo number_format($warranty_percentage, 1) . '%';
                ?>
            </div>
            <div class="text-sm text-gray-500">Warranty Coverage Rate</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" 
                   placeholder="Asset, serial, issue..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="in_progress" <?php echo $status === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Warranty</label>
            <select name="warranty" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Repairs</option>
                <option value="covered" <?php echo $warranty_filter === 'covered' ? 'selected' : ''; ?>>Warranty Covered</option>
                <option value="not_covered" <?php echo $warranty_filter === 'not_covered' ? 'selected' : ''; ?>>Not Covered</option>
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
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> repairs
            </p>
        </div>
    </form>
</div>

<!-- Repairs List -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($repairs)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Asset</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Issue</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Repair Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cost</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($repairs as $repair): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <?php 
                                $icon = 'fa-laptop';
                                $color = 'text-blue-500';
                                if (strpos($repair['asset_type'], 'software') !== false) {
                                    $icon = 'fa-code';
                                    $color = 'text-green-500';
                                } elseif ($repair['asset_type'] === 'hardware_consumable') {
                                    $icon = 'fa-boxes';
                                    $color = 'text-yellow-500';
                                }
                                ?>
                                <i class="fas <?php echo $icon . ' ' . $color; ?> text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($repair['asset_name']); ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    SN: <?php echo sanitize($repair['serial_num']); ?>
                                    <?php if ($repair['brand']): ?>
                                    • <?php echo sanitize($repair['brand']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="text-sm text-gray-900 max-w-xs truncate" title="<?php echo sanitize($repair['issue']); ?>">
                            <?php echo sanitize($repair['issue']); ?>
                        </div>
                        <?php if ($repair['warranty_covered']): ?>
                        <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800 mt-1">
                            <i class="fas fa-shield-alt mr-1"></i>
                            Warranty
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <div><?php echo formatDate($repair['repair_date']); ?></div>
                        <div class="text-xs text-gray-500">
                            <?php echo $repair['days_since_repair']; ?> days ago
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php if ($repair['repair_vendor_name']): ?>
                        <div class="font-medium"><?php echo sanitize($repair['repair_vendor_name']); ?></div>
                        <div class="text-gray-500 text-xs">Repair Vendor</div>
                        <?php elseif ($repair['vendor_name']): ?>
                        <div class="font-medium"><?php echo sanitize($repair['vendor_name']); ?></div>
                        <div class="text-gray-500 text-xs">Asset Vendor</div>
                        <?php else: ?>
                        <span class="text-gray-400">No vendor</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php if ($repair['repair_cost']): ?>
                        <div class="font-medium"><?php echo formatCurrency($repair['repair_cost']); ?></div>
                        <?php else: ?>
                        <span class="text-gray-400">Not specified</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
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
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                        <a href="view.php?id=<?php echo $repair['id']; ?>" 
                           class="text-blue-600 hover:text-blue-900" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php if (in_array($repair['status'], ['pending', 'in_progress'])): ?>
                        <a href="edit.php?id=<?php echo $repair['id']; ?>" 
                           class="text-green-600 hover:text-green-900" title="Edit Repair">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php endif; ?>
                        <?php if ($repair['status'] === 'pending'): ?>
                        <button onclick="updateStatus(<?php echo $repair['id']; ?>, 'in_progress')" 
                                class="text-blue-600 hover:text-blue-900" title="Start Repair">
                            <i class="fas fa-play"></i>
                        </button>
                        <?php endif; ?>
                        <?php if ($repair['status'] === 'in_progress'): ?>
                        <button onclick="updateStatus(<?php echo $repair['id']; ?>, 'completed')" 
                                class="text-green-600 hover:text-green-900" title="Complete Repair">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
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
        <i class="fas fa-tools text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No repairs found</h3>
        <p class="text-gray-500 mb-4">No repair records match your current filters.</p>
        <a href="add.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus mr-2"></i>
            Report First Repair
        </a>
    </div>
    <?php endif; ?>
</div>

<!-- Hidden form for status updates -->
<form id="status-update-form" action="update_status.php" method="POST" class="hidden">
    <input type="hidden" name="id" id="status-repair-id">
    <input type="hidden" name="status" id="status-new-status">
</form>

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
document.querySelectorAll('select[name="status"], select[name="warranty"]').forEach(select => {
    select.addEventListener('change', function() {
        this.form.submit();
    });
});

// Update repair status
function updateStatus(repairId, newStatus) {
    const statusText = newStatus.replace('_', ' ');
    const message = `Are you sure you want to mark this repair as "${statusText}"?`;
    
    showConfirmation(message, function() {
        document.getElementById('status-repair-id').value = repairId;
        document.getElementById('status-new-status').value = newStatus;
        document.getElementById('status-update-form').submit();
    });
}
</script>

<?php include '../footer.php'; ?>