<?php
require_once '../config.php';
requireLogin();

$page_title = 'Vendors Management';

// Get filters and search
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(name LIKE ? OR email LIKE ? OR vendor_id LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

if (!empty($status)) {
    $where_conditions[] = "status = ?";
    $params[] = $status;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get vendors with asset count
    $sql = "
        SELECT v.*,
               (SELECT COUNT(*) FROM it_assets ia WHERE ia.vendor_id = v.id) as asset_count,
               (SELECT COUNT(*) FROM repairs r 
                JOIN asset_items ai ON r.asset_item_id = ai.id 
                JOIN it_assets ia ON ai.asset_id = ia.id 
                WHERE ia.vendor_id = v.id) as repair_count
        FROM vendors v
        $where_clause
        ORDER BY v.name ASC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $vendors = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "SELECT COUNT(*) as total FROM vendors v $where_clause";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get vendor statistics
    $stmt = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM vendors 
        GROUP BY status
        ORDER BY status
    ");
    $vendor_stats = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Vendors index error: " . $e->getMessage());
    $vendors = [];
    $vendor_stats = [];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Vendors</h1>
    </div>
    <div class="flex space-x-3">
        <a href="add.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-plus mr-2"></i>
            Add
        </a>
        <button onclick="window.print()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-print mr-2"></i>
            Print
        </button>
    </div>
</div>

<!-- Vendor Statistics -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <?php
    $stats_summary = ['active' => 0, 'disabled' => 0, 'total' => 0];
    foreach ($vendor_stats as $stat) {
        $stats_summary[$stat['status']] = $stat['count'];
        $stats_summary['total'] += $stat['count'];
    }
    ?>
    
    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['active']); ?></div>
        <div class="text-sm opacity-90">Active Vendors</div>
    </div>
    
    <div class="bg-gradient-to-r from-gray-500 to-gray-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['disabled']); ?></div>
        <div class="text-sm opacity-90">Disabled Vendors</div>
    </div>
    
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($stats_summary['total']); ?></div>
        <div class="text-sm opacity-90">Total Vendors</div>
    </div>
    
    <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold">
            <?php 
            $avg_assets = $stats_summary['total'] > 0 ? 
                array_sum(array_column($vendors, 'asset_count')) / count($vendors) : 0;
            echo number_format($avg_assets, 1); 
            ?>
        </div>
        <div class="text-sm opacity-90">Avg Assets/Vendor</div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" 
                   placeholder="Name, email, or vendor ID..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="disabled" <?php echo $status === 'disabled' ? 'selected' : ''; ?>>Disabled</option>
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
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> vendors
            </p>
        </div>
    </form>
</div>

<!-- Vendors List -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($vendors)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vendor ID</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assets</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($vendors as $vendor): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-building text-blue-600"></i>
                                </div>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($vendor['name']); ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?php echo $vendor['asset_count']; ?> assets • <?php echo $vendor['repair_count']; ?> repairs
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php if ($vendor['email']): ?>
                        <div class="text-sm text-gray-900">
                            <i class="fas fa-envelope mr-1 text-gray-400"></i>
                            <a href="mailto:<?php echo sanitize($vendor['email']); ?>" 
                               class="text-blue-600 hover:text-blue-800">
                                <?php echo sanitize($vendor['email']); ?>
                            </a>
                        </div>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">No email provided</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <code class="text-sm bg-gray-100 px-2 py-1 rounded font-mono">
                            <?php echo sanitize($vendor['vendor_id']); ?>
                        </code>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <div class="flex items-center space-x-2">
                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                <i class="fas fa-laptop mr-1"></i>
                                <?php echo $vendor['asset_count']; ?>
                            </span>
                            <?php if ($vendor['repair_count'] > 0): ?>
                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                <i class="fas fa-tools mr-1"></i>
                                <?php echo $vendor['repair_count']; ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $vendor['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <?php echo ucfirst($vendor['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php echo formatDate($vendor['created_at']); ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                        <a href="view.php?id=<?php echo $vendor['id']; ?>" 
                           class="text-blue-600 hover:text-blue-900" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit.php?id=<?php echo $vendor['id']; ?>" 
                           class="text-green-600 hover:text-green-900" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php if ($vendor['status'] === 'active'): ?>
                        <button onclick="confirmStatusChange(<?php echo $vendor['id']; ?>, 'disable', '<?php echo sanitize($vendor['name']); ?>')" 
                                class="text-yellow-600 hover:text-yellow-900" title="Disable Vendor">
                            <i class="fas fa-ban"></i>
                        </button>
                        <?php else: ?>
                        <button onclick="confirmStatusChange(<?php echo $vendor['id']; ?>, 'enable', '<?php echo sanitize($vendor['name']); ?>')" 
                                class="text-green-600 hover:text-green-900" title="Enable Vendor">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
                        <button onclick="confirmDelete('vendor', '<?php echo sanitize($vendor['name']); ?>', document.getElementById('delete-form-<?php echo $vendor['id']; ?>'))" 
                                class="text-red-600 hover:text-red-900" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                        <form id="delete-form-<?php echo $vendor['id']; ?>" action="delete.php" method="POST" class="hidden">
                            <input type="hidden" name="id" value="<?php echo $vendor['id']; ?>">
                        </form>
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
        <i class="fas fa-building text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No vendors found</h3>
        <p class="text-gray-500 mb-4">Get started by adding your first vendor.</p>
        <a href="add.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus mr-2"></i>
            Add First Vendor
        </a>
    </div>
    <?php endif; ?>
</div>

<!-- Hidden form for status changes -->
<form id="status-change-form" action="toggle_status.php" method="POST" class="hidden">
    <input type="hidden" name="id" id="status-vendor-id">
    <input type="hidden" name="action" id="status-action">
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
document.querySelector('select[name="status"]').addEventListener('change', function() {
    this.form.submit();
});

// Status change confirmation
function confirmStatusChange(vendorId, action, vendorName) {
    const actionText = action === 'enable' ? 'enable' : 'disable';
    const message = `Are you sure you want to ${actionText} vendor "${vendorName}"?`;
    
    showConfirmation(message, function() {
        document.getElementById('status-vendor-id').value = vendorId;
        document.getElementById('status-action').value = action;
        document.getElementById('status-change-form').submit();
    });
}

// Add click animation to vendor cards
document.addEventListener('DOMContentLoaded', function() {
    const vendorRows = document.querySelectorAll('tbody tr');
    vendorRows.forEach(function(row) {
        row.addEventListener('click', function(e) {
            // Don't trigger on action buttons
            if (e.target.closest('a, button')) return;
            
            const viewLink = this.querySelector('a[href*="view.php"]');
            if (viewLink) {
                window.location.href = viewLink.href;
            }
        });
    });
});
</script>

<?php include '../footer.php'; ?>