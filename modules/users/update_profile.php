<?php
require '../../includes/auth.php';
require '../../config/config.php';
require_once '../../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Validate CSRF token
    try {
        requireCSRFToken();
    } catch (Exception $e) {
        header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "error=" . urlencode($e->getMessage()));
        exit;
    }
    
    $user_id = $_SESSION['user_id'];
    $full_name = $_POST['full_name'] ?? '';
    $email = $_POST['email'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    try {
        $pdo->beginTransaction();

        // Update Full Name and Email
        if (!empty($full_name) && !empty($email)) {
            $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
            $stmt->execute([$full_name, $email, $user_id]);
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
        }

        // Update Password if provided
        if (!empty($new_password)) {
            if ($new_password === $confirm_password) {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed, $user_id]);
            } else {
                throw new Exception("Passwords do not match.");
            }
        }

        // Handle Profile Picture Upload
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../../uploads/profiles/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $fileTmpPath = $_FILES['profile_pic']['tmp_name'];
            $fileName = $_FILES['profile_pic']['name'];
            $fileSize = $_FILES['profile_pic']['size'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            // Validate file size (2MB = 2097152 bytes)
            $maxFileSize = 2 * 1024 * 1024; // 2MB
            if ($fileSize > $maxFileSize) {
                throw new Exception("File size exceeds 2MB limit.");
            }

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($fileExtension, $allowedExtensions)) {
                throw new Exception("Invalid file type. Only JPG, PNG, and WebP are allowed.");
            }

            // Validate image file
            $imageInfo = @getimagesize($fileTmpPath);
            if ($imageInfo === false) {
                throw new Exception("Invalid image file.");
            }

            // Get old profile picture path before updating
            $stmt_old = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
            $stmt_old->execute([$user_id]);
            $oldProfile = $stmt_old->fetchColumn();
            
            // Generate new filename
            $newFileName = 'profile_' . $user_id . '_' . time() . '.' . $fileExtension;
            $destPath = $uploadDir . $newFileName;

            // Web-accessible path (relative to web root)
            $webPath = 'uploads/profiles/' . $newFileName;

            // Move uploaded file
                if (move_uploaded_file($fileTmpPath, $destPath)) {
                // Update database with web-accessible path
                    $stmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                $stmt->execute([$webPath, $user_id]);
                
                // Delete old profile picture if it exists and is not default
                if (!empty($oldProfile) && $oldProfile !== 'default_avatar.png' && strpos($oldProfile, 'uploads/profiles/') !== false) {
                    $oldFilePath = '../../' . $oldProfile;
                    if (file_exists($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                
                // Update session
                $_SESSION['profile_picture'] = $webPath;
            } else {
                throw new Exception("Failed to upload profile picture. Please try again.");
            }
        }

        $pdo->commit();
        
        // Add success notification
        $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
        $stmt_notif->execute(['Profile Updated', "Your account settings have been successfully updated.", 'success']);

        header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "profile=success");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Profile update error: " . $e->getMessage());
        $errorMsg = defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : "An error occurred. Please try again.";
        header("Location: " . $_SERVER['HTTP_REFERER'] . (strpos($_SERVER['HTTP_REFERER'], '?') !== false ? '&' : '?') . "error=" . urlencode($errorMsg));
        exit;
    }
}
?>
