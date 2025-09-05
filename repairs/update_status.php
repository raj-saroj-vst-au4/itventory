<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('repairs/index.php');
}

$repair_id = $_POST['id'] ?? null;
$new_status = $_POST['status'] ?? null;

if (!$repair_id || !is_numeric($repair_id)) {
    $_SESSION['error'] = 'Invalid repair ID.';
    redirect('repairs/index.php');
}

$valid_statuses = ['pending', 'in_progress', 'completed', 'cancelled'];
if (!in_array($new_status, $valid_statuses)) {
    $_SESSION['error'] = 'Invalid status.';
    redirect('repairs/index.php');
}

try {
    $pdo->beginTransaction();
    
    // Get repair details
    $stmt = $pdo->prepare("
        SELECT r.*, ai.serial_num, ia.name as asset_name
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        JOIN it_assets ia ON ai.asset_id = ia.id
        WHERE r.id = ?
    ");
    $stmt->execute([$repair_id]);
    $repair = $stmt->fetch();
    
    if (!$repair) {
        $pdo->rollback();
        $_SESSION['error'] = 'Repair not found.';
        redirect('repairs/index.php');
    }
    
    // Check if status is actually changing
    if ($repair['status'] === $new_status) {
        $pdo->rollback();
        $_SESSION['info'] = 'Repair is already ' . str_replace('_', ' ', $new_status) . '.';
        redirect('repairs/view.php?id=' . $repair_id);
    }
    
    // Store old values for logging
    $old_values = $repair;
    
    // Update repair status
    $stmt = $pdo->prepare("
        UPDATE repairs 
        SET status = ?, updated_at = CURRENT_TIMESTAMP 
        WHERE id = ?
    ");
    $stmt->execute([$new_status, $repair_id]);
    
    // Update asset item status based on repair status
    $asset_item_status = 'repair'; // Default
    switch ($new_status) {
        case 'completed':
            $asset_item_status = 'available';
            break;
        case 'cancelled':
            $asset_item_status = 'available';
            break;
        case 'pending':
        case 'in_progress':
            $asset_item_status = 'repair';
            break;
    }
    
    $stmt = $pdo->prepare("UPDATE asset_items SET status = ? WHERE id = ?");
    $stmt->execute([$asset_item_status, $repair['asset_item_id']]);
    
    $pdo->commit();
    
    // Log activity
    $status_text = ucfirst(str_replace('_', ' ', $new_status));
    logActivity($_SESSION['admin_id'], 'Updated repair status to ' . $status_text . ': ' . $repair['asset_name'], 'repairs', $repair_id, $old_values, [
        'status' => $new_status,
        'asset_item_status' => $asset_item_status
    ]);
    
    // Set success message with appropriate text
    $status_messages = [
        'pending' => 'Repair has been marked as pending.',
        'in_progress' => 'Repair has been started and is now in progress.',
        'completed' => 'Repair has been completed successfully! Asset is now available for reassignment.',
        'cancelled' => 'Repair has been cancelled. Asset is now available for reassignment.'
    ];
    
    $_SESSION['success'] = $status_messages[$new_status] ?? 'Repair status updated successfully.';
    
    // Add specific information based on status
    if ($new_status === 'completed') {
        $_SESSION['info'] = 'Asset item status has been changed to "available" and can now be assigned to users.';
    } elseif ($new_status === 'cancelled') {
        $_SESSION['info'] = 'Asset item status has been changed to "available". Consider documenting why the repair was cancelled.';
    }
    
    redirect('repairs/view.php?id=' . $repair_id);
    
} catch (Exception $e) {
    $pdo->rollback();
    logError("Repair status update error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to update repair status. Please try again.';
    redirect('repairs/index.php');
}
?>