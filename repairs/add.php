<?php
require_once '../config.php';
requireLogin();

$page_title = 'Report New Repair';

// Get pre-selected asset item from URL parameter
$preselected_item_id = $_GET['item_id'] ?? null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $asset_item_id = $_POST['asset_item_id'] ?? null;
    $repair_date = $_POST['repair_date'] ?? date('Y-m-d');
    $issue = trim($_POST['issue'] ?? '');
    $vendor_id = $_POST['vendor_id'] ?? null;
    $warranty_covered = isset($_POST['warranty_covered']);
    $repair_cost = $_POST['repair_cost'] ?? null;
    $notes = trim($_POST['notes'] ?? '');
    $priority = $_POST['priority'] ?? 'medium';
    
    $errors = [];
    
    // Validation
    if (!$asset_item_id || !is_numeric($asset_item_id)) {
        $errors[] = 'Please select an asset item for repair';
    }
    
    if (empty($issue)) {
        $errors[] = 'Issue description is required';
    }
    
    if (empty($repair_date)) {
        $errors[] = 'Repair date is required';
    } elseif (strtotime($repair_date) > time()) {
        $errors[] = 'Repair date cannot be in the future';
    }
    
    if ($repair_cost && !is_numeric($repair_cost)) {
        $errors[] = 'Repair cost must be a valid number';
    }
    
    // Validate asset item exists and get details
    if ($asset_item_id) {
        try {
            $stmt = $pdo->prepare("
                SELECT ai.*, ia.name as asset_name, ia.warranty_end_date
                FROM asset_items ai
                JOIN it_assets ia ON ai.asset_id = ia.id
                WHERE ai.id = ?
            ");
            $stmt->execute([$asset_item_id]);
            $asset_item = $stmt->fetch();
            
            if (!$asset_item) {
                $errors[] = 'Selected asset item not found';
            }
        } catch (Exception $e) {
            logError("Asset item validation error: " . $e->getMessage());
            $errors[] = 'Error validating asset item';
        }
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Create repair record
            $stmt = $pdo->prepare("
                INSERT INTO repairs (
                    asset_item_id, repair_date, issue, vendor_id, warranty_covered, 
                    repair_cost, notes, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            
            $stmt->execute([
                $asset_item_id, $repair_date, $issue, $vendor_id, $warranty_covered,
                $repair_cost, $notes
            ]);
            $repair_id = $pdo->lastInsertId();
            
            // Update asset item status to repair
            $stmt = $pdo->prepare("UPDATE asset_items SET status = 'repair' WHERE id = ?");
            $stmt->execute([$asset_item_id]);
            
            $pdo->commit();
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Created repair ticket: ' . $asset_item['asset_name'], 'repairs', $repair_id, null, [
                'asset_item_id' => $asset_item_id,
                'issue' => $issue,
                'warranty_covered' => $warranty_covered
            ]);
            
            $_SESSION['success'] = 'Repair ticket created successfully!';
            redirect('repairs/view.php?id=' . $repair_id);
            
        } catch (Exception $e) {
            $pdo->rollback();
            logError("Repair creation error: " . $e->getMessage());
            $errors[] = 'Failed to create repair ticket. Please try again.';
        }
    }
}

// Get available asset items that can be repaired
try {
    $stmt = $pdo->query("
        SELECT ai.id, ai.serial_num, ai.barcode, ai.status,
               ia.name as asset_name, ia.brand, ia.asset_type, ia.warranty_end_date,
               v.name as vendor_name
        FROM asset_items ai
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN vendors v ON ia.vendor_id = v.id
        WHERE ai.status IN ('available', 'assigned', 'repair')
        ORDER BY ia.name, ai.serial_num
    ");
    $asset_items = $stmt->fetchAll();
} catch (Exception $e) {
    logError("Asset items fetch error: " . $e->getMessage());
    $asset_items = [];
}

// Get active vendors for repairs
try {
    $stmt = $pdo->query("
        SELECT id, name, vendor_id 
        FROM vendors 
        WHERE status = 'active' 
        ORDER BY name
    ");
    $vendors = $stmt->fetchAll();
} catch (Exception $e) {
    logError("Vendors fetch error: " . $e->getMessage());
    $vendors = [];
}

// Get preselected item details
$preselected_item = null;
if ($preselected_item_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT ai.id, ai.serial_num, ai.barcode, ai.status,
                   ia.name as asset_name, ia.brand, ia.asset_type, ia.warranty_end_date,
                   v.name as vendor_name
            FROM asset_items ai
            JOIN it_assets ia ON ai.asset_id = ia.id
            LEFT JOIN vendors v ON ia.vendor_id = v.id
            WHERE ai.id = ?
        ");
        $stmt->execute([$preselected_item_id]);
        $preselected_item = $stmt->fetch();
    } catch (Exception $e) {
        logError("Preselected item fetch error: " . $e->getMessage());
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">New Repair</h1>
        </div>
        <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Repairs
        </a>
    </div>

    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
        <ul class="list-disc list-inside">
            <?php foreach ($errors as $error): ?>
            <li><?php echo sanitize($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Quick Stats -->
    <div class="grid grid-cols-2 gap-4 mb-6">
        <div class="bg-yellow-50 p-4 rounded-lg">
            <div class="text-2xl font-bold text-yellow-600"><?php echo count(array_filter($asset_items, fn($item) => $item['status'] === 'repair')); ?></div>
            <div class="text-sm text-yellow-800">Currently in Repair</div>
        </div>
        <div class="bg-blue-50 p-4 rounded-lg">
            <div class="text-2xl font-bold text-blue-600"><?php echo count($asset_items); ?></div>
            <div class="text-sm text-blue-800">Available for Repair</div>
        </div>
    </div>

    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- Asset Selection -->
        <div>
            <label for="asset_item_id" class="block text-sm font-medium text-gray-700 mb-2">
                Select Asset Item <span class="text-red-500">*</span>
            </label>
            
            <?php if ($preselected_item): ?>
            <div class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <div class="flex items-center space-x-3">
                    <i class="fas fa-info-circle text-blue-500"></i>
                    <div>
                        <h4 class="font-medium text-blue-900">Pre-selected Asset</h4>
                        <p class="text-blue-700">
                            <?php echo sanitize($preselected_item['asset_name']); ?> - 
                            <?php echo sanitize($preselected_item['serial_num']); ?>
                        </p>
                        <p class="text-sm text-blue-600">
                            Status: <?php echo ucfirst($preselected_item['status']); ?>
                            <?php if ($preselected_item['warranty_end_date']): ?>
                            • Warranty: <?php echo formatDate($preselected_item['warranty_end_date']); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
            <input type="hidden" name="asset_item_id" value="<?php echo $preselected_item['id']; ?>">
            <?php else: ?>
            <select id="asset_item_id" name="asset_item_id" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">Select an asset item for repair</option>
                <?php 
                $current_asset = '';
                foreach ($asset_items as $item): 
                    if ($current_asset !== $item['asset_name']):
                        if ($current_asset !== '') echo '</optgroup>';
                        echo '<optgroup label="' . sanitize($item['asset_name']) . '">';
                        $current_asset = $item['asset_name'];
                    endif;
                    
                    $status_color = '';
                    switch($item['status']) {
                        case 'available': $status_color = 'text-green-600'; break;
                        case 'assigned': $status_color = 'text-blue-600'; break;
                        case 'repair': $status_color = 'text-yellow-600'; break;
                    }
                ?>
                <option value="<?php echo $item['id']; ?>" 
                        data-warranty="<?php echo $item['warranty_end_date']; ?>"
                        data-vendor="<?php echo sanitize($item['vendor_name'] ?? ''); ?>"
                        class="<?php echo $status_color; ?>"
                        <?php echo ($_POST['asset_item_id'] ?? '') == $item['id'] ? 'selected' : ''; ?>>
                    SN: <?php echo sanitize($item['serial_num']); ?>
                    (<?php echo ucfirst($item['status']); ?>)
                    <?php if ($item['brand']): ?>
                    - <?php echo sanitize($item['brand']); ?>
                    <?php endif; ?>
                </option>
                <?php endforeach; ?>
                <?php if ($current_asset !== '') echo '</optgroup>'; ?>
            </select>
            <small class="text-gray-500">Select the specific asset item that needs repair</small>
            <?php endif; ?>
        </div>

        <!-- Repair Details -->
        <div class="space-y-4">
            <div>
                <label for="repair_date" class="block text-sm font-medium text-gray-700 mb-2">
                    Repair Date <span class="text-red-500">*</span>
                </label>
                <input type="date" id="repair_date" name="repair_date" required
                       value="<?php echo $_POST['repair_date'] ?? date('Y-m-d'); ?>"
                       max="<?php echo date('Y-m-d'); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <small class="text-gray-500">Date when the issue was discovered or repair was initiated</small>
            </div>

            <div>
                <label for="issue" class="block text-sm font-medium text-gray-700 mb-2">
                    Issue Description <span class="text-red-500">*</span>
                </label>
                <textarea id="issue" name="issue" rows="4" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                          placeholder="Describe the issue in detail..."><?php echo sanitize($_POST['issue'] ?? ''); ?></textarea>
                <small class="text-gray-500">Provide detailed information about the problem</small>
            </div>

            <div>
                <label for="priority" class="block text-sm font-medium text-gray-700 mb-2">Priority</label>
                <select id="priority" name="priority"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="low" <?php echo ($_POST['priority'] ?? 'medium') === 'low' ? 'selected' : ''; ?>>
                        Low - Can wait
                    </option>
                    <option value="medium" <?php echo ($_POST['priority'] ?? 'medium') === 'medium' ? 'selected' : ''; ?>>
                        Medium - Normal priority
                    </option>
                    <option value="high" <?php echo ($_POST['priority'] ?? 'medium') === 'high' ? 'selected' : ''; ?>>
                        High - Needs attention soon
                    </option>
                    <option value="urgent" <?php echo ($_POST['priority'] ?? 'medium') === 'urgent' ? 'selected' : ''; ?>>
                        Urgent - Critical issue
                    </option>
                </select>
            </div>
        </div>

        <!-- Repair Vendor -->
        <div>
            <label for="vendor_id" class="block text-sm font-medium text-gray-700 mb-2">Repair Vendor</label>
            <select id="vendor_id" name="vendor_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">Select repair vendor (optional)</option>
                <?php foreach ($vendors as $vendor): ?>
                <option value="<?php echo $vendor['id']; ?>" 
                        <?php echo ($_POST['vendor_id'] ?? '') == $vendor['id'] ? 'selected' : ''; ?>>
                    <?php echo sanitize($vendor['name']); ?> (<?php echo sanitize($vendor['vendor_id']); ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <small class="text-gray-500">Who will handle the repair? Can be different from the asset vendor</small>
        </div>

        <!-- Warranty and Cost -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="flex items-center">
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" id="warranty_covered" name="warranty_covered" 
                           <?php echo isset($_POST['warranty_covered']) ? 'checked' : ''; ?>
                           class="rounded border-gray-300 text-green-600 focus:ring-green-500 mr-3">
                    <div>
                        <span class="font-medium text-gray-700">Warranty Covered</span>
                        <p class="text-sm text-gray-500">Check if this repair is covered under warranty</p>
                    </div>
                </label>
            </div>
            
            <div id="cost_section" class="<?php echo isset($_POST['warranty_covered']) ? 'opacity-50' : ''; ?>">
                <label for="repair_cost" class="block text-sm font-medium text-gray-700 mb-2">Repair Cost ($)</label>
                <input type="number" id="repair_cost" name="repair_cost" step="0.01" min="0"
                       value="<?php echo sanitize($_POST['repair_cost'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="0.00">
                <small class="text-gray-500">Leave empty if cost is not known yet</small>
            </div>
        </div>

        <!-- Additional Notes -->
        <div>
            <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Additional Notes</label>
            <textarea id="notes" name="notes" rows="3"
                      class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                      placeholder="Any additional information about the repair..."><?php echo sanitize($_POST['notes'] ?? ''); ?></textarea>
        </div>

        <!-- Asset Warranty Info -->
        <div id="warranty_info" class="bg-gray-50 border border-gray-200 rounded-lg p-4 hidden">
            <h4 class="font-medium text-gray-800 mb-2">Asset Warranty Information</h4>
            <div id="warranty_details" class="text-sm text-gray-600"></div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
            <a href="index.php" 
               class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 flex items-center">
                <i class="fas fa-tools mr-2"></i>
                Create Repair Ticket
            </button>
        </div>
    </form>
</div>

<script>
// Handle warranty checkbox
document.getElementById('warranty_covered').addEventListener('change', function() {
    const costSection = document.getElementById('cost_section');
    const repairCostField = document.getElementById('repair_cost');
    
    if (this.checked) {
        costSection.classList.add('opacity-50');
        repairCostField.value = '0.00';
        repairCostField.readOnly = true;
    } else {
        costSection.classList.remove('opacity-50');
        repairCostField.value = '';
        repairCostField.readOnly = false;
    }
});

// Show asset warranty information when asset is selected
document.getElementById('asset_item_id')?.addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const warrantyInfo = document.getElementById('warranty_info');
    const warrantyDetails = document.getElementById('warranty_details');
    
    if (selectedOption && selectedOption.value) {
        const warrantyDate = selectedOption.dataset.warranty;
        const vendor = selectedOption.dataset.vendor;
        
        if (warrantyDate || vendor) {
            let info = [];
            if (vendor) info.push(`Vendor: ${vendor}`);
            if (warrantyDate) {
                const warEndDate = new Date(warrantyDate);
                const today = new Date();
                const isExpired = warEndDate < today;
                const daysLeft = Math.ceil((warEndDate - today) / (1000 * 60 * 60 * 24));
                
                info.push(`Warranty: ${new Date(warrantyDate).toLocaleDateString()}`);
                if (isExpired) {
                    info.push(`<span class="text-red-600">⚠️ Warranty expired</span>`);
                } else if (daysLeft < 30) {
                    info.push(`<span class="text-yellow-600">⚠️ Expires in ${daysLeft} days</span>`);
                } else {
                    info.push(`<span class="text-green-600">✓ Warranty active</span>`);
                    // Auto-suggest warranty coverage
                    document.getElementById('warranty_covered').checked = true;
                    document.getElementById('warranty_covered').dispatchEvent(new Event('change'));
                }
            }
            
            warrantyDetails.innerHTML = info.join('<br>');
            warrantyInfo.classList.remove('hidden');
        } else {
            warrantyInfo.classList.add('hidden');
        }
    } else {
        warrantyInfo.classList.add('hidden');
    }
});

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate required fields
    const assetSelect = document.getElementById('asset_item_id');
    if (assetSelect && !assetSelect.value) {
        showToast('Please select an asset for repair', 'error');
        isValid = false;
    }
    
    const issueField = document.getElementById('issue');
    if (!issueField.value.trim()) {
        showToast('Please describe the issue', 'error');
        issueField.focus();
        isValid = false;
    }
    
    const repairDate = new Date(document.getElementById('repair_date').value);
    const today = new Date();
    today.setHours(23, 59, 59, 999); // End of today
    
    if (repairDate > today) {
        showToast('Repair date cannot be in the future', 'error');
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        return false;
    }
});

// Trigger warranty check for preselected item
<?php if ($preselected_item && $preselected_item['warranty_end_date']): ?>
document.addEventListener('DOMContentLoaded', function() {
    const warrantyInfo = document.getElementById('warranty_info');
    const warrantyDetails = document.getElementById('warranty_details');
    
    const warrantyDate = '<?php echo $preselected_item['warranty_end_date']; ?>';
    const vendor = '<?php echo sanitize($preselected_item['vendor_name'] ?? ''); ?>';
    
    let info = [];
    if (vendor) info.push(`Vendor: ${vendor}`);
    if (warrantyDate) {
        const warEndDate = new Date(warrantyDate);
        const today = new Date();
        const isExpired = warEndDate < today;
        const daysLeft = Math.ceil((warEndDate - today) / (1000 * 60 * 60 * 24));
        
        info.push(`Warranty: ${warEndDate.toLocaleDateString()}`);
        if (isExpired) {
            info.push(`<span class="text-red-600">⚠️ Warranty expired</span>`);
        } else if (daysLeft < 30) {
            info.push(`<span class="text-yellow-600">⚠️ Expires in ${daysLeft} days</span>`);
        } else {
            info.push(`<span class="text-green-600">✓ Warranty active</span>`);
            document.getElementById('warranty_covered').checked = true;
            document.getElementById('warranty_covered').dispatchEvent(new Event('change'));
        }
    }
    
    if (info.length > 0) {
        warrantyDetails.innerHTML = info.join('<br>');
        warrantyInfo.classList.remove('hidden');
    }
});
<?php endif; ?>

// Set default repair date to today
document.getElementById('repair_date').value = new Date().toISOString().split('T')[0];
</script>

<?php include '../footer.php'; ?>