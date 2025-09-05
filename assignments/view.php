<?php
require_once '../config.php';
requireLogin();

$page_title = 'Assignment Details';

$assignment_id = $_GET['id'] ?? null;
if (!$assignment_id || !is_numeric($assignment_id)) {
    $_SESSION['error'] = 'Invalid assignment ID.';
    redirect('assignments/index.php');
}

try {
    // Get assignment details
    $stmt = $pdo->prepare("
        SELECT aa.*, 
               ai.serial_num, ai.barcode as item_barcode, ai.status as item_status,
               ia.id as asset_id, ia.name as asset_name, ia.brand, ia.asset_type, 
               ia.barcode as asset_barcode, ia.warranty_end_date,
               u.name as user_name, u.email as user_email, u.user_type, u.status as user_status,
               v.name as vendor_name,
               DATEDIFF(CURDATE(), aa.assignment_date) as days_assigned,
               CASE 
                   WHEN aa.return_date IS NOT NULL THEN DATEDIFF(aa.return_date, aa.assignment_date)
                   ELSE NULL
               END as total_days
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN users u ON aa.user_id = u.id
        LEFT JOIN vendors v ON ia.vendor_id = v.id
        WHERE aa.id = ?
    ");
    $stmt->execute([$assignment_id]);
    $assignment = $stmt->fetch();
    
    if (!$assignment) {
        $_SESSION['error'] = 'Assignment not found.';
        redirect('assignments/index.php');
    }

    // Get related assignment history for this asset item
    $stmt = $pdo->prepare("
        SELECT aa.*, u.name as user_name, u.email as user_email
        FROM asset_assignments aa
        LEFT JOIN users u ON aa.user_id = u.id
        WHERE aa.asset_item_id = ? AND aa.id != ?
        ORDER BY aa.assignment_date DESC
        LIMIT 10
    ");
    $stmt->execute([$assignment['asset_item_id'], $assignment_id]);
    $related_assignments = $stmt->fetchAll();

    // Get repair history for this asset item
    $stmt = $pdo->prepare("
        SELECT r.*, v.name as repair_vendor_name
        FROM repairs r
        LEFT JOIN vendors v ON r.vendor_id = v.id
        WHERE r.asset_item_id = ?
        ORDER BY r.repair_date DESC
        LIMIT 5
    ");
    $stmt->execute([$assignment['asset_item_id']]);
    $repair_history = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Assignment view error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading assignment details.';
    redirect('assignments/index.php');
}

include '../header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 space-y-4 md:space-y-0">
        <div>
            <div class="flex items-center space-x-3 mb-2">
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
                    <i class="fas <?php echo $icon . ' ' . $color; ?> text-3xl"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800"><?php echo sanitize($assignment['asset_name']); ?></h1>
                    <div class="flex items-center space-x-4 text-sm text-gray-600">
                        <span><i class="fas fa-barcode mr-1"></i>SN: <?php echo sanitize($assignment['serial_num']); ?></span>
                        <?php if ($assignment['brand']): ?>
                        <span><i class="fas fa-tag mr-1"></i><?php echo sanitize($assignment['brand']); ?></span>
                        <?php endif; ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $assignment['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                            <?php echo ucfirst($assignment['status']); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <?php if ($assignment['status'] === 'active'): ?>
            <a href="return.php?id=<?php echo $assignment['id']; ?>" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-undo mr-2"></i>
                Return Asset
            </a>
            <?php endif; ?>
            <a href="edit.php?id=<?php echo $assignment['id']; ?>" 
               class="bg-yellow-600 hover:bg-yellow-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-edit mr-2"></i>
                Edit
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
            </a>
        </div>
    </div>

    <!-- Assignment Information Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Assignment Details -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-info-circle text-blue-500 mr-2"></i>
                Assignment Details
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Assigned To</label>
                    <?php if ($assignment['user_id']): ?>
                    <div class="flex items-center mt-1">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                                <i class="fas fa-user text-blue-600 text-sm"></i>
                            </div>
                        </div>
                        <div class="ml-3">
                            <p class="text-gray-900 font-medium"><?php echo sanitize($assignment['user_name']); ?></p>
                            <p class="text-gray-500 text-sm"><?php echo sanitize($assignment['user_email']); ?></p>
                            <p class="text-gray-500 text-xs"><?php echo ucfirst(str_replace('_', ' ', $assignment['user_type'])); ?></p>
                        </div>
                    </div>
                    <?php elseif ($assignment['assigned_to_place']): ?>
                    <div class="flex items-center mt-1">
                        <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                        <p class="text-gray-900 font-medium"><?php echo sanitize($assignment['assigned_to_place']); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div>
                    <label class="text-sm font-medium text-gray-500">Assignment Date</label>
                    <p class="text-gray-900"><?php echo formatDate($assignment['assignment_date']); ?></p>
                </div>
                
                <?php if ($assignment['return_date']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Return Date</label>
                    <p class="text-gray-900"><?php echo formatDate($assignment['return_date']); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if ($assignment['notes']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Notes</label>
                    <p class="text-gray-900"><?php echo sanitize($assignment['notes']); ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Duration & Status -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-clock text-green-500 mr-2"></i>
                Duration & Status
            </h3>
            <div class="space-y-4">
                <div class="text-center">
                    <?php if ($assignment['status'] === 'active'): ?>
                    <div class="text-3xl font-bold text-blue-600"><?php echo $assignment['days_assigned']; ?></div>
                    <div class="text-sm text-gray-500">Days Assigned</div>
                    <div class="mt-2">
                        <span class="inline-flex px-3 py-1 text-sm font-semibold rounded-full bg-green-100 text-green-800">
                            <i class="fas fa-circle text-xs mr-2 mt-1"></i>
                            Currently Active
                        </span>
                    </div>
                    <?php else: ?>
                    <div class="text-3xl font-bold text-gray-600"><?php echo $assignment['total_days']; ?></div>
                    <div class="text-sm text-gray-500">Total Days</div>
                    <div class="mt-2">
                        <span class="inline-flex px-3 py-1 text-sm font-semibold rounded-full bg-gray-100 text-gray-800">
                            <i class="fas fa-check-circle text-xs mr-2 mt-1"></i>
                            Returned
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="border-t border-gray-200 pt-4">
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-500">Asset Status:</span>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php 
                            switch($assignment['item_status']) {
                                case 'available': echo 'bg-green-100 text-green-800'; break;
                                case 'assigned': echo 'bg-blue-100 text-blue-800'; break;
                                case 'repair': echo 'bg-yellow-100 text-yellow-800'; break;
                                case 'disposed': echo 'bg-red-100 text-red-800'; break;
                                default: echo 'bg-gray-100 text-gray-800';
                            }
                            ?>">
                            <?php echo ucfirst($assignment['item_status']); ?>
                        </span>
                    </div>
                    
                    <?php if ($assignment['user_status'] === 'disabled'): ?>
                    <div class="flex justify-between items-center text-sm mt-2">
                        <span class="text-gray-500">User Status:</span>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                            <i class="fas fa-exclamation-triangle text-xs mr-1"></i>
                            Disabled
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Asset Information -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-laptop text-purple-500 mr-2"></i>
                Asset Information
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Asset Type</label>
                    <p class="text-gray-900"><?php echo ucfirst(str_replace('_', ' ', $assignment['asset_type'])); ?></p>
                </div>
                
                <?php if ($assignment['vendor_name']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Vendor</label>
                    <p class="text-gray-900"><?php echo sanitize($assignment['vendor_name']); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if ($assignment['warranty_end_date']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Warranty</label>
                    <div class="flex items-center space-x-2">
                        <p class="text-gray-900"><?php echo formatDate($assignment['warranty_end_date']); ?></p>
                        <?php 
                        $days_left = (strtotime($assignment['warranty_end_date']) - time()) / (60 * 60 * 24);
                        if ($days_left < 0): ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                            Expired
                        </span>
                        <?php elseif ($days_left < 30): ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                            <?php echo ceil($days_left); ?> days left
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="border-t border-gray-200 pt-3">
                    <div class="flex space-x-2">
                        <a href="../assets/view.php?id=<?php echo $assignment['asset_id']; ?>" 
                           class="flex-1 bg-blue-50 text-blue-700 px-3 py-2 rounded text-center text-sm font-medium hover:bg-blue-100">
                            <i class="fas fa-external-link-alt mr-1"></i>
                            View Asset
                        </a>
                        <?php if ($assignment['user_id']): ?>
                        <a href="../users/view.php?id=<?php echo $assignment['user_id']; ?>" 
                           class="flex-1 bg-green-50 text-green-700 px-3 py-2 rounded text-center text-sm font-medium hover:bg-green-100">
                            <i class="fas fa-user mr-1"></i>
                            View User
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <?php if ($assignment['status'] === 'active'): ?>
    <div class="bg-white rounded-lg shadow p-6 mb-8">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-bolt text-yellow-500 mr-2"></i>
            Quick Actions
        </h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <a href="return.php?id=<?php echo $assignment['id']; ?>" 
               class="flex flex-col items-center p-4 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                <i class="fas fa-undo text-green-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Return Asset</span>
            </a>
            <a href="../repairs/add.php?item_id=<?php echo $assignment['asset_item_id']; ?>" 
               class="flex flex-col items-center p-4 bg-yellow-50 rounded-lg hover:bg-yellow-100 transition-colors">
                <i class="fas fa-tools text-yellow-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Report Repair</span>
            </a>
            <a href="edit.php?id=<?php echo $assignment['id']; ?>" 
               class="flex flex-col items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                <i class="fas fa-edit text-blue-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Edit Assignment</span>
            </a>
            <button onclick="generateReport()" 
                    class="flex flex-col items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors">
                <i class="fas fa-file-pdf text-purple-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Generate Report</span>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- History Tabs -->
    <div class="bg-white rounded-lg shadow">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8 px-6">
                <button onclick="showTab('related')" 
                        class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-blue-500 text-blue-600" 
                        id="related-tab">
                    Assignment History
                </button>
                <button onclick="showTab('repairs')" 
                        class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300" 
                        id="repairs-tab">
                    Repair History
                </button>
            </nav>
        </div>

        <!-- Assignment History -->
        <div id="related-content" class="tab-content p-6">
            <?php if (!empty($related_assignments)): ?>
            <div class="space-y-4">
                <?php foreach ($related_assignments as $related): ?>
                <div class="flex items-start space-x-4 p-4 border border-gray-200 rounded-lg">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center
                            <?php echo $related['status'] === 'active' ? 'bg-green-100' : 'bg-gray-100'; ?>">
                            <i class="fas <?php echo $related['status'] === 'active' ? 'fa-check text-green-600' : 'fa-history text-gray-600'; ?>"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-gray-900">
                                Assignment #<?php echo $related['id']; ?>
                            </h4>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php echo $related['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                <?php echo ucfirst($related['status']); ?>
                            </span>
                        </div>
                        <div class="mt-1">
                            <?php if ($related['user_name']): ?>
                            <p class="text-sm text-gray-700">
                                Assigned to: <strong><?php echo sanitize($related['user_name']); ?></strong>
                                (<?php echo sanitize($related['user_email']); ?>)
                            </p>
                            <?php elseif ($related['assigned_to_place']): ?>
                            <p class="text-sm text-gray-700">
                                Assigned to: <strong><?php echo sanitize($related['assigned_to_place']); ?></strong>
                            </p>
                            <?php endif; ?>
                            <p class="text-xs text-gray-500 mt-1">
                                From <?php echo formatDate($related['assignment_date']); ?>
                                <?php if ($related['return_date']): ?>
                                to <?php echo formatDate($related['return_date']); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-history text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No other assignment history for this asset</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Repair History -->
        <div id="repairs-content" class="tab-content p-6 hidden">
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
                                Repair #<?php echo $repair['id']; ?>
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
                            <p class="text-sm text-gray-700"><strong>Issue:</strong> <?php echo sanitize($repair['issue']); ?></p>
                            <?php if ($repair['repair_vendor_name']): ?>
                            <p class="text-sm text-gray-600">Vendor: <?php echo sanitize($repair['repair_vendor_name']); ?></p>
                            <?php endif; ?>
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
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-tools text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No repair history for this asset</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Tab functionality
function showTab(tabName) {
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.add('hidden');
    });
    
    // Remove active state from all tabs
    document.querySelectorAll('.tab-button').forEach(button => {
        button.classList.remove('border-blue-500', 'text-blue-600');
        button.classList.add('border-transparent', 'text-gray-500');
    });
    
    // Show selected tab content
    document.getElementById(tabName + '-content').classList.remove('hidden');
    
    // Add active state to selected tab
    const activeTab = document.getElementById(tabName + '-tab');
    activeTab.classList.add('border-blue-500', 'text-blue-600');
    activeTab.classList.remove('border-transparent', 'text-gray-500');
}

// Generate assignment report
function generateReport() {
    const reportWindow = window.open('', '_blank');
    const reportContent = `
        <html>
            <head>
                <title>Assignment Report - <?php echo sanitize($assignment['asset_name']); ?></title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    .header { border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 20px; }
                    .section { margin-bottom: 20px; }
                    .label { font-weight: bold; color: #555; }
                    .status { padding: 4px 8px; border-radius: 4px; font-size: 12px; }
                    .active { background-color: #dcfce7; color: #166534; }
                    .returned { background-color: #f3f4f6; color: #374151; }
                    @media print { body { margin: 0; } }
                </style>
            </head>
            <body>
                <div class="header">
                    <h1>Asset Assignment Report</h1>
                    <p>Generated on: ${new Date().toLocaleDateString()}</p>
                </div>
                
                <div class="section">
                    <h2>Asset Information</h2>
                    <p><span class="label">Asset Name:</span> <?php echo sanitize($assignment['asset_name']); ?></p>
                    <p><span class="label">Serial Number:</span> <?php echo sanitize($assignment['serial_num']); ?></p>
                    <p><span class="label">Asset Type:</span> <?php echo ucfirst(str_replace('_', ' ', $assignment['asset_type'])); ?></p>
                    <?php if ($assignment['brand']): ?>
                    <p><span class="label">Brand:</span> <?php echo sanitize($assignment['brand']); ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="section">
                    <h2>Assignment Details</h2>
                    <?php if ($assignment['user_id']): ?>
                    <p><span class="label">Assigned To:</span> <?php echo sanitize($assignment['user_name']); ?> (<?php echo sanitize($assignment['user_email']); ?>)</p>
                    <p><span class="label">User Type:</span> <?php echo ucfirst(str_replace('_', ' ', $assignment['user_type'])); ?></p>
                    <?php elseif ($assignment['assigned_to_place']): ?>
                    <p><span class="label">Assigned To:</span> <?php echo sanitize($assignment['assigned_to_place']); ?></p>
                    <?php endif; ?>
                    <p><span class="label">Assignment Date:</span> <?php echo formatDate($assignment['assignment_date']); ?></p>
                    <?php if ($assignment['return_date']): ?>
                    <p><span class="label">Return Date:</span> <?php echo formatDate($assignment['return_date']); ?></p>
                    <p><span class="label">Total Duration:</span> <?php echo $assignment['total_days']; ?> days</p>
                    <?php else: ?>
                    <p><span class="label">Duration:</span> <?php echo $assignment['days_assigned']; ?> days (ongoing)</p>
                    <?php endif; ?>
                    <p><span class="label">Status:</span> <span class="status <?php echo $assignment['status']; ?>"><?php echo ucfirst($assignment['status']); ?></span></p>
                    <?php if ($assignment['notes']): ?>
                    <p><span class="label">Notes:</span> <?php echo sanitize($assignment['notes']); ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="section">
                    <p style="font-size: 12px; color: #666;">
                        This report was generated from the IT Asset Management System.
                    </p>
                </div>
            </body>
        </html>
    `;
    
    reportWindow.document.write(reportContent);
    reportWindow.document.close();
    reportWindow.print();
}
</script>

<?php include '../footer.php'; ?>