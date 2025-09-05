<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('assets/index.php');
}

$asset_id = $_POST['id'] ?? null;

if (!$asset_id || !is_numeric($asset_id)) {
    $_SESSION['error'] = 'Invalid asset ID.';
    redirect('assets/index.php');
}

try {
    $pdo->beginTransaction();
    
    // Get asset details for logging
    $stmt = $pdo->prepare("SELECT * FROM it_assets WHERE id = ?");
    $stmt->execute([$asset_id]);
    $asset = $stmt->fetch();
    
    if (!$asset) {
        $pdo->rollback();
        $_SESSION['error'] = 'Asset not found.';
        redirect('assets/index.php');
    }
    
    // Check for active assignments
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        WHERE ai.asset_id = ? AND aa.status = 'active'
    ");
    $stmt->execute([$asset_id]);
    $active_assignments = $stmt->fetch()['count'];
    
    if ($active_assignments > 0) {
        $pdo->rollback();
        $_SESSION['error'] = 'Cannot delete asset with active assignments. Please return all assigned items first.';
        redirect('assets/view.php?id=' . $asset_id);
    }
    
    // Check for pending repairs
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        WHERE ai.asset_id = ? AND r.status IN ('pending', 'in_progress')
    ");
    $stmt->execute([$asset_id]);
    $pending_repairs = $stmt->fetch()['count'];
    
    if ($pending_repairs > 0) {
        $pdo->rollback();
        $_SESSION['error'] = 'Cannot delete asset with pending repairs. Please complete or cancel repairs first.';
        redirect('assets/view.php?id=' . $asset_id);
    }
    
    // Delete related records in correct order
    
    // 1. Delete completed repairs
    $stmt = $pdo->prepare("
        DELETE r FROM repairs r
        JOIN asset_items ai ON r.asset_item_id = ai.id
        WHERE ai.asset_id = ?
    ");
    $stmt->execute([$asset_id]);
    
    // 2. Delete assignment history
    $stmt = $pdo->prepare("
        DELETE aa FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        WHERE ai.asset_id = ?
    ");
    $stmt->execute([$asset_id]);
    
    // 3. Delete asset items (will cascade due to foreign key)
    $stmt = $pdo->prepare("DELETE FROM asset_items WHERE asset_id = ?");
    $stmt->execute([$asset_id]);
    
    // 4. Delete PDF document if exists
    if ($asset['pdf_document'] && file_exists(UPLOAD_PATH . $asset['pdf_document'])) {
        unlink(UPLOAD_PATH . $asset['pdf_document']);
    }
    
    // 5. Finally delete the main asset record
    $stmt = $pdo->prepare("DELETE FROM it_assets WHERE id = ?");
    $stmt->execute([$asset_id]);
    
    $pdo->commit();
    
    // Log deletion activity
    logActivity($_SESSION['admin_id'], 'Deleted asset: ' . $asset['name'], 'it_assets', $asset_id, $asset, null);
    
    $_SESSION['success'] = 'Asset "' . $asset['name'] . '" has been successfully deleted.';
    redirect('assets/index.php');
    
} catch (Exception $e) {
    $pdo->rollback();
    logError("Asset deletion error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to delete asset. Please try again or contact support.';
    redirect('assets/index.php');
}
?>