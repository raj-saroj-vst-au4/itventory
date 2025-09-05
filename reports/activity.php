<?php
require_once '../config.php';
requireLogin();

$page_title = 'Activity Logs';

// Get filters
$action_filter = $_GET['action'] ?? '';
$admin_filter = $_GET['admin'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($action_filter)) {
    $where_conditions[] = "al.action LIKE ?";
    $params[] = "%$action_filter%";
}

if (!empty($admin_filter)) {
    $where_conditions[] = "al.admin_id = ?";
    $params[] = $admin_filter;
}

if (!empty($date_from)) {
    $where_conditions[] = "DATE(al.created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "DATE(al.created_at) <= ?";
    $params[] = $date_to;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get activity logs
    $sql = "
        SELECT al.*, a.username
        FROM activity_logs al
        JOIN admins a ON al.admin_id = a.id
        $where_clause
        ORDER BY al.created_at DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $activities = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "
        SELECT COUNT(*) as total 
        FROM activity_logs al
        JOIN admins a ON al.admin_id = a.id
        $where_clause
    ";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get admins for filter
    $stmt = $pdo->query("SELECT id, username FROM admins ORDER BY username");
    $admins = $stmt->fetchAll();

    // Get activity statistics
    $stmt = $pdo->query("
        SELECT 
            DATE(created_at) as activity_date,
            COUNT(*) as count
        FROM activity_logs
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY activity_date DESC
    ");
    $daily_stats = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Activity logs error: " . $e->getMessage());
    $activities = [];
    $admins = [];
    $daily_stats = [];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Activities</h1>
    </div>
    <div class="flex space-x-3">
        <button onclick="exportLogs()" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-download mr-2"></i>
            Export
        </button>
        <button onclick="window.print()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-print mr-2"></i>
            Print
        </button>
    </div>
</div>

<!-- Activity Statistics -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo number_format($total_records); ?></div>
        <div class="text-sm opacity-90">Total Activities</div>
    </div>
    
    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold">
            <?php 
            $today_count = 0;
            foreach ($daily_stats as $stat) {
                if ($stat['activity_date'] === date('Y-m-d')) {
                    $today_count = $stat['count'];
                    break;
                }
            }
            echo $today_count;
            ?>
        </div>
        <div class="text-sm opacity-90">Today's Activities</div>
    </div>
    
    <div class="bg-gradient-to-r from-purple-500 to-purple-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo count($admins); ?></div>
        <div class="text-sm opacity-90">Active Admins</div>
    </div>
    
    <div class="bg-gradient-to-r from-orange-500 to-orange-600 text-white p-4 rounded-lg">
        <div class="text-2xl font-bold">
            <?php 
            $week_total = array_sum(array_column($daily_stats, 'count'));
            $avg_daily = count($daily_stats) > 0 ? round($week_total / count($daily_stats), 1) : 0;
            echo $avg_daily;
            ?>
        </div>
        <div class="text-sm opacity-90">Daily Average (7 days)</div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-6 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Action</label>
            <input type="text" name="action" value="<?php echo sanitize($action_filter); ?>" 
                   placeholder="Search actions..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Admin</label>
            <select name="admin" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Admins</option>
                <?php foreach ($admins as $admin): ?>
                <option value="<?php echo $admin['id']; ?>" <?php echo $admin_filter == $admin['id'] ? 'selected' : ''; ?>>
                    <?php echo sanitize($admin['username']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">From Date</label>
            <input type="date" name="date_from" value="<?php echo sanitize($date_from); ?>"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">To Date</label>
            <input type="date" name="date_to" value="<?php echo sanitize($date_to); ?>"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div class="flex items-end space-x-2">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">
                <i class="fas fa-search mr-2"></i>Filter
            </button>
            <a href="activity.php" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-md">
                <i class="fas fa-times mr-2"></i>Clear
            </a>
        </div>
        
        <div class="text-right">
            <p class="text-sm text-gray-600 mt-2">
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> activities
            </p>
        </div>
    </form>
</div>

<!-- Activity Logs Table -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($activities)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Timestamp</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Admin</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">IP Address</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($activities as $activity): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <div><?php echo date('M d, Y', strtotime($activity['created_at'])); ?></div>
                        <div class="text-xs text-gray-500"><?php echo date('H:i:s', strtotime($activity['created_at'])); ?></div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user text-blue-600 text-sm"></i>
                                </div>
                            </div>
                            <div class="ml-3">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($activity['username']); ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="text-sm font-medium text-gray-900">
                            <?php echo sanitize($activity['action']); ?>
                        </div>
                        <?php if ($activity['table_name']): ?>
                        <div class="text-xs text-gray-500">
                            Table: <?php echo sanitize($activity['table_name']); ?>
                            <?php if ($activity['record_id']): ?>
                            • ID: <?php echo $activity['record_id']; ?>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($activity['old_values'] || $activity['new_values']): ?>
                        <button onclick="showActivityDetails(<?php echo htmlspecialchars(json_encode([
                            'id' => $activity['id'],
                            'action' => $activity['action'],
                            'old_values' => $activity['old_values'],
                            'new_values' => $activity['new_values'],
                            'timestamp' => $activity['created_at']
                        ])); ?>)" 
                                class="text-blue-600 hover:text-blue-900 text-sm">
                            <i class="fas fa-eye mr-1"></i>View Changes
                        </button>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">No details</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <code class="text-xs bg-gray-100 px-2 py-1 rounded">
                            <?php echo sanitize($activity['ip_address'] ?? 'Unknown'); ?>
                        </code>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                        <button onclick="showActivityDetails(<?php echo htmlspecialchars(json_encode([
                            'id' => $activity['id'],
                            'action' => $activity['action'],
                            'old_values' => $activity['old_values'],
                            'new_values' => $activity['new_values'],
                            'timestamp' => $activity['created_at'],
                            'user_agent' => $activity['user_agent']
                        ])); ?>)" 
                                class="text-blue-600 hover:text-blue-900">
                            <i class="fas fa-info-circle"></i>
                        </button>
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
        <i class="fas fa-list text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No activity logs found</h3>
        <p class="text-gray-500 mb-4">No activities match your current filters.</p>
    </div>
    <?php endif; ?>
</div>

<!-- Activity Details Modal -->
<div id="activity-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg w-full max-w-2xl max-h-96 overflow-y-auto">
            <div class="p-4 border-b flex justify-between items-center">
                <h3 class="text-lg font-semibold">Activity Details</h3>
                <button onclick="closeActivityModal()" class="text-gray-500">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="activity-details-content">
                    <!-- Content will be populated by JavaScript -->
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Show activity details in modal
function showActivityDetails(activity) {
    const modal = document.getElementById('activity-modal');
    const content = document.getElementById('activity-details-content');
    
    let html = `
        <div class="space-y-4">
            <div>
                <h4 class="font-medium text-gray-800">Action:</h4>
                <p class="text-gray-600">${activity.action}</p>
            </div>
            <div>
                <h4 class="font-medium text-gray-800">Timestamp:</h4>
                <p class="text-gray-600">${new Date(activity.timestamp).toLocaleString()}</p>
            </div>
    `;
    
    if (activity.old_values) {
        const oldValues = JSON.parse(activity.old_values);
        html += `
            <div>
                <h4 class="font-medium text-gray-800">Previous Values:</h4>
                <pre class="bg-red-50 border border-red-200 p-3 rounded text-sm overflow-x-auto">${JSON.stringify(oldValues, null, 2)}</pre>
            </div>
        `;
    }
    
    if (activity.new_values) {
        const newValues = JSON.parse(activity.new_values);
        html += `
            <div>
                <h4 class="font-medium text-gray-800">New Values:</h4>
                <pre class="bg-green-50 border border-green-200 p-3 rounded text-sm overflow-x-auto">${JSON.stringify(newValues, null, 2)}</pre>
            </div>
        `;
    }
    
    if (activity.user_agent) {
        html += `
            <div>
                <h4 class="font-medium text-gray-800">User Agent:</h4>
                <p class="text-gray-600 text-sm break-all">${activity.user_agent}</p>
            </div>
        `;
    }
    
    html += '</div>';
    content.innerHTML = html;
    modal.classList.remove('hidden');
}

function closeActivityModal() {
    document.getElementById('activity-modal').classList.add('hidden');
}

// Export logs functionality
function exportLogs() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'csv');
    window.location.href = 'activity.php?' + params.toString();
}

// Auto-submit form on date changes
document.querySelectorAll('input[name="date_from"], input[name="date_to"]').forEach(input => {
    input.addEventListener('change', function() {
        this.form.submit();
    });
});

// Quick date filters
function setDateFilter(days) {
    const fromDate = new Date();
    fromDate.setDate(fromDate.getDate() - days);
    
    document.querySelector('input[name="date_from"]').value = fromDate.toISOString().split('T')[0];
    document.querySelector('input[name="date_to"]').value = new Date().toISOString().split('T')[0];
    document.querySelector('form').submit();
}

// Add quick filter buttons
document.addEventListener('DOMContentLoaded', function() {
    const filterDiv = document.querySelector('form .grid');
    if (filterDiv) {
        const quickFilters = document.createElement('div');
        quickFilters.className = 'md:col-span-6 text-center border-t pt-4';
        quickFilters.innerHTML = `
            <div class="space-x-2">
                <button type="button" onclick="setDateFilter(1)" class="text-sm bg-gray-100 hover:bg-gray-200 px-3 py-1 rounded">Today</button>
                <button type="button" onclick="setDateFilter(7)" class="text-sm bg-gray-100 hover:bg-gray-200 px-3 py-1 rounded">Last 7 days</button>
                <button type="button" onclick="setDateFilter(30)" class="text-sm bg-gray-100 hover:bg-gray-200 px-3 py-1 rounded">Last 30 days</button>
            </div>
        `;
        filterDiv.appendChild(quickFilters);
    }
});
</script>

<?php include '../footer.php'; ?>