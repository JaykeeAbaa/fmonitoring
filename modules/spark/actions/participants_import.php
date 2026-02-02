<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Only admins can import bulk participant data
require_admin();

$redirect_to = isset($_POST['redirect_to']) ? $_POST['redirect_to'] : '../participants.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file']['tmp_name'];
    
    if (empty($file)) {
        header("Location: $redirect_to?error=No file uploaded.");
        exit;
    }

    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        
        $sql = "INSERT INTO participants (course_attended, last_name, first_name, age, middle_initial, sex, gender, civil_status, mobile_number, email_address, complete_address, province, educational_attainment, employment_status, sectors, belonging_group) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count($data) >= 16) {
                    if (count($data) == 18) {
                        $insert_data = array_slice($data, 1, 16);
                    } else {
                        $insert_data = array_slice($data, 0, 16);
                    }
                    $stmt->execute($insert_data);
                }
            }
            $pdo->commit();
            
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Import Successful', 'Data has been successfully imported to participants.', 'success']);
            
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
