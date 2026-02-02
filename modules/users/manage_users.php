<?php
require '../../includes/auth.php';
require '../../config/config.php';
require_once '../../includes/csrf.php';

// Check if current user is admin
if ($current_user_role !== 'admin') {
    header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "error=Unauthorized+action");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    try {
        requireCSRFToken();
    } catch (Exception $e) {
        header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "error=" . urlencode($e->getMessage()));
        exit;
    }
    
    $action = $_POST['user_action'] ?? '';
    $user_id = $_POST['target_user_id'] ?? '';

    if (empty($user_id)) {
        header("Location: " . $_SERVER['HTTP_REFERER'] . "error=Invalid+user+ID");
        exit;
    }

    // Prevent self-action on critical items
    if ($user_id == $_SESSION['user_id'] && ($action === 'delete' || $action === 'toggle_role')) {
         header("Location: " . $_SERVER['HTTP_REFERER'] . "error=You+cannot+modify+your+own+account+status");
         exit;
    }

    try {
        if ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            
            // Notification
            $stmt_n = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_n->execute(['User Removed', "An account has been successfully removed from the system.", 'warning']);
        } 
        elseif ($action === 'toggle_role') {
            $current_role_stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $current_role_stmt->execute([$user_id]);
            $user = $current_role_stmt->fetch();
            
            $new_role = ($user['role'] === 'admin') ? 'user' : 'admin';
            
            $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->execute([$new_role, $user_id]);

            // Notification
            $stmt_n = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_n->execute(['Role Updated', "User role has been updated to $new_role.", 'info']);
        }

        header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "user_success=1");
        exit;
    } catch (PDOException $e) {
        error_log("User management error: " . $e->getMessage());
        header("Location: " . $_SERVER['HTTP_REFERER'] . "error=" . urlencode("An error occurred. Please try again."));
        exit;
    }
}
?>
