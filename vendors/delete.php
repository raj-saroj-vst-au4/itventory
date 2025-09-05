<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('vendors/index.php');
}

$vendor_id = $_POST['id'] ?? null;

if (!$vendor_id || !is_numeric($vendor_id)) {
    $_SESSION['error'] = 'Invalid vendor ID.';
    redirect('vendors/index.php');
}

try {
    $pdo->beginTransaction();
    
    // Get vendor details for logging
    $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
    $stmt->execute([$vendor_id]);
    $vendor = $stmt->fetch();
    
    if (!$vendor) {
        $pdo->rollback();
        $_SESSION['error'] = 'Vendor not found.';
        redirect('vendors/index.php');
    }
    
    // Check for existing assets from this vendor
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM it_assets WHERE vendor_id = ?");
    $stmt->execute([$vendor_id]);
    $asset_count = $stmt->fetch()['count'];
    
    if ($asset_count > 0) {
        $pdo->rollback();
        $_SESSION['error'] = 'Cannot delete vendor with existing assets. Please reassign or delete the assets first.';
        redirect('vendors/view.php?id=' . $vendor_id);
    }
    
    // Check for repairs referencing this vendor
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM repairs WHERE vendor_id = ?");
    $stmt->execute([$vendor_id]);
    $repair_count = $stmt->fetch()['count'];
    
    if ($repair_count > 0) {
        // Update repairs to remove vendor reference instead of blocking deletion
        $stmt = $pdo->prepare("
            UPDATE repairs 
            SET vendor_id = NULL, notes = CONCAT(IFNULL(notes, ''), ' [Vendor deleted: " . sanitize($vendor['name']) . "]')
            WHERE vendor_id = ?
        ");
        $stmt->execute([$vendor_id]);
    }
    
    // Delete the vendor
    $stmt = $pdo->prepare("DELETE FROM vendors WHERE id = ?");
    $stmt->execute([$vendor_id]);
    
    $pdo->commit();
    
    // Log deletion activity
    logActivity($_SESSION['admin_id'], 'Deleted vendor: ' . $vendor['name'], 'vendors', $vendor_id, $vendor, null);
    
    $_SESSION['success'] = 'Vendor "' . $vendor['name'] . '" has been successfully deleted.';
    redirect('vendors/index.php');
    
} catch (Exception $e) {
    $pdo->rollback();
    logError("Vendor deletion error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to delete vendor. Please try again or contact support.';
    redirect('vendors/index.php');
}
?>