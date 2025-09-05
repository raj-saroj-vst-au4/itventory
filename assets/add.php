<?php
require_once '../config.php';
requireLogin();

$page_title = 'Add New Asset';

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
    $quantity = max(1, (int)($_POST['quantity'] ?? 1));
    $purchase_order_num = trim($_POST['purchase_order_num'] ?? '');
    $asset_type = $_POST['asset_type'] ?? '';
    $generate_barcode = isset($_POST['generate_barcode']);
    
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
    if ($quantity < 1) {
        $errors[] = 'Quantity must be at least 1';
    }
    
    // Handle PDF URL
    $pdf_document = trim($_POST['pdf_document_url'] ?? '');
    if ($pdf_document && !filter_var($pdf_document, FILTER_VALIDATE_URL)) {
        $errors[] = 'Please enter a valid URL for the document';
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Generate barcode if requested
            $barcode = $generate_barcode ? generateBarcode() : null;
            
            // Insert main asset record
            $stmt = $pdo->prepare("
                INSERT INTO it_assets (
                    name, brand, description, vendor_id, warranty_end_date, price, 
                    procurement_date, invoice_num, fund_type, serial_num, quantity, 
                    purchase_order_num, asset_type, barcode, pdf_document
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $name, $brand, $description, $vendor_id, $warranty_end_date, $price,
                $procurement_date, $invoice_num, $fund_type, $serial_num, $quantity,
                $purchase_order_num, $asset_type, $barcode, $pdf_document
            ]);
            $asset_id = $pdo->lastInsertId();
            
            // Create asset items based on quantity
            for ($i = 1; $i <= $quantity; $i++) {
                $item_serial = $quantity > 1 ? $serial_num . '-' . str_pad($i, 3, '0', STR_PAD_LEFT) : $serial_num;
                $item_barcode = $generate_barcode ? generateBarcode() : null;
                
                $stmt = $pdo->prepare("
                    INSERT INTO asset_items (asset_id, serial_num, barcode, status) 
                    VALUES (?, ?, ?, 'available')
                ");
                $stmt->execute([$asset_id, $item_serial, $item_barcode]);
            }
            
            $pdo->commit();
            
            // Log activity
            logActivity($_SESSION['admin_id'], 'Created asset: ' . $name, 'it_assets', $asset_id, null, [
                'name' => $name,
                'asset_type' => $asset_type,
                'quantity' => $quantity
            ]);
            
            $_SESSION['success'] = 'Asset added successfully!';
            redirect('assets/view.php?id=' . $asset_id);
            
        } catch (Exception $e) {
            $pdo->rollback();
            logError("Add asset error: " . $e->getMessage());
            $errors[] = 'Failed to add asset. Please try again.';
        }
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
            <h1 class="text-2xl font-bold text-gray-800">Add Asset</h1>
        </div>
        <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Assets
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
                           value="<?php echo sanitize($_POST['name'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., Dell Laptop OptiPlex 7090">
                    <div id="name-error" class="text-red-500 text-sm mt-1 hidden"></div>
                </div>

                <div>
                    <label for="brand" class="block text-sm font-medium text-gray-700 mb-2">Brand</label>
                    <input type="text" id="brand" name="brand"
                           value="<?php echo sanitize($_POST['brand'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., Dell, HP, Microsoft">
                </div>

                <div class="md:col-span-2">
                    <label for="description" class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                    <textarea id="description" name="description" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                              placeholder="Detailed description of the asset..."><?php echo sanitize($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div>
                    <label for="asset_type" class="block text-sm font-medium text-gray-700 mb-2">
                        Asset Type <span class="text-red-500">*</span>
                    </label>
                    <select id="asset_type" name="asset_type" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Asset Type</option>
                        <option value="hardware_asset" <?php echo ($_POST['asset_type'] ?? '') === 'hardware_asset' ? 'selected' : ''; ?>>
                            Hardware Asset
                        </option>
                        <option value="hardware_consumable" <?php echo ($_POST['asset_type'] ?? '') === 'hardware_consumable' ? 'selected' : ''; ?>>
                            Hardware Consumable
                        </option>
                        <option value="software_onetime" <?php echo ($_POST['asset_type'] ?? '') === 'software_onetime' ? 'selected' : ''; ?>>
                            Software One-time
                        </option>
                        <option value="software_subscription" <?php echo ($_POST['asset_type'] ?? '') === 'software_subscription' ? 'selected' : ''; ?>>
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
                                <?php echo ($_POST['vendor_id'] ?? '') == $vendor['id'] ? 'selected' : ''; ?>>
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
                           value="<?php echo sanitize($_POST['price'] ?? ''); ?>"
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
                        <option value="Department DDF" <?php echo ($_POST['fund_type'] ?? '') === 'Department DDF' ? 'selected' : ''; ?>>
                            Department DDF
                        </option>
                        <option value="Personal DDF" <?php echo ($_POST['fund_type'] ?? '') === 'Personal DDF' ? 'selected' : ''; ?>>
                            Personal DDF
                        </option>
                        <option value="Personal RDF" <?php echo ($_POST['fund_type'] ?? '') === 'Personal RDF' ? 'selected' : ''; ?>>
                            Personal RDF
                        </option>
                        <option value="Project Fund" <?php echo ($_POST['fund_type'] ?? '') === 'Project Fund' ? 'selected' : ''; ?>>
                            Project Fund
                        </option>
                    </select>
                </div>

                <div>
                    <label for="procurement_date" class="block text-sm font-medium text-gray-700 mb-2">Procurement Date</label>
                    <input type="date" id="procurement_date" name="procurement_date"
                           value="<?php echo sanitize($_POST['procurement_date'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label for="invoice_num" class="block text-sm font-medium text-gray-700 mb-2">Invoice Number</label>
                    <input type="text" id="invoice_num" name="invoice_num"
                           value="<?php echo sanitize($_POST['invoice_num'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="INV-001234">
                </div>

                <div id="purchase_order_div" class="hidden">
                    <label for="purchase_order_num" class="block text-sm font-medium text-gray-700 mb-2">Purchase Order Number</label>
                    <input type="text" id="purchase_order_num" name="purchase_order_num"
                           value="<?php echo sanitize($_POST['purchase_order_num'] ?? ''); ?>"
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
                           value="<?php echo sanitize($_POST['serial_num'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                           placeholder="e.g., SN123456789">
                    <small class="text-gray-500">For multiple items, this will be used as base serial number</small>
                </div>

                <div>
                    <label for="quantity" class="block text-sm font-medium text-gray-700 mb-2">Quantity</label>
                    <input type="number" id="quantity" name="quantity" min="1" max="100"
                           value="<?php echo sanitize($_POST['quantity'] ?? 1); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                    <small class="text-gray-500">Each item will get unique serial number and barcode</small>
                </div>

                <div>
                    <label for="warranty_end_date" class="block text-sm font-medium text-gray-700 mb-2">Warranty End Date</label>
                    <input type="date" id="warranty_end_date" name="warranty_end_date"
                           value="<?php echo sanitize($_POST['warranty_end_date'] ?? ''); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>

        <!-- Document and Barcode -->
        <div class="border-b border-gray-200 pb-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Document and Identification</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="pdf_document_url" class="block text-sm font-medium text-gray-700 mb-2">Purchase Document URL</label>
                    <input type="url" id="pdf_document_url" name="pdf_document_url"
                        value="<?php echo sanitize($_POST['pdf_document_url'] ?? ''); ?>"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
                        placeholder="https://example.com/document.pdf">
                    <small class="text-gray-500">Enter the URL link to the purchase document</small>
                </div>

                <div class="flex items-center">
                    <div>
                        <label class="flex items-center">
                            <input type="checkbox" id="generate_barcode" name="generate_barcode" 
                                   <?php echo isset($_POST['generate_barcode']) ? 'checked' : 'checked'; ?>
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-2 text-sm font-medium text-gray-700">Generate Barcode/QR Code</span>
                        </label>
                        <small class="text-gray-500 mt-1 block">
                            Unique codes will be generated for the asset and each individual item
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="flex justify-end space-x-4 pt-6">
            <a href="index.php" 
               class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                <i class="fas fa-save mr-2"></i>
                Save Asset
            </button>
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
        poInput.value = '';
    }
});

// Trigger change event on page load to set initial state
document.getElementById('asset_type').dispatchEvent(new Event('change'));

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
        const errorElement = document.getElementById('purchase_order_num-error') || document.createElement('div');
        errorElement.id = 'purchase_order_num-error';
        errorElement.className = 'text-red-500 text-sm mt-1';
        errorElement.textContent = 'Purchase order number is required for assets and software.';
        
        if (!document.getElementById('purchase_order_num-error')) {
            poField.parentNode.appendChild(errorElement);
        }
        poField.classList.add('border-red-500');
        isValid = false;
    }
    
    if (!isValid) {
        e.preventDefault();
        showToast('Please fix the errors before submitting', 'error');
        return false;
    }
});

// Auto-generate suggested serial number based on asset name
document.getElementById('name').addEventListener('blur', function() {
    const serialField = document.getElementById('serial_num');
    if (!serialField.value.trim()) {
        const name = this.value.trim();
        if (name) {
            const suggested = name.replace(/[^a-zA-Z0-9]/g, '').toUpperCase().substring(0, 6) + 
                             new Date().getFullYear().toString().substring(2);
            serialField.value = suggested;
        }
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

// Set default procurement date to today
document.getElementById('procurement_date').value = new Date().toISOString().split('T')[0];

// Show quantity impact
document.getElementById('quantity').addEventListener('input', function() {
    const quantity = parseInt(this.value) || 1;
    const serialField = document.getElementById('serial_num');
    const helper = serialField.parentNode.querySelector('small');
    
    if (quantity > 1) {
        helper.textContent = `Will create ${quantity} items with serial numbers: ${serialField.value || 'BASE'}-001, ${serialField.value || 'BASE'}-002, etc.`;
        helper.className = 'text-blue-600';
    } else {
        helper.textContent = 'For multiple items, this will be used as base serial number';
        helper.className = 'text-gray-500';
    }
});
</script>

<?php include '../footer.php'; ?>