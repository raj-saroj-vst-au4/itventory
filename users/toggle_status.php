<?php
require_once '../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    redirect('users/index.php');
}

$user_id = $_POST['id'] ?? null;
$action = $_POST['action'] ?? null;

if (!$user_id || !is_numeric($user_id)) {
    $_SESSION['error'] = 'Invalid user ID.';
    redirect('users/index.php');
}

if (!in_array($action, ['enable', 'disable'])) {
    $_SESSION['error'] = 'Invalid action.';
    redirect('users/index.php');
}

try {
    // Get user details
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $_SESSION['error'] = 'User not found.';
        redirect('users/index.php');
    }
    
    // Determine new status
    $new_status = ($action === 'enable') ? 'active' : 'disabled';
    
    // Check if status is actually changing
    if ($user['status'] === $new_status) {
        $_SESSION['info'] = 'User is already ' . $new_status . '.';
        redirect('users/view.php?id=' . $user_id);
    }
    
    // Store old values for logging
    $old_values = $user;
    
    // Update user status
    $stmt = $pdo->prepare("
        UPDATE users 
        SET status = ?, updated_at = CURRENT_TIMESTAMP 
        WHERE id = ?
    ");
    $stmt->execute([$new_status, $user_id]);
    
    // Log activity
    $action_text = $action === 'enable' ? 'Enabled' : 'Disabled';
    logActivity($_SESSION['admin_id'], $action_text . ' user: ' . $user['name'], 'users', $user_id, $old_values, [
        'status' => $new_status,
        'action' => $action
    ]);
    
    // Set success message
    $message = 'User "' . $user['name'] . '" has been ' . ($action === 'enable' ? 'enabled' : 'disabled') . ' successfully.';
    $_SESSION['success'] = $message;
    
    // If disabling user, add warning about active assignments
    if ($action === 'disable') {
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
            $_SESSION['info'] = 'Note: This user still has ' . $active_assignments . ' active asset assignment(s). Consider returning assets before disabling.';
        }
    }
    
    redirect('users/view.php?id=' . $user_id);
    
} catch (Exception $e) {
    logError("User status toggle error: " . $e->getMessage());
    $_SESSION['error'] = 'Failed to update user status. Please try again.';
    redirect('users/index.php');
}
?>