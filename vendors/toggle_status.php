<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('vendors/index.php');
}

$vendor_id = $_POST['id'] ?? null;
$action = $_POST['action'] ?? null;

if (!$vendor_id || !is_numeric($vendor_id)) {
    $_SESSION['error'] = 'Invalid vendor ID.';
    redirect('vendors/index.php');
}

if (!in_array($action, ['enable', 'disable'])) {
    $_SESSION['error'] = 'Invalid action.';
    redirect('vendors/index.php');
}

try {
    // Get vendor details
    $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
    $stmt->execute([$vendor_id]);
    $vendor = $stmt->fetch();
    
    if (!$vendor) {
        $_SESSION['error'] = 'Vendor not found.';
        redirect('vendors/index.php');
    }
    
    // Determine new status
    $new_status = ($action === 'enable') ? 'active' : 'disabled';
    
    // Check if status is actually changing
    if ($vendor['status'] === $new_status) {
        $_SESSION['info'] = 'Vendor is already ' . $new_status . '.';
        redirect('vendors/view.php?id=' . $vendor_id);
    }
    
    // Store old values for logging
    $old_values = $vendor;
    
    // Update vendor status
    $stmt = $pdo->prepare("
        UPDATE vendors 
        SET status = ?, updated_at = CURRENT_TIMESTAMP 
        WHERE id = ?
    ");
    $stmt->execute([$new_status, $vendor_id]);
    
    // Log activity
    $action_text = $action === 'enable' ? 'Enabled' : 'Disabled';
    logActivity($_SESSION['admin_id'], $action_text . ' vendor: ' . $vendor['name'], 'vendors', $vendor_id, $old_values, [
        'status' => $new_status,
        'action' => $action
    ]);
    
    // Set success message
    $message = 'Vendor "' . $vendor['name'] . '" has been ' . ($action === 'enable' ? 'enabled' : 'disabled') . ' successfully.';
    $_SESSION['success'] = $message;
    
    // If disabling vendor, add warning about existing assets
    if ($action === 'disable') {
        // Check for assets from this vendor
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM it_assets WHERE vendor_id = ?");
        $stmt->execute([$vendor_id]);
        $asset_count = $stmt->fetch()['count'];
        
        if ($asset_count > 0) {
            $_SESSION['info'] = 'Note: This vendor has ' . $asset_count . ' existing asset(s). They cannot be selected for new assets while disabled.';
        }
    }
    
    redirect('vendors/view.php?id=' . $vendor_id);
    
} catch (Exception $e) {
    logError("Vendor status toggle error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to update vendor status. Please try again.';
    redirect('vendors/index.php');
}
?>