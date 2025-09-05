<?php
require_once '../config.php';
requireLogin();

$page_title = 'Add New User';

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
    
    // Check for duplicate email
    if (!empty($email)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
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
            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, user_type, status) 
                VALUES (?, ?, ?, ?)
            ");
            
            $stmt->execute([$name, $email, $user_type, $status]);
            $user_id = $pdo->lastInsertId();
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Created user: ' . $name, 'users', $user_id, null, [
                'name' => $name,
                'email' => $email,
                'user_type' => $user_type,
                'status' => $status
            ]);
            
            $_SESSION['success'] = 'User added successfully!';
            redirect('users/view.php?id=' . $user_id);
            
        } catch (Exception $e) {
            logError("Add user error: " . $e->getMessage());
            $errors[] = 'Failed to add user. Please try again.';
        }
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Add User</h1>
        </div>
        <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Users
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

    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- User Information -->
        <div class="space-y-6">
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                    Full Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="name" name="name" required
                       value="<?php echo sanitize($_POST['name'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="Enter full name">
                <div id="name-error" class="text-red-500 text-sm mt-1 hidden"></div>
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address <span class="text-red-500">*</span>
                </label>
                <input type="email" id="email" name="email" required
                       value="<?php echo sanitize($_POST['email'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="user@university.edu">
                <div id="email-error" class="text-red-500 text-sm mt-1 hidden"></div>
                <small class="text-gray-500">Email must be unique in the system</small>
            </div>

            <div>
                <label for="user_type" class="block text-sm font-medium text-gray-700 mb-2">
                    User Type <span class="text-red-500">*</span>
                </label>
                <select id="user_type" name="user_type" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="">Select User Type</option>
                    <option value="faculty" <?php echo ($_POST['user_type'] ?? '') === 'faculty' ? 'selected' : ''; ?>>
                        Faculty
                    </option>
                    <option value="phd_student" <?php echo ($_POST['user_type'] ?? '') === 'phd_student' ? 'selected' : ''; ?>>
                        PhD Student
                    </option>
                    <option value="staff" <?php echo ($_POST['user_type'] ?? '') === 'staff' ? 'selected' : ''; ?>>
                        Staff
                    </option>
                    <option value="mba_student" <?php echo ($_POST['user_type'] ?? '') === 'mba_student' ? 'selected' : ''; ?>>
                        MBA Student
                    </option>
                    <option value="ra" <?php echo ($_POST['user_type'] ?? '') === 'ra' ? 'selected' : ''; ?>>
                        Research Assistant
                    </option>
                </select>
                <small class="text-gray-500">This determines what assets can be assigned to the user</small>
            </div>

            <div>
                <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select id="status" name="status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <option value="active" <?php echo ($_POST['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>
                        Active
                    </option>
                    <option value="disabled" <?php echo ($_POST['status'] ?? '') === 'disabled' ? 'selected' : ''; ?>>
                        Disabled
                    </option>
                </select>
                <small class="text-gray-500">Disabled users cannot be assigned new assets</small>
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
                <i class="fas fa-user-plus mr-2"></i>
                Create User
            </button>
        </div>
    </form>
</div>

<script>
// Real-time email validation
document.getElementById('email').addEventListener('blur', function() {
    const email = this.value.trim();
    if (email) {
        // Basic email validation
        if (!validateEmail(this)) {
            return;
        }
        
        // Check for duplicate email (you could add AJAX check here)
        // For now, server-side validation handles this
    }
});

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
});

// Auto-generate suggested email domain
document.getElementById('name').addEventListener('blur', function() {
    const emailField = document.getElementById('email');
    if (!emailField.value.trim()) {
        const name = this.value.trim().toLowerCase();
        if (name) {
            // Create a simple email suggestion
            const nameParts = name.split(' ');
            let suggested = '';
            if (nameParts.length >= 2) {
                suggested = nameParts[0] + '.' + nameParts[nameParts.length - 1];
            } else {
                suggested = nameParts[0];
            }
            // Remove special characters
            suggested = suggested.replace(/[^a-z]/g, '');
            emailField.placeholder = suggested + '@university.edu';
        }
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
</script>

<?php include '../footer.php'; ?>