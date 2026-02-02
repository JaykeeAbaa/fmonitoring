<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Only admins can import bulk participant data
require_admin();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file']['tmp_name'];
    
    if (empty($file)) {
        header("Location: ../participants.php?error=No file uploaded.");
        exit;
    }

    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        
        $sql = "INSERT INTO competency_participants (email_address, last_name, first_name, middle_name, extension_name, sex, birthdate, age, permanent_address, mobile_number, baccalaureate_degree, employment_status, diagnostic_exam_taken, examination_date, examination_venue) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                // Expecting exactly 15 columns as per requirement
                // email_address, last_name, first_name, middle_name, extension_name, sex, birthdate, age, permanent_address, mobile_number, baccalaureate_degree, employment_status, diagnostic_exam_taken, examination_date, examination_venue
                if (count($data) >= 15) {
                    $insert_data = array_slice($data, 0, 15);
                    $stmt->execute($insert_data);
                }
            }
            $pdo->commit();
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Import Successful', 'Data has been successfully imported to Competency participants.', 'success']);
            
            header("Location: ../participants.php?import=success");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            header("Location: ../participants.php?error=" . urlencode("Import failed: " . $e->getMessage()));
            exit;
        } finally {
            fclose($handle);
        }
    } else {
        header("Location: ../participants.php?error=Failed to open file.");
        exit;
    }
} else {
    header("Location: ../participants.php");
    exit;
}
?>
