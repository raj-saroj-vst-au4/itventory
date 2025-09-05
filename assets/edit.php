<?php
require_once '../config.php';
requireLogin();

$page_title = 'Edit Asset';

$asset_id = $_GET['id'] ?? null;
if (!$asset_id || !is_numeric($asset_id)) {
    $_SESSION['error'] = 'Invalid asset ID.';
    redirect('assets/index.php');
}

// Get asset details
try {
    $stmt = $pdo->prepare("SELECT * FROM it_assets WHERE id = ?");
    $stmt->execute([$asset_id]);
    $asset = $stmt->fetch();
    
    if (!$asset) {
        $_SESSION['error'] = 'Asset not found.';
        redirect('assets/index.php');
    }
} catch (Exception $e) {
    logError("Asset edit fetch error: " . $e->getMessage());
    $_SESSION['error'] = 'Error loading asset.';
    redirect('assets/index.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name'] ?? '');
    $brand = trim($_POST['brand'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $vendor_id = $_POST['vendor_id'] ?? null;
    $warranty_end_date = $_POST['warranty_end_date'] ?? null;
    $price = $_POST['price'] ?? null;
    $procurement_date = $_POST['procurement_date'] ?? null;
    $invoice_num = trim($_POST['invoice_num'] ?? '');
    $fund_type = $_POST['fund_type'] ?? '';
    $serial_num = trim($_POST['serial_num'] ?? '');
    $purchase_order_num = trim($_POST['purchase_order_num'] ?? '');
    $asset_type = $_POST['asset_type'] ?? '';
    $generate_barcode = isset($_POST['generate_barcode']) && empty($asset['barcode']);
    
    $errors = [];
    
    // Validation
    if (empty($name)) {
        $errors[] = 'Asset name is required';
    }
    if (empty($asset_type)) {
        $errors[] = 'Asset type is required';
    }
    if (empty($fund_type)) {
        $errors[] = 'Fund type is required';
    }
    if ($vendor_id && !is_numeric($vendor_id)) {
        $errors[] = 'Invalid vendor selected';
    }
    if ($price && !is_numeric($price)) {
        $errors[] = 'Price must be a valid number';
    }
    
    // Handle PDF URL
    $pdf_document = $asset['pdf_document']; // Keep existing by default
    $new_url = trim($_POST['pdf_document_url'] ?? '');

    if ($new_url) {
        if (!filter_var($new_url, FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid URL for the document';
        } else {
            $pdf_document = $new_url;
        }
    }

    // Handle PDF removal
    if (isset($_POST['remove_pdf'])) {
        $pdf_document = null;
    }
    
    if (empty($errors)) {
        try {
            // Generate barcode if requested and none exists
            $barcode = $asset['barcode'];
            if ($generate_barcode && !$barcode) {
                $barcode = generateBarcode();
            }
            
            // Store old values for logging
            $old_values = $asset;
            
            // Update main asset record
            $stmt = $pdo->prepare("
                UPDATE it_assets SET 
                    name = ?, brand = ?, description = ?, vendor_id = ?, warranty_end_date = ?, 
                    price = ?, procurement_date = ?, invoice_num = ?, fund_type = ?, 
                    serial_num = ?, purchase_order_num = ?, asset_type = ?, barcode = ?, 
                    pdf_document = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            
            $stmt->execute([
                $name, $brand, $description, $vendor_id, $warranty_end_date, $price,
                $procurement_date, $invoice_num, $fund_type, $serial_num,
                $purchase_order_num, $asset_type, $barcode, $pdf_document, $asset_id
            ]);
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Updated asset: ' . $name, 'it_assets', $asset_id, $old_values, [
                'name' => $name,
                'asset_type' => $asset_type,
                'price' => $price
            ]);
            
            $_SESSION['success'] = 'Asset updated successfully!';
            redirect('assets/view.php?id=' . $asset_id);
            
        } catch (Exception $e) {
            logError("Asset update error: " . $e->getMessage());
            $errors[] = 'Failed to update asset. Please try again.';
        }
    }
    
    // If there are errors, update the asset array with new values for form repopulation
    if (!empty($errors)) {
        $asset = array_merge($asset, $_POST);
    }
}

// Get vendors for dropdown
try {
    $stmt = $pdo->query("SELECT id, name FROM vendors WHERE status = 'active' ORDER BY name");
    $vendors = $stmt->fetchAll();
} catch (Exception $e) {
    logError("Vendors fetch error: " . $e->getMessage());
    $vendors = [];
}

include '../header.php';
?>

<div class="max-w-4xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit Asset</h1>
        </div>
        <div class="flex space-x-3">
            <a href="view.php?id=<?php echo $asset['id']; ?>" 
               class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-eye mr-2"></i>
                View Asset
            </a>
            <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>
                Back to Assets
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

    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-lg shadow p-6 space-y-6">
        <!-- Basic Information -->
        <div class="border-b border-gray-200 pb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Basic Information</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                        Asset Name <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="name" name="name" required
                           value="<?php echo sanitize($asset['name']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., Dell Laptop OptiPlex 7090">
                </div>

                <div>
                    <label for="brand" class="block text-sm font-medium text-gray-700 mb-2">Brand</label>
                    <input type="text" id="brand" name="brand"
                           value="<?php echo sanitize($asset['brand']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., Dell, HP, Microsoft">
                </div>

                <div class="md:col-span-2">
                    <label for="description" class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                    <textarea id="description" name="description" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                              placeholder="Detailed description of the asset..."><?php echo sanitize($asset['description']); ?></textarea>
                </div>

                <div>
                    <label for="asset_type" class="block text-sm font-medium text-gray-700 mb-2">
                        Asset Type <span class="text-red-500">*</span>
                    </label>
                    <select id="asset_type" name="asset_type" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Asset Type</option>
                        <option value="hardware_asset" <?php echo $asset['asset_type'] === 'hardware_asset' ? 'selected' : ''; ?>>
                            Hardware Asset
                        </option>
                        <option value="hardware_consumable" <?php echo $asset['asset_type'] === 'hardware_consumable' ? 'selected' : ''; ?>>
                            Hardware Consumable
                        </option>
                        <option value="software_onetime" <?php echo $asset['asset_type'] === 'software_onetime' ? 'selected' : ''; ?>>
                            Software One-time
                        </option>
                        <option value="software_subscription" <?php echo $asset['asset_type'] === 'software_subscription' ? 'selected' : ''; ?>>
                            Software Subscription
                        </option>
                    </select>
                </div>

                <div>
                    <label for="vendor_id" class="block text-sm font-medium text-gray-700 mb-2">Vendor</label>
                    <select id="vendor_id" name="vendor_id"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Vendor</option>
                        <?php foreach ($vendors as $vendor): ?>
                        <option value="<?php echo $vendor['id']; ?>" 
                                <?php echo $asset['vendor_id'] == $vendor['id'] ? 'selected' : ''; ?>>
                            <?php echo sanitize($vendor['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Financial Information -->
        <div class="border-b border-gray-200 pb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Financial Information</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label for="price" class="block text-sm font-medium text-gray-700 mb-2">Price (INR)</label>
                    <input type="number" id="price" name="price" step="0.01" min="0"
                           value="<?php echo $asset['price']; ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="0.00">
                </div>

                <div>
                    <label for="fund_type" class="block text-sm font-medium text-gray-700 mb-2">
                        Fund Type <span class="text-red-500">*</span>
                    </label>
                    <select id="fund_type" name="fund_type" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Fund Type</option>
                        <option value="Department DDF" <?php echo $asset['fund_type'] === 'Department DDF' ? 'selected' : ''; ?>>
                            Department DDF
                        </option>
                        <option value="Personal DDF" <?php echo $asset['fund_type'] === 'Personal DDF' ? 'selected' : ''; ?>>
                            Personal DDF
                        </option>
                        <option value="Personal RDF" <?php echo $asset['fund_type'] === 'Personal RDF' ? 'selected' : ''; ?>>
                            Personal RDF
                        </option>
                        <option value="Project Fund" <?php echo $asset['fund_type'] === 'Project Fund' ? 'selected' : ''; ?>>
                            Project Fund
                        </option>
                    </select>
                </div>

                <div>
                    <label for="procurement_date" class="block text-sm font-medium text-gray-700 mb-2">Procurement Date</label>
                    <input type="date" id="procurement_date" name="procurement_date"
                           value="<?php echo $asset['procurement_date']; ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label for="invoice_num" class="block text-sm font-medium text-gray-700 mb-2">Invoice Number</label>
                    <input type="text" id="invoice_num" name="invoice_num"
                           value="<?php echo sanitize($asset['invoice_num']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="INV-001234">
                </div>

                <div id="purchase_order_div" class="<?php echo ($asset['asset_type'] === 'hardware_asset' || strpos($asset['asset_type'], 'software') !== false) ? '' : 'hidden'; ?>">
                    <label for="purchase_order_num" class="block text-sm font-medium text-gray-700 mb-2">Purchase Order Number</label>
                    <input type="text" id="purchase_order_num" name="purchase_order_num"
                           value="<?php echo sanitize($asset['purchase_order_num']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="PO-001234">
                    <small class="text-gray-500">Required for assets and software</small>
                </div>
            </div>
        </div>

        <!-- Asset Details -->
        <div class="border-b border-gray-200 pb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Asset Details</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label for="serial_num" class="block text-sm font-medium text-gray-700 mb-2">Serial Number</label>
                    <input type="text" id="serial_num" name="serial_num"
                           value="<?php echo sanitize($asset['serial_num']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., SN123456789">
                </div>

                <div>
                    <label for="quantity" class="block text-sm font-medium text-gray-700 mb-2">Quantity</label>
                    <input type="number" id="quantity" name="quantity" min="1" max="100"
                           value="<?php echo $asset['quantity']; ?>" readonly
                           class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-50 cursor-not-allowed">
                    <small class="text-gray-500">Quantity cannot be changed after creation</small>
                </div>

                <div>
                    <label for="warranty_end_date" class="block text-sm font-medium text-gray-700 mb-2">Warranty End Date</label>
                    <input type="date" id="warranty_end_date" name="warranty_end_date"
                           value="<?php echo $asset['warranty_end_date']; ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>

        <!-- Document and Barcode -->
        <div class="border-b border-gray-200 pb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Document and Identification</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Purchase Document URL</label>
                    
                    <?php if ($asset['pdf_document']): ?>
                    <div class="mb-4 p-3 bg-blue-50 rounded-md">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center">
                                <i class="fas fa-link text-blue-500 mr-2"></i>
                                <span class="text-sm text-gray-700">Current document URL</span>
                            </div>
                            <div class="flex space-x-2">
                                <a href="<?php echo sanitize($asset['pdf_document']); ?>" target="_blank" 
                                class="text-blue-600 hover:text-blue-800 text-sm">
                                    <i class="fas fa-external-link-alt mr-1"></i>Open
                                </a>
                                <label class="flex items-center cursor-pointer text-red-600 hover:text-red-800 text-sm">
                                    <input type="checkbox" name="remove_pdf" class="mr-1">
                                    <i class="fas fa-trash mr-1"></i>Remove
                                </label>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <input type="url" id="pdf_document_url" name="pdf_document_url"
                        value="<?php echo sanitize($asset['pdf_document']); ?>"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                        placeholder="https://example.com/document.pdf">
                    <small class="text-gray-500">
                        <?php echo $asset['pdf_document'] ? 'Update the document URL' : 'Enter URL link to purchase document'; ?>
                    </small>
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Barcode/QR Code</label>
                        <?php if ($asset['barcode']): ?>
                        <div class="flex items-center space-x-3 p-3 bg-green-50 rounded-md">
                            <i class="fas fa-qrcode text-green-500"></i>
                            <div>
                                <code class="text-sm"><?php echo sanitize($asset['barcode']); ?></code>
                                <p class="text-xs text-gray-500">Barcode already generated</p>
                            </div>
                            <button type="button" onclick="copyToClipboard('<?php echo $asset['barcode']; ?>')" 
                                    class="text-gray-400 hover:text-gray-600">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <?php else: ?>
                        <div class="flex items-center">
                            <label class="flex items-center cursor-pointer">
                                <input type="checkbox" id="generate_barcode" name="generate_barcode" 
                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 mr-2">
                                <span class="text-sm font-medium text-gray-700">Generate Barcode/QR Code</span>
                            </label>
                        </div>
                        <small class="text-gray-500 mt-1 block">
                            A unique barcode will be generated for easy asset identification
                        </small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="text-sm text-gray-600 bg-gray-50 p-3 rounded-md">
                        <p class="font-medium mb-1">Asset Information:</p>
                        <p>Created: <?php echo formatDate($asset['created_at']); ?></p>
                        <p>Last Updated: <?php echo formatDate($asset['updated_at']); ?></p>
                        <p>Items: <?php echo $asset['quantity']; ?> total</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-between items-center pt-6">
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-500">Last updated: <?php echo formatDate($asset['updated_at']); ?></span>
            </div>
            <div class="flex space-x-4">
                <a href="view.php?id=<?php echo $asset['id']; ?>" 
                   class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                    Cancel
                </a>
                <button type="submit" 
                        class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                    <i class="fas fa-save mr-2"></i>
                    Update Asset
                </button>
            </div>
        </div>
    </form>
</div>

<script>
// Show/hide purchase order field based on asset type
document.getElementById('asset_type').addEventListener('change', function() {
    const poDiv = document.getElementById('purchase_order_div');
    const poInput = document.getElementById('purchase_order_num');
    
    if (this.value === 'hardware_asset' || this.value.startsWith('software_')) {
        poDiv.classList.remove('hidden');
        poInput.required = true;
    } else {
        poDiv.classList.add('hidden');
        poInput.required = false;
    }
});

// File upload validation
// document.getElementById('pdf_document').addEventListener('change', function() {
//     const file = this.files[0];
//     if (file) {
//         if (file.type !== 'application/pdf') {
//             showToast('Only PDF files are allowed', 'error');
//             this.value = '';
//             return;
//         }
//         if (file.size > 10 * 1024 * 1024) { // 10MB
//             showToast('File size must be less than 10MB', 'error');
//             this.value = '';
//             return;
//         }
//     }
// });

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    let isValid = true;
    
    // Validate required fields
    const requiredFields = ['name', 'asset_type', 'fund_type'];
    requiredFields.forEach(fieldName => {
        const field = document.getElementById(fieldName);
        if (!validateRequired(field, field.labels[0].textContent)) {
            isValid = false;
        }
    });
    
    // Validate purchase order for certain asset types
    const assetType = document.getElementById('asset_type').value;
    const poField = document.getElementById('purchase_order_num');
    if ((assetType === 'hardware_asset' || assetType.startsWith('software_')) && !poField.value.trim()) {
        showToast('Purchase order number is required for assets and software.', 'error');
        poField.focus();
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        return false;
    }
    
    // Show loading
    showLoading();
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