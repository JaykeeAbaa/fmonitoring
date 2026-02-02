<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Only admins can import bulk activity data
require_admin();

$redirect_to = isset($_POST['redirect_to']) ? $_POST['redirect_to'] : '../index.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file']['tmp_name'];
    
    if (empty($file)) {
        header("Location: $redirect_to?error=No file uploaded.");
        exit;
    }

    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        
        $sql = "INSERT INTO activities (start_date, end_date, project, project_indicators, activity_name, location, target_sectors, mode, resource_person, partner_institution, status, participants, male, female, district, remarks, movs) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count($data) >= 17) {
                    if (count($data) == 19) {
                        $insert_data = array_slice($data, 1, 17);
                    } else {
                        $insert_data = array_slice($data, 0, 17);
                    }
                    $stmt->execute($insert_data);
                }
            }
            $pdo->commit();
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Import Successful', 'Data has been successfully imported to activities.', 'success']);
            
            header("Location: $redirect_to?import=success");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            header("Location: $redirect_to?error=" . urlencode("Import failed: " . $e->getMessage()));
            exit;
        } finally {
            fclose($handle);
        }
    } else {
        header("Location: $redirect_to?error=Failed to open file.");
        exit;
    }
} else {
    header("Location: $redirect_to");
    exit;
}
?>
