<?php
session_start();

// If not logged in, redirect to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Get user info for global use
try {
    require_once dirname(__DIR__) . '/config/config.php';
    $stmt = $pdo->prepare("SELECT full_name, email, role, profile_picture FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    $current_user_name = $user_data['full_name'] ?? 'User';
    $current_user_email = $user_data['email'] ?? '';
    $current_user_role = $user_data['role'] ?? 'user';
    // Handle profile picture path
    if (!empty($user_data['profile_picture']) && $user_data['profile_picture'] !== 'default_avatar.png') {
        $profilePath = $user_data['profile_picture'];
        // If it's a full URL (http/https), use it as is
        if (strpos($profilePath, 'http') === 0 || strpos($profilePath, '//') === 0) {
            $current_user_avatar = $profilePath;
        } 
        // If it starts with uploads/, prepend ../../ to make it accessible from modules
        elseif (strpos($profilePath, 'uploads/') === 0) {
            $current_user_avatar = '../../' . $profilePath;
        }
        // If it already has ../, use it as is
        elseif (strpos($profilePath, '../') === 0) {
            $current_user_avatar = $profilePath;
        }
        // Otherwise, assume it's relative to web root and prepend ../
        else {
            $current_user_avatar = '../../' . ltrim($profilePath, '/');
        }
    } else {
        $current_user_avatar = 'https://ui-avatars.com/api/?name=' . urlencode($current_user_name) . '&background=random&color=fff';
    }
} catch (PDOException $e) {
    // Log error but don't expose to user
    error_log("Auth error: " . $e->getMessage());
    // Fallback if DB info can't be fetched
    $current_user_name = $_SESSION['full_name'] ?? 'User';
    $current_user_email = $_SESSION['email'] ?? '';
    $current_user_role = $_SESSION['role'] ?? 'user';
    $current_user_avatar = 'https://ui-avatars.com/api/?name=' . urlencode($current_user_name) . '&background=random&color=fff';
}

/**
 * Convenience helpers for role-based access control.
 */
function is_admin(): bool
{
    return isset($GLOBALS['current_user_role']) && $GLOBALS['current_user_role'] === 'admin';
}

/**
 * Require the current user to be an admin for destructive actions.
 * Allows read-only actions (view, export, filter) for regular users.
 */
function require_admin(): void
{
    if (!is_admin()) {
        // If coming from an AJAX request, return a 403 JSON error; otherwise show a simple message.
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Unauthorized action. Admin access required.']);
        } else {
            http_response_code(403);
            echo 'Unauthorized action. Admin access required.';
        }
        exit;
    }
}
?>
