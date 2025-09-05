<?php
require_once '../config.php';
requireLogin();

$page_title = 'Return Asset Assignment';

$assignment_id = $_GET['id'] ?? null;
if (!$assignment_id || !is_numeric($assignment_id)) {
    $_SESSION['error'] = 'Invalid assignment ID.';
    redirect('assignments/index.php');
}

// Get assignment details
try {
    $stmt = $pdo->prepare("
        SELECT aa.*, 
               ai.serial_num, ai.barcode as item_barcode, ai.status as item_status,
               ia.id as asset_id, ia.name as asset_name, ia.brand, ia.asset_type,
               u.name as user_name, u.email as user_email, u.user_type,
               DATEDIFF(CURDATE(), aa.assignment_date) as days_assigned
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        LEFT JOIN users u ON aa.user_id = u.id
        WHERE aa.id = ? AND aa.status = 'active'
    ");
    $stmt->execute([$assignment_id]);
    $assignment = $stmt->fetch();
    
    if (!$assignment) {
        $_SESSION['error'] = 'Active assignment not found or already returned.';
        redirect('assignments/index.php');
    }
} catch (Exception $e) {
    logError("Assignment return fetch error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading assignment details.';
    redirect('assignments/index.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $return_date = $_POST['return_date'] ?? date('Y-m-d');
    $return_condition = $_POST['return_condition'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $requires_repair = isset($_POST['requires_repair']);
    $repair_issue = trim($_POST['repair_issue'] ?? '');
    
    $errors = [];
    
    // Validation
    if (empty($return_date)) {
        $errors[] = 'Return date is required';
    } elseif (strtotime($return_date) > time()) {
        $errors[] = 'Return date cannot be in the future';
    } elseif (strtotime($return_date) < strtotime($assignment['assignment_date'])) {
        $errors[] = 'Return date cannot be before assignment date';
    }
    
    if (empty($return_condition)) {
        $errors[] = 'Please select the condition of the returned asset';
    }
    
    if ($requires_repair && empty($repair_issue)) {
        $errors[] = 'Please describe the repair issue';
    }
    
    // Additional validation - check assignment is still active
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count
                FROM asset_assignments aa
                WHERE aa.id = ? AND aa.asset_item_id = ? AND aa.status = 'active'
            ");
            $stmt->execute([$assignment_id, $assignment['asset_item_id']]);
            $check = $stmt->fetch();
            
            if ($check['count'] == 0) {
                $errors[] = 'This assignment is no longer active or has been modified.';
            }
        } catch (Exception $e) {
            logError("Assignment validation error: " . $e->getMessage());
            $errors[] = 'Error validating assignment status';
        }
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Build return notes properly
            $return_notes = "Return Info:\nCondition: $return_condition";
            if (!empty($notes)) {
                $return_notes .= "\nReturn Notes: $notes";
            }
            
            $final_notes = $assignment['notes'] ? $assignment['notes'] . "\n\n" . $return_notes : $return_notes;
            
            // Update assignment record with row count check
            $stmt = $pdo->prepare("
                UPDATE asset_assignments 
                SET return_date = ?, 
                    notes = ?, 
                    status = 'returned', 
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND status = 'active'
            ");
            $stmt->execute([$return_date, $final_notes, $assignment_id]);
            
            if ($stmt->rowCount() == 0) {
                throw new Exception("Assignment could not be updated - may already be returned");
            }
            
            // Determine new asset item status with better logic
            $new_status = 'available';
            if ($requires_repair || in_array($return_condition, ['damaged', 'fair'])) {
                $new_status = 'repair';
            }
            
            // Update asset item status
            $stmt = $pdo->prepare("UPDATE asset_items SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$new_status, $assignment['asset_item_id']]);
            
            $repair_id = null;
            // Create repair record if needed
            if ($requires_repair && !empty($repair_issue)) {
                $stmt = $pdo->prepare("
                    INSERT INTO repairs (asset_item_id, repair_date, issue, status, notes, created_at)
                    VALUES (?, ?, ?, 'pending', ?, CURRENT_TIMESTAMP)
                ");
                $stmt->execute([
                    $assignment['asset_item_id'], 
                    $return_date, 
                    $repair_issue,
                    "Created during asset return. Condition: $return_condition"
                ]);
                $repair_id = $pdo->lastInsertId();
            }
            
            $pdo->commit();
            
            // Enhanced activity logging
            $return_target = $assignment['user_id'] ? $assignment['user_name'] : $assignment['assigned_to_place'];
            logActivity($_SESSION['admin_id'], 
                'Returned assignment: ' . $assignment['asset_name'] . ' from ' . $return_target, 
                'asset_assignments', 
                $assignment_id, 
                [
                    'status' => 'active',
                    'return_date' => null
                ], 
                [
                    'status' => 'returned',
                    'return_date' => $return_date,
                    'condition' => $return_condition,
                    'requires_repair' => $requires_repair,
                    'repair_id' => $repair_id
                ]
            );
            
            $success_message = 'Asset returned successfully!';
            if ($requires_repair) {
                $success_message .= " Repair ticket #$repair_id has been created.";
            }
            if ($new_status === 'repair') {
                $success_message .= " Asset marked for repair due to condition.";
            }
            
            $_SESSION['success'] = $success_message;
            redirect('assignments/view.php?id=' . $assignment_id);
            
        } catch (Exception $e) {
            $pdo->rollback();
            logError("Assignment return error: " . $e->getMessage());
            $errors[] = 'Failed to return asset: ' . $e->getMessage();
        }
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Return Asset</h1>
        </div>
        <div class="flex space-x-3">
            <a href="view.php?id=<?php echo $assignment['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-eye mr-2"></i>
                View Assignment
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back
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

    <!-- Assignment Summary -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i class="fas fa-info-circle text-blue-500 mr-2"></i>
            Assignment Summary
        </h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <div class="flex items-center space-x-3 mb-3">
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
                        <i class="fas <?php echo $icon . ' ' . $color; ?> text-2xl"></i>
                    </div>
                    <div>
                        <h4 class="font-medium text-gray-900"><?php echo sanitize($assignment['asset_name']); ?></h4>
                        <p class="text-sm text-gray-500">
                            SN: <?php echo sanitize($assignment['serial_num']); ?>
                            <?php if ($assignment['brand']): ?>
                            • <?php echo sanitize($assignment['brand']); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                
                <div class="text-sm space-y-1">
                    <div><span class="font-medium">Asset Type:</span> <?php echo ucfirst(str_replace('_', ' ', $assignment['asset_type'])); ?></div>
                    <div><span class="font-medium">Assignment Date:</span> <?php echo formatDate($assignment['assignment_date']); ?></div>
                    <div><span class="font-medium">Days Assigned:</span> <?php echo $assignment['days_assigned']; ?> days</div>
                </div>
            </div>
            
            <div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <h5 class="font-medium text-gray-800 mb-2">Assigned To</h5>
                    <?php if ($assignment['user_id']): ?>
                    <div class="flex items-center space-x-2">
                        <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-blue-600 text-sm"></i>
                        </div>
                        <div>
                            <p class="font-medium text-gray-900"><?php echo sanitize($assignment['user_name']); ?></p>
                            <p class="text-sm text-gray-600"><?php echo sanitize($assignment['user_email']); ?></p>
                        </div>
                    </div>
                    <?php elseif ($assignment['assigned_to_place']): ?>
                    <div class="flex items-center space-x-2">
                        <i class="fas fa-map-marker-alt text-gray-400"></i>
                        <p class="font-medium text-gray-900"><?php echo sanitize($assignment['assigned_to_place']); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Return Form -->
    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- Return Date -->
        <div>
            <label for="return_date" class="block text-sm font-medium text-gray-700 mb-2">
                Return Date <span class="text-red-500">*</span>
            </label>
            <input type="date" id="return_date" name="return_date" required
                   value="<?php echo $_POST['return_date'] ?? date('Y-m-d'); ?>"
                   min="<?php echo $assignment['assignment_date']; ?>"
                   max="<?php echo date('Y-m-d'); ?>"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
            <small class="text-gray-500">Must be between assignment date and today</small>
        </div>

        <!-- Asset Condition -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-3">
                Asset Condition <span class="text-red-500">*</span>
            </label>
            <div class="space-y-3">
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="return_condition" value="excellent" 
                           <?php echo ($_POST['return_condition'] ?? '') === 'excellent' ? 'checked' : ''; ?>
                           class="mr-3 text-green-600">
                    <div class="flex items-center">
                        <i class="fas fa-star text-green-500 mr-2"></i>
                        <div>
                            <div class="font-medium">Excellent</div>
                            <div class="text-sm text-gray-500">Asset is in perfect working condition</div>
                        </div>
                    </div>
                </label>
                
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="return_condition" value="good" 
                           <?php echo ($_POST['return_condition'] ?? '') === 'good' ? 'checked' : ''; ?>
                           class="mr-3 text-blue-600">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle text-blue-500 mr-2"></i>
                        <div>
                            <div class="font-medium">Good</div>
                            <div class="text-sm text-gray-500">Asset shows normal wear but works properly</div>
                        </div>
                    </div>
                </label>
                
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="return_condition" value="fair" 
                           <?php echo ($_POST['return_condition'] ?? '') === 'fair' ? 'checked' : ''; ?>
                           class="mr-3 text-yellow-600">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-yellow-500 mr-2"></i>
                        <div>
                            <div class="font-medium">Fair</div>
                            <div class="text-sm text-gray-500">Asset has some issues but is still functional</div>
                        </div>
                    </div>
                </label>
                
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="return_condition" value="damaged" 
                           <?php echo ($_POST['return_condition'] ?? '') === 'damaged' ? 'checked' : ''; ?>
                           class="mr-3 text-red-600">
                    <div class="flex items-center">
                        <i class="fas fa-times-circle text-red-500 mr-2"></i>
                        <div>
                            <div class="font-medium">Damaged</div>
                            <div class="text-sm text-gray-500">Asset is damaged and needs repair</div>
                        </div>
                    </div>
                </label>
            </div>
        </div>

        <!-- Repair Required -->
        <div class="border border-gray-200 rounded-lg p-4">
            <label class="flex items-center cursor-pointer">
                <input type="checkbox" id="requires_repair" name="requires_repair" 
                       <?php echo isset($_POST['requires_repair']) ? 'checked' : ''; ?>
                       class="rounded border-gray-300 text-red-600 focus:ring-red-500 mr-3">
                <div>
                    <span class="font-medium text-gray-700">Asset requires repair</span>
                    <p class="text-sm text-gray-500">Check this if the asset needs maintenance or repair</p>
                </div>
            </label>
            
            <div id="repair_details" class="mt-4 <?php echo !isset($_POST['requires_repair']) ? 'hidden' : ''; ?>">
                <label for="repair_issue" class="block text-sm font-medium text-gray-700 mb-2">
                    Describe the issue <span class="text-red-500">*</span>
                </label>
                <textarea id="repair_issue" name="repair_issue" rows="3"
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-red-500"
                          placeholder="Please describe what needs to be repaired..."><?php echo sanitize($_POST['repair_issue'] ?? ''); ?></textarea>
                <small class="text-gray-500">This will automatically create a repair ticket</small>
            </div>
        </div>

        <!-- Return Notes -->
        <div>
            <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Return Notes</label>
            <textarea id="notes" name="notes" rows="4"
                      class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                      placeholder="Optional: Add any additional notes about the return..."><?php echo sanitize($_POST['notes'] ?? ''); ?></textarea>
            <small class="text-gray-500">Any additional information about the asset condition or return process</small>
        </div>

        <!-- Warning Box -->
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
            <div class="flex items-start">
                <i class="fas fa-exclamation-triangle text-yellow-600 mr-3 mt-1"></i>
                <div>
                    <h4 class="font-medium text-yellow-800">Important Notes</h4>
                    <ul class="text-sm text-yellow-700 mt-1 space-y-1">
                        <li>• Ensure the asset has been properly cleaned and all personal data removed</li>
                        <li>• Check that all accessories and cables are included</li>
                        <li>• If damaged or fair condition, asset will be marked for repair and unavailable for reassignment</li>
                        <li>• Return date cannot be changed after submission</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
            <a href="view.php?id=<?php echo $assignment['id']; ?>" 
               class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 flex items-center">
                <i class="fas fa-undo mr-2"></i>
                Process Return
            </button>
        </div>
    </form>
</div>

<script>
// Toggle repair details
document.getElementById('requires_repair').addEventListener('change', function() {
    const repairDetails = document.getElementById('repair_details');
    const repairIssue = document.getElementById('repair_issue');
    
    if (this.checked) {
        repairDetails.classList.remove('hidden');
        repairIssue.required = true;
    } else {
        repairDetails.classList.add('hidden');
        repairIssue.required = false;
        repairIssue.value = '';
    }
});

// Auto-check repair required when condition is damaged or fair
document.querySelectorAll('input[name="return_condition"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const repairCheckbox = document.getElementById('requires_repair');
        
        if (this.value === 'damaged' || this.value === 'fair') {
            repairCheckbox.checked = true;
            repairCheckbox.dispatchEvent(new Event('change'));
        }
    });
});

// Enhanced form validation
document.querySelector('form').addEventListener('submit', function(e) {
    e.preventDefault(); // Always prevent default first
    
    let isValid = true;
    const errors = [];
    
    // Validate return condition
    const conditionRadios = document.querySelectorAll('input[name="return_condition"]');
    const conditionSelected = Array.from(conditionRadios).some(radio => radio.checked);
    
    if (!conditionSelected) {
        errors.push('Please select the asset condition');
        isValid = false;
    }
    
    // Validate repair issue if repair is required
    const requiresRepair = document.getElementById('requires_repair').checked;
    const repairIssue = document.getElementById('repair_issue').value.trim();
    
    if (requiresRepair && !repairIssue) {
        errors.push('Please describe the repair issue');
        document.getElementById('repair_issue').focus();
        isValid = false;
    }
    
    // Validate return date
    const returnDate = new Date(document.getElementById('return_date').value);
    const assignmentDate = new Date('<?php echo $assignment['assignment_date']; ?>');
    const today = new Date();
    today.setHours(23, 59, 59, 999); // End of today
    
    if (returnDate > today) {
        errors.push('Return date cannot be in the future');
        isValid = false;
    } else if (returnDate < assignmentDate) {
        errors.push('Return date cannot be before assignment date');
        isValid = false;
    }
    
    if (!isValid) {
        if (typeof showToast === 'function') {
            showToast(errors.join('<br>'), 'error');
        } else {
            alert(errors.join('\n'));
        }
        return false;
    }
    
    // Show confirmation dialog
    const condition = document.querySelector('input[name="return_condition"]:checked')?.value;
    const conditionText = condition ? condition.charAt(0).toUpperCase() + condition.slice(1) : 'Unknown';
    const repairText = requiresRepair ? '\n• Will create repair ticket' : '';
    const statusText = (condition === 'damaged' || condition === 'fair') ? '\n• Asset will be marked for repair' : '';
    
    const confirmMessage = `Confirm Asset Return:\n\nCondition: ${conditionText}${repairText}${statusText}\n\nThis action cannot be undone.`;
    
    if (confirm(confirmMessage)) {
        // Disable form to prevent double submission
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Processing...';
        
        // Re-enable after a timeout in case of issues
        setTimeout(() => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }, 10000);
        
        // Submit the form
        this.submit();
    }
});

// Set default return date to today
document.addEventListener('DOMContentLoaded', function() {
    const returnDateInput = document.getElementById('return_date');
    if (!returnDateInput.value) {
        returnDateInput.value = new Date().toISOString().split('T')[0];
    }
});
</script>

<?php include '../footer.php'; ?>