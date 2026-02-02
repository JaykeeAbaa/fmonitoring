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
        
        $sql = "INSERT INTO epmd_participants (school, type, school_address, school_email_address, practicum_coordinator, pc_email_address, pc_contact_number, mode, no_of_hours, office_assignment, onboarding_date, estimated_completion, completion_date, name_of_intern, email_address, course, sex_gender, age, civil_status, indigenous, pwd, solo_parent, completed) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);

        $pdo->beginTransaction();
        try {
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count($data) >= 23) {
                    // Handle header row - skip if first row matches expected headers
                    if (isset($header) && strtolower($data[0]) == strtolower($header[0])) {
                        continue;
                    }
                    // Map CSV columns to database columns (23 columns expected)
                    $insert_data = [
                        $data[0] ?? '', // school
                        $data[1] ?? '', // type
                        $data[2] ?? '', // school_address
                        $data[3] ?? '', // school_email_address
                        $data[4] ?? '', // practicum_coordinator
                        $data[5] ?? '', // pc_email_address
                        $data[6] ?? '', // pc_contact_number
                        $data[7] ?? '', // mode
                        !empty($data[8]) ? (int)$data[8] : null, // no_of_hours
                        $data[9] ?? '', // office_assignment
                        !empty($data[10]) ? $data[10] : null, // onboarding_date
                        !empty($data[11]) ? $data[11] : null, // estimated_completion
                        !empty($data[12]) ? $data[12] : null, // completion_date
                        $data[13] ?? '', // name_of_intern
                        $data[14] ?? '', // email_address
                        $data[15] ?? '', // course
                        $data[16] ?? '', // sex_gender
                        !empty($data[17]) ? (int)$data[17] : null, // age
                        $data[18] ?? '', // civil_status
                        !empty($data[19]) && strtolower($data[19]) != 'no' && $data[19] != '0' ? 1 : 0, // indigenous
                        !empty($data[20]) && strtolower($data[20]) != 'no' && $data[20] != '0' ? 1 : 0, // pwd
                        !empty($data[21]) && strtolower($data[21]) != 'no' && $data[21] != '0' ? 1 : 0, // solo_parent
                        !empty($data[22]) && strtolower($data[22]) != 'no' && $data[22] != '0' ? 1 : 0, // completed
                    ];
                    $stmt->execute($insert_data);
                }
            }
            $pdo->commit();
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Import Successful', 'Data has been successfully imported to EPMD participants.', 'success']);
            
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
