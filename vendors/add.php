<?php
require_once '../config.php';
requireLogin();

$page_title = 'Add New Vendor';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $vendor_id = trim($_POST['vendor_id'] ?? '');
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    // Validation
    if (empty($name)) {
        $errors[] = 'Vendor name is required';
    }
    
    if (empty($vendor_id)) {
        $errors[] = 'Vendor ID is required';
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address';
    }
    
    // Check for duplicate vendor ID
    if (!empty($vendor_id)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM vendors WHERE vendor_id = ?");
            $stmt->execute([$vendor_id]);
            if ($stmt->fetch()) {
                $errors[] = 'Vendor ID already exists';
            }
        } catch (Exception $e) {
            logError("Vendor ID check error: " . $e->getMessage());
            $errors[] = 'Error checking vendor ID availability';
        }
    }
    
    // Check for duplicate email
    if (!empty($email)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM vendors WHERE email = ?");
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
                INSERT INTO vendors (name, email, vendor_id, status) 
                VALUES (?, ?, ?, ?)
            ");
            
            $stmt->execute([$name, $email, $vendor_id, $status]);
            $new_vendor_id = $pdo->lastInsertId();
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Created vendor: ' . $name, 'vendors', $new_vendor_id, null, [
                'name' => $name,
                'email' => $email,
                'vendor_id' => $vendor_id,
                'status' => $status
            ]);
            
            $_SESSION['success'] = 'Vendor added successfully!';
            redirect('vendors/view.php?id=' . $new_vendor_id);
            
        } catch (Exception $e) {
            logError("Add vendor error: " . $e->getMessage());
            $errors[] = 'Failed to add vendor. Please try again.';
        }
    }
}

include '../header.php';
?>

<div class="max-w-2xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Add Vendor</h1>
        </div>
        <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Vendors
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

    <!-- Vendor Information Form -->
    <form method="POST" class="bg-white rounded-lg shadow p-6 space-y-6">
        <div class="space-y-6">
            <!-- Vendor Name -->
            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                    Vendor Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="name" name="name" required
                       value="<?php echo sanitize($_POST['name'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="Enter vendor company name">
                <div id="name-error" class="text-red-500 text-sm mt-1 hidden"></div>
            </div>

            <!-- Vendor ID -->
            <div>
                <label for="vendor_id" class="block text-sm font-medium text-gray-700 mb-2">
                    Vendor ID <span class="text-red-500">*</span>
                </label>
                <input type="text" id="vendor_id" name="vendor_id" required
                       value="<?php echo sanitize($_POST['vendor_id'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="e.g., DELL001, HP002, MS001">
                <div id="vendor_id-error" class="text-red-500 text-sm mt-1 hidden"></div>
                <small class="text-gray-500">Unique identifier for this vendor (alphanumeric, no spaces)</small>
            </div>

            <!-- Email -->
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                    Email Address
                </label>
                <input type="email" id="email" name="email"
                       value="<?php echo sanitize($_POST['email'] ?? ''); ?>"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                       placeholder="vendor@company.com">
                <div id="email-error" class="text-red-500 text-sm mt-1 hidden"></div>
                <small class="text-gray-500">Primary contact email for this vendor (optional)</small>
            </div>

            <!-- Status -->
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
                <small class="text-gray-500">Disabled vendors cannot be selected for new assets</small>
            </div>
        </div>

        <!-- Quick Examples -->
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
            <h3 class="text-sm font-medium text-blue-900 mb-2">
                <i class="fas fa-lightbulb mr-2"></i>
                Vendor ID Examples
            </h3>
            <div class="grid grid-cols-2 gap-2 text-sm text-blue-800">
                <div><code>DELL001</code> - Dell Technologies</div>
                <div><code>HP001</code> - HP Inc.</div>
                <div><code>MS001</code> - Microsoft Corporation</div>
                <div><code>ADOBE001</code> - Adobe Systems</div>
            </div>
            <p class="text-xs text-blue-700 mt-2">
                Use a consistent naming convention: Company abbreviation + sequential number
            </p>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-4 pt-6 border-t border-gray-200">
            <a href="index.php" 
               class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                <i class="fas fa-building mr-2"></i>
                Create Vendor
            </button>
        </div>
    </form>

    <!-- Vendor Guidelines -->
    <div class="mt-8 bg-gray-50 rounded-lg p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4">
            <i class="fas fa-info-circle text-blue-500 mr-2"></i>
            Vendor Management Guidelines
        </h3>
        <div class="space-y-3 text-sm text-gray-700">
            <div class="flex items-start space-x-2">
                <i class="fas fa-check text-green-500 mt-1"></i>
                <div>
                    <strong>Vendor ID:</strong> Use a consistent format like COMPANYXXX (e.g., DELL001, HP002)
                </div>
            </div>
            <div class="flex items-start space-x-2">
                <i class="fas fa-check text-green-500 mt-1"></i>
                <div>
                    <strong>Contact Information:</strong> Add email addresses for procurement and support communication
                </div>
            </div>
            <div class="flex items-start space-x-2">
                <i class="fas fa-check text-green-500 mt-1"></i>
                <div>
                    <strong>Status Management:</strong> Disable vendors who are no longer active instead of deleting
                </div>
            </div>
            <div class="flex items-start space-x-2">
                <i class="fas fa-check text-green-500 mt-1"></i>
                <div>
                    <strong>Regular Updates:</strong> Keep vendor information current for effective asset management
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Auto-generate vendor ID from company name
document.getElementById('name').addEventListener('blur', function() {
    const vendorIdField = document.getElementById('vendor_id');
    
    if (!vendorIdField.value.trim()) {
        const name = this.value.trim();
        if (name) {
            // Extract company abbreviation
            let abbreviation = '';
            const words = name.split(' ');
            
            if (words.length === 1) {
                // Single word - take first 4 characters
                abbreviation = words[0].substring(0, 4).toUpperCase();
            } else {
                // Multiple words - take first letter of each word
                abbreviation = words.map(word => word.charAt(0)).join('').toUpperCase();
                if (abbreviation.length < 3) {
                    abbreviation = words[0].substring(0, 4).toUpperCase();
                }
            }
            
            // Add sequential number (001 for new)
            const suggested = abbreviation + '001';
            vendorIdField.value = suggested;
            vendorIdField.focus();
        }
    }
});

// Vendor ID formatting
document.getElementById('vendor_id').addEventListener('input', function() {
    // Remove spaces and convert to uppercase
    this.value = this.value.replace(/\s+/g, '').toUpperCase();
    
    // Validate format
    const vendorIdRegex = /^[A-Z0-9]+$/;
    const errorElement = document.getElementById('vendor_id-error');
    
    if (this.value && !vendorIdRegex.test(this.value)) {
        errorElement.textContent = 'Vendor ID must contain only letters and numbers (no spaces or special characters)';
        errorElement.classList.remove('hidden');
        this.classList.add('border-red-500');
    } else {
        errorElement.classList.add('hidden');
        this.classList.remove('border-red-500');
    }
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
        const errorElement = document.getElementById('vendor_id-error');
        errorElement.textContent = 'Vendor ID format is invalid';
        errorElement.classList.remove('hidden');
        vendorIdField.classList.add('border-red-500');
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        showToast('Please fix the errors before submitting', 'error');
        return false;
    }
});

// Auto-suggest email domain based on vendor name
document.getElementById('name').addEventListener('blur', function() {
    const emailField = document.getElementById('email');
    if (!emailField.value.trim()) {
        const name = this.value.trim().toLowerCase();
        if (name) {
            // Simple domain suggestion based on common patterns
            const commonDomains = {
                'microsoft': 'microsoft.com',
                'dell': 'dell.com',
                'hp': 'hp.com',
                'adobe': 'adobe.com',
                'apple': 'apple.com',
                'lenovo': 'lenovo.com',
                'cisco': 'cisco.com',
                'oracle': 'oracle.com',
                'ibm': 'ibm.com',
                'intel': 'intel.com'
            };
            
            for (const [company, domain] of Object.entries(commonDomains)) {
                if (name.includes(company)) {
                    emailField.placeholder = `contact@${domain}`;
                    break;
                }
            }
        }
    }
});

// Show helpful tooltips
const tooltips = {
    'vendor_id': 'This ID will be used to reference the vendor in reports and asset records',
    'email': 'This email will be used for vendor communications and support requests',
    'status': 'Disabled vendors cannot be selected when adding new assets'
};

Object.entries(tooltips).forEach(([fieldId, tooltip]) => {
    const field = document.getElementById(fieldId);
    if (field) {
        field.setAttribute('title', tooltip);
    }
});
</script>

<?php include '../footer.php'; ?>