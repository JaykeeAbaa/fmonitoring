<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Only admins can import bulk participant data
require_admin();

$target_table = isset($_POST['target_table']) ? $_POST['target_table'] : 'tech4ed_participants';
$redirect_to = isset($_POST['redirect_to']) ? $_POST['redirect_to'] : '../participants.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file']['tmp_name'];
    
    if (empty($file)) {
        header("Location: $redirect_to?error=No file uploaded.");
        exit;
    }

    if (($handle = fopen($file, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        
        $sql = "INSERT INTO $target_table (last_name, first_name, middle_name, age, sex_gender, mobile_number, email_address, region, congressional_district, city_municipality, category, agency_org, position_designation) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count($data) >= 13) {
                    if (count($data) == 15) {
                        $insert_data = array_slice($data, 1, 13);
                    } else {
                        $insert_data = array_slice($data, 0, 13);
                    }
                    $stmt->execute($insert_data);
                }
            }
            $pdo->commit();
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Import Successful', "Data has been successfully imported to $target_table.", 'success']);
            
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
