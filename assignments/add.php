<?php
require_once '../config.php';
requireLogin();

$page_title = 'New Asset Assignment';

// Get pre-selected values from URL parameters
$preselected_user_id = $_GET['user_id'] ?? null;
$preselected_item_id = $_GET['item_id'] ?? null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $asset_item_id = $_POST['asset_item_id'] ?? null;
    $assignment_type = $_POST['assignment_type'] ?? '';
    $user_id = ($assignment_type === 'user') ? ($_POST['user_id'] ?? null) : null;
    $assigned_to_place = ($assignment_type === 'place') ? trim($_POST['assigned_to_place'] ?? '') : null;
    $assignment_date = $_POST['assignment_date'] ?? date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');
    
    $errors = [];
    
    // Validation
    if (!$asset_item_id || !is_numeric($asset_item_id)) {
        $errors[] = 'Please select an asset item to assign';
    }
    
    if (empty($assignment_type)) {
        $errors[] = 'Please select assignment type';
    }
    
    if ($assignment_type === 'user' && (!$user_id || !is_numeric($user_id))) {
        $errors[] = 'Please select a user for assignment';
    }
    
    if ($assignment_type === 'place' && empty($assigned_to_place)) {
        $errors[] = 'Please specify the location/place for assignment';
    }
    
    if (empty($assignment_date)) {
        $errors[] = 'Assignment date is required';
    } elseif (strtotime($assignment_date) > time()) {
        $errors[] = 'Assignment date cannot be in the future';
    }
    
    // Validate asset item availability
    if ($asset_item_id) {
        try {
            $stmt = $pdo->prepare("
                SELECT ai.*, ia.name as asset_name, 
                       aa.id as active_assignment_id
                FROM asset_items ai
                JOIN it_assets ia ON ai.asset_id = ia.id
                LEFT JOIN asset_assignments aa ON ai.id = aa.asset_item_id AND aa.status = 'active'
                WHERE ai.id = ?
            ");
            $stmt->execute([$asset_item_id]);
            $asset_item = $stmt->fetch();
            
            if (!$asset_item) {
                $errors[] = 'Selected asset item not found';
            } elseif ($asset_item['status'] !== 'available') {
                $errors[] = 'Selected asset item is not available for assignment';
            } elseif ($asset_item['active_assignment_id']) {
                $errors[] = 'Selected asset item is already assigned';
            }
        } catch (Exception $e) {
            logError("Asset item validation error: " . $e->getMessage());
            $errors[] = 'Error validating asset item';
        }
    }
    
    // Validate user if user assignment
    if ($assignment_type === 'user' && $user_id) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
            $stmt->execute([$user_id]);
            $selected_user = $stmt->fetch();
            
            if (!$selected_user) {
                $errors[] = 'Selected user not found or is disabled';
            }
        } catch (Exception $e) {
            logError("User validation error: " . $e->getMessage());
            $errors[] = 'Error validating user';
        }
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Create assignment record
            $stmt = $pdo->prepare("
                INSERT INTO asset_assignments (
                    asset_item_id, user_id, assigned_to_place, assignment_date, 
                    notes, status
                ) VALUES (?, ?, ?, ?, ?, 'active')
            ");
            $stmt->execute([$asset_item_id, $user_id, $assigned_to_place, $assignment_date, $notes]);
            $assignment_id = $pdo->lastInsertId();
            
            // Update asset item status
            $stmt = $pdo->prepare("UPDATE asset_items SET status = 'assigned' WHERE id = ?");
            $stmt->execute([$asset_item_id]);
            
            $pdo->commit();
            
            // Log activity
            $assignment_target = $user_id ? $selected_user['name'] : $assigned_to_place;
            logActivity($_SESSION['admin_id'], 'Created assignment: ' . $asset_item['asset_name'] . ' to ' . $assignment_target, 'asset_assignments', $assignment_id, null, [
                'asset_item_id' => $asset_item_id,
                'assignment_type' => $assignment_type,
                'target' => $assignment_target
            ]);
            
            $_SESSION['success'] = 'Asset assigned successfully!';
            redirect('assignments/view.php?id=' . $assignment_id);
            
        } catch (Exception $e) {
            $pdo->rollback();
            logError("Assignment creation error: " . $e->getMessage());
            $errors[] = 'Failed to create assignment. Please try again.';
        }
    }
}

// Get available asset items
try {
    $stmt = $pdo->query("
        SELECT ai.id, ai.serial_num, ai.barcode,
               ia.name as asset_name, ia.brand, ia.asset_type
        FROM asset_items ai
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE ai.status = 'available'
        ORDER BY ia.name, ai.serial_num
    ");
    $available_items = $stmt->fetchAll();
} catch (Exception $e) {
    logError("Available items fetch error: " . $e->getMessage());
    $available_items = [];
}

// Get active users
try {
    $stmt = $pdo->query("
        SELECT id, name, email, user_type 
        FROM users 
        WHERE status = 'active' 
        ORDER BY name
    ");
    $active_users = $stmt->fetchAll();
} catch (Exception $e) {
    logError("Active users fetch error: " . $e->getMessage());
    $active_users = [];
}

// Get preselected item details
$preselected_item = null;
if ($preselected_item_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT ai.id, ai.serial_num, ai.barcode,
                   ia.name as asset_name, ia.brand, ia.asset_type
            FROM asset_items ai
            JOIN it_assets ia ON ai.asset_id = ia.id
            WHERE ai.id = ? AND ai.status = 'available'
        ");
        $stmt->execute([$preselected_item_id]);
        $preselected_item = $stmt->fetch();
    } catch (Exception $e) {
        logError("Preselected item fetch error: " . $e->getMessage());
    }
}

// Get preselected user details
$preselected_user = null;
if ($preselected_user_id) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
        $stmt->execute([$preselected_user_id]);
        $preselected_user = $stmt->fetch();
    } catch (Exception $e) {
        logError("Preselected user fetch error: " . $e->getMessage());
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">New Assignment</h1>
        </div>
        <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Assignments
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
        <div class="bg-blue-50 p-4 rounded-lg">
            <div class="text-2xl font-bold text-blue-600"><?php echo count($available_items); ?></div>
            <div class="text-sm text-blue-800">Available Assets</div>
        </div>
        <div class="bg-green-50 p-4 rounded-lg">
            <div class="text-2xl font-bold text-green-600"><?php echo count($active_users); ?></div>
            <div class="text-sm text-green-800">Active Users</div>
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
                        <p class="text-blue-700"><?php echo sanitize($preselected_item['asset_name']); ?> - <?php echo sanitize($preselected_item['serial_num']); ?></p>
                    </div>
                </div>
            </div>
            <input type="hidden" name="asset_item_id" value="<?php echo $preselected_item['id']; ?>">
            <?php else: ?>
            <select id="asset_item_id" name="asset_item_id" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">Select an asset item to assign</option>
                <?php 
                $current_asset = '';
                foreach ($available_items as $item): 
                    if ($current_asset !== $item['asset_name']):
                        if ($current_asset !== '') echo '</optgroup>';
                        echo '<optgroup label="' . sanitize($item['asset_name']) . '">';
                        $current_asset = $item['asset_name'];
                    endif;
                ?>
                <option value="<?php echo $item['id']; ?>" 
                        data-asset-type="<?php echo $item['asset_type']; ?>"
                        <?php echo ($_POST['asset_item_id'] ?? '') == $item['id'] ? 'selected' : ''; ?>>
                    SN: <?php echo sanitize($item['serial_num']); ?>
                    <?php if ($item['brand']): ?>
                    (<?php echo sanitize($item['brand']); ?>)
                    <?php endif; ?>
                </option>
                <?php endforeach; ?>
                <?php if ($current_asset !== '') echo '</optgroup>'; ?>
            </select>
            <?php endif; ?>
        </div>

        <!-- Assignment Type -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-3">
                Assignment Type <span class="text-red-500">*</span>
            </label>
            <div class="space-y-3">
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="assignment_type" value="user" 
                           <?php echo ($_POST['assignment_type'] ?? ($preselected_user ? 'user' : '')) === 'user' ? 'checked' : ''; ?>
                           class="mr-3 text-blue-600">
                    <div>
                        <div class="font-medium">Assign to User</div>
                        <div class="text-sm text-gray-500">Assign the asset to a specific user</div>
                    </div>
                </label>
                <label class="flex items-center cursor-pointer p-3 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <input type="radio" name="assignment_type" value="place" 
                           <?php echo ($_POST['assignment_type'] ?? '') === 'place' ? 'checked' : ''; ?>
                           class="mr-3 text-blue-600">
                    <div>
                        <div class="font-medium">Assign to Location</div>
                        <div class="text-sm text-gray-500">Assign the asset to a specific place or location</div>
                    </div>
                </label>
            </div>
        </div>

        <!-- User Selection -->
        <div id="user_selection" class="<?php echo ($_POST['assignment_type'] ?? ($preselected_user ? 'user' : '')) !== 'user' ? 'hidden' : ''; ?>">
            <label for="user_id" class="block text-sm font-medium text-gray-700 mb-2">
                Select User <span class="text-red-500">*</span>
            </label>
            
            <?php if ($preselected_user): ?>
            <div class="mb-4 p-4 bg-green-50 border border-green-200 rounded-lg">
                <div class="flex items-center space-x-3">
                    <i class="fas fa-user-check text-green-500"></i>
                    <div>
                        <h4 class="font-medium text-green-900">Pre-selected User</h4>
                        <p class="text-green-700"><?php echo sanitize($preselected_user['name']); ?> (<?php echo sanitize($preselected_user['email']); ?>)</p>
                    </div>
                </div>
            </div>
            <input type="hidden" name="user_id" value="<?php echo $preselected_user['id']; ?>">
            <?php else: ?>
            <select id="user_id" name="user_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <option value="">Select a user</option>
                <?php 
                $user_types = [];
                foreach ($active_users as $user): 
                    if (!isset($user_types[$user['user_type']])) {
                        $user_types[$user['user_type']] = [];
                    }
                    $user_types[$user['user_type']][] = $user;
                endforeach;

                foreach ($user_types as $type => $users):
                    echo '<optgroup label="' . ucfirst(str_replace('_', ' ', $type)) . '">';
                    foreach ($users as $user):
                ?>
                <option value="<?php echo $user['id']; ?>" 
                        <?php echo ($_POST['user_id'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                    <?php echo sanitize($user['name']); ?> (<?php echo sanitize($user['email']); ?>)
                </option>
                <?php 
                    endforeach;
                    echo '</optgroup>';
                endforeach; 
                ?>
            </select>
            <?php endif; ?>
        </div>

        <!-- Place Selection -->
        <div id="place_selection" class="<?php echo ($_POST['assignment_type'] ?? '') !== 'place' ? 'hidden' : ''; ?>">
            <label for="assigned_to_place" class="block text-sm font-medium text-gray-700 mb-2">
                Location/Place <span class="text-red-500">*</span>
            </label>
            <input type="text" id="assigned_to_place" name="assigned_to_place"
                   value="<?php echo sanitize($_POST['assigned_to_place'] ?? ''); ?>"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                   placeholder="e.g., Conference Room A, Lab 101, Reception Desk">
            <small class="text-gray-500">Specify the exact location where the asset will be placed</small>
        </div>

        <!-- Assignment Details -->
        <div class="space-y-4">
            <div>
                <label for="assignment_date" class="block text-sm font-medium text-gray-700 mb-2">
                    Assignment Date <span class="text-red-500">*</span>
                </label>
                <input type="date" id="assignment_date" name="assignment_date" required
                       value="<?php echo $_POST['assignment_date'] ?? date('Y-m-d'); ?>"
                       max="<?php echo date('Y-m-d'); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                <small class="text-gray-500">Date cannot be in the future</small>
            </div>

            <div>
                <label for="notes" class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                <textarea id="notes" name="notes" rows="3"
                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                          placeholder="Additional notes about this assignment..."><?php echo sanitize($_POST['notes'] ?? ''); ?></textarea>
                <small class="text-gray-500">Optional: Add any relevant information about this assignment</small>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
            <a href="index.php" 
               class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                <i class="fas fa-user-tag mr-2"></i>
                Create Assignment
            </button>
        </div>
    </form>
</div>

<script>
// Toggle assignment type sections
document.querySelectorAll('input[name="assignment_type"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const userSection = document.getElementById('user_selection');
        const placeSection = document.getElementById('place_selection');
        const userSelect = document.getElementById('user_id');
        const placeInput = document.getElementById('assigned_to_place');
        
        if (this.value === 'user') {
            userSection.classList.remove('hidden');
            placeSection.classList.add('hidden');
            userSelect.required = true;
            placeInput.required = false;
            placeInput.value = '';
        } else if (this.value === 'place') {
            placeSection.classList.remove('hidden');
            userSection.classList.add('hidden');
            placeInput.required = true;
            userSelect.required = false;
            userSelect.value = '';
        }
    });
});

// Auto-suggest common locations
const commonLocations = [
    'Conference Room A', 'Conference Room B', 'Lab 101', 'Lab 102', 'Lab 201',
    'Reception Desk', 'IT Office', 'Admin Office', 'Library', 'Auditorium',
    'Meeting Room 1', 'Meeting Room 2', 'Storage Room', 'Workshop'
];

document.getElementById('assigned_to_place').addEventListener('input', function() {
    // Simple autocomplete could be implemented here
    // For now, we'll just validate the input
});

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate asset selection
    const assetSelect = document.getElementById('asset_item_id');
    if (assetSelect && !assetSelect.value) {
        showToast('Please select an asset to assign', 'error');
        isValid = false;
    }
    
    // Validate assignment type
    const assignmentType = document.querySelector('input[name="assignment_type"]:checked');
    if (!assignmentType) {
        showToast('Please select assignment type', 'error');
        isValid = false;
    } else {
        if (assignmentType.value === 'user') {
            const userSelect = document.getElementById('user_id');
            if (!userSelect.value) {
                showToast('Please select a user for assignment', 'error');
                isValid = false;
            }
        } else if (assignmentType.value === 'place') {
            const placeInput = document.getElementById('assigned_to_place');
            if (!placeInput.value.trim()) {
                showToast('Please specify the location for assignment', 'error');
                isValid = false;
            }
        }
    }
    
    // Validate assignment date
    const dateInput = document.getElementById('assignment_date');
    if (new Date(dateInput.value) > new Date()) {
        showToast('Assignment date cannot be in the future', 'error');
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        return false;
    }
});

// Set default assignment type if preselected
<?php if ($preselected_user): ?>
document.querySelector('input[name="assignment_type"][value="user"]').checked = true;
document.querySelector('input[name="assignment_type"][value="user"]').dispatchEvent(new Event('change'));
<?php endif; ?>

// Show asset type info when asset is selected
document.getElementById('asset_item_id')?.addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    if (selectedOption && selectedOption.dataset.assetType) {
        const assetType = selectedOption.dataset.assetType;
        // You could show additional info based on asset type here
    }
});
</script>

<?php include '../footer.php'; ?>