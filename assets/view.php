<?php
require_once '../config.php';
requireLogin();

$page_title = 'Asset Details';

// Get asset ID from URL or barcode scan
$asset_id = $_GET['id'] ?? null;
$barcode = $_GET['barcode'] ?? null;

if (!$asset_id && !$barcode) {
    $_SESSION['error'] = 'Asset not specified.';
    redirect('assets/index.php');
}

try {
    // Get asset details
    if ($barcode) {
        // Find asset by barcode (could be main asset barcode or item barcode)
        $stmt = $pdo->prepare("
            SELECT ia.* FROM it_assets ia WHERE ia.barcode = ?
            UNION
            SELECT ia.* FROM it_assets ia 
            JOIN asset_items ai ON ia.id = ai.asset_id 
            WHERE ai.barcode = ?
            LIMIT 1
        ");
        $stmt->execute([$barcode, $barcode]);
        $asset = $stmt->fetch();
        
        if (!$asset) {
            $_SESSION['error'] = 'Asset not found with the provided barcode.';
            redirect('assets/index.php');
        }
        $asset_id = $asset['id'];
    } else {
        $stmt = $pdo->prepare("SELECT * FROM it_assets WHERE id = ?");
        $stmt->execute([$asset_id]);
        $asset = $stmt->fetch();
    }

    if (!$asset) {
        $_SESSION['error'] = 'Asset not found.';
        redirect('assets/index.php');
    }

    // Get vendor details
    $vendor = null;
    if ($asset['vendor_id']) {
        $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
        $stmt->execute([$asset['vendor_id']]);
        $vendor = $stmt->fetch();
    }

    // Get asset items
    $stmt = $pdo->prepare("
        SELECT ai.*, 
               aa.id as assignment_id,
               aa.user_id,
               aa.assigned_to_place,
               aa.assignment_date,
               aa.notes as assignment_notes,
               aa.status as assignment_status,
               u.name as user_name,
               u.email as user_email
        FROM asset_items ai
        LEFT JOIN asset_assignments aa ON ai.id = aa.asset_item_id AND aa.status = 'active'
        LEFT JOIN users u ON aa.user_id = u.id
        WHERE ai.asset_id = ?
        ORDER BY ai.serial_num
    ");
    $stmt->execute([$asset_id]);
    $asset_items = $stmt->fetchAll();

    // Get assignment history
    $stmt = $pdo->prepare("
        SELECT aa.*, ai.serial_num, u.name as user_name, u.email as user_email
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        LEFT JOIN users u ON aa.user_id = u.id
        WHERE ai.asset_id = ?
        ORDER BY aa.assignment_date DESC
        LIMIT 10
    ");
    $stmt->execute([$asset_id]);
    $assignment_history = $stmt->fetchAll();

    // Get repair history
    $stmt = $pdo->prepare("
        SELECT r.*, ai.serial_num, v.name as vendor_name
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        LEFT JOIN vendors v ON r.vendor_id = v.id
        WHERE ai.asset_id = ?
        ORDER BY r.repair_date DESC
    ");
    $stmt->execute([$asset_id]);
    $repair_history = $stmt->fetchAll();

} catch (Exception $e) {
    logError("Asset view error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading asset details.';
    redirect('assets/index.php');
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
                    if (strpos($asset['asset_type'], 'software') !== false) {
                        $icon = 'fa-code';
                        $color = 'text-green-500';
                    } elseif ($asset['asset_type'] === 'hardware_consumable') {
                        $icon = 'fa-boxes';
                        $color = 'text-yellow-500';
                    }
                    ?>
                    <i class="fas <?php echo $icon . ' ' . $color; ?> text-3xl"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800"><?php echo sanitize($asset['name']); ?></h1>
                    <div class="flex items-center space-x-4 text-sm text-gray-600">
                        <?php if ($asset['brand']): ?>
                        <span><i class="fas fa-tag mr-1"></i><?php echo sanitize($asset['brand']); ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-barcode mr-1"></i><?php echo sanitize($asset['serial_num'] ?? 'N/A'); ?></span>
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
                    </div>
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <a href="edit.php?id=<?php echo $asset['id']; ?>" 
               class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-edit mr-2"></i>
                Edit
            </a>
            <?php if ($asset['barcode']): ?>
            <button onclick="generateQRCode('<?php echo $asset['barcode']; ?>')" 
                    class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-qrcode mr-2"></i>
                QR Code
            </button>
            <?php endif; ?>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
            </a>
        </div>
    </div>

    <!-- Asset Information Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
        <!-- Basic Details -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-info-circle text-blue-500 mr-2"></i>
                Basic Details
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Description</label>
                    <p class="text-gray-900"><?php echo $asset['description'] ? sanitize($asset['description']) : 'No description'; ?></p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Vendor</label>
                    <p class="text-gray-900"><?php echo $vendor ? sanitize($vendor['name']) : 'Not specified'; ?></p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Quantity</label>
                    <p class="text-gray-900"><?php echo $asset['quantity']; ?> items</p>
                </div>
                <?php if ($asset['barcode']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Asset Barcode</label>
                    <div class="flex items-center space-x-2">
                        <code class="text-sm bg-gray-100 px-2 py-1 rounded"><?php echo sanitize($asset['barcode']); ?></code>
                        <button onclick="copyToClipboard('<?php echo $asset['barcode']; ?>')" 
                                class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Financial Information -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-dollar-sign text-green-500 mr-2"></i>
                Financial Details
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Price</label>
                    <p class="text-gray-900 text-xl font-semibold">
                        <?php echo $asset['price'] ? formatCurrency($asset['price']) : 'Not specified'; ?>
                    </p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Fund Type</label>
                    <p class="text-gray-900"><?php echo sanitize($asset['fund_type']); ?></p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Procurement Date</label>
                    <p class="text-gray-900"><?php echo formatDate($asset['procurement_date']); ?></p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Invoice Number</label>
                    <p class="text-gray-900"><?php echo sanitize($asset['invoice_num'] ?? 'N/A'); ?></p>
                </div>
                <?php if ($asset['purchase_order_num']): ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Purchase Order</label>
                    <p class="text-gray-900"><?php echo sanitize($asset['purchase_order_num']); ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Status & Warranty -->
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i class="fas fa-shield-alt text-purple-500 mr-2"></i>
                Status & Warranty
            </h3>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-500">Warranty End Date</label>
                    <div class="flex items-center space-x-2">
                        <p class="text-gray-900"><?php echo formatDate($asset['warranty_end_date']); ?></p>
                        <?php if ($asset['warranty_end_date']): ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                            <?php 
                            $days_left = (strtotime($asset['warranty_end_date']) - time()) / (60 * 60 * 24);
                            if ($days_left < 0) echo 'bg-red-100 text-red-800';
                            elseif ($days_left < 30) echo 'bg-yellow-100 text-yellow-800';
                            else echo 'bg-green-100 text-green-800';
                            ?>">
                            <?php 
                            if ($days_left < 0) echo 'Expired';
                            elseif ($days_left < 30) echo ceil($days_left) . ' days left';
                            else echo 'Active';
                            ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-500">Items Status</label>
                    <div class="mt-2">
                        <?php 
                        $status_counts = array_count_values(array_column($asset_items, 'status'));
                        foreach ($status_counts as $status => $count):
                        ?>
                        <div class="flex justify-between items-center py-1">
                            <span class="text-sm capitalize"><?php echo $status; ?></span>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($status) {
                                    case 'available': echo 'bg-green-100 text-green-800'; break;
                                    case 'assigned': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'repair': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'disposed': echo 'bg-red-100 text-red-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo $count; ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php if ($asset['pdf_document']): 
                    // Debug: Check if file exists (optional - remove in production)
                    $pdf_path = $asset['pdf_document'];
                    $full_path = $_SERVER['DOCUMENT_ROOT'] . BASE_URL . '/' . ltrim($pdf_path, '/');
                    $file_exists = file_exists($full_path);
                ?>
                <div>
                    <label class="text-sm font-medium text-gray-500">Purchase Document</label>
                    
                    <button onclick="enhancedShowPDF('<?php echo addslashes($asset['pdf_document']); ?>')"
                            class="w-full mt-2 bg-blue-50 hover:bg-blue-100 text-blue-700 px-3 py-2 rounded-md flex items-center justify-center">
                        <i class="fas fa-file-pdf mr-2"></i>
                        View Document
                    </button>
                    
                    <!-- Alternative direct download link -->
                    <a href="<?php echo htmlspecialchars($asset['pdf_document']); ?>" 
                       target="_blank" 
                       class="w-full mt-1 bg-green-50 hover:bg-green-100 text-green-700 px-3 py-2 rounded-md flex items-center justify-center text-sm">
                        <i class="fas fa-external-link-alt mr-2"></i>
                        Open in New Tab
                    </a>
                    
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Asset Items Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-800 flex items-center">
                <i class="fas fa-list text-blue-500 mr-2"></i>
                Asset Items (<?php echo count($asset_items); ?>)
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Serial Number</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Barcode</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned To</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assignment Date</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($asset_items as $item): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?php echo sanitize($item['serial_num']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php if ($item['barcode']): ?>
                            <div class="flex items-center space-x-2">
                                <code class="text-xs bg-gray-100 px-2 py-1 rounded"><?php echo sanitize($item['barcode']); ?></code>
                                <button onclick="copyToClipboard('<?php echo $item['barcode']; ?>')" 
                                        class="text-gray-400 hover:text-gray-600">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                            <?php else: ?>
                            <span class="text-gray-400 text-sm">No barcode</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php 
                                switch($item['status']) {
                                    case 'available': echo 'bg-green-100 text-green-800'; break;
                                    case 'assigned': echo 'bg-blue-100 text-blue-800'; break;
                                    case 'repair': echo 'bg-yellow-100 text-yellow-800'; break;
                                    case 'disposed': echo 'bg-red-100 text-red-800'; break;
                                    default: echo 'bg-gray-100 text-gray-800';
                                }
                                ?>">
                                <?php echo ucfirst($item['status']); ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php if ($item['assignment_status'] === 'active'): ?>
                                <?php if ($item['user_name']): ?>
                                    <div>
                                        <div class="font-medium"><?php echo sanitize($item['user_name']); ?></div>
                                        <div class="text-gray-500"><?php echo sanitize($item['user_email']); ?></div>
                                    </div>
                                <?php elseif ($item['assigned_to_place']): ?>
                                    <div class="flex items-center">
                                        <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                                        <?php echo sanitize($item['assigned_to_place']); ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-gray-500">Not assigned</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <?php echo $item['assignment_date'] ? formatDate($item['assignment_date']) : 'N/A'; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                            <?php if ($item['status'] === 'available'): ?>
                            <a href="../assignments/add.php?item_id=<?php echo $item['id']; ?>" 
                               class="text-blue-600 hover:text-blue-900" title="Assign">
                                <i class="fas fa-user-plus"></i>
                            </a>
                            <?php endif; ?>
                            
                            <?php if ($item['status'] === 'assigned' && $item['assignment_id']): ?>
                            <a href="../assignments/return.php?id=<?php echo $item['assignment_id']; ?>" 
                               class="text-green-600 hover:text-green-900" title="Return">
                                <i class="fas fa-undo"></i>
                            </a>
                            <?php endif; ?>
                            
                            <a href="../repairs/add.php?item_id=<?php echo $item['id']; ?>" 
                               class="text-yellow-600 hover:text-yellow-900" title="Report Repair">
                                <i class="fas fa-tools"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- History Tabs -->
    <div class="bg-white rounded-lg shadow">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8 px-6">
                <button onclick="showTab('assignments')" 
                        class="tab-button py-4 px-1 border-b-2 font-medium text-sm border-blue-500 text-blue-600" 
                        id="assignments-tab">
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
        <div id="assignments-content" class="tab-content p-6">
            <?php if (!empty($assignment_history)): ?>
            <div class="space-y-4">
                <?php foreach ($assignment_history as $assignment): ?>
                <div class="flex items-start space-x-4 p-4 border border-gray-200 rounded-lg">
                    <div class="flex-shrink-0">
                        <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-blue-600"></i>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-gray-900">
                                Serial: <?php echo sanitize($assignment['serial_num']); ?>
                            </h4>
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                <?php echo $assignment['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                                <?php echo ucfirst($assignment['status']); ?>
                            </span>
                        </div>
                        <div class="mt-1">
                            <?php if ($assignment['user_name']): ?>
                            <p class="text-sm text-gray-700">
                                Assigned to: <strong><?php echo sanitize($assignment['user_name']); ?></strong>
                                (<?php echo sanitize($assignment['user_email']); ?>)
                            </p>
                            <?php elseif ($assignment['assigned_to_place']): ?>
                            <p class="text-sm text-gray-700">
                                Assigned to: <strong><?php echo sanitize($assignment['assigned_to_place']); ?></strong>
                            </p>
                            <?php endif; ?>
                            <p class="text-xs text-gray-500 mt-1">
                                From <?php echo formatDate($assignment['assignment_date']); ?>
                                <?php if ($assignment['return_date']): ?>
                                to <?php echo formatDate($assignment['return_date']); ?>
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
                <p class="text-gray-500">No assignment history found</p>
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
                                Serial: <?php echo sanitize($repair['serial_num']); ?>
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
                            <?php if ($repair['vendor_name']): ?>
                            <p class="text-sm text-gray-600">Vendor: <?php echo sanitize($repair['vendor_name']); ?></p>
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
                <p class="text-gray-500">No repair history found</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- QR Code Modal -->
<div id="qrcode-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg w-full max-w-md">
            <div class="p-4 border-b flex justify-between items-center">
                <h3 class="text-lg font-semibold">Asset QR Code</h3>
                <button onclick="closeQRModal()" class="text-gray-500">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6 text-center">
                <div id="qrcode-container" class="inline-block"></div>
                <p class="text-sm text-gray-600 mt-4 mb-4">
                    Scan this QR code to quickly access asset details
                </p>
                <button onclick="printQRCode()" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600">
                    <i class="fas fa-print mr-2"></i>Print QR Code
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Enhanced PDF Viewer Modal -->
<div id="pdf-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg w-full max-w-6xl h-5/6 flex flex-col">
            <div class="p-4 border-b flex justify-between items-center">
                <h3 class="text-lg font-semibold">Purchase Document</h3>
                <div class="flex space-x-2">
                    <button onclick="reloadPDF()" 
                           class="flex text-gray-600 hover:text-gray-800 text-sm px-3 py-1 border border-gray-300 rounded">
                        <i class="fas fa-redo mr-1"></i><span class="hidden md:block">Reload</span>
                    </button>
                    <a id="pdf-external-link" href="#" target="_blank" 
                       class="flex text-blue-600 hover:text-blue-800 text-sm px-3 py-1 border border-blue-300 rounded">
                        <i class="fas fa-external-link-alt mr-1"></i><span class="hidden md:block">Open in New Tab</span>
                    </a>
                    <a id="pdf-download-link" href="#" download 
                       class="flex text-green-600 hover:text-green-800 text-sm px-3 py-1 border border-green-300 rounded">
                        <i class="fas fa-download mr-1"></i><span class="hidden md:block">Download</span>
                    </a>
                    <button onclick="closePDFModal()" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            <div class="flex-1 p-4 relative">
                <!-- Loading indicator -->
                <div id="pdf-loading" class="absolute inset-0 flex items-center justify-center bg-white z-10">
                    <div class="text-center">
                        <i class="fas fa-spinner fa-spin text-3xl text-blue-600 mb-4"></i>
                        <p class="text-gray-600">Loading PDF...</p>
                    </div>
                </div>
                
                <!-- PDF iframe -->
                <iframe id="pdf-iframe" 
                        src="" 
                        class="w-full h-full border-0 rounded"
                        onload="hidePDFLoading()"
                        style="min-height: 500px;">
                </iframe>
            </div>
        </div>
    </div>
</div>

<script src="../qrcode.js"></script>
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

// Copy to clipboard functionality
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(function() {
        if (typeof showToast !== 'undefined') {
            showToast('Copied to clipboard!', 'success');
        } else {
            alert('Copied to clipboard: ' + text);
        }
    }).catch(function(err) {
        console.error('Failed to copy: ', err);
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        try {
            document.execCommand('copy');
            if (typeof showToast !== 'undefined') {
                showToast('Copied to clipboard!', 'success');
            } else {
                alert('Copied to clipboard: ' + text);
            }
        } catch (err) {
            console.error('Fallback copy failed: ', err);
        }
        document.body.removeChild(textArea);
    });
}

// QR Code functionality
function generateQRCode(barcode) {
    const modal = document.getElementById('qrcode-modal');
    const container = document.getElementById('qrcode-container');
    
    // Clear previous QR code
    container.innerHTML = '';
    
    try {
        // Build the URL that the QR code will link to
        const qrUrl = window.location.protocol + '//' + window.location.host + '<?php echo BASE_URL; ?>/assets/view.php?barcode=' + barcode;
        
        // Generate QR code using QRCode.js
        new QRCode(container, {
            text: barcode,
            width: 200,
            height: 200,
            colorDark: "#000000",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.M
        });
        
        modal.classList.remove('hidden');
        
    } catch (error) {
        console.error('QR Code generation error:', error);
        container.innerHTML = '<p class="text-red-500">Failed to generate QR code</p>';
        if (typeof showToast !== 'undefined') {
            showToast('Failed to generate QR code', 'error');
        }
    }
}

function closeQRModal() {
    document.getElementById('qrcode-modal').classList.add('hidden');
}

function printQRCode() {
    const qrElement = document.querySelector('#qrcode-container canvas, #qrcode-container img');
    if (qrElement) {
        const printWindow = window.open('', '_blank');
        
        let qrContent = '';
        if (qrElement.tagName === 'CANVAS') {
            qrContent = `<img src="${qrElement.toDataURL()}" style="width: 200px; height: 200px;">`;
        } else {
            qrContent = qrElement.outerHTML;
        }
        
        printWindow.document.write(`
            <html>
                <head>
                    <title>Asset QR Code - <?php echo sanitize($asset['name']); ?></title>
                    <style>
                        body { 
                            text-align: center; 
                            font-family: Arial, sans-serif;
                            margin: 20px;
                        }
                        .asset-info {
                            margin-bottom: 20px;
                        }
                        .asset-info p {
                            margin: 5px 0;
                        }
                        .qr-code {
                            margin: 20px 0;
                        }
                        @media print {
                            body { margin: 0; }
                        }
                    </style>
                </head>
                <body>
                    <div class="asset-info">
                        <h2><?php echo sanitize($asset['name']); ?></h2>
                        <p><strong>Serial:</strong> <?php echo sanitize($asset['serial_num'] ?? 'N/A'); ?></p>
                        <p><strong>Barcode:</strong> <?php echo sanitize($asset['barcode']); ?></p>
                        <p><strong>Vendor:</strong> <?php echo $vendor ? sanitize($vendor['name']) : 'Not specified'; ?></p>
                        <p><strong>Warranty Till:</strong> <?php echo $asset['warranty_end_date'] ? formatDate($asset['warranty_end_date']) : 'Not specified'; ?></p>
                    </div>
                    <div class="qr-code">
                        ${qrContent}
                    </div>
                    <p style="font-size: 12px; color: #666;">
                        Scan to access asset details in IT Asset Management System
                    </p>
                </body>
            </html>
        `);
        printWindow.document.close();
        printWindow.print();
        printWindow.close();
    } else {
        alert('No QR code found to print');
    }
}

// Enhanced PDF Modal functionality with better error handling and fallbacks
function enhancedShowPDF(pdfDocument) {
    // console.log('PDF document path from PHP:', pdfDocument);
    
    const modal = document.getElementById('pdf-modal');
    const iframe = document.getElementById('pdf-iframe');
    const externalLink = document.getElementById('pdf-external-link');
    const downloadLink = document.getElementById('pdf-download-link');
    
    // Construct full URL if it's a relative path
    let fullPdfUrl = pdfDocument;
    if (!pdfDocument.startsWith('http')) {
        const baseUrl = window.location.origin + '<?php echo BASE_URL; ?>';
        fullPdfUrl = baseUrl + '/' + pdfDocument.replace(/^\/+/, '');
    }
    
    // console.log('Full PDF URL:', fullPdfUrl);
    
    // Test URL accessibility
    fetch(fullPdfUrl, { method: 'HEAD' })
        .then(response => {

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
        })
        .catch(error => {
            console.error('PDF URL test failed:', error);
            if (typeof showToast !== 'undefined') {
                showToast('PDF file may not be accessible: ' + error.message, 'warning');
            }
        });
    
    // Show loading
    showPDFLoading();
    
    // Clear any previous error messages
    const existingError = iframe.parentNode.querySelector('.pdf-error');
    if (existingError) {
        existingError.remove();
    }
    
    // Reset iframe
    iframe.style.display = 'block';
    iframe.src = fullPdfUrl + '#toolbar=1&navpanes=1&scrollbar=1&view=FitH';
    
    // Set links
    externalLink.href = fullPdfUrl;
    downloadLink.href = fullPdfUrl;
    
    // Show modal
    modal.classList.remove('hidden');
    
    // Handle iframe load error
    iframe.onerror = function(error) {
        console.error('PDF iframe error:', error);
        showPDFError(fullPdfUrl);
    };
    
    // Set timeout to handle loading issues
    setTimeout(() => {
        if (document.getElementById('pdf-loading').style.display !== 'none') {
            hidePDFLoading();
            console.warn('PDF loading took too long, hiding loading indicator');
            
            // Show alternative options
            const alternativeDiv = document.createElement('div');
            alternativeDiv.className = 'pdf-error absolute inset-0 flex items-center justify-center bg-gray-50';
            alternativeDiv.innerHTML = `
                <div class="text-center p-8">
                    <i class="fas fa-clock text-4xl mb-4 text-yellow-500"></i>
                    <p class="mb-4 text-lg">PDF is taking longer than expected to load</p>
                    <p class="text-sm text-gray-600 mb-6">This might be due to file size or browser restrictions</p>
                    <div class="space-x-4">
                        <button onclick="reloadPDF()" 
                               class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                            <i class="fas fa-redo mr-2"></i>Try Again
                        </button>
                        <a href="${fullPdfUrl}" target="_blank" 
                           class="inline-block bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                            <i class="fas fa-external-link-alt mr-2"></i>Open in New Tab
                        </a>
                    </div>
                </div>
            `;
            iframe.parentNode.appendChild(alternativeDiv);
        }
    }, 5000); // 5 second timeout
}

function showPDFError(pdfUrl) {
    const iframe = document.getElementById('pdf-iframe');
    
    iframe.style.display = 'none';
    
    const errorDiv = document.createElement('div');
    errorDiv.className = 'pdf-error absolute inset-0 flex items-center justify-center bg-gray-50';
    errorDiv.innerHTML = `
        <div class="text-center p-8">
            <i class="fas fa-exclamation-triangle text-4xl mb-4 text-yellow-500"></i>
            <p class="mb-4 text-lg">Unable to display PDF in browser</p>
            <p class="text-sm text-gray-600 mb-6">This might be due to browser restrictions or file format issues</p>
            <div class="space-x-4">
                <a href="${pdfUrl}" target="_blank" 
                   class="inline-block bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                    <i class="fas fa-external-link-alt mr-2"></i>Open in New Tab
                </a>
                <a href="${pdfUrl}" download 
                   class="inline-block bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                    <i class="fas fa-download mr-2"></i>Download PDF
                </a>
            </div>
        </div>
    `;
    
    iframe.parentNode.appendChild(errorDiv);
}

// Additional helper functions
function reloadPDF() {
    const iframe = document.getElementById('pdf-iframe');
    const currentSrc = iframe.src;
    if (currentSrc) {
        showPDFLoading();
        // Remove any error messages
        const existingError = iframe.parentNode.querySelector('.pdf-error');
        if (existingError) {
            existingError.remove();
        }
        iframe.style.display = 'block';
        iframe.src = '';
        setTimeout(() => {
            iframe.src = currentSrc;
        }, 100);
    }
}

function showPDFLoading() {
    document.getElementById('pdf-loading').style.display = 'flex';
}

function hidePDFLoading() {
    document.getElementById('pdf-loading').style.display = 'none';
}

function closePDFModal() {
    const modal = document.getElementById('pdf-modal');
    const iframe = document.getElementById('pdf-iframe');
    
    modal.classList.add('hidden');
    iframe.src = ''; // Clear iframe to stop loading
    
    // Remove any error messages
    const existingError = iframe.parentNode.querySelector('.pdf-error');
    if (existingError) {
        existingError.remove();
    }
    
    // Show loading indicator for next time
    showPDFLoading();
}

// Close modals when clicking outside
document.getElementById('qrcode-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeQRModal();
    }
});

document.getElementById('pdf-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closePDFModal();
    }
});

// Close modals with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        if (!document.getElementById('pdf-modal').classList.contains('hidden')) {
            closePDFModal();
        }
        if (!document.getElementById('qrcode-modal').classList.contains('hidden')) {
            closeQRModal();
        }
    }
});

// Auto-focus on barcode scanned items
<?php if ($barcode): ?>
if (typeof showToast !== 'undefined') {
    showToast('Asset found by barcode scan!', 'success');
}
<?php endif; ?>
</script>

<?php include '../footer.php'; ?>