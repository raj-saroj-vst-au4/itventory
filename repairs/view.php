<?php
require_once '../config.php';
requireLogin();

$page_title = 'Repair Details';

$repair_id = $_GET['id'] ?? null;
if (!$repair_id || !is_numeric($repair_id)) {
    $_SESSION['error'] = 'Invalid repair ID.';
    redirect('repairs/index.php');
}

try {
    // Get repair details
    $stmt = $pdo->prepare("
        SELECT r.*, 
               ai.serial_num, ai.barcode as item_barcode, ai.status as item_status,
               ia.id as asset_id, ia.name as asset_name, ia.brand, ia.asset_type, 
               ia.warranty_end_date, ia.price as asset_price,
               av.name as asset_vendor_name,
               rv.name as repair_vendor_name, rv.email as repair_vendor_email,
               DATEDIFF(CURDATE(), r.repair_date) as days_since_repair
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN vendors av ON ia.vendor_id = av.id
        LEFT JOIN vendors rv ON r.vendor_id = rv.id
        WHERE r.id = ?
    ");
    $stmt->execute([$repair_id]);
    $repair = $stmt->fetch();
    
    if (!$repair) {
        $_SESSION['error'] = 'Repair not found.';
        redirect('repairs/index.php');
    }

    // Get current assignment if asset is assigned
    $stmt = $pdo->prepare("
        SELECT aa.*, u.name as user_name, u.email as user_email
        FROM asset_assignments aa
        LEFT JOIN users u ON aa.user_id = u.id
        WHERE aa.asset_item_id = ? AND aa.status = 'active'
        LIMIT 1
    ");
    $stmt->execute([$repair['asset_item_id']]);
    $current_assignment = $stmt->fetch();

    // Get related repairs for this asset
    $stmt = $pdo->prepare("
        SELECT r.*, rv.name as vendor_name
        FROM repairs r
        LEFT JOIN vendors rv ON r.vendor_id = rv.id
        WHERE r.asset_item_id = ? AND r.id != ?
        ORDER BY r.repair_date DESC
        LIMIT 10
    ");
    $stmt->execute([$repair['asset_item_id'], $repair_id]);
    $related_repairs = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Repair view error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading repair details.';
    redirect('repairs/index.php');
}

include '../header.php';
?>

<div class="max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 space-y-4 md:space-y-0">
        <div>
            <div class="flex items-center space-x-3 mb-2">
                <div class="flex-shrink-0">
                    <div class="w-16 h-16 bg-gradient-to-br from-yellow-500 to-red-600 rounded-lg flex items-center justify-center">
                        <i class="fas fa-tools text-white text-2xl"></i>
                    </div>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">Repair #<?php echo $repair['id']; ?></h1>
                    <div class="flex items-center space-x-4 text-sm text-gray-600">
                        <span><i class="fas fa-laptop mr-1"></i><?php echo sanitize($repair['asset_name']); ?></span>
                        <span><i class="fas fa-barcode mr-1"></i><?php echo sanitize($repair['serial_num']); ?></span>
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
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <?php if (in_array($repair['status'], ['pending', 'in_progress'])): ?>
            <a href="edit.php?id=<?php echo $repair['id']; ?>" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-edit mr-2"></i>
                Edit Repair
            </a>
            <?php endif; ?>
            <button onclick="generateRepairReport()" 
                    class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-file-pdf mr-2"></i>
                Generate Report
            </button>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
            </a>
        </div>
    </div>

    <!-- Repair Information Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Repair Details -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-clipboard text-yellow-500 mr-2"></i>
                Repair Details
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Issue Description</label>
                    <p class="text-gray-900 bg-gray-50 p-3 rounded border">
                        <?php echo sanitize($repair['issue']); ?>
                    </p>
                </div>
                
                <div>
                    <label class="text-sm font-medium text-gray-500">Repair Date</label>
                    <p class="text-gray-900"><?php echo formatDate($repair['repair_date']); ?></p>
                    <p class="text-xs text-gray-500"><?php echo $repair['days_since_repair']; ?> days ago</p>
                </div>
                
                <?php if ($repair['notes']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Additional Notes</label>
                    <p class="text-gray-900 text-sm bg-gray-50 p-3 rounded border">
                        <?php echo nl2br(sanitize($repair['notes'])); ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Financial Information -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-dollar-sign text-green-500 mr-2"></i>
                Cost Information
            </h3>
            <div class="space-y-4">
                <div class="text-center">
                    <?php if ($repair['repair_cost']): ?>
                    <div class="text-3xl font-bold text-gray-900"><?php echo formatCurrency($repair['repair_cost']); ?></div>
                    <div class="text-sm text-gray-500">Repair Cost</div>
                    <?php else: ?>
                    <div class="text-2xl font-bold text-gray-400">Not Specified</div>
                    <div class="text-sm text-gray-500">Cost not available</div>
                    <?php endif; ?>
                </div>
                
                <div class="border-t border-gray-200 pt-4">
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-500">Warranty Coverage:</span>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php echo $repair['warranty_covered'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                            <?php echo $repair['warranty_covered'] ? 'Covered' : 'Not Covered'; ?>
                        </span>
                    </div>
                    
                    <?php if ($repair['asset_price']): ?>
                    <div class="flex justify-between items-center mt-2">
                        <span class="text-sm text-gray-500">Asset Value:</span>
                        <span class="text-sm font-medium text-gray-700">
                            <?php echo formatCurrency($repair['asset_price']); ?>
                        </span>
                    </div>
                    
                    <?php if ($repair['repair_cost'] && $repair['asset_price']): ?>
                    <div class="flex justify-between items-center mt-2">
                        <span class="text-sm text-gray-500">% of Asset Value:</span>
                        <span class="text-sm font-medium text-gray-700">
                            <?php echo round(($repair['repair_cost'] / $repair['asset_price']) * 100, 1); ?>%
                        </span>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Vendor & Status -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-building text-purple-500 mr-2"></i>
                Vendor & Status
            </h3>
            <div class="space-y-4">
                <?php if ($repair['repair_vendor_name']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Repair Vendor</label>
                    <p class="text-gray-900 font-medium"><?php echo sanitize($repair['repair_vendor_name']); ?></p>
                    <?php if ($repair['repair_vendor_email']): ?>
                    <p class="text-sm text-gray-600">
                        <a href="mailto:<?php echo sanitize($repair['repair_vendor_email']); ?>" 
                           class="text-blue-600 hover:text-blue-800">
                            <?php echo sanitize($repair['repair_vendor_email']); ?>
                        </a>
                    </p>
                    <?php endif; ?>
                </div>
                <?php elseif ($repair['asset_vendor_name']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Asset Vendor</label>
                    <p class="text-gray-900"><?php echo sanitize($repair['asset_vendor_name']); ?></p>
                    <p class="text-xs text-gray-500">Used as repair vendor</p>
                </div>
                <?php else: ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Vendor</label>
                    <p class="text-gray-400">No vendor specified</p>
                </div>
                <?php endif; ?>
                
                <div class="border-t border-gray-200 pt-4">
                    <label class="text-sm font-medium text-gray-500">Current Status</label>
                    <div class="mt-2">
                        <span class="inline-flex px-3 py-2 text-sm font-semibold rounded-lg
                            <?php 
                            switch($repair['status']) {
                                case 'pending': echo 'bg-yellow-100 text-yellow-800'; break;
                                case 'in_progress': echo 'bg-blue-100 text-blue-800'; break;
                                case 'completed': echo 'bg-green-100 text-green-800'; break;
                                case 'cancelled': echo 'bg-red-100 text-red-800'; break;
                                default: echo 'bg-gray-100 text-gray-800';
                            }
                            ?>">
                            <i class="fas fa-circle text-xs mr-2 mt-1"></i>
                            <?php echo ucfirst(str_replace('_', ' ', $repair['status'])); ?>
                        </span>
                    </div>
                </div>
                
                <div class="border-t border-gray-200 pt-4">
                    <label class="text-sm font-medium text-gray-500">Asset Status</label>
                    <p class="text-sm text-gray-600 mt-1">
                        Currently: <span class="font-medium"><?php echo ucfirst($repair['item_status']); ?></span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <?php if (in_array($repair['status'], ['pending', 'in_progress'])): ?>
    <div class="bg-white rounded-lg shadow p-6 mb-8">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-bolt text-yellow-500 mr-2"></i>
            Quick Actions
        </h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <?php if ($repair['status'] === 'pending'): ?>
            <button onclick="updateRepairStatus('in_progress')" 
                    class="flex flex-col items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                <i class="fas fa-play text-blue-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Start Repair</span>
            </button>
            <?php endif; ?>
            
            <?php if ($repair['status'] === 'in_progress'): ?>
            <button onclick="updateRepairStatus('completed')" 
                    class="flex flex-col items-center p-4 bg-green-50 rounded-lg hover:bg-green-100 transition-colors">
                <i class="fas fa-check text-green-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Complete Repair</span>
            </button>
            <?php endif; ?>
            
            <a href="edit.php?id=<?php echo $repair['id']; ?>" 
               class="flex flex-col items-center p-4 bg-yellow-50 rounded-lg hover:bg-yellow-100 transition-colors">
                <i class="fas fa-edit text-yellow-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Edit Details</span>
            </a>
            
            <button onclick="updateRepairStatus('cancelled')" 
                    class="flex flex-col items-center p-4 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                <i class="fas fa-times text-red-500 text-2xl mb-2"></i>
                <span class="text-sm font-medium text-gray-700">Cancel Repair</span>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Asset Information -->
    <div class="bg-white rounded-lg shadow mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-laptop text-blue-500 mr-2"></i>
                Asset Information
            </h3>
        </div>
        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-4">
                    <div>
                        <label class="text-sm font-medium text-gray-500">Asset Name</label>
                        <p class="text-lg font-medium text-gray-900"><?php echo sanitize($repair['asset_name']); ?></p>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-sm font-medium text-gray-500">Brand</label>
                            <p class="text-gray-900"><?php echo sanitize($repair['brand'] ?? 'Not specified'); ?></p>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-gray-500">Serial Number</label>
                            <p class="text-gray-900 font-mono"><?php echo sanitize($repair['serial_num']); ?></p>
                        </div>
                    </div>
                    
                    <div>
                        <label class="text-sm font-medium text-gray-500">Asset Type</label>
                        <p class="text-gray-900"><?php echo ucfirst(str_replace('_', ' ', $repair['asset_type'])); ?></p>
                    </div>
                </div>
                
                <div class="space-y-4">
                    <?php if ($repair['warranty_end_date']): ?>
                    <div>
                        <label class="text-sm font-medium text-gray-500">Warranty Status</label>
                        <div class="flex items-center space-x-2">
                            <p class="text-gray-900"><?php echo formatDate($repair['warranty_end_date']); ?></p>
                            <?php 
                            $days_left = (strtotime($repair['warranty_end_date']) - time()) / (60 * 60 * 24);
                            if ($days_left < 0): ?>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                                Expired
                            </span>
                            <?php elseif ($days_left < 30): ?>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                <?php echo ceil($days_left); ?> days left
                            </span>
                            <?php else: ?>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                                Active
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($current_assignment): ?>
                    <div>
                        <label class="text-sm font-medium text-gray-500">Currently Assigned To</label>
                        <?php if ($current_assignment['user_name']): ?>
                        <p class="text-gray-900"><?php echo sanitize($current_assignment['user_name']); ?></p>
                        <p class="text-sm text-gray-600"><?php echo sanitize($current_assignment['user_email']); ?></p>
                        <?php elseif ($current_assignment['assigned_to_place']): ?>
                        <p class="text-gray-900"><?php echo sanitize($current_assignment['assigned_to_place']); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="text-right">
                        <a href="../assets/view.php?id=<?php echo $repair['asset_id']; ?>" 
                           class="inline-flex items-center px-4 py-2 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100">
                            <i class="fas fa-external-link-alt mr-2"></i>
                            View Full Asset Details
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Related Repairs History -->
    <div class="bg-white rounded-lg shadow">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-history text-green-500 mr-2"></i>
                Other Repairs for This Asset
            </h3>
        </div>
        <div class="p-6">
            <?php if (!empty($related_repairs)): ?>
            <div class="space-y-4">
                <?php foreach ($related_repairs as $related): ?>
                <div class="flex items-start space-x-4 p-4 border border-gray-200 rounded-lg">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center
                            <?php 
                            switch($related['status']) {
                                case 'pending': echo 'bg-yellow-100'; break;
                                case 'in_progress': echo 'bg-blue-100'; break;
                                case 'completed': echo 'bg-green-100'; break;
                                case 'cancelled': echo 'bg-red-100'; break;
                                default: echo 'bg-gray-100';
                            }
                            ?>">
                            <i class="fas fa-tools <?php 
                            switch($related['status']) {
                                case 'pending': echo 'text-yellow-600'; break;
                                case 'in_progress': echo 'text-blue-600'; break;
                                case 'completed': echo 'text-green-600'; break;
                                case 'cancelled': echo 'text-red-600'; break;
                                default: echo 'text-gray-600';
                            }
                            ?>"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-gray-900">
                                Repair #<?php echo $related['id']; ?>
                            </h4>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($related['status']) {
                                    case 'pending': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'in_progress': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'completed': echo 'bg-green-100 text-green-800'; break;
                                    case 'cancelled': echo 'bg-red-100 text-red-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $related['status'])); ?>
                            </span>
                        </div>
                        <div class="mt-1">
                            <p class="text-sm text-gray-700"><?php echo sanitize($related['issue']); ?></p>
                            <div class="flex items-center space-x-4 mt-2 text-xs text-gray-500">
                                <span>Date: <?php echo formatDate($related['repair_date']); ?></span>
                                <?php if ($related['vendor_name']): ?>
                                <span>Vendor: <?php echo sanitize($related['vendor_name']); ?></span>
                                <?php endif; ?>
                                <?php if ($related['repair_cost']): ?>
                                <span>Cost: <?php echo formatCurrency($related['repair_cost']); ?></span>
                                <?php endif; ?>
                                <?php if ($related['warranty_covered']): ?>
                                <span class="text-green-600">Warranty Covered</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-center py-8">
                <i class="fas fa-tools text-gray-400 text-4xl mb-4"></i>
                <p class="text-gray-500">No other repairs found for this asset</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Hidden form for status updates -->
<form id="status-update-form" action="update_status.php" method="POST" class="hidden">
    <input type="hidden" name="id" value="<?php echo $repair['id']; ?>">
    <input type="hidden" name="status" id="new-status">
</form>

<script>
// Update repair status
function updateRepairStatus(newStatus) {
    const statusText = newStatus.replace('_', ' ');
    let message = `Are you sure you want to mark this repair as "${statusText}"?`;
    
    if (newStatus === 'completed') {
        message += '\n\nThis will change the asset status to "available" and it can be reassigned.';
    } else if (newStatus === 'cancelled') {
        message += '\n\nThis will change the asset status to "available". Consider documenting why the repair was cancelled.';
    }
    
    showConfirmation(message, function() {
        document.getElementById('new-status').value = newStatus;
        document.getElementById('status-update-form').submit();
    });
}

// Generate repair report
function generateRepairReport() {
    const reportWindow = window.open('', '_blank');
    const reportContent = `
        <html>
            <head>
                <title>Repair Report #<?php echo $repair['id']; ?></title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    .header { border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 20px; }
                    .section { margin-bottom: 20px; }
                    .label { font-weight: bold; color: #555; }
                    .status { padding: 4px 8px; border-radius: 4px; font-size: 12px; }
                    .pending { background-color: #fef3c7; color: #92400e; }
                    .in_progress { background-color: #dbeafe; color: #1e40af; }
                    .completed { background-color: #dcfce7; color: #166534; }
                    .cancelled { background-color: #fee2e2; color: #dc2626; }
                    @media print { body { margin: 0; } }
                </style>
            </head>
            <body>
                <div class="header">
                    <h1>Repair Report #<?php echo $repair['id']; ?></h1>
                    <p>Generated on: ${new Date().toLocaleDateString()}</p>
                </div>
                
                <div class="section">
                    <h2>Asset Information</h2>
                    <p><span class="label">Asset Name:</span> <?php echo sanitize($repair['asset_name']); ?></p>
                    <p><span class="label">Serial Number:</span> <?php echo sanitize($repair['serial_num']); ?></p>
                    <p><span class="label">Asset Type:</span> <?php echo ucfirst(str_replace('_', ' ', $repair['asset_type'])); ?></p>
                    <?php if ($repair['brand']): ?>
                    <p><span class="label">Brand:</span> <?php echo sanitize($repair['brand']); ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="section">
                    <h2>Repair Details</h2>
                    <p><span class="label">Repair Date:</span> <?php echo formatDate($repair['repair_date']); ?></p>
                    <p><span class="label">Status:</span> <span class="status <?php echo $repair['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $repair['status'])); ?></span></p>
                    <p><span class="label">Issue:</span></p>
                    <p style="margin-left: 20px; border-left: 3px solid #ccc; padding-left: 10px;"><?php echo sanitize($repair['issue']); ?></p>
                    <?php if ($repair['repair_cost']): ?>
                    <p><span class="label">Cost:</span> <?php echo formatCurrency($repair['repair_cost']); ?></p>
                    <?php endif; ?>
                    <p><span class="label">Warranty Coverage:</span> <?php echo $repair['warranty_covered'] ? 'Yes' : 'No'; ?></p>
                    <?php if ($repair['repair_vendor_name']): ?>
                    <p><span class="label">Repair Vendor:</span> <?php echo sanitize($repair['repair_vendor_name']); ?></p>
                    <?php endif; ?>
                    <?php if ($repair['notes']): ?>
                    <p><span class="label">Notes:</span></p>
                    <p style="margin-left: 20px; border-left: 3px solid #ccc; padding-left: 10px;"><?php echo nl2br(sanitize($repair['notes'])); ?></p>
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