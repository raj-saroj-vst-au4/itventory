<?php
require_once '../config.php';
requireLogin();

$page_title = 'Users Management';

// Get filters and search
$search = $_GET['search'] ?? '';
$user_type = $_GET['user_type'] ?? '';
$status = $_GET['status'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(name LIKE ? OR email LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param]);
}

if (!empty($user_type)) {
    $where_conditions[] = "user_type = ?";
    $params[] = $user_type;
}

if (!empty($status)) {
    $where_conditions[] = "status = ?";
    $params[] = $status;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get users
    $sql = "
        SELECT u.*,
               (SELECT COUNT(*) FROM asset_assignments aa 
                JOIN asset_items ai ON aa.asset_item_id = ai.id
                WHERE aa.user_id = u.id AND aa.status = 'active') as active_assignments
        FROM users u
        $where_clause
        ORDER BY u.name ASC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    // Get total count for pagination
    $count_sql = "SELECT COUNT(*) as total FROM users u $where_clause";
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $limit);

    // Get user type statistics
    $stmt = $pdo->query("
        SELECT user_type, status, COUNT(*) as count 
        FROM users 
        GROUP BY user_type, status
        ORDER BY user_type, status
    ");
    $user_stats = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Users index error: " . $e->getMessage());
    $users = [];
    $user_stats = [];
    $total_records = 0;
    $total_pages = 1;
}

include '../header.php';
?>

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Users</h1>
    </div>
    <div class="flex space-x-3">
        <a href="add.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-user-plus mr-2"></i>
            Add User
        </a>
        <button onclick="window.print()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-print mr-2"></i>
            Print
        </button>
    </div>
</div>

<!-- User Statistics -->
<div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
    <?php
    $user_type_counts = [];
    $status_counts = ['active' => 0, 'disabled' => 0];
    
    foreach ($user_stats as $stat) {
        if (!isset($user_type_counts[$stat['user_type']])) {
            $user_type_counts[$stat['user_type']] = 0;
        }
        $user_type_counts[$stat['user_type']] += $stat['count'];
        $status_counts[$stat['status']] += $stat['count'];
    }
    
    $user_types = ['faculty', 'phd_student', 'staff', 'mba_student', 'ra'];
    $colors = [
        'faculty' => 'bg-blue-500',
        'phd_student' => 'bg-green-500',
        'staff' => 'bg-purple-500',
        'mba_student' => 'bg-yellow-500',
        'ra' => 'bg-red-500'
    ];
    ?>
    
    <?php foreach ($user_types as $type): ?>
    <div class="<?php echo $colors[$type]; ?> text-white p-4 rounded-lg">
        <div class="text-2xl font-bold"><?php echo $user_type_counts[$type] ?? 0; ?></div>
        <div class="text-sm opacity-90"><?php echo ucfirst(str_replace('_', ' ', $type)); ?></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="bg-white p-4 rounded-lg shadow mb-6">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
            <input type="text" name="search" value="<?php echo sanitize($search); ?>" 
                   placeholder="Name or email..." 
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">User Type</label>
            <select name="user_type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">All Types</option>
                <option value="faculty" <?php echo $user_type === 'faculty' ? 'selected' : ''; ?>>Faculty</option>
                <option value="phd_student" <?php echo $user_type === 'phd_student' ? 'selected' : ''; ?>>PhD Student</option>
                <option value="staff" <?php echo $user_type === 'staff' ? 'selected' : ''; ?>>Staff</option>
                <option value="mba_student" <?php echo $user_type === 'mba_student' ? 'selected' : ''; ?>>MBA Student</option>
                <option value="ra" <?php echo $user_type === 'ra' ? 'selected' : ''; ?>>Research Assistant</option>
            </select>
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
                Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $limit, $total_records); ?> of <?php echo number_format($total_records); ?> users
            </p>
        </div>
    </form>
</div>

<!-- Users List -->
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (!empty($users)): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assignments</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($users as $user): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user text-gray-600"></i>
                                </div>
                            </div>
                            <div class="ml-4">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo sanitize($user['name']); ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <i class="fas fa-envelope mr-1"></i>
                                    <?php echo sanitize($user['email']); ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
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
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $user['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <?php echo ucfirst($user['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php if ($user['active_assignments'] > 0): ?>
                        <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                            <i class="fas fa-laptop mr-1"></i>
                            <?php echo $user['active_assignments']; ?> assets
                        </span>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">No assignments</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <?php echo formatDate($user['created_at']); ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                        <a href="view.php?id=<?php echo $user['id']; ?>" 
                           class="text-blue-600 hover:text-blue-900" title="View Details">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit.php?id=<?php echo $user['id']; ?>" 
                           class="text-green-600 hover:text-green-900" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php if ($user['status'] === 'active'): ?>
                        <button onclick="confirmStatusChange(<?php echo $user['id']; ?>, 'disable', '<?php echo sanitize($user['name']); ?>')" 
                                class="text-yellow-600 hover:text-yellow-900" title="Disable User">
                            <i class="fas fa-ban"></i>
                        </button>
                        <?php else: ?>
                        <button onclick="confirmStatusChange(<?php echo $user['id']; ?>, 'enable', '<?php echo sanitize($user['name']); ?>')" 
                                class="text-green-600 hover:text-green-900" title="Enable User">
                            <i class="fas fa-check"></i>
                        </button>
                        <?php endif; ?>
                        <button onclick="confirmDelete('user', '<?php echo sanitize($user['name']); ?>', document.getElementById('delete-form-<?php echo $user['id']; ?>'))" 
                                class="text-red-600 hover:text-red-900" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                        <form id="delete-form-<?php echo $user['id']; ?>" action="delete.php" method="POST" class="hidden">
                            <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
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
        <i class="fas fa-users text-gray-400 text-6xl mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No users found</h3>
        <p class="text-gray-500 mb-4">Get started by adding your first user.</p>
        <a href="add.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            <i class="fas fa-user-plus mr-2"></i>
            Add First User
        </a>
    </div>
    <?php endif; ?>
</div>

<!-- Hidden form for status changes -->
<form id="status-change-form" action="toggle_status.php" method="POST" class="hidden">
    <input type="hidden" name="id" id="status-user-id">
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
document.querySelectorAll('select[name="user_type"], select[name="status"]').forEach(select => {
    select.addEventListener('change', function() {
        this.form.submit();
    });
});

// Status change confirmation
function confirmStatusChange(userId, action, userName) {
    const actionText = action === 'enable' ? 'enable' : 'disable';
    const message = `Are you sure you want to ${actionText} user "${userName}"?`;
    
    showConfirmation(message, function() {
        document.getElementById('status-user-id').value = userId;
        document.getElementById('status-action').value = action;
        document.getElementById('status-change-form').submit();
    });
}
</script>

<?php include '../footer.php'; ?>