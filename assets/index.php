<?php
require_once '../config.php';
requireLogin();

$page_title = 'IT Assets';

// Get filters and search
$search = $_GET['search'] ?? '';
$asset_type = $_GET['asset_type'] ?? '';
$vendor_id = $_GET['vendor_id'] ?? '';
$fund_type = $_GET['fund_type'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(ia.name LIKE ? OR ia.brand LIKE ? OR ia.serial_num LIKE ? OR ia.invoice_num LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if (!empty($asset_type)) {
    $where_conditions[] = "ia.asset_type = ?";
    $params[] = $asset_type;
}

if (!empty($vendor_id)) {
    $where_conditions[] = "ia.vendor_id = ?";
    $params[] = $vendor_id;
}

if (!empty($fund_type)) {
    $where_conditions[] = "ia.fund_type = ?";
    $params[] = $fund_type;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get assets with vendor information
    $sql = "
        SELECT ia.*, v.name as vendor_name,
               (SELECT COUNT(*) FROM asset_items ai WHERE ai.asset_id = ia.id) as total_items,
               (SELECT COUNT(*) FROM asset_items ai 
                JOIN asset_assignments aa ON ai.id = aa.asset_item_id 
                WHERE ai.asset_id = ia.id AND aa.status = 'active') as assigned_items
        FROM it_assets ia
        LEFT JOIN vendors v ON ia.vendor_id = v.id
        $where_clause
        ORDER BY ia.created_at DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assets = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "SELECT COUNT(*) as total FROM it_assets ia $where_clause";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get vendors for filter
    $stmt = $pdo->query("SELECT id, name FROM vendors WHERE status = 'active' ORDER BY name");
    $vendors = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Assets index error: " . $e->getMessage());
    $assets = [];
    $vendors = [];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Assets</h1>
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

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-6 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" 
                   placeholder="Name, brand, serial..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Asset Type</label>
            <select name="asset_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Types</option>
                <option value="hardware_asset" <?php echo $asset_type === 'hardware_asset' ? 'selected' : ''; ?>>Hardware Asset</option>
                <option value="hardware_consumable" <?php echo $asset_type === 'hardware_consumable' ? 'selected' : ''; ?>>Hardware Consumable</option>
                <option value="software_onetime" <?php echo $asset_type === 'software_onetime' ? 'selected' : ''; ?>>Software One-time</option>
                <option value="software_subscription" <?php echo $asset_type === 'software_subscription' ? 'selected' : ''; ?>>Software Subscription</option>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Vendor</label>
            <select name="vendor_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Vendors</option>
                <?php foreach ($vendors as $vendor): ?>
                <option value="<?php echo $vendor['id']; ?>" <?php echo $vendor_id == $vendor['id'] ? 'selected' : ''; ?>>
                    <?php echo sanitize($vendor['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Fund Type</label>
            <select name="fund_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Funds</option>
                <option value="Department DDF" <?php echo $fund_type === 'Department DDF' ? 'selected' : ''; ?>>Department DDF</option>
                <option value="Personal DDF" <?php echo $fund_type === 'Personal DDF' ? 'selected' : ''; ?>>Personal DDF</option>
                <option value="Personal RDF" <?php echo $fund_type === 'Personal RDF' ? 'selected' : ''; ?>>Personal RDF</option>
                <option value="Project Fund" <?php echo $fund_type === 'Project Fund' ? 'selected' : ''; ?>>Project Fund</option>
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
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> assets
            </p>
        </div>
    </form>
</div>

<!-- Assets List -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($assets)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Asset</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Price</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Items</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Barcode</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($assets as $asset): ?>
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
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php echo sanitize($asset['vendor_name'] ?? 'N/A'); ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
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
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php if ($asset['barcode']): ?>
                        <div class="flex items-center space-x-2">
                            <code class="text-xs bg-gray-100 px-2 py-1 rounded"><?php echo sanitize($asset['barcode']); ?></code>
                            <button onclick="copyToClipboard('<?php echo $asset['barcode']; ?>')" 
                                    class="text-gray-400 hover:text-gray-600">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">Not generated</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                        <a href="view.php?id=<?php echo $asset['id']; ?>" 
                           class="text-blue-600 hover:text-blue-900">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit.php?id=<?php echo $asset['id']; ?>" 
                           class="text-green-600 hover:text-green-900">
                            <i class="fas fa-edit"></i>
                        </a>
                        <button onclick="confirmDelete('asset', '<?php echo sanitize($asset['name']); ?>', document.getElementById('delete-form-<?php echo $asset['id']; ?>'))" 
                                class="text-red-600 hover:text-red-900">
                            <i class="fas fa-trash"></i>
                        </button>
                        <form id="delete-form-<?php echo $asset['id']; ?>" action="delete.php" method="POST" class="hidden">
                            <input type="hidden" name="id" value="<?php echo $asset['id']; ?>">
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
        <i class="fas fa-laptop text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No assets found</h3>
        <p class="text-gray-500 mb-4">Get started by adding your first IT asset.</p>
        <a href="add.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus mr-2"></i>
            Add First Asset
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
document.querySelectorAll('select[name="asset_type"], select[name="vendor_id"], select[name="fund_type"]').forEach(select => {
    select.addEventListener('change', function() {
        this.form.submit();
    });
});
</script>

<?php include '../footer.php'; ?>