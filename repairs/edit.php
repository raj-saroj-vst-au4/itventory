<?php
require_once '../config.php';
requireLogin();

$page_title = 'Edit Repair';

$repair_id = $_GET['id'] ?? null;
if (!$repair_id || !is_numeric($repair_id)) {
    $_SESSION['error'] = 'Invalid repair ID.';
    redirect('repairs/index.php');
}

// Get repair details
try {
    $stmt = $pdo->prepare("
        SELECT r.*, ai.serial_num, ia.name as asset_name, ia.brand, ia.warranty_end_date
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE r.id = ?
    ");
    $stmt->execute([$repair_id]);
    $repair = $stmt->fetch();
    
    if (!$repair) {
        $_SESSION['error'] = 'Repair not found.';
        redirect('repairs/index.php');
    }
    
    // Check if repair can be edited
    if (in_array($repair['status'], ['completed', 'cancelled'])) {
        $_SESSION['error'] = 'Cannot edit completed or cancelled repairs.';
        redirect('repairs/view.php?id=' . $repair_id);
    }
} catch (Exception $e) {
    logError("Repair edit fetch error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading repair.';
    redirect('repairs/index.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $repair_date = $_POST['repair_date'] ?? '';
    $issue = trim($_POST['issue'] ?? '');
    $vendor_id = $_POST['vendor_id'] ?? null;
    $warranty_covered = isset($_POST['warranty_covered']);
    $repair_cost = $_POST['repair_cost'] ?? null;
    $notes = trim($_POST['notes'] ?? '');
    $status = $_POST['status'] ?? $repair['status'];
    
    $errors = [];
    
    // Validation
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
    
    if (empty($errors)) {
        try {
            // Store old values for logging
            $old_values = $repair;
            
            $stmt = $pdo->prepare("
                UPDATE repairs SET 
                    repair_date = ?, issue = ?, vendor_id = ?, warranty_covered = ?, 
                    repair_cost = ?, notes = ?, status = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            
            $stmt->execute([
                $repair_date, $issue, $vendor_id, $warranty_covered,
                $repair_cost, $notes, $status, $repair_id
            ]);
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Updated repair: ' . $repair['asset_name'], 'repairs', $repair_id, $old_values, [
                'issue' => $issue,
                'repair_cost' => $repair_cost,
                'status' => $status,
                'warranty_covered' => $warranty_covered
            ]);
            
            $_SESSION['success'] = 'Repair updated successfully!';
            redirect('repairs/view.php?id=' . $repair_id);
            
        } catch (Exception $e) {
            logError("Repair update error: " . $e->getMessage());
            $errors[] = 'Failed to update repair. Please try again.';
        }
    }
    
    // If there are errors, update the repair array with new values for form repopulation
    if (!empty($errors)) {
        $repair = array_merge($repair, $_POST);
    }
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

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit Repair</h1>
        </div>
        <div class="flex space-x-3">
            <a href="view.php?id=<?php echo $repair['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-eye mr-2"></i>
                View Repair
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back to Repairs
            </a>
        </div>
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

    <!-- Asset Summary -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-laptop text-blue-500 mr-2"></i>
            Asset Information
        </h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-sm font-medium text-gray-500">Asset Name</label>
                <p class="font-medium text-gray-900"><?php echo sanitize($repair['asset_name']); ?></p>
            </div>
            <div>
                <label class="text-sm font-medium text-gray-500">Serial Number</label>
                <p class="font-mono text-gray-900"><?php echo sanitize($repair['serial_num']); ?></p>
            </div>
            <?php if ($repair['brand']): ?>
            <div>
                <label class="text-sm font-medium text-gray-500">Brand</label>
                <p class="text-gray-900"><?php echo sanitize($repair['brand']); ?></p>
            </div>
            <?php endif; ?>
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
        </div>
    </div>

    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- Repair Details -->
        <div class="space-y-4">
            <div>
                <label for="repair_date" class="block text-sm font-medium text-gray-700 mb-2">
                    Repair Date <span class="text-red-500">*</span>
                </label>
                <input type="date" id="repair_date" name="repair_date" required
                       value="<?php echo $repair['repair_date']; ?>"
                       max="<?php echo date('Y-m-d'); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label for="issue" class="block text-sm font-medium text-gray-700 mb-2">
                    Issue Description <span class="text-red-500">*</span>
                </label>
                <textarea id="issue" name="issue" rows="4" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                          placeholder="Describe the issue in detail..."><?php echo sanitize($repair['issue']); ?></textarea>
            </div>

            <div>
                <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select id="status" name="status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="pending" <?php echo $repair['status'] === 'pending' ? 'selected' : ''; ?>>
                        Pending
                    </option>
                    <option value="in_progress" <?php echo $repair['status'] === 'in_progress' ? 'selected' : ''; ?>>
                        In Progress
                    </option>
                    <option value="completed" <?php echo $repair['status'] === 'completed' ? 'selected' : ''; ?>>
                        Completed
                    </option>
                    <option value="cancelled" <?php echo $repair['status'] === 'cancelled' ? 'selected' : ''; ?>>
                        Cancelled
                    </option>
                </select>
            </div>
        </div>

        <!-- Vendor Information -->
        <div>
            <label for="vendor_id" class="block text-sm font-medium text-gray-700 mb-2">Repair Vendor</label>
            <select id="vendor_id" name="vendor_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">Select repair vendor (optional)</option>
                <?php foreach ($vendors as $vendor): ?>
                <option value="<?php echo $vendor['id']; ?>" 
                        <?php echo $repair['vendor_id'] == $vendor['id'] ? 'selected' : ''; ?>>
                    <?php echo sanitize($vendor['name']); ?> (<?php echo sanitize($vendor['vendor_id']); ?>)
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Financial Information -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="flex items-center">
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" id="warranty_covered" name="warranty_covered" 
                           <?php echo $repair['warranty_covered'] ? 'checked' : ''; ?>
                           class="rounded border-gray-300 text-green-600 focus:ring-green-500 mr-3">
                    <div>
                        <span class="font-medium text-gray-700">Warranty Covered</span>
                        <p class="text-sm text-gray-500">Check if this repair is covered under warranty</p>
                    </div>
                </label>
            </div>
            
            <div id="cost_section" class="<?php echo $repair['warranty_covered'] ? 'opacity-50' : ''; ?>">
                <label for="repair_cost" class="block text-sm font-medium text-gray-700 mb-2">Repair Cost ($)</label>
                <input type="number" id="repair_cost" name="repair_cost" step="0.01" min="0"
                       value="<?php echo $repair['repair_cost']; ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="0.00">
            </div>
        </div>

        <!-- Additional Notes -->
        <div>
            <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Additional Notes</label>
            <textarea id="notes" name="notes" rows="4"
                      class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                      placeholder="Any additional information about the repair..."><?php echo sanitize($repair['notes']); ?></textarea>
        </div>

        <!-- System Information -->
        <div class="border-t border-gray-200 pt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">System Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-600">
                <div>
                    <label class="font-medium">Repair ID:</label>
                    <span><?php echo $repair['id']; ?></span>
                </div>
                <div>
                    <label class="font-medium">Created:</label>
                    <span><?php echo formatDate($repair['created_at']); ?></span>
                </div>
                <div>
                    <label class="font-medium">Last Updated:</label>
                    <span><?php echo formatDate($repair['updated_at']); ?></span>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-between items-center pt-6 border-t border-gray-200">
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-500">Last updated: <?php echo formatDate($repair['updated_at']); ?></span>
            </div>
            <div class="flex space-x-4">
                <a href="view.php?id=<?php echo $repair['id']; ?>" 
                   class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                    Cancel
                </a>
                <button type="submit" 
                        class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                    <i class="fas fa-save mr-2"></i>
                    Update Repair
                </button>
            </div>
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
        if (repairCostField.value === '0.00') {
            repairCostField.value = '';
        }
        repairCostField.readOnly = false;
    }
});

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate required fields
    const issueField = document.getElementById('issue');
    if (!issueField.value.trim()) {
        showToast('Please describe the issue', 'error');
        issueField.focus();
        isValid = false;
    }
    
    const repairDate = new Date(document.getElementById('repair_date').value);
    const today = new Date();
    today.setHours(23, 59, 59, 999);
    
    if (repairDate > today) {
        showToast('Repair date cannot be in the future', 'error');
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        return false;
    }
    
    // Show loading
    showLoading();
});

// Status change warnings
document.getElementById('status').addEventListener('change', function() {
    const status = this.value;
    const warningMessages = {
        'completed': 'Marking repair as completed will change the asset status to "available".',
        'cancelled': 'Marking repair as cancelled will change the asset status to "available".',
        'in_progress': 'Asset will remain in repair status.',
        'pending': 'Asset will remain in repair status.'
    };
    
    if (warningMessages[status]) {
        showToast(warningMessages[status], 'info', 3000);
    }
});

// Confirm if user tries to leave with unsaved changes
let formChanged = false;
const formElements = document.querySelectorAll('input, select, textarea');
formElements.forEach(element => {
    element.addEventListener('change', () => {
        formChanged = true;
    });
});

window.addEventListener('beforeunload', (e) => {
    if (formChanged) {
        e.preventDefault();
        e.returnValue = '';
    }
});

// Reset form changed flag on submit
document.querySelector('form').addEventListener('submit', () => {
    formChanged = false;
});
</script>

<?php include '../footer.php'; ?>