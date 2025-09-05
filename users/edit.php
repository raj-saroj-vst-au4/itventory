<?php
require_once '../config.php';
requireLogin();

$page_title = 'Edit User';

$user_id = $_GET['id'] ?? null;
if (!$user_id || !is_numeric($user_id)) {
    $_SESSION['error'] = 'Invalid user ID.';
    redirect('users/index.php');
}

// Get user details
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $_SESSION['error'] = 'User not found.';
        redirect('users/index.php');
    }
} catch (Exception $e) {
    logError("User edit fetch error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading user.';
    redirect('users/index.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $user_type = $_POST['user_type'] ?? '';
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    // Validation
    if (empty($name)) {
        $errors[] = 'Name is required';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address';
    }
    
    if (empty($user_type)) {
        $errors[] = 'User type is required';
    }
    
    // Check for duplicate email (excluding current user)
    if (!empty($email)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);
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
            $old_values = $user;
            
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    name = ?, email = ?, user_type = ?, status = ?, 
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            
            $stmt->execute([$name, $email, $user_type, $status, $user_id]);
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Updated user: ' . $name, 'users', $user_id, $old_values, [
                'name' => $name,
                'email' => $email,
                'user_type' => $user_type,
                'status' => $status
            ]);
            
            $_SESSION['success'] = 'User updated successfully!';
            redirect('users/view.php?id=' . $user_id);
            
        } catch (Exception $e) {
            logError("User update error: " . $e->getMessage());
            $errors[] = 'Failed to update user. Please try again.';
        }
    }
    
    // If there are errors, update the user array with new values for form repopulation
    if (!empty($errors)) {
        $user = array_merge($user, $_POST);
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit User</h1>
        </div>
        <div class="flex space-x-3">
            <a href="view.php?id=<?php echo $user['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-eye mr-2"></i>
                View User
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back to Users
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
        <!-- User Information -->
        <div class="space-y-6">
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                    Full Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="name" name="name" required
                       value="<?php echo sanitize($user['name']); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="Enter full name">
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address <span class="text-red-500">*</span>
                </label>
                <input type="email" id="email" name="email" required
                       value="<?php echo sanitize($user['email']); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="user@university.edu">
                <small class="text-gray-500">Email must be unique in the system</small>
            </div>

            <div>
                <label for="user_type" class="block text-sm font-medium text-gray-700 mb-2">
                    User Type <span class="text-red-500">*</span>
                </label>
                <select id="user_type" name="user_type" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="">Select User Type</option>
                    <option value="faculty" <?php echo $user['user_type'] === 'faculty' ? 'selected' : ''; ?>>
                        Faculty
                    </option>
                    <option value="phd_student" <?php echo $user['user_type'] === 'phd_student' ? 'selected' : ''; ?>>
                        PhD Student
                    </option>
                    <option value="staff" <?php echo $user['user_type'] === 'staff' ? 'selected' : ''; ?>>
                        Staff
                    </option>
                    <option value="mba_student" <?php echo $user['user_type'] === 'mba_student' ? 'selected' : ''; ?>>
                        MBA Student
                    </option>
                    <option value="ra" <?php echo $user['user_type'] === 'ra' ? 'selected' : ''; ?>>
                        Research Assistant
                    </option>
                </select>
                <small class="text-gray-500">This determines what assets can be assigned to the user</small>
            </div>

            <div>
                <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select id="status" name="status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="active" <?php echo $user['status'] === 'active' ? 'selected' : ''; ?>>
                        Active
                    </option>
                    <option value="disabled" <?php echo $user['status'] === 'disabled' ? 'selected' : ''; ?>>
                        Disabled
                    </option>
                </select>
                <small class="text-gray-500" id="status-warning">
                    <?php if ($user['status'] === 'active'): ?>
                    User can be assigned new assets
                    <?php else: ?>
                    <span class="text-yellow-600">Disabled users cannot be assigned new assets</span>
                    <?php endif; ?>
                </small>
            </div>
        </div>

        <!-- System Information -->
        <div class="border-t border-gray-200 pt-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">System Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-600">
                <div>
                    <label class="font-medium">User ID:</label>
                    <span><?php echo $user['id']; ?></span>
                </div>
                <div>
                    <label class="font-medium">Created:</label>
                    <span><?php echo formatDate($user['created_at']); ?></span>
                </div>
                <div>
                    <label class="font-medium">Last Updated:</label>
                    <span><?php echo formatDate($user['updated_at']); ?></span>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-between items-center pt-6 border-t border-gray-200">
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-500">Last updated: <?php echo formatDate($user['updated_at']); ?></span>
            </div>
            <div class="flex space-x-4">
                <a href="view.php?id=<?php echo $user['id']; ?>" 
                   class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                    Cancel
                </a>
                <button type="submit" 
                        class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                    <i class="fas fa-save mr-2"></i>
                    Update User
                </button>
            </div>
        </div>
    </form>
</div>

<script>
// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate required fields
    const requiredFields = ['name', 'email', 'user_type'];
    requiredFields.forEach(fieldName => {
        const field = document.getElementById(fieldName);
        if (!validateRequired(field, field.labels[0].textContent)) {
            isValid = false;
        }
    });
    
    // Validate email format
    const emailField = document.getElementById('email');
    if (emailField.value && !validateEmail(emailField)) {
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
        warningElement.innerHTML = '<span class="text-red-600">⚠️ Disabled users cannot be assigned new assets and may have existing assignments affected</span>';
    } else {
        warningElement.innerHTML = 'User can be assigned new assets';
        warningElement.className = 'text-gray-500';
    }
});

// Show user type description
document.getElementById('user_type').addEventListener('change', function() {
    const descriptions = {
        'faculty': 'Faculty members can be assigned any type of asset',
        'phd_student': 'PhD students can be assigned laptops, software, and research equipment',
        'staff': 'Staff members can be assigned office equipment and software',
        'mba_student': 'MBA students can be assigned basic computing equipment',
        'ra': 'Research assistants can be assigned research-specific equipment'
    };
    
    const helper = this.parentNode.querySelector('small');
    if (this.value && descriptions[this.value]) {
        helper.textContent = descriptions[this.value];
        helper.className = 'text-blue-600';
    } else {
        helper.textContent = 'This determines what assets can be assigned to the user';
        helper.className = 'text-gray-500';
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