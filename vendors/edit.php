<?php
require_once '../config.php';
requireLogin();

$page_title = 'Edit Vendor';

$vendor_id = $_GET['id'] ?? null;
if (!$vendor_id || !is_numeric($vendor_id)) {
    $_SESSION['error'] = 'Invalid vendor ID.';
    redirect('vendors/index.php');
}

// Get vendor details
try {
    $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
    $stmt->execute([$vendor_id]);
    $vendor = $stmt->fetch();
    
    if (!$vendor) {
        $_SESSION['error'] = 'Vendor not found.';
        redirect('vendors/index.php');
    }
} catch (Exception $e) {
    logError("Vendor edit fetch error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading vendor.';
    redirect('vendors/index.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $vendor_id_field = trim($_POST['vendor_id'] ?? '');
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    // Validation
    if (empty($name)) {
        $errors[] = 'Vendor name is required';
    }
    
    if (empty($vendor_id_field)) {
        $errors[] = 'Vendor ID is required';
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address';
    }
    
    // Check for duplicate vendor ID (excluding current vendor)
    if (!empty($vendor_id_field)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM vendors WHERE vendor_id = ? AND id != ?");
            $stmt->execute([$vendor_id_field, $vendor_id]);
            if ($stmt->fetch()) {
                $errors[] = 'Vendor ID already exists';
            }
        } catch (Exception $e) {
            logError("Vendor ID check error: " . $e->getMessage());
            $errors[] = 'Error checking vendor ID availability';
        }
    }
    
    // Check for duplicate email (excluding current vendor)
    if (!empty($email)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM vendors WHERE email = ? AND id != ?");
            $stmt->execute([$email, $vendor_id]);
            if ($stmt->fetch()) {
                $errors[] = 'Email address already exists';
            }
        } catch (Exception $e) {
            logError("Email check error: " . $e->getMessage());
            $errors[] = 'Error checking email availability';
        }
    }
    
    if (empty($errors)) {
        try {
            // Store old values for logging
            $old_values = $vendor;
            
            $stmt = $pdo->prepare("
                UPDATE vendors SET 
                    name = ?, email = ?, vendor_id = ?, status = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            
            $stmt->execute([$name, $email, $vendor_id_field, $status, $vendor_id]);
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Updated vendor: ' . $name, 'vendors', $vendor_id, $old_values, [
                'name' => $name,
                'email' => $email,
                'vendor_id' => $vendor_id_field,
                'status' => $status
            ]);
            
            $_SESSION['success'] = 'Vendor updated successfully!';
            redirect('vendors/view.php?id=' . $vendor_id);
            
        } catch (Exception $e) {
            logError("Vendor update error: " . $e->getMessage());
            $errors[] = 'Failed to update vendor. Please try again.';
        }
    }
    
    // If there are errors, update the vendor array with new values for form repopulation
    if (!empty($errors)) {
        $vendor = array_merge($vendor, $_POST);
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit Vendor</h1>
        </div>
        <div class="flex space-x-3">
            <a href="view.php?id=<?php echo $vendor['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-eye mr-2"></i>
                View Vendor
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back to Vendors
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

    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- Vendor Information -->
        <div class="space-y-6">
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                    Vendor Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="name" name="name" required
                       value="<?php echo sanitize($vendor['name']); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="Enter vendor company name">
            </div>

            <div>
                <label for="vendor_id" class="block text-sm font-medium text-gray-700 mb-2">
                    Vendor ID <span class="text-red-500">*</span>
                </label>
                <input type="text" id="vendor_id" name="vendor_id" required
                       value="<?php echo sanitize($vendor['vendor_id']); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="e.g., DELL001, HP002, MS001">
                <small class="text-gray-500">Unique identifier for this vendor (alphanumeric, no spaces)</small>
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address
                </label>
                <input type="email" id="email" name="email"
                       value="<?php echo sanitize($vendor['email']); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="vendor@company.com">
                <small class="text-gray-500">Primary contact email for this vendor (optional)</small>
            </div>

            <div>
                <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select id="status" name="status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="active" <?php echo $vendor['status'] === 'active' ? 'selected' : ''; ?>>
                        Active
                    </option>
                    <option value="disabled" <?php echo $vendor['status'] === 'disabled' ? 'selected' : ''; ?>>
                        Disabled
                    </option>
                </select>
                <small class="text-gray-500" id="status-warning">
                    <?php if ($vendor['status'] === 'active'): ?>
                    Vendor is available for new asset assignments
                    <?php else: ?>
                    <span class="text-yellow-600">Disabled vendors cannot be selected for new assets</span>
                    <?php endif; ?>
                </small>
            </div>
        </div>

        <!-- System Information -->
        <div class="border-t border-gray-200 pt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">System Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-600">
                <div>
                    <label class="font-medium">Vendor ID:</label>
                    <span><?php echo $vendor['id']; ?></span>
                </div>
                <div>
                    <label class="font-medium">Created:</label>
                    <span><?php echo formatDate($vendor['created_at']); ?></span>
                </div>
                <div>
                    <label class="font-medium">Last Updated:</label>
                    <span><?php echo formatDate($vendor['updated_at']); ?></span>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-between items-center pt-6 border-t border-gray-200">
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-500">Last updated: <?php echo formatDate($vendor['updated_at']); ?></span>
            </div>
            <div class="flex space-x-4">
                <a href="view.php?id=<?php echo $vendor['id']; ?>" 
                   class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                    Cancel
                </a>
                <button type="submit" 
                        class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                    <i class="fas fa-save mr-2"></i>
                    Update Vendor
                </button>
            </div>
        </div>
    </form>
</div>

<script>
// Vendor ID formatting
document.getElementById('vendor_id').addEventListener('input', function() {
    // Remove spaces and convert to uppercase
    this.value = this.value.replace(/\s+/g, '').toUpperCase();
});

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate required fields
    const requiredFields = ['name', 'vendor_id'];
    requiredFields.forEach(fieldName => {
        const field = document.getElementById(fieldName);
        if (!validateRequired(field, field.labels[0].textContent)) {
            isValid = false;
        }
    });
    
    // Validate email format if provided
    const emailField = document.getElementById('email');
    if (emailField.value && !validateEmail(emailField)) {
        isValid = false;
    }
    
    // Validate vendor ID format
    const vendorIdField = document.getElementById('vendor_id');
    const vendorIdRegex = /^[A-Z0-9]+$/;
    if (vendorIdField.value && !vendorIdRegex.test(vendorIdField.value)) {
        showToast('Vendor ID must contain only letters and numbers (no spaces or special characters)', 'error');
        vendorIdField.focus();
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        showToast('Please fix the errors before submitting', 'error');
        return false;
    }
    
    // Show loading
    showLoading();
});

// Status change warning
document.getElementById('status').addEventListener('change', function() {
    const warningElement = document.getElementById('status-warning');
    if (this.value === 'disabled') {
        warningElement.innerHTML = '<span class="text-red-600">⚠️ Disabling this vendor will prevent it from being selected for new assets</span>';
    } else {
        warningElement.innerHTML = 'Vendor is available for new asset assignments';
        warningElement.className = 'text-gray-500';
    }
});

// Confirm if user tries to leave with unsaved changes
let formChanged = false;
const formElements = document.querySelectorAll('input, select');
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