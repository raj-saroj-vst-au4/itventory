<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('users/index.php');
}

$user_id = $_POST['id'] ?? null;

if (!$user_id || !is_numeric($user_id)) {
    $_SESSION['error'] = 'Invalid user ID.';
    redirect('users/index.php');
}

try {
    $pdo->beginTransaction();
    
    // Get user details for logging
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $pdo->rollback();
        $_SESSION['error'] = 'User not found.';
        redirect('users/index.php');
    }
    
    // Check for active assignments
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM asset_assignments aa
        JOIN asset_items ai ON aa.asset_item_id = ai.id
        WHERE aa.user_id = ? AND aa.status = 'active'
    ");
    $stmt->execute([$user_id]);
    $active_assignments = $stmt->fetch()['count'];
    
    if ($active_assignments > 0) {
        $pdo->rollback();
        $_SESSION['error'] = 'Cannot delete user with active asset assignments. Please return all assigned assets first.';
        redirect('users/view.php?id=' . $user_id);
    }
    
    // Update assignment history to remove user reference (set to null instead of deleting history)
    $stmt = $pdo->prepare("
        UPDATE asset_assignments 
        SET user_id = NULL, notes = CONCAT(IFNULL(notes, ''), ' [User deleted: " . sanitize($user['name']) . "]')
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    
    // Delete the user
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    
    $pdo->commit();
    
    // Log deletion activity
    logActivity($_SESSION['admin_id'], 'Deleted user: ' . $user['name'], 'users', $user_id, $user, null);
    
    $_SESSION['success'] = 'User "' . $user['name'] . '" has been successfully deleted.';
    redirect('users/index.php');
    
} catch (Exception $e) {
    $pdo->rollback();
    logError("User deletion error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to delete user. Please try again or contact support.';
    redirect('users/index.php');
}
?>