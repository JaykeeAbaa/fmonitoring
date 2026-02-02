<?php
require '../../includes/auth.php';
require '../../config/config.php';

// Handle AJAX: Notifications
if (isset($_GET['get_notifications'])) {
    header('Content-Type: application/json');
    try {
        $stmt = $pdo->query("SELECT * FROM notifications ORDER BY created_at DESC LIMIT 10");
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

if (isset($_POST['mark_as_read'])) {
    header('Content-Type: application/json');
    try {
        if ($_POST['mark_as_read'] === 'all') {
            $pdo->query("UPDATE notifications SET is_read = 1");
        } else {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
            $stmt->execute([$_POST['id']]);
        }
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Count unread notifications
$unread_count = $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0")->fetchColumn();

// Fetch users for credentials modal
$stmt_users = $pdo->query("SELECT id, full_name, email, role, profile_picture FROM users ORDER BY role ASC, full_name ASC");
$all_users = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

// Handle AJAX: Get Files
if (isset($_GET['get_files'])) {
    header('Content-Type: application/json');
    try {
        if (isset($_GET['procurement_ids'])) {
            $ids = explode(',', $_GET['procurement_ids']);
            $placeholders = str_repeat('?,', count($ids) - 1) . '?';
            $sql = "SELECT f.*, p.activity_name 
                    FROM procurement_activity_files f 
                    JOIN procurement_activities p ON f.procurement_id = p.procurement_id 
                    WHERE p.procurement_id IN ($placeholders) 
                    ORDER BY p.activity_name ASC, f.uploaded_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($ids);
            $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $grouped = [];
            foreach ($files as $file) {
                $grouped[$file['procurement_id']]['activity_name'] = $file['activity_name'];
                $grouped[$file['procurement_id']]['files'][] = $file;
            }
            echo json_encode($grouped);
        } else if (isset($_GET['procurement_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM procurement_activity_files WHERE procurement_id = ? ORDER BY uploaded_at DESC");
            $stmt->execute([$_GET['procurement_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Handle AJAX: Get Supplier Data
if (isset($_GET['get_supplier'])) {
    header('Content-Type: application/json');
    try {
        $id = $_GET['get_supplier'];
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE supplier_id = ?");
        $stmt->execute([$id]);
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$supplier) {
            echo json_encode(['success' => false, 'error' => 'Supplier not found']);
        } else {
            echo json_encode(['success' => true, 'supplier' => $supplier]);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle AJAX: Get All Suppliers for Dropdown
if (isset($_GET['get_all_suppliers'])) {
    header('Content-Type: application/json');
    try {
        $stmt = $pdo->query("SELECT supplier_id, company_name FROM suppliers WHERE status = 'Active' ORDER BY company_name ASC");
        $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'suppliers' => $suppliers]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle AJAX: Get Supplier Files
if (isset($_GET['get_supplier_files'])) {
    header('Content-Type: application/json');
    try {
        if (isset($_GET['supplier_ids'])) {
            $ids = explode(',', $_GET['supplier_ids']);
            $placeholders = str_repeat('?,', count($ids) - 1) . '?';
            $sql = "SELECT f.*, s.company_name 
                    FROM supplier_documents f 
                    JOIN suppliers s ON f.supplier_id = s.supplier_id 
                    WHERE f.supplier_id IN ($placeholders) 
                    ORDER BY s.company_name ASC, f.uploaded_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($ids);
            $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $grouped = [];
            foreach ($files as $file) {
                $grouped[$file['supplier_id']]['company_name'] = $file['company_name'];
                $grouped[$file['supplier_id']]['files'][] = $file;
            }
            echo json_encode($grouped);
        } else if (isset($_GET['supplier_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM supplier_documents WHERE supplier_id = ? ORDER BY uploaded_at DESC");
            $stmt->execute([$_GET['supplier_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// NEW PROCUREMENT WORKFLOW DEFINITION (13 STEPS)
$workflow_steps = [
    1 => ['name' => 'PPMP–APP Validation', 'phase' => 'Planning', 'files' => [['name' => 'PPMP File', 'required' => false], ['name' => 'APP File', 'required' => false]]],
    2 => ['name' => 'Activity Design', 'phase' => 'Planning', 'files' => [['name' => 'Activity Design Document', 'required' => true]]],
    3 => ['name' => 'Technical Specifications', 'phase' => 'Technical Preparation', 'files' => [['name' => 'Technical Specification / TOR / SOW – Supplier 1', 'required' => false], ['name' => 'Technical Specification / TOR / SOW – Supplier 2', 'required' => false], ['name' => 'Technical Specification / TOR / SOW – Supplier 3', 'required' => false]]],
    4 => ['name' => 'Market Scoping', 'phase' => 'Technical Preparation', 'files' => [['name' => 'Signed Market Scoping Document', 'required' => true]]],
    5 => ['name' => 'Purchase Request Creation', 'phase' => 'Purchase Request (PR)', 'files' => [['name' => 'Signed Purchase Request (PR)', 'required' => true]]],
    6 => ['name' => 'Canvass Forms / Quotations', 'phase' => 'Canvassing & Quotation', 'files' => [['name' => 'Canvass / Quotation – Supplier 1', 'required' => false], ['name' => 'Canvass / Quotation – Supplier 2', 'required' => false], ['name' => 'Canvass / Quotation – Supplier 3', 'required' => false]]],
    7 => ['name' => 'Abstract of Quotations', 'phase' => 'Canvassing & Quotation', 'files' => [['name' => 'Signed Abstract of Quotations', 'required' => true], ['name' => 'Supporting Supplier Quotations', 'required' => false]]],
    8 => ['name' => 'Job Order / Purchase Order', 'phase' => 'Award Documents', 'files' => [['name' => 'Signed Job Order (JO) / Purchase Order (PO)', 'required' => true]]],
    9 => ['name' => 'Inspection & Acceptance', 'phase' => 'Delivery & Inspection', 'files' => [['name' => 'Signed Inspection & Acceptance Report (IAR)', 'required' => false], ['name' => 'Inspection Photos', 'required' => false]]],
    10 => ['name' => 'Delivery & Billing', 'phase' => 'Delivery & Inspection', 'files' => [['name' => 'Delivery Receipt', 'required' => false], ['name' => 'Billing Statement / Charged Invoice', 'required' => false]]],
    11 => ['name' => 'Disbursement Voucher', 'phase' => 'Payment Documents', 'files' => [['name' => 'Signed Disbursement Voucher (DV)', 'required' => true]]],
    12 => ['name' => 'Official Receipt', 'phase' => 'Payment Documents', 'files' => [['name' => 'Official Receipt (OR)', 'required' => true]]],
    13 => ['name' => 'Post-Activity Report', 'phase' => 'Post-Activity Documentation', 'files' => [['name' => 'Post-Activity Report', 'required' => true], ['name' => 'Supporting photos', 'required' => false]]]
];

// Handle AJAX: Get Procurement Details for Journey
if (isset($_GET['get_procurement_details'])) {
    header('Content-Type: application/json');
    try {
        $id = $_GET['get_procurement_details'];
        $stmt = $pdo->prepare("SELECT * FROM procurement_activities WHERE procurement_id = ?");
        $stmt->execute([$id]);
        $proc = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$proc) {
            echo json_encode(['error' => 'Procurement not found']);
            exit;
        }

        $stmt_files = $pdo->prepare("SELECT * FROM procurement_activity_files WHERE procurement_id = ? ORDER BY step_number ASC, uploaded_at DESC");
        $stmt_files->execute([$id]);
        $files = $stmt_files->fetchAll(PDO::FETCH_ASSOC);

        $stmt_logs = $pdo->prepare("SELECT * FROM procurement_audit_logs WHERE procurement_id = ? ORDER BY created_at DESC");
        $stmt_logs->execute([$id]);
        $logs = $stmt_logs->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'procurement' => $proc,
            'files' => $files,
            'logs' => $logs,
            'workflow' => $workflow_steps
        ]);
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only admins can create, update, delete, upload or import procurement records
    require_admin();
    // Add Procurement Activity
    if (isset($_POST['add_procurement'])) {
        try {
            // Validate fiscal year matches budget project fiscal year
            $fiscal_year = $_POST['fiscal_year'] ?? date('Y');
            $app_reference = $_POST['app_reference'] ?? '';
            
            if (!empty($app_reference)) {
                // Check if budget project exists and verify fiscal year match
                $check_stmt = $pdo->prepare("SELECT fiscal_year FROM budget_projects WHERE app_reference = ?");
                $check_stmt->execute([$app_reference]);
                $budget_project = $check_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($budget_project) {
                    if ($budget_project['fiscal_year'] != $fiscal_year) {
                        $_SESSION['notification'] = ['type' => 'error', 'message' => "Fiscal year mismatch: Procurement fiscal year ($fiscal_year) does not match the budget project's fiscal year ({$budget_project['fiscal_year']})."];
                        header("Location: " . $_SERVER['PHP_SELF']);
                        exit;
                    }
                }
            }
            
            // Auto-generate PR number if blank
            $pr_number = $_POST['pr_number'];
            if(empty($pr_number)) {
                $pr_number = "Waiting for numbered PR";
            }

            $current_step = 1;
            $phase = $workflow_steps[1]['phase'];

            $stmt = $pdo->prepare("INSERT INTO procurement_activities (
                pr_number, pr_date, fiscal_year, ppmp_reference, app_reference, pap_title, activity_name,
                procurement_category, procurement_mode, abc, status, current_step, phase, start_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->execute([
                $pr_number,
                $_POST['pr_date'] ?? date('Y-m-d'),
                $fiscal_year,
                $_POST['ppmp_reference'] ?? '',
                $app_reference,
                $_POST['pap_title'] ?? '',
                $_POST['activity_name'],
                $_POST['procurement_category'],
                $_POST['procurement_mode'],
                $_POST['abc'],
                'Planned',
                $current_step,
                $phase,
                date('Y-m-d')
            ]);
            
            $new_id = $pdo->lastInsertId();
            
            // Log the creation
            $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
            $stmt_log->execute([$new_id, 'Procurement Request Created', 1, "Initial planning phase started."]);

            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['PR Created', "New Purchase Request $pr_number added to the system.", 'success']);
            
            header("Location: index.php?add=success");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to add procurement: " . $e->getMessage();
        }
    }

    // AJAX: Update Procurement Step (Move to NEXT step)
    if (isset($_POST['advance_procurement_step'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $current = (int)$_POST['current_step'] ?: 1;
            
            // Phase mapping
            $workflow_steps = [
                1 => ['phase' => 'Planning', 'name' => 'PPMP–APP Validation'],
                2 => ['phase' => 'Planning', 'name' => 'Activity Design'],
                3 => ['phase' => 'Technical Preparation', 'name' => 'Technical Specifications'],
                4 => ['phase' => 'Technical Preparation', 'name' => 'Market Scoping'],
                5 => ['phase' => 'Purchase Request (PR)', 'name' => 'PR Creation'],
                6 => ['phase' => 'Canvassing & Quotation', 'name' => 'Canvass Forms / Quotations'],
                7 => ['phase' => 'Canvassing & Quotation', 'name' => 'Abstract of Quotations'],
                8 => ['phase' => 'Award Documents', 'name' => 'JO / PO'],
                9 => ['phase' => 'Delivery & Inspection', 'name' => 'Inspection & Acceptance'],
                10 => ['phase' => 'Delivery & Inspection', 'name' => 'Delivery & Billing'],
                11 => ['phase' => 'Payment Documents', 'name' => 'Disbursement Voucher'],
                12 => ['phase' => 'Payment Documents', 'name' => 'Official Receipt'],
                13 => ['phase' => 'Post-Activity Documentation', 'name' => 'Post-Activity Report']
            ];

            // If current step is 13, mark as completed
            if ($current == 13) {
                $phase = 'Completed';
                $status = 'Completed';
                $new_step = 14; // Set to 14 so step 13 shows as completed (13 < 14)
            } else {
                $next = $current + 1;
                $phase = $workflow_steps[$next]['phase'] ?? 'Completed';
                $status = ($next > 13) ? 'Completed' : $workflow_steps[$next]['name'];
                $new_step = min($next, 13);
            }

            $stmt = $pdo->prepare("UPDATE procurement_activities SET current_step = ?, phase = ?, status = ? WHERE procurement_id = ?");
            $stmt->execute([$new_step, $phase, $status, $id]);
            
            /* 
            // Log the step advancement
            $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
            $stmt_log->execute([$id, 'Advanced Step', $next, "Moved to " . ($workflow_steps[$next]['name'] ?? 'Completed')]);
            */

            echo json_encode(['success' => true, 'new_step' => $new_step, 'phase' => $phase, 'status' => $status]);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // AJAX: Update Technical Specs JSON
    if (isset($_POST['update_tech_specs_json'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $json = $_POST['tech_specs_json'];
            
            $stmt = $pdo->prepare("UPDATE procurement_activities SET tech_specs_json = ?, technical_specs_done = 1 WHERE procurement_id = ?");
            $stmt->execute([$json, $id]);
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // AJAX: Update Procurement Field (Generic)
    if (isset($_POST['update_procurement_field'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $field = $_POST['field'];
            $value = $_POST['value'];
            $step = $_POST['step_number'] ?? 0;
            
            // Whitelist fields
            $allowed = ['pr_number', 'supplier_name', 'abstract_number', 'jo_po_number'];
            if (!in_array($field, $allowed)) throw new Exception("Invalid field");

            $stmt = $pdo->prepare("UPDATE procurement_activities SET $field = ? WHERE procurement_id = ?");
            $stmt->execute([$value, $id]);
            
            // Log it
            $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
            $fieldName = str_replace('_', ' ', ucwords($field, '_'));
            $stmt_log->execute([$id, "$fieldName Updated", $step, "Updated to: $value"]);
            
            // Get activity name for notification
            $stmt_name = $pdo->prepare("SELECT activity_name FROM procurement_activities WHERE procurement_id = ?");
            $stmt_name->execute([$id]);
            $activity_name = $stmt_name->fetchColumn() ?? 'Procurement Activity';
            
            // Create notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['PR Updated', "Field '$fieldName' updated for '$activity_name'.", 'info']);
            
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // AJAX: Update PPMP/APP Alignment Confirmation
    if (isset($_POST['update_alignment_confirmation'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $confirmed = isset($_POST['confirmed']) && $_POST['confirmed'] === '1' ? 1 : 0;
            
            // Update the confirmation field (create column if it doesn't exist)
            try {
                $stmt = $pdo->prepare("UPDATE procurement_activities SET ppmp_app_alignment_confirmed = ? WHERE procurement_id = ?");
                $stmt->execute([$confirmed, $id]);
            } catch (PDOException $e) {
                // If column doesn't exist, create it dynamically (one-time)
                if (strpos($e->getMessage(), "Unknown column") !== false) {
                    $pdo->exec("ALTER TABLE procurement_activities ADD COLUMN ppmp_app_alignment_confirmed TINYINT(1) DEFAULT 0");
                    $stmt = $pdo->prepare("UPDATE procurement_activities SET ppmp_app_alignment_confirmed = ? WHERE procurement_id = ?");
                    $stmt->execute([$confirmed, $id]);
                } else {
                    throw $e;
                }
            }
            
            // Log the update
            $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
            $stmt_log->execute([$id, 'Alignment Confirmation', 1, $confirmed ? 'Confirmed alignment with PPMP/APP' : 'Alignment confirmation removed']);
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // AJAX: Update Winning Supplier (Legacy - but keeping for compatibility)
    if (isset($_POST['update_winning_supplier'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $supplier = $_POST['supplier_name'];
            
            $stmt = $pdo->prepare("UPDATE procurement_activities SET supplier_name = ? WHERE procurement_id = ?");
            $stmt->execute([$supplier, $id]);
            
            // Log the update
            $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
            $stmt_log->execute([$id, 'Winning Supplier Set', 7, "Selected Supplier: $supplier"]);
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // AJAX: Update Market Scoping JSON
    if (isset($_POST['update_market_scoping_json'])) {
        header('Content-Type: application/json');
        try {
            $id = $_POST['procurement_id'];
            $json = $_POST['market_scoping_json'];
            
            $stmt = $pdo->prepare("UPDATE procurement_activities SET market_scoping_json = ?, market_scoping_done = 1 WHERE procurement_id = ?");
            $stmt->execute([$json, $id]);
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // Edit Procurement Activity
    if (isset($_POST['edit_procurement'])) {
        try {
            // Validate fiscal year matches budget project fiscal year
            $fiscal_year = $_POST['fiscal_year'];
            $app_reference = $_POST['app_reference'] ?? '';
            
            if (!empty($app_reference)) {
                // Check if budget project exists and verify fiscal year match
                $check_stmt = $pdo->prepare("SELECT fiscal_year FROM budget_projects WHERE app_reference = ?");
                $check_stmt->execute([$app_reference]);
                $budget_project = $check_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($budget_project) {
                    if ($budget_project['fiscal_year'] != $fiscal_year) {
                        $_SESSION['notification'] = ['type' => 'error', 'message' => "Fiscal year mismatch: Procurement fiscal year ($fiscal_year) does not match the budget project's fiscal year ({$budget_project['fiscal_year']})."];
                        header("Location: " . $_SERVER['PHP_SELF']);
                        exit;
                    }
                }
            }
            
            $stmt = $pdo->prepare("UPDATE procurement_activities SET
                fiscal_year=?, pap_title=?, activity_name=?,
                procurement_category=?, procurement_mode=?, abc=?,
                app_reference=?
                WHERE procurement_id=?");
            
            $stmt->execute([
                $fiscal_year,
                $_POST['pap_title'] ?? '',
                $_POST['activity_name'],
                $_POST['procurement_category'],
                $_POST['procurement_mode'],
                $_POST['abc'],
                $app_reference,
                $_POST['procurement_id']
            ]);
            
            // Get activity name for notification
            $stmt_name = $pdo->prepare("SELECT activity_name FROM procurement_activities WHERE procurement_id = ?");
            $stmt_name->execute([$_POST['procurement_id']]);
            $activity_name = $stmt_name->fetchColumn() ?? 'Procurement Activity';
            
            // Create notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['PR Updated', "Procurement activity '$activity_name' has been updated successfully.", 'success']);
            
            $_SESSION['notification'] = ['type' => 'success', 'message' => 'Procurement activity updated successfully.'];
        } catch (PDOException $e) {
            $_SESSION['notification'] = ['type' => 'error', 'message' => 'Error updating activity: ' . $e->getMessage()];
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Delete Procurement Activity
    if (isset($_POST['delete_procurement'])) {
        header('Content-Type: application/json');
        try {
            $ids = explode(',', $_POST['procurement_ids']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            
            // 1. Delete associated files from disk
            $stmt_files = $pdo->prepare("SELECT filepath FROM procurement_activity_files WHERE procurement_id IN ($placeholders)");
            $stmt_files->execute($ids);
            $files = $stmt_files->fetchAll(PDO::FETCH_COLUMN);
            foreach ($files as $file) {
                if (file_exists($file)) @unlink($file);
            }
            
            // Get activity names for notification before deletion
            $stmt_names = $pdo->prepare("SELECT activity_name FROM procurement_activities WHERE procurement_id IN ($placeholders)");
            $stmt_names->execute($ids);
            $activity_names = $stmt_names->fetchAll(PDO::FETCH_COLUMN);
            
            // 2. Delete database records
            $pdo->prepare("DELETE FROM procurement_activity_files WHERE procurement_id IN ($placeholders)")->execute($ids);
            $pdo->prepare("DELETE FROM procurement_audit_logs WHERE procurement_id IN ($placeholders)")->execute($ids);
            $pdo->prepare("DELETE FROM procurement_activities WHERE procurement_id IN ($placeholders)")->execute($ids);
            
            // Create notification
            $count = count($ids);
            if ($count === 1) {
                $activity_name = $activity_names[0] ?? 'Procurement Activity';
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
                $stmt_notif->execute(['PR Deleted', "Procurement activity '$activity_name' has been deleted.", 'warning']);
            } else {
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
                $stmt_notif->execute(['PRs Deleted', "$count procurement activities have been deleted.", 'warning']);
            }
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }


    // Delete File
    if (isset($_POST['delete_file_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT filepath FROM procurement_activity_files WHERE id = ?");
            $stmt->execute([$_POST['delete_file_id']]);
            $file_path = $stmt->fetchColumn();

            if ($file_path && file_exists($file_path)) {
                @unlink($file_path);
            }

            $stmt = $pdo->prepare("DELETE FROM procurement_activity_files WHERE id = ?");
            $stmt->execute([$_POST['delete_file_id']]);
            
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            }

            header("Location: index.php?file_delete=success");
            exit;
        } catch (PDOException $e) {
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['error' => $e->getMessage()]);
                exit;
            }
            $error = "Failed to delete file: " . $e->getMessage();
        }
    }

    // Upload Files
    if (isset($_POST['upload_file'])) {
        $procurement_ids = [];
        if (!empty($_POST['upload_procurement_ids'])) {
            $procurement_ids = explode(',', $_POST['upload_procurement_ids']);
        } elseif (!empty($_POST['upload_procurement_id'])) {
            $procurement_ids[] = $_POST['upload_procurement_id'];
        }

        $step_number = $_POST['step_number'] ?? 0;
        $file_category = $_POST['file_category'] ?? 'General';

        $uploadDir = "../../uploads/procurement/activities/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $successCount = 0;
        if (!empty($_FILES['files']['name'][0]) && !empty($procurement_ids)) {
            foreach ($_FILES['files']['name'] as $key => $name) {
                $tmpName = $_FILES['files']['tmp_name'][$key];
                $originalFileName = basename($name);
                $fileType = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
                
                $uniquePrefix = time() . '_' . uniqid(); 
                $masterPath = $uploadDir . $uniquePrefix . '_master_' . $originalFileName;
                
                if (move_uploaded_file($tmpName, $masterPath)) {
                    foreach ($procurement_ids as $proc_id) {
                        $procSpecificName = time() . '_' . uniqid() . '_' . $proc_id . '_' . $originalFileName;
                        $finalPath = $uploadDir . $procSpecificName;
                        
                        if (copy($masterPath, $finalPath)) {
                            try {
                                $stmt = $pdo->prepare("INSERT INTO procurement_activity_files (procurement_id, filename, filepath, file_type, step_number, file_category) VALUES (?, ?, ?, ?, ?, ?)");
                                $stmt->execute([$proc_id, $originalFileName, $finalPath, $fileType, $step_number, $file_category]);
                                $successCount++;

                                // Log the upload
                                $stmt_log = $pdo->prepare("INSERT INTO procurement_audit_logs (procurement_id, action, step_number, details) VALUES (?, ?, ?, ?)");
                                $stmt_log->execute([$proc_id, 'File Uploaded', $step_number, "Uploaded: $originalFileName ($file_category)"]);

                            } catch (PDOException $e) { }
                        }
                    }
                    if (file_exists($masterPath)) unlink($masterPath); 
                }
            }
        }
        
        if ($successCount > 0) {
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Files Uploaded', "$successCount files have been uploaded.", 'success']);

            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $successCount]);
                exit;
            }

            header("Location: index.php?upload=success");
            exit;
        }
    }

    // Budget Utilization: Add Project
    if (isset($_POST['add_budget_project'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("INSERT INTO budget_projects (project_name, estimated_budget, fiscal_year, ppmp_reference, app_reference, description) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['project_name'],
                $_POST['estimated_budget'],
                $_POST['fiscal_year'] ?? date('Y'),
                $_POST['ppmp_reference'] ?? '',
                $_POST['app_reference'] ?? '',
                $_POST['description'] ?? ''
            ]);
            
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Project Added', "New budget project '{$_POST['project_name']}' has been added.", 'success']);
            
            echo json_encode(['success' => true, 'message' => 'Project added successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Budget Utilization: Update Project
    if (isset($_POST['update_budget_project'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("UPDATE budget_projects SET project_name = ?, estimated_budget = ?, fiscal_year = ?, ppmp_reference = ?, app_reference = ?, description = ? WHERE project_id = ?");
            $stmt->execute([
                $_POST['project_name'],
                $_POST['estimated_budget'],
                $_POST['fiscal_year'],
                $_POST['ppmp_reference'] ?? '',
                $_POST['app_reference'] ?? '',
                $_POST['description'] ?? '',
                $_POST['project_id']
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Project updated successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Budget Utilization: Delete Project
    if (isset($_POST['delete_budget_project'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("DELETE FROM budget_projects WHERE project_id = ?");
            $stmt->execute([$_POST['project_id']]);
            
            echo json_encode(['success' => true, 'message' => 'Project deleted successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Supplier Management: Add Supplier
    if (isset($_POST['add_supplier'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("INSERT INTO suppliers (company_name, business_address, contact_person, mobile_number, email_address, tin, philgeps_registered, philgeps_number, business_type, line_of_business, status, remarks, barangay, city_municipality, province, vat_registered, bank_name, bank_account_no, years_in_business) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['company_name'],
                $_POST['business_address'] ?? '',
                $_POST['contact_person'],
                $_POST['mobile_number'],
                $_POST['email_address'] ?? '',
                $_POST['tin'],
                isset($_POST['philgeps_registered']) && $_POST['philgeps_registered'] === 'yes' ? 1 : 0,
                $_POST['philgeps_number'] ?? '',
                $_POST['business_type'] ?? '',
                $_POST['line_of_business'] ?? '',
                $_POST['status'] ?? 'Active',
                $_POST['remarks'] ?? '',
                $_POST['barangay'] ?? '',
                $_POST['city_municipality'] ?? '',
                $_POST['province'] ?? '',
                isset($_POST['vat_registered']) && $_POST['vat_registered'] === 'yes' ? 1 : 0,
                $_POST['bank_name'] ?? '',
                $_POST['bank_account_no'] ?? '',
                $_POST['years_in_business'] ?? null
            ]);
            
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Supplier Added', "New supplier '{$_POST['company_name']}' has been added.", 'success']);
            
            echo json_encode(['success' => true, 'message' => 'Supplier added successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Supplier Management: Update Supplier
    if (isset($_POST['update_supplier'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("UPDATE suppliers SET company_name = ?, business_address = ?, contact_person = ?, mobile_number = ?, email_address = ?, tin = ?, philgeps_registered = ?, philgeps_number = ?, business_type = ?, line_of_business = ?, status = ?, remarks = ?, barangay = ?, city_municipality = ?, province = ?, vat_registered = ?, bank_name = ?, bank_account_no = ?, years_in_business = ?, updated_at = CURRENT_TIMESTAMP WHERE supplier_id = ?");
            $stmt->execute([
                $_POST['company_name'],
                $_POST['business_address'] ?? '',
                $_POST['contact_person'],
                $_POST['mobile_number'],
                $_POST['email_address'] ?? '',
                $_POST['tin'],
                isset($_POST['philgeps_registered']) && $_POST['philgeps_registered'] === 'yes' ? 1 : 0,
                $_POST['philgeps_number'] ?? '',
                $_POST['business_type'] ?? '',
                $_POST['line_of_business'] ?? '',
                $_POST['status'] ?? 'Active',
                $_POST['remarks'] ?? '',
                $_POST['barangay'] ?? '',
                $_POST['city_municipality'] ?? '',
                $_POST['province'] ?? '',
                isset($_POST['vat_registered']) && $_POST['vat_registered'] === 'yes' ? 1 : 0,
                $_POST['bank_name'] ?? '',
                $_POST['bank_account_no'] ?? '',
                $_POST['years_in_business'] ?? null,
                $_POST['supplier_id']
            ]);
            
            echo json_encode(['success' => true, 'message' => 'Supplier updated successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Supplier Management: Delete Supplier
    if (isset($_POST['delete_supplier'])) {
        header('Content-Type: application/json');
        try {
            // Delete associated files from disk
            $stmt_files = $pdo->prepare("SELECT filepath FROM supplier_documents WHERE supplier_id = ?");
            $stmt_files->execute([$_POST['supplier_id']]);
            $files = $stmt_files->fetchAll(PDO::FETCH_COLUMN);
            foreach ($files as $file) {
                if (file_exists($file)) @unlink($file);
            }
            
            // Delete database records
            $pdo->prepare("DELETE FROM supplier_documents WHERE supplier_id = ?")->execute([$_POST['supplier_id']]);
            $stmt = $pdo->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
            $stmt->execute([$_POST['supplier_id']]);
            
            echo json_encode(['success' => true, 'message' => 'Supplier deleted successfully']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Supplier Management: Upload Files
    if (isset($_POST['upload_supplier_files'])) {
        header('Content-Type: application/json');
        $supplier_ids = [];
        if (!empty($_POST['upload_supplier_ids'])) {
            $supplier_ids = explode(',', $_POST['upload_supplier_ids']);
        } elseif (!empty($_POST['upload_supplier_id'])) {
            $supplier_ids[] = $_POST['upload_supplier_id'];
        }

        $document_type = $_POST['document_type'] ?? 'General';

        $uploadDir = "../../uploads/procurement/suppliers/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $successCount = 0;
        $errors = [];
        
        if (!empty($_FILES['files']['name'][0]) && !empty($supplier_ids)) {
            foreach ($_FILES['files']['name'] as $key => $name) {
                $tmpName = $_FILES['files']['tmp_name'][$key];
                $originalFileName = basename($name);
                $fileType = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
                
                // Validate file type
                $allowedTypes = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx'];
                if (!in_array($fileType, $allowedTypes)) {
                    $errors[] = "$originalFileName: Invalid file type";
                    continue;
                }
                
                // Validate file size (10MB max)
                if ($_FILES['files']['size'][$key] > 10 * 1024 * 1024) {
                    $errors[] = "$originalFileName: File too large (max 10MB)";
                    continue;
                }
                
                $uniquePrefix = time() . '_' . uniqid(); 
                $masterPath = $uploadDir . $uniquePrefix . '_master_' . $originalFileName;
                
                if (move_uploaded_file($tmpName, $masterPath)) {
                    foreach ($supplier_ids as $supplier_id) {
                        $supplierSpecificName = time() . '_' . uniqid() . '_' . $supplier_id . '_' . $originalFileName;
                        $finalPath = $uploadDir . $supplierSpecificName;
                        
                        if (copy($masterPath, $finalPath)) {
                            try {
                                $stmt = $pdo->prepare("INSERT INTO supplier_documents (supplier_id, filename, filepath, file_type, document_type) VALUES (?, ?, ?, ?, ?)");
                                $stmt->execute([$supplier_id, $originalFileName, $finalPath, $fileType, $document_type]);
                                $successCount++;
                            } catch (PDOException $e) {
                                $errors[] = "$originalFileName: " . $e->getMessage();
                            }
                        }
                    }
                    if (file_exists($masterPath)) unlink($masterPath); 
                }
            }
        }
        
        if ($successCount > 0) {
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Files Uploaded', "$successCount file(s) uploaded for supplier(s).", 'success']);
            
            echo json_encode(['success' => true, 'count' => $successCount, 'errors' => $errors]);
        } else {
            echo json_encode(['success' => false, 'error' => 'No files uploaded', 'errors' => $errors]);
        }
        exit;
    }

    // Supplier Management: Delete File
    if (isset($_POST['delete_supplier_file'])) {
        header('Content-Type: application/json');
        try {
            $stmt = $pdo->prepare("SELECT filepath FROM supplier_documents WHERE id = ?");
            $stmt->execute([$_POST['file_id']]);
            $file_path = $stmt->fetchColumn();

            if ($file_path && file_exists($file_path)) {
                @unlink($file_path);
            }

            $stmt = $pdo->prepare("DELETE FROM supplier_documents WHERE id = ?");
            $stmt->execute([$_POST['file_id']]);
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}

// Get current tab (needed before budget query)
$current_tab = $_GET['tab'] ?? 'tracker';

// Fetch Budget Projects with Obligated Amounts
// Link by APP reference only so project selection in tracker updates utilization
if ($current_tab === 'budget') {
    try {
        $budget_projects_query = "
            SELECT 
                bp.project_id,
                bp.project_name,
                bp.estimated_budget,
                bp.fiscal_year,
                bp.ppmp_reference,
                bp.app_reference,
                bp.description,
                COALESCE(SUM(CASE 
                    WHEN pa.status = 'Completed' OR pa.current_step >= 13 
                    THEN pa.abc 
                    ELSE 0 
                END), 0) as obligated
            FROM budget_projects bp
            LEFT JOIN procurement_activities pa ON bp.app_reference = pa.app_reference
            GROUP BY bp.project_id, bp.project_name, bp.estimated_budget, bp.fiscal_year, bp.ppmp_reference, bp.app_reference, bp.description
            ORDER BY bp.fiscal_year DESC, bp.project_name ASC
        ";
        $budget_projects_stmt = $pdo->query($budget_projects_query);
        $budget_projects = $budget_projects_stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $budget_projects = [];
        $budget_error = $e->getMessage();
    }
}

// Initialize supplier variables
$suppliers = [];
$total_suppliers = 0;
$total_supplier_pages = 0;
$supplier_limit = 10;
$supplier_page = 1;
$supplier_offset = 0;

// Fetch Suppliers with Filters and Search
if ($current_tab === 'suppliers') {
    // Supplier filters
    $supplier_search = isset($_GET['supplier_search']) ? $_GET['supplier_search'] : '';
    $filter_philgeps = isset($_GET['filter_philgeps']) ? $_GET['filter_philgeps'] : '';
    $filter_business_type = isset($_GET['filter_business_type']) ? $_GET['filter_business_type'] : '';
    $filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';
    $filter_location = isset($_GET['filter_location']) ? $_GET['filter_location'] : '';
    
    $supplier_where = [];
    $supplier_params = [];
    
    if (!empty($supplier_search)) {
        $supplier_where[] = "(company_name LIKE ? OR tin LIKE ? OR philgeps_number LIKE ? OR contact_person LIKE ? OR email_address LIKE ?)";
        $supplier_params = array_merge($supplier_params, ["%$supplier_search%", "%$supplier_search%", "%$supplier_search%", "%$supplier_search%", "%$supplier_search%"]);
    }
    
    if ($filter_philgeps !== '') {
        if ($filter_philgeps === 'yes') {
            // Match registered suppliers (value = 1, or truthy values)
            $supplier_where[] = "COALESCE(CAST(philgeps_registered AS UNSIGNED), 0) = 1";
        } else {
            // Match not registered suppliers (value = 0, NULL, or falsy values)
            $supplier_where[] = "(COALESCE(CAST(philgeps_registered AS UNSIGNED), 0) = 0)";
        }
    }
    
    if (!empty($filter_business_type)) {
        $supplier_where[] = "business_type = ?";
        $supplier_params[] = $filter_business_type;
    }
    
    if (!empty($filter_status)) {
        $supplier_where[] = "status = ?";
        $supplier_params[] = $filter_status;
    }
    
    if (!empty($filter_location)) {
        $supplier_where[] = "(city_municipality LIKE ? OR province LIKE ?)";
        $supplier_params[] = "%$filter_location%";
        $supplier_params[] = "%$filter_location%";
    }
    
    $supplier_where_clause = "";
    if (!empty($supplier_where)) {
        $supplier_where_clause = " WHERE " . implode(" AND ", $supplier_where);
    }
    
    try {
        // Get total count
        $supplier_count_query = "SELECT COUNT(*) FROM suppliers" . $supplier_where_clause;
        $supplier_count_stmt = $pdo->prepare($supplier_count_query);
        if (!empty($supplier_params)) {
            $supplier_count_stmt->execute($supplier_params);
        } else {
            $supplier_count_stmt->execute();
        }
        $total_suppliers = $supplier_count_stmt->fetchColumn();
        
        // Get suppliers with pagination
        $supplier_limit = isset($_GET['supplier_limit']) ? (int)$_GET['supplier_limit'] : 10;
        $supplier_page = isset($_GET['supplier_page']) ? (int)$_GET['supplier_page'] : 1;
        $supplier_offset = ($supplier_page - 1) * $supplier_limit;
        
        // Build query - LIMIT/OFFSET are safe integers, so we can include them directly
        // Use COALESCE to handle NULL updated_at values
        $suppliers_query = "SELECT * FROM suppliers" . $supplier_where_clause . " ORDER BY COALESCE(updated_at, created_at) DESC LIMIT " . (int)$supplier_limit . " OFFSET " . (int)$supplier_offset;
        $suppliers_stmt = $pdo->prepare($suppliers_query);
        
        // Execute with WHERE parameters if any
        if (!empty($supplier_params)) {
            $suppliers_stmt->execute($supplier_params);
        } else {
            $suppliers_stmt->execute();
        }
        
        $suppliers = $suppliers_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $total_supplier_pages = ceil($total_suppliers / $supplier_limit);
    } catch (PDOException $e) {
        $suppliers = [];
        $total_suppliers = 0;
        $total_supplier_pages = 0;
        $supplier_error = $e->getMessage();
        // Uncomment the line below for debugging
        // error_log("Supplier query error: " . $e->getMessage());
    }
}

// Fetch all suppliers for dropdowns (used in forms)
$all_suppliers = [];
try {
    $all_suppliers_stmt = $pdo->query("SELECT supplier_id, company_name FROM suppliers WHERE status = 'Active' ORDER BY company_name ASC");
    $all_suppliers = $all_suppliers_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $all_suppliers = [];
}

// Pagination settings
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Sorting
$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'start_date';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'DESC';

// Search and Filter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_fiscal_year = isset($_GET['filter_fiscal_year']) ? $_GET['filter_fiscal_year'] : '';
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';
$filter_category = isset($_GET['filter_category']) ? $_GET['filter_category'] : '';
$filter_mode = isset($_GET['filter_mode']) ? $_GET['filter_mode'] : '';

$where_clauses = [];
$params = [];

if (!empty($search)) {
    $where_clauses[] = "(pa.activity_name LIKE ? OR pa.pap_title LIKE ? OR pa.supplier_name LIKE ? OR pa.location LIKE ? OR bp.project_name LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
}

if (!empty($filter_fiscal_year)) {
    $where_clauses[] = "pa.fiscal_year = ?";
    $params[] = $filter_fiscal_year;
}

if (!empty($filter_status)) {
    $where_clauses[] = "pa.status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_category)) {
    $where_clauses[] = "pa.procurement_category = ?";
    $params[] = $filter_category;
}

if (!empty($filter_mode)) {
    $where_clauses[] = "pa.procurement_mode = ?";
    $params[] = $filter_mode;
}

$search_query = "";
if (!empty($where_clauses)) {
    $search_query = " WHERE " . implode(" AND ", $where_clauses);
}

// Get total count
try {
    // COUNT(DISTINCT) avoids double-counting when multiple projects share an APP ref
    $total_count = $pdo->query("SELECT COUNT(DISTINCT pa.procurement_id) FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference")->fetchColumn();
} catch (PDOException $e) {
    $total_count = 0;
}

// Statistics/KPI Queries (with filters applied)
// Total Procurement Activities (filtered)
try {
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(DISTINCT pa.procurement_id) FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference" . $search_query;
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $stats_total_activities = (int)$count_stmt->fetchColumn();
    } else {
        $stats_total_activities = (int)$total_count;
    }
} catch (PDOException $e) {
    $stats_total_activities = 0;
}

// Total Budget Amount (ABC) (filtered)
try {
    if (!empty($search_query)) {
        $sql = "SELECT COALESCE(SUM(pa.abc), 0) FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats_total_budget = (float)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->query("SELECT COALESCE(SUM(abc), 0) FROM procurement_activities");
        $stats_total_budget = (float)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $stats_total_budget = 0;
}

// Activities by Status (filtered)
$stats_by_status = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT pa.status, COUNT(DISTINCT pa.procurement_id) as cnt FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference" . $search_query . " GROUP BY pa.status";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM procurement_activities GROUP BY status");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_status[$row['status']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_status = [];
}

// Activities by Procurement Mode (filtered)
$stats_by_mode = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT pa.procurement_mode, COUNT(DISTINCT pa.procurement_id) as cnt FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference" . $search_query . " GROUP BY pa.procurement_mode";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT procurement_mode, COUNT(*) as cnt FROM procurement_activities GROUP BY procurement_mode");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_mode[$row['procurement_mode']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_mode = [];
}

// Status counts for display
$stats_completed = $stats_by_status['Completed'] ?? 0;
$stats_ongoing = 0;
$stats_planned = $stats_by_status['Planned'] ?? 0;
// Check for ongoing statuses (any status that's not Completed or Planned)
foreach ($stats_by_status as $status => $count) {
    if ($status !== 'Completed' && $status !== 'Planned') {
        $stats_ongoing += $count;
    }
}

// Table Data
try {
    // Fix sort column to use table alias
    $sort_col = str_replace('start_date', 'pa.start_date', $sort_col);
    $sort_col = str_replace('fiscal_year', 'pa.fiscal_year', $sort_col);
    $sort_col = str_replace('status', 'pa.status', $sort_col);
    
    $sql = "SELECT pa.*, bp.project_name 
            FROM procurement_activities pa 
            LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference
            $search_query 
            ORDER BY $sort_col $sort_dir 
            LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(DISTINCT pa.procurement_id) FROM procurement_activities pa LEFT JOIN budget_projects bp ON pa.app_reference = bp.app_reference $search_query";
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $total_filtered = $count_stmt->fetchColumn();
    } else {
        $total_filtered = $total_count;
    }
    
    $total_pages = ceil($total_filtered / $limit);
} catch (PDOException $e) {
    $rows = [];
    $total_filtered = 0;
    $total_pages = 0;
    $error = "Query failed: " . $e->getMessage();
}

// Helper to getting distinct values
function getDistinctValues($pdo, $table, $column) {
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT $column FROM $table WHERE $column IS NOT NULL AND $column != '' ORDER BY $column ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

$fiscal_years = getDistinctValues($pdo, 'procurement_activities', 'fiscal_year');
$statuses = getDistinctValues($pdo, 'procurement_activities', 'status');
$categories = getDistinctValues($pdo, 'procurement_activities', 'procurement_category');
$modes = getDistinctValues($pdo, 'procurement_activities', 'procurement_mode');

// Fetch budget projects for dropdown
try {
    $budget_projects_stmt = $pdo->query("SELECT project_id, project_name, app_reference, fiscal_year FROM budget_projects ORDER BY project_name ASC");
    $budget_projects_list = $budget_projects_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $budget_projects_list = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICT SDS Office - Procurement</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&amp;display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #e4e4e7; border-radius: 3px; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        
        /* Modal Animation */
        .modal-enter { opacity: 0; transform: scale(0.95); }
        .modal-enter-active { opacity: 1; transform: scale(1); transition: all 0.3s ease-out; }
        
        /* Line clamp utility for limiting text to 2 lines */
        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }
    </style>
    <link rel="stylesheet" href="../../assets/css/mobile-responsive.css">
</head>
<body class="bg-black text-zinc-900 antialiased min-h-screen flex flex-col">

    <!-- Top Navigation -->
    <header class="w-full bg-black text-white pt-5 pb-8 px-6 lg:px-10 border-b border-zinc-800">
        <div class="flex items-center justify-between mb-10">
            <div class="flex items-center gap-4 md:gap-10 flex-1">
                <div class="flex items-center gap-2">
                    <img src="../../assets/img/logo.png" alt="DICT Logo" class="h-8 w-auto">
                    <span class="text-lg font-medium tracking-tight hidden sm:inline">DICT SDS Office</span>
                </div>
                <nav class="hidden md:flex items-center gap-6 text-sm text-zinc-400">
                    <a href="../../index.php" class="hover:text-white transition-colors">Dashboard</a>
                    <a href="../spark/index.php" class="hover:text-white transition-colors">SPARK</a>
                    <a href="../tmd/index.php" class="hover:text-white transition-colors">TMD</a>
                    <a href="../tech4ed/index.php" class="hover:text-white transition-colors">Tech4ED</a>
                    <a href="../epmd/index.php" class="hover:text-white transition-colors">EPMD</a>
                    <a href="../competency/index.php" class="hover:text-white transition-colors">Competency</a>
                    <a href="../click/index.php" class="hover:text-white transition-colors">CLICK</a>
                    </nav>
            </div>
            <div class="flex items-center gap-2 md:gap-4">
                <?php require_once __DIR__ . '/../../includes/mobile-nav.php'; ?>
                <button onclick="window.location.href='index.php'" class="w-10 h-10 rounded-full bg-zinc-900 flex items-center justify-center hover:bg-zinc-800 transition" title="Procurement">
                    <i data-lucide="shopping-bag" class="w-5 h-5 text-zinc-400"></i>
                </button>
                <div class="relative" id="notificationDropdownContainer">
                    <button onclick="toggleNotifications()" class="w-10 h-10 rounded-full bg-zinc-900 flex items-center justify-center hover:bg-zinc-800 transition relative">
                        <i data-lucide="bell" class="w-5 h-5 text-zinc-400"></i>
                        <?php if ($unread_count > 0): ?>
                            <span id="notificationBadge" class="absolute top-2 right-2.5 w-2 h-2 bg-red-500 rounded-full border border-black"></span>
                        <?php endif; ?>
                    </button>
                    <!-- Notification Dropdown -->
                    <div id="notificationDropdown" class="absolute right-0 mt-2 w-80 origin-top-right rounded-2xl bg-white shadow-2xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-[100] overflow-hidden">
                        <div class="px-5 py-4 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                            <h3 class="text-sm font-semibold text-zinc-900">Notifications</h3>
                            <button onclick="markAllNotificationsAsRead()" class="text-[11px] font-medium text-blue-600 hover:text-blue-700 transition">Mark all as read</button>
                        </div>
                        <div id="notificationList" class="max-h-96 overflow-y-auto custom-scrollbar divide-y divide-zinc-50">
                            <!-- Notifications injected via JS -->
                            <div class="p-8 text-center">
                                <i data-lucide="bell-off" class="w-8 h-8 text-zinc-200 mx-auto mb-2"></i>
                                <p class="text-xs text-zinc-400">Loading notifications...</p>
                            </div>
                        </div>
                        <div class="px-5 py-3 border-t border-zinc-100 bg-zinc-50/50 text-center">
                            <button class="text-xs font-medium text-zinc-500 hover:text-zinc-900 transition">View all history</button>
                        </div>
                    </div>
                </div>
                <div class="relative" id="profileDropdownContainer">
                    <button onclick="toggleProfile()" class="w-10 h-10 rounded-full bg-zinc-800 overflow-hidden border border-zinc-700 hover:border-zinc-500 transition-all focus:outline-none focus:ring-2 focus:ring-white/20">
                        <img src="<?php echo htmlspecialchars($current_user_avatar); ?>" alt="Profile" class="w-full h-full object-cover">
                    </button>
                    
                    <!-- Profile Dropdown -->
                    <div id="profileDropdown" class="absolute right-0 mt-2 w-64 origin-top-right rounded-2xl bg-white shadow-2xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-[100] overflow-hidden animate-in fade-in zoom-in duration-200">
                        <div class="px-5 py-4 border-b border-zinc-100 bg-zinc-50/50">
                            <p class="text-sm font-semibold text-zinc-900 truncate"><?php echo htmlspecialchars($current_user_name); ?></p>
                            <p class="text-xs text-zinc-500 truncate"><?php echo htmlspecialchars($current_user_email); ?></p>
                        </div>
                        <div class="py-2">
                            <a href="javascript:void(0)" onclick="toggleModal('accountSettingsModal')" class="flex items-center gap-3 px-5 py-2.5 text-sm text-zinc-600 hover:bg-zinc-50 hover:text-black transition-colors">
                                <i data-lucide="user" class="w-4 h-4 text-zinc-400"></i>
                                Account Settings
                            </a>
                            <?php if (is_admin()): ?>
                            <a href="javascript:void(0)" onclick="toggleModal('credentialsModal')" class="flex items-center gap-3 px-5 py-2.5 text-sm text-zinc-600 hover:bg-zinc-50 hover:text-black transition-colors">
                                <i data-lucide="key" class="w-4 h-4 text-zinc-400"></i>
                                User Credentials
                            </a>
                            <?php endif; ?>
                            
                            <div class="h-px bg-zinc-100 my-1"></div>
                            <a href="javascript:void(0)" onclick="toggleModal('logoutConfirmationModal')" class="flex items-center gap-3 px-5 py-2.5 text-sm text-rose-600 hover:bg-rose-50 transition-colors">
                                <i data-lucide="log-out" class="w-4 h-4"></i>
                                Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 md:gap-6">
            <div>
                <h1 class="text-3xl md:text-4xl font-medium tracking-tight mb-2">Procurement</h1>
                <p class="text-zinc-400 text-xs md:text-sm">Last update, <?php echo date('d M Y'); ?></p>
            </div>
            <div class="w-full md:w-auto flex-1 flex flex-col md:flex-row items-start md:items-end justify-between gap-4 md:gap-6">
                <div class="flex items-center gap-4 md:gap-6 text-sm overflow-x-auto no-scrollbar w-full md:w-auto -mb-[1px] pb-2 md:pb-0">
                    <a href="index.php?tab=tracker" class="pb-3 <?php echo $current_tab === 'tracker' ? 'border-b border-white text-white font-medium' : 'text-zinc-400 hover:text-white transition-colors'; ?> whitespace-nowrap">Procurement Tracker</a>
                    <a href="index.php?tab=budget" class="pb-3 <?php echo $current_tab === 'budget' ? 'border-b border-white text-white font-medium' : 'text-zinc-400 hover:text-white transition-colors'; ?> whitespace-nowrap">Budget Utilization</a>
                    <a href="index.php?tab=suppliers" class="pb-3 <?php echo $current_tab === 'suppliers' ? 'border-b border-white text-white font-medium' : 'text-zinc-400 hover:text-white transition-colors'; ?> whitespace-nowrap">Lists of Suppliers</a>
                </div>
                <?php if ($current_tab === 'tracker'): ?>
                <form action="" method="GET" class="relative w-full md:w-80">
                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search PR Number or PAP..." class="w-full bg-zinc-900 border border-zinc-800 rounded-full py-2.5 pl-10 pr-4 text-sm text-white focus:outline-none focus:border-zinc-700 placeholder:text-zinc-600">
                    <?php if($limit != 10): ?><input type="hidden" name="limit" value="<?php echo $limit; ?>"><?php endif; ?>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="flex-1 bg-white w-full rounded-t-[32px] -mt-4 px-6 lg:px-10 py-8 shadow-[0_-10px_40px_rgba(0,0,0,0.1)] z-10">
        
        <?php if(isset($error)): ?>
        <div class="mb-6 p-4 bg-rose-50 border border-rose-100 rounded-2xl flex items-center gap-3 text-rose-700 animate-in fade-in slide-in-from-top-4 duration-300">
            <i data-lucide="alert-circle" class="w-5 h-5"></i>
            <span class="text-sm font-medium"><?php echo htmlspecialchars($error); ?></span>
        </div>
        <?php endif; ?>

        <?php if ($current_tab === 'tracker'): ?>
        <div class="flex flex-col md:flex-row items-start md:items-end justify-between gap-6 mb-6">
            <div class="flex items-center gap-2">
                <span class="text-sm text-zinc-500 font-medium">Rows per page:</span>
                <div class="relative">
                    <select onchange="window.location.href='?limit='+this.value+'<?php echo !empty($search) ? "&search=".urlencode($search) : ""; ?><?php echo !empty($filter_fiscal_year) ? "&filter_fiscal_year=".urlencode($filter_fiscal_year) : ""; ?><?php echo !empty($filter_status) ? "&filter_status=".urlencode($filter_status) : ""; ?><?php echo !empty($filter_category) ? "&filter_category=".urlencode($filter_category) : ""; ?><?php echo !empty($filter_mode) ? "&filter_mode=".urlencode($filter_mode) : ""; ?>'" class="bg-white border border-zinc-200 rounded-full text-sm pl-4 pr-10 py-2.5 outline-none focus:border-zinc-400 transition cursor-pointer appearance-none">
                        <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10</option>
                        <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50</option>
                        <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100</option>
                    </select>
                    <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                </div>
            </div>
            <div class="flex items-center gap-3">

                <!-- Filter Dropdown -->
                <div class="relative inline-block text-left" id="filterDropdownContainer">
                    <button onclick="toggleDropdown('filterDropdown')" class="flex items-center gap-2 px-4 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition">
                        <i data-lucide="list-filter" class="w-4 h-4"></i>
                        Filter
                    </button>
                    <div id="filterDropdown" class="absolute right-0 mt-2 w-72 origin-top-right rounded-2xl bg-white shadow-xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-50">
                        <div class="p-5 space-y-4">
                            <form action="" method="GET" id="filterForm">
                                <?php if(!empty($search)): ?><input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>"><?php endif; ?>
                                <?php if($limit != 10): ?><input type="hidden" name="limit" value="<?php echo $limit; ?>"><?php endif; ?>
                                
                                <div class="space-y-1.5">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Fiscal Year</label>
                                    <div class="relative">
                                        <select name="filter_fiscal_year" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Years</option>
                                            <?php foreach ($fiscal_years as $fy): ?>
                                                <option value="<?php echo htmlspecialchars($fy); ?>" <?php echo $filter_fiscal_year == $fy ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($fy); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>

                                <div class="space-y-1.5 mt-3">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Status</label>
                                    <div class="relative">
                                        <select name="filter_status" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Statuses</option>
                                            <?php foreach ($statuses as $st): ?>
                                                <option value="<?php echo htmlspecialchars($st); ?>" <?php echo $filter_status == $st ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($st); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>

                                <div class="space-y-1.5 mt-3">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Category</label>
                                    <div class="relative">
                                        <select name="filter_category" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Categories</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $filter_category == $cat ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($cat); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>

                                <div class="space-y-1.5 mt-3">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Mode</label>
                                    <div class="relative">
                                        <select name="filter_mode" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Modes</option>
                                            <?php foreach ($modes as $md): ?>
                                                <option value="<?php echo htmlspecialchars($md); ?>" <?php echo $filter_mode == $md ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($md); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between gap-3 mt-6">
                                    <a href="<?php echo basename($_SERVER['PHP_SELF']); ?>" class="text-xs text-zinc-500 hover:text-black transition font-medium">Clear All</a>
                                    <button type="submit" class="px-4 py-2 rounded-full bg-black text-white text-xs font-medium hover:bg-zinc-800 transition">Apply Filters</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>


                <?php if (is_admin()): ?>
                <button onclick="toggleModal('addProcurementModal')" class="flex items-center gap-2 px-5 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Procurement
                </button>
                <?php else: ?>
                <button type="button" disabled class="flex items-center gap-2 px-5 py-2.5 rounded-full bg-zinc-200 text-zinc-400 text-sm font-medium cursor-not-allowed" title="Only admins can add procurement items.">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Procurement
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Statistics KPI Cards -->
        <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
            <!-- Total Procurement Activities -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Procurement</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-zinc-500">
                        <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($stats_total_activities); ?></p>
                <p class="text-xs text-zinc-500 mt-1">
                    <?php 
                    if (!empty($filter_fiscal_year)) {
                        echo "For FY " . htmlspecialchars($filter_fiscal_year);
                    } else {
                        echo "Across all fiscal years";
                    }
                    ?>
                </p>
            </div>

            <!-- Total Budget Amount -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Budget (ABC)</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-emerald-600">
                        <i data-lucide="dollar-sign" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900">₱<?php echo number_format($stats_total_budget, 2); ?></p>
                <p class="text-xs text-zinc-500 mt-1">
                    Approved Budget for Contract
                </p>
            </div>

            <!-- Status Breakdown -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Status Breakdown</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-indigo-600">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-sm text-zinc-600 mb-1">
                    <span class="font-semibold text-emerald-600"><?php echo number_format($stats_completed); ?></span> completed · 
                    <span class="font-semibold text-zinc-900"><?php echo number_format($stats_ongoing); ?></span> ongoing
                    <?php if ($stats_planned > 0): ?>
                        · <span class="font-semibold text-amber-500"><?php echo number_format($stats_planned); ?></span> planned
                    <?php endif; ?>
                </p>
                <div class="flex items-center gap-2 mt-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span><span class="text-[11px] text-zinc-500 uppercase">Completed</span>
                    <span class="w-2 h-2 rounded-full bg-zinc-500 ml-3"></span><span class="text-[11px] text-zinc-500 uppercase">Ongoing</span>
                    <?php if ($stats_planned > 0): ?>
                        <span class="w-2 h-2 rounded-full bg-amber-500 ml-3"></span><span class="text-[11px] text-zinc-500 uppercase">Planned</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Procurement Mode Breakdown -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Procurement Mode</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-blue-600">
                        <i data-lucide="file-text" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-sm text-zinc-600 mb-1">
                    <?php
                    $top_modes = [];
                    foreach ($stats_by_mode as $mode => $count) {
                        if ($count > 0) {
                            $top_modes[] = ['mode' => $mode, 'count' => $count];
                        }
                    }
                    // Sort by count descending
                    usort($top_modes, function($a, $b) {
                        return $b['count'] - $a['count'];
                    });
                    
                    if (empty($top_modes)) {
                        echo '<span class="text-zinc-400">No data available</span>';
                    } else {
                        $displayed = array_slice($top_modes, 0, 3);
                        $mode_parts = [];
                        foreach ($displayed as $item) {
                            $mode_parts[] = '<span class="font-semibold text-zinc-900">' . number_format($item['count']) . '</span> ' . htmlspecialchars(strtolower($item['mode']));
                        }
                        echo implode(' · ', $mode_parts);
                        if (count($top_modes) > 3) {
                            echo ' · <span class="text-zinc-400">+' . (count($top_modes) - 3) . ' more</span>';
                        }
                    }
                    ?>
                </p>
                <div class="flex items-center gap-2 mt-2">
                    <?php 
                    if (!empty($top_modes)) {
                        $displayed_legend = array_slice($top_modes, 0, 2);
                        foreach ($displayed_legend as $idx => $item): 
                    ?>
                        <span class="w-2 h-2 rounded-full bg-blue-500"></span><span class="text-[11px] text-zinc-500 uppercase"><?php echo htmlspecialchars($item['mode']); ?></span>
                        <?php if ($idx < count($displayed_legend) - 1): ?>
                            <span class="ml-3"></span>
                        <?php endif; ?>
                    <?php 
                        endforeach;
                    }
                    ?>
                </div>
            </div>
        </section>

        <!-- Data Table Container -->
            <div class="overflow-x-auto no-scrollbar">
                <table class="w-full text-left text-sm border-collapse">
                    <thead>
                        <tr class="bg-zinc-50 border-b border-zinc-100">
                            <th class="py-4 px-6 w-1"><input type="checkbox" id="selectAll" class="rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Date Created</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Project</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Supplier / PR Number</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">PAP Title / Activity</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">ABC (PhP)</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Procurement Mode</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Current Step</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Progress</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 text-zinc-600">
                        <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="10" class="py-20 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-20 h-20 rounded-full bg-zinc-50 flex items-center justify-center mb-4">
                                        <i data-lucide="package-search" class="w-10 h-10 text-zinc-300"></i>
                                    </div>
                                    <h3 class="text-lg font-semibold text-zinc-900">No procurement records found</h3>
                                    <p class="text-zinc-500 max-w-xs mx-auto mt-1">Try adjusting your filters or add a new procurement request to get started.</p>
                                    <button onclick="toggleModal('addProcurementModal')" class="mt-6 px-6 py-2 rounded-full border border-zinc-200 text-sm font-medium hover:bg-zinc-50 transition">
                                        Add First Request
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($rows as $row): 
                            $step = min((int)($row['current_step'] ?? 1), 13);
                            $progress = round(($step / 13) * 100);
                            
                            $current_phase = $row['phase'] ?? 'Planning';
                            $status_label = $row['status'] ?? 'Planned';
                        ?>
                        <tr class="hover:bg-zinc-50 transition-colors cursor-pointer" onclick="openJourneyModal(<?php echo $row['procurement_id']; ?>)">
                            <td class="py-4 px-6" onclick="event.stopPropagation()"><input type="checkbox" name="row-check" value="<?php echo $row['procurement_id']; ?>" class="row-checkbox rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-500 text-sm"><?php echo htmlspecialchars($row['start_date'] ?? date('Y-m-d')); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <?php if (!empty($row['project_name'])): ?>
                                    <div class="flex flex-col">
                                        <span class="font-semibold"><?php echo htmlspecialchars($row['project_name']); ?></span>
                                        <?php if (!empty($row['app_reference'])): ?>
                                        <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($row['app_reference']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-zinc-400 italic text-sm">No project assigned</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col">
                                    <span class="<?php echo $status_label != 'Completed' ? 'text-orange-600' : ''; ?>"><?php echo htmlspecialchars($row['supplier_name'] ?: 'Waiting for Winning Supplier'); ?></span>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($row['pr_number'] ?? 'N/A'); ?></span>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col">
                                    <span class="<?php echo $status_label != 'Completed' ? 'text-orange-600' : ''; ?>"><?php echo htmlspecialchars($row['activity_name']); ?></span>
                                    <span class="text-[10px] <?php echo $status_label != 'Completed' ? 'text-orange-500' : 'text-zinc-400'; ?> font-normal"><?php echo htmlspecialchars($row['pap_title'] ?? ''); ?></span>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-bold text-zinc-900 text-sm"><?php echo number_format($row['abc'], 2); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-600 text-sm"><?php echo htmlspecialchars($row['procurement_mode']); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span class="text-[10px] font-bold uppercase text-zinc-400">Step <?php echo $step; ?> of 13</span>
                                    <span class="text-sm font-semibold text-zinc-900"><?php echo $current_phase; ?></span>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap w-32">
                                <div class="w-full bg-zinc-100 h-1.5 rounded-full overflow-hidden">
                                    <div class="bg-black h-full transition-all duration-500" style="width: <?php echo $progress; ?>%"></div>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-left">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $status_label == 'Completed' ? 'bg-blue-100 text-blue-700' : 'bg-zinc-100 text-zinc-600'; ?>">
                                    <?php echo $status_label; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div class="bg-zinc-50 px-6 py-4 flex items-center justify-between border-t border-zinc-100">
                <div class="text-sm text-zinc-500">
                    Showing <span class="font-medium text-zinc-900"><?php echo $offset + 1; ?></span> to 
                    <span class="font-medium text-zinc-900"><?php echo min($offset + $limit, $total_filtered); ?></span> of 
                    <span class="font-medium text-zinc-900"><?php echo $total_filtered; ?></span> results
                </div>
                
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2">
                        <?php 
                        $query_params = $_GET;
                        $prev_params = $query_params;
                        $prev_params['page'] = max(1, $page-1);
                        $next_params = $query_params;
                        $next_params['page'] = min($total_pages, $page+1);
                        ?>
                        <a href="?<?php echo http_build_query($prev_params); ?>" class="flex items-center justify-center w-10 h-10 rounded-lg border border-zinc-200 hover:bg-white transition <?php echo $page <= 1 ? 'opacity-50 pointer-events-none' : ''; ?>" title="Previous">
                            <i data-lucide="chevron-left" class="w-4 h-4 text-zinc-600"></i>
                        </a>
                        <div class="flex items-center gap-1">
                            <?php 
                            for ($i = 1; $i <= $total_pages; $i++): 
                                // Show first 3 pages OR the last page
                                if ($i <= 3 || $i == $total_pages):
                                    $page_params = $query_params;
                                    $page_params['page'] = $i;
                            ?>
                                <a href="?<?php echo http_build_query($page_params); ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border <?php echo $i == $page ? 'bg-black text-white border-black' : 'border-zinc-200 hover:bg-white text-zinc-600'; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php 
                                elseif ($i == 4 && $total_pages > 4): 
                                    // Show ellipsis only once after page 3
                            ?>
                                <span class="w-8 h-8 flex items-center justify-center text-zinc-400">...</span>
                            <?php 
                                endif; 
                            endfor; 
                            ?>
                        </div>
                        <a href="?<?php echo http_build_query($next_params); ?>" class="flex items-center justify-center w-10 h-10 rounded-lg border border-zinc-200 hover:bg-white transition <?php echo $page >= $total_pages ? 'opacity-50 pointer-events-none' : ''; ?>" title="Next">
                            <i data-lucide="chevron-right" class="w-4 h-4 text-zinc-600"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php elseif ($current_tab === 'budget'): ?>
            <!-- Budget Utilization Section -->
            <!-- Header with Add Button (aligned with main content margin) -->
            <div class="pt-2 pb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">Budget Utilization</h3>
                    <p class="text-sm text-zinc-500 mt-1">Track budget per project based on APP reference</p>
                </div>
                <?php if (is_admin()): ?>
                <button onclick="toggleModal('addBudgetProjectModal')" class="px-5 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Project
                </button>
                <?php else: ?>
                <button type="button" disabled class="px-5 py-2.5 rounded-full bg-zinc-200 text-zinc-400 text-sm font-medium cursor-not-allowed flex items-center gap-2" title="Only admins can add budget projects.">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Project
                </button>
                <?php endif; ?>
            </div>

            <!-- Budget Table -->
            <div class="pb-6 overflow-x-auto no-scrollbar">
                <table class="w-full text-left text-sm border-collapse">
                        <thead class="bg-zinc-50 border border-zinc-100 rounded-xl">
                            <tr>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Project</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">FY</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-right">Estimated Budget</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-right">Obligated</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-right">Savings/Balance</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-right">Utilization Rate</th>
                                <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-zinc-600">
                            <?php if (empty($budget_projects)): ?>
                            <tr>
                                <td colspan="7" class="py-20 text-center">
                                    <div class="flex flex-col items-center justify-center">
                                        <div class="w-20 h-20 rounded-full bg-zinc-50 flex items-center justify-center mb-4">
                                            <i data-lucide="calculator" class="w-10 h-10 text-zinc-300"></i>
                                        </div>
                                        <h3 class="text-lg font-semibold text-zinc-900">No budget projects found</h3>
                                        <p class="text-zinc-500 max-w-xs mx-auto mt-1">Add your first project to start tracking budget utilization.</p>
                                        <?php if (is_admin()): ?>
                                        <button onclick="toggleModal('addBudgetProjectModal')" class="mt-6 px-6 py-2 rounded-full border border-zinc-200 text-sm font-medium hover:bg-zinc-50 transition">
                                            Add First Project
                                        </button>
                                        <?php else: ?>
                                        <button type="button" disabled class="mt-6 px-6 py-2 rounded-full border border-zinc-200 text-sm font-medium text-zinc-300 cursor-not-allowed" title="Only admins can add budget projects.">
                                            Add First Project
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php 
                            $total_estimated = 0;
                            $total_obligated = 0;
                            $total_balance = 0;
                            foreach ($budget_projects as $project): 
                                $estimated = (float)$project['estimated_budget'];
                                $obligated = (float)$project['obligated'];
                                $balance = $estimated - $obligated;
                                $total_estimated += $estimated;
                                $total_obligated += $obligated;
                                $total_balance += $balance;
                                $utilization_percent = $estimated > 0 ? round(($obligated / $estimated) * 100, 1) : 0;
                                // Utilization color scale: low=red, medium=amber, high=green
                                if ($utilization_percent >= 70) {
                                    $util_class = 'text-emerald-600';
                                } elseif ($utilization_percent >= 30) {
                                    $util_class = 'text-amber-500';
                                } else {
                                    $util_class = 'text-rose-500';
                                }
                            ?>
                            <tr class="hover:bg-zinc-50 transition-colors">
                                <td class="py-4 px-6">
                                    <div class="flex flex-col">
                                        <span class="font-semibold text-zinc-900 text-sm"><?php echo htmlspecialchars($project['project_name']); ?></span>
                                        <?php if (!empty($project['app_reference'])): ?>
                                        <span class="text-[10px] text-zinc-400 font-normal mt-0.5">APP: <?php echo htmlspecialchars($project['app_reference']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="py-4 px-6">
                                    <span class="text-sm text-zinc-900"><?php echo !empty($project['fiscal_year']) ? htmlspecialchars($project['fiscal_year']) : '-'; ?></span>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <div class="flex flex-col items-end">
                                        <span class="font-bold text-zinc-900 text-sm">₱<?php echo number_format($estimated, 2); ?></span>
                                    </div>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <span class="font-bold <?php echo $obligated > 0 ? 'text-blue-600' : 'text-zinc-600'; ?> text-sm">₱<?php echo number_format($obligated, 2); ?></span>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <div class="flex flex-col items-end">
                                        <span class="font-bold <?php echo $balance >= 0 ? 'text-green-600' : 'text-rose-600'; ?> text-sm">₱<?php echo number_format($balance, 2); ?></span>
                                        <span class="text-[10px] <?php echo $balance >= 0 ? 'text-green-500' : 'text-rose-500'; ?> mt-0.5">
                                            <?php echo $balance >= 0 ? 'Savings' : 'Over Budget'; ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <span class="font-bold text-sm <?php echo $util_class; ?>"><?php echo $utilization_percent; ?>%</span>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <?php if (is_admin()): ?>
                                        <button onclick="editBudgetProject(<?php echo htmlspecialchars(json_encode($project)); ?>)" class="p-2 rounded-lg text-zinc-400 hover:text-zinc-900 hover:bg-zinc-100 transition" title="Edit">
                                            <i data-lucide="edit-3" class="w-4 h-4"></i>
                                        </button>
                                        <button onclick="deleteBudgetProject(<?php echo $project['project_id']; ?>)" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 transition" title="Delete">
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                        <?php else: ?>
                                        <button type="button" disabled class="p-2 rounded-lg text-zinc-300 cursor-not-allowed" title="Only admins can edit budget projects.">
                                            <i data-lucide="edit-3" class="w-4 h-4"></i>
                                        </button>
                                        <button type="button" disabled class="p-2 rounded-lg text-zinc-300 cursor-not-allowed" title="Only admins can delete budget projects.">
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <!-- Total Row -->
                            <?php 
                            $overall_utilization_percent = $total_estimated > 0 ? round(($total_obligated / $total_estimated) * 100, 1) : 0; 
                            if ($overall_utilization_percent >= 70) {
                                $overall_util_class = 'text-emerald-600';
                            } elseif ($overall_utilization_percent >= 30) {
                                $overall_util_class = 'text-amber-500';
                            } else {
                                $overall_util_class = 'text-rose-500';
                            }
                            ?>
                            <tr class="bg-zinc-50 border-t-2 border-zinc-200 font-bold">
                                <td class="py-4 px-6 text-zinc-900">TOTAL</td>
                                <td class="py-4 px-6"></td>
                                <td class="py-4 px-6 text-right text-zinc-900">₱<?php echo number_format($total_estimated, 2); ?></td>
                                <td class="py-4 px-6 text-right text-blue-600">₱<?php echo number_format($total_obligated, 2); ?></td>
                                <td class="py-4 px-6 text-right <?php echo $total_balance >= 0 ? 'text-green-600' : 'text-rose-600'; ?>">₱<?php echo number_format($total_balance, 2); ?></td>
                                <td class="py-4 px-6 text-right font-bold <?php echo $overall_util_class; ?>"><?php echo $overall_utilization_percent; ?>%</td>
                                <td class="py-4 px-6"></td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
            </div>
        <?php elseif ($current_tab === 'suppliers'): ?>
            <!-- Lists of Suppliers Section -->
            <!-- Header with Add Button -->
            <div class="pt-2 pb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">Lists of Suppliers</h3>
                    <p class="text-sm text-zinc-500 mt-1">Manage supplier information and compliance records</p>
                </div>
                <?php if (is_admin()): ?>
                <button onclick="toggleModal('addSupplierModal')" class="px-5 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Supplier
                </button>
                <?php else: ?>
                <button type="button" disabled class="px-5 py-2.5 rounded-full bg-zinc-200 text-zinc-400 text-sm font-medium cursor-not-allowed flex items-center gap-2" title="Only admins can add suppliers.">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Supplier
                </button>
                <?php endif; ?>
            </div>

            <!-- Filters and Search -->
            <div class="mb-6 flex items-center gap-4">
                <div class="w-[40%]">
                    <div class="relative">
                        <i data-lucide="search" class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400"></i>
                        <form method="GET" action="" class="inline-flex w-full" onsubmit="return true;">
                            <input type="hidden" name="tab" value="suppliers">
                            <?php if (!empty($filter_philgeps ?? '')): ?>
                            <input type="hidden" name="filter_philgeps" value="<?php echo htmlspecialchars($filter_philgeps); ?>">
                            <?php endif; ?>
                            <?php if (!empty($filter_business_type ?? '')): ?>
                            <input type="hidden" name="filter_business_type" value="<?php echo htmlspecialchars($filter_business_type); ?>">
                            <?php endif; ?>
                            <?php if (!empty($filter_status ?? '')): ?>
                            <input type="hidden" name="filter_status" value="<?php echo htmlspecialchars($filter_status); ?>">
                            <?php endif; ?>
                            <?php if (!empty($filter_location ?? '')): ?>
                            <input type="hidden" name="filter_location" value="<?php echo htmlspecialchars($filter_location); ?>">
                            <?php endif; ?>
                            <input type="text" name="supplier_search" value="<?php echo htmlspecialchars($supplier_search ?? ''); ?>" 
                                placeholder="Search by company name, TIN, PhilGEPS No., contact person..." 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-11 pr-4 py-2.5 text-sm focus:bg-white focus:border-black transition outline-none"
                                onkeypress="if(event.key === 'Enter') this.form.submit();">
                        </form>
                    </div>
                </div>
                
                <form method="GET" action="" class="flex items-center gap-3 flex-1">
                    <input type="hidden" name="tab" value="suppliers">
                    <input type="hidden" name="supplier_search" value="<?php echo htmlspecialchars($supplier_search ?? ''); ?>">
                    
                    <div class="relative flex-1">
                        <select name="filter_philgeps" onchange="this.form.submit()" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2.5 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                            <option value="">All PhilGEPS</option>
                            <option value="yes" <?php echo ($filter_philgeps ?? '') === 'yes' ? 'selected' : ''; ?>>Registered</option>
                            <option value="no" <?php echo ($filter_philgeps ?? '') === 'no' ? 'selected' : ''; ?>>Not Registered</option>
                        </select>
                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                    </div>
                    
                    <div class="relative flex-1">
                        <select name="filter_business_type" onchange="this.form.submit()" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2.5 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                            <option value="">All Business Types</option>
                            <option value="Sole Proprietorship" <?php echo ($filter_business_type ?? '') === 'Sole Proprietorship' ? 'selected' : ''; ?>>Sole Proprietorship</option>
                            <option value="Partnership" <?php echo ($filter_business_type ?? '') === 'Partnership' ? 'selected' : ''; ?>>Partnership</option>
                            <option value="Corporation" <?php echo ($filter_business_type ?? '') === 'Corporation' ? 'selected' : ''; ?>>Corporation</option>
                        </select>
                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                    </div>
                    
                    <div class="relative flex-1">
                        <select name="filter_status" onchange="this.form.submit()" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2.5 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                            <option value="">All Status</option>
                            <option value="Active" <?php echo ($filter_status ?? '') === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($filter_status ?? '') === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                    </div>
                    
                    <a href="index.php?tab=suppliers" class="px-4 py-2.5 rounded-xl border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-zinc-50 transition whitespace-nowrap shrink-0">Clear Filters</a>
                </form>
            </div>

            <!-- Supplier Table -->
            <div class="pb-6 overflow-x-auto no-scrollbar">
                <table class="w-full text-left text-sm border-collapse">
                    <thead class="bg-zinc-50 border border-zinc-100 rounded-xl">
                        <tr>
                            <th class="py-4 px-6 w-1"><input type="checkbox" id="selectAllSuppliers" class="rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Company Name</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Business Address</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Contact Person / Mobile</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Email Address</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">TIN / PhilGEPS No.</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">PhilGEPS Registered?</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">Status</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-left">Last Updated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 text-zinc-600">
                        <?php if (empty($suppliers ?? [])): ?>
                        <tr>
                            <td colspan="9" class="py-20 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-20 h-20 rounded-full bg-zinc-50 flex items-center justify-center mb-4">
                                        <i data-lucide="building-2" class="w-10 h-10 text-zinc-300"></i>
                                    </div>
                                    <h3 class="text-lg font-semibold text-zinc-900">No suppliers found</h3>
                                    <p class="text-zinc-500 max-w-xs mx-auto mt-1">Add your first supplier to start building your supplier database.</p>
                                    <?php if (isset($supplier_error)): ?>
                                    <p class="text-rose-500 text-sm mt-2">Error: <?php echo htmlspecialchars($supplier_error); ?></p>
                                    <?php endif; ?>
                                    <?php if (is_admin()): ?>
                                    <button onclick="toggleModal('addSupplierModal')" class="mt-6 px-6 py-2 rounded-full border border-zinc-200 text-sm font-medium hover:bg-zinc-50 transition">
                                        Add First Supplier
                                    </button>
                                    <?php else: ?>
                                    <button type="button" disabled class="mt-6 px-6 py-2 rounded-full border border-zinc-200 text-sm font-medium text-zinc-300 cursor-not-allowed" title="Only admins can add suppliers.">
                                        Add First Supplier
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($suppliers ?? [] as $supplier): ?>
                        <tr class="hover:bg-zinc-50 transition-colors" data-supplier='<?php echo htmlspecialchars(json_encode($supplier), ENT_QUOTES, 'UTF-8'); ?>'>
                            <td class="py-4 px-6" onclick="event.stopPropagation()"><input type="checkbox" name="supplier-check" value="<?php echo $supplier['supplier_id']; ?>" class="supplier-checkbox rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col line-clamp-2">
                                    <span class="font-semibold"><?php echo htmlspecialchars($supplier['company_name'] ?? '-'); ?></span>
                                    <?php if (!empty($supplier['business_type'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($supplier['business_type']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col line-clamp-2">
                                    <span><?php echo htmlspecialchars($supplier['business_address'] ?? '-'); ?></span>
                                    <?php if (!empty($supplier['city_municipality']) || !empty($supplier['province'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal">
                                        <?php 
                                        $location_parts = array_filter([$supplier['city_municipality'] ?? '', $supplier['province'] ?? '']);
                                        echo htmlspecialchars(implode(', ', $location_parts));
                                        ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col line-clamp-2">
                                    <span><?php echo htmlspecialchars($supplier['contact_person'] ?? '-'); ?></span>
                                    <?php if (!empty($supplier['mobile_number'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($supplier['mobile_number']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-600 text-sm">
                                <?php if (!empty($supplier['email_address'])): ?>
                                <a href="mailto:<?php echo htmlspecialchars($supplier['email_address']); ?>" class="text-blue-600 hover:text-blue-700 hover:underline">
                                    <?php echo htmlspecialchars($supplier['email_address']); ?>
                                </a>
                                <?php else: ?>
                                <span class="text-zinc-400">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm">
                                <div class="flex flex-col">
                                    <span class="font-mono"><?php echo htmlspecialchars($supplier['tin'] ?? '-'); ?></span>
                                    <?php if (!empty($supplier['philgeps_number'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal font-mono"><?php echo htmlspecialchars($supplier['philgeps_number']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <?php if (!empty($supplier['philgeps_registered'])): ?>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 uppercase tracking-wider">Yes</span>
                                <?php else: ?>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-zinc-100 text-zinc-600 uppercase tracking-wider">No</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-left">
                                <?php 
                                $status = $supplier['status'] ?? 'Active';
                                $status_class = $status === 'Active' ? 'bg-emerald-50 text-emerald-700' : 'bg-zinc-100 text-zinc-600';
                                ?>
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-500 text-sm">
                                <?php echo !empty($supplier['updated_at']) ? date('M d, Y', strtotime($supplier['updated_at'])) : (isset($supplier['created_at']) ? date('M d, Y', strtotime($supplier['created_at'])) : '-'); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <?php if (!empty($suppliers ?? []) && ($total_supplier_pages ?? 0) > 1): ?>
            <div class="bg-zinc-50 px-6 py-4 flex items-center justify-between border-t border-zinc-100">
                <div class="text-sm text-zinc-500">
                    Showing <span class="font-medium text-zinc-900"><?php echo ($supplier_offset ?? 0) + 1; ?></span> to 
                    <span class="font-medium text-zinc-900"><?php echo min(($supplier_offset ?? 0) + ($supplier_limit ?? 10), $total_suppliers ?? 0); ?></span> of 
                    <span class="font-medium text-zinc-900"><?php echo $total_suppliers ?? 0; ?></span> suppliers
                </div>
                
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2">
                        <?php 
                        $supplier_query_params = $_GET;
                        $prev_supplier_params = $supplier_query_params;
                        $prev_supplier_params['supplier_page'] = max(1, ($supplier_page ?? 1) - 1);
                        $next_supplier_params = $supplier_query_params;
                        $next_supplier_params['supplier_page'] = min($total_supplier_pages ?? 1, ($supplier_page ?? 1) + 1);
                        ?>
                        <a href="?<?php echo http_build_query($prev_supplier_params); ?>" class="flex items-center justify-center w-10 h-10 rounded-lg border border-zinc-200 hover:bg-white transition <?php echo ($supplier_page ?? 1) <= 1 ? 'opacity-50 pointer-events-none' : ''; ?>" title="Previous">
                            <i data-lucide="chevron-left" class="w-4 h-4 text-zinc-600"></i>
                        </a>
                        <div class="flex items-center gap-1">
                            <?php 
                            for ($i = 1; $i <= ($total_supplier_pages ?? 1); $i++): 
                                if ($i <= 3 || $i == ($total_supplier_pages ?? 1)):
                                    $page_supplier_params = $supplier_query_params;
                                    $page_supplier_params['supplier_page'] = $i;
                            ?>
                                <a href="?<?php echo http_build_query($page_supplier_params); ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border <?php echo $i == ($supplier_page ?? 1) ? 'bg-black text-white border-black' : 'border-zinc-200 hover:bg-white text-zinc-600'; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php 
                                elseif ($i == 4 && ($total_supplier_pages ?? 1) > 4): 
                            ?>
                                <span class="w-8 h-8 flex items-center justify-center text-zinc-400">...</span>
                            <?php 
                                endif; 
                            endfor; 
                            ?>
                        </div>
                        <a href="?<?php echo http_build_query($next_supplier_params); ?>" class="flex items-center justify-center w-10 h-10 rounded-lg border border-zinc-200 hover:bg-white transition <?php echo ($supplier_page ?? 1) >= ($total_supplier_pages ?? 1) ? 'opacity-50 pointer-events-none' : ''; ?>" title="Next">
                            <i data-lucide="chevron-right" class="w-4 h-4 text-zinc-600"></i>
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php if ($current_tab === 'tracker'): ?>
    <!-- Floating Action Bar (Light Theme) -->
    <div id="actionBar" class="fixed bottom-10 left-1/2 -translate-x-1/2 bg-white border border-zinc-100 px-6 py-3.5 rounded-full shadow-[0_20px_50px_rgba(0,0,0,0.1)] z-50 flex items-center gap-6 animate-in slide-in-from-bottom-10 fade-in duration-300 hidden font-medium">
        <div class="flex items-center gap-3 border-r border-zinc-100 pr-6">
            <span id="selectedCount" class="bg-black text-white w-7 h-7 flex items-center justify-center rounded-full text-xs font-bold shadow-lg shadow-zinc-200">0</span>
            <span class="text-zinc-600 text-sm">Selected</span>
        </div>
        <div class="flex items-center gap-5">
            <?php if (is_admin()): ?>
            <button onclick="openEditModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
            </button>
            <button onclick="openUploadModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="upload" class="w-4 h-4"></i> Upload
            </button>
            <?php else: ?>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can edit procurement items.">
                <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
            </button>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can upload files.">
                <i data-lucide="upload" class="w-4 h-4"></i> Upload
            </button>
            <?php endif; ?>
            <button onclick="openJourneyModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="eye" class="w-4 h-4"></i> View
            </button>
            <?php if (is_admin()): ?>
            <button onclick="deleteProcurement()" class="flex items-center gap-2 text-rose-500 hover:text-rose-600 transition-colors text-sm">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php else: ?>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can delete procurement items.">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php endif; ?>
        </div>
        <button onclick="deselectAll()" class="ml-2 w-8 h-8 flex items-center justify-center rounded-full bg-zinc-50 border border-zinc-200 hover:bg-zinc-100 text-zinc-400 hover:text-black transition">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>
    <?php endif; ?>

    <?php if ($current_tab === 'suppliers'): ?>
    <!-- Floating Action Bar for Suppliers -->
    <div id="supplierActionBar" class="fixed bottom-10 left-1/2 -translate-x-1/2 bg-white border border-zinc-100 px-6 py-3.5 rounded-full shadow-[0_20px_50px_rgba(0,0,0,0.1)] z-50 flex items-center gap-6 animate-in slide-in-from-bottom-10 fade-in duration-300 hidden font-medium">
        <div class="flex items-center gap-3 border-r border-zinc-100 pr-6">
            <span id="supplierSelectedCount" class="bg-black text-white w-7 h-7 flex items-center justify-center rounded-full text-xs font-bold shadow-lg shadow-zinc-200">0</span>
            <span class="text-zinc-600 text-sm">Selected</span>
        </div>
        <div class="flex items-center gap-5">
            <?php if (is_admin()): ?>
            <button onclick="openEditSupplierModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
            </button>
            <button onclick="openUploadSupplierModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="upload" class="w-4 h-4"></i> Upload
            </button>
            <?php else: ?>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can edit suppliers.">
                <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
            </button>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can upload files.">
                <i data-lucide="upload" class="w-4 h-4"></i> Upload
            </button>
            <?php endif; ?>
            <button onclick="openViewSupplierModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="eye" class="w-4 h-4"></i> View
            </button>
            <?php if (is_admin()): ?>
            <button onclick="deleteSelectedSuppliers()" class="flex items-center gap-2 text-rose-500 hover:text-rose-600 transition-colors text-sm">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php else: ?>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can delete suppliers.">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php endif; ?>
        </div>
        <button onclick="deselectAllSuppliers()" class="ml-2 w-8 h-8 flex items-center justify-center rounded-full bg-zinc-50 border border-zinc-200 hover:bg-zinc-100 text-zinc-400 hover:text-black transition">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>
    <?php endif; ?>

    <!-- Add Procurement Modal (Simplified for New Workflow) -->
    <div id="addProcurementModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <!-- Modal Header -->
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">New Procurement</h2>
                    <p class="text-sm text-zinc-500 mt-1">Fill in the details to track a new procurement activity.</p>
                </div>
                <button onclick="toggleModal('addProcurementModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <form action="" method="POST" id="procurementEntryForm" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="add_procurement" value="1">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                    <div class="space-y-4">
                        <!-- Row 1: Activity / PAP Title -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Activity / Requirement Name</label>
                                <input type="text" name="activity_name" required placeholder="e.g., Supply and Delivery of Office Laptops" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">PAP Title / Program Reference</label>
                                <input type="text" name="pap_title" placeholder="e.g., Support to Operations and Maintenance" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none">
                            </div>
                        </div>

                        <!-- Row 2: Estimated Budget / Fiscal Year -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Estimated Budget (ABC)</label>
                                <div class="relative">
                                    <span class="absolute left-5 top-1/2 -translate-y-1/2 text-zinc-400 font-bold">₱</span>
                                    <input type="number" step="0.01" name="abc" required placeholder="0.00" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl pl-10 pr-5 py-4 text-sm font-bold focus:bg-white focus:border-black transition-all outline-none">
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Fiscal Year</label>
                                <?php 
                                    $currentYear = date('Y'); 
                                    $previousYear = $currentYear - 1;
                                ?>
                                <select name="fiscal_year" id="add_fiscal_year" onchange="filterProjectsByFiscalYear('add')" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="<?php echo $previousYear; ?>"><?php echo $previousYear; ?></option>
                                    <option value="<?php echo $currentYear; ?>" selected><?php echo $currentYear; ?></option>
                                </select>
                            </div>
                        </div>

                        <!-- Row 3: Category / Mode -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Procurement Category</label>
                                <select name="procurement_category" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="Goods">Goods</option>
                                    <option value="Services">Services (Consultancy)</option>
                                    <option value="Infrastructure">Infrastructure (Civil Works)</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Procurement Mode</label>
                                <select name="procurement_mode" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="Small Value Procurement">Small Value Procurement</option>
                                    <option value="Shopping">Shopping</option>
                                    <option value="Public Bidding">Public Bidding</option>
                                    <option value="Direct Contracting">Direct Contracting</option>
                                    <option value="Repeat Order">Repeat Order</option>
                                </select>
                            </div>
                        </div>

                        <!-- Row 4: Project / APP Reference -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Project</label>
                                <select name="project_id" id="add_project_id" onchange="updateAppReference(this)" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="">Select Project (Optional)</option>
                                    <?php foreach ($budget_projects_list as $bp): ?>
                                    <option value="<?php echo $bp['project_id']; ?>" data-app-ref="<?php echo htmlspecialchars($bp['app_reference']); ?>" data-fiscal-year="<?php echo htmlspecialchars($bp['fiscal_year']); ?>">
                                        <?php echo htmlspecialchars($bp['project_name']); ?> (<?php echo htmlspecialchars($bp['app_reference']); ?>) - FY <?php echo htmlspecialchars($bp['fiscal_year']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">APP Reference</label>
                                <input type="text" name="app_reference" id="add_app_reference" placeholder="Auto-filled from project" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                    </div>

                    <div class="p-5 bg-blue-50/50 border border-blue-100 rounded-2xl flex gap-4">
                        <div class="w-10 h-10 rounded-xl bg-blue-100 flex items-center justify-center shrink-0">
                            <i data-lucide="info" class="w-5 h-5 text-blue-600"></i>
                        </div>
                        <p class="text-xs text-blue-700 leading-relaxed font-medium">
                            Upon saving, you can start the <strong>13-step visual journey</strong> to manage file attachments and track the official progress of this procurement.
                        </p>
                    </div>
                </div>

                <!-- Footer -->
                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('addProcurementModal')" class="px-6 py-2.5 rounded-full text-sm font-medium text-zinc-500 hover:text-zinc-900 transition">Cancel</button>
                    <button type="submit" class="px-10 py-3 rounded-full bg-black text-white text-sm font-bold hover:bg-zinc-800 transition-all flex items-center gap-2 group">
                        Create Procurement
                        <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>





    <!-- Edit Procurement Modal (Simplified for New Workflow) -->
    <div id="editActivityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <!-- Modal Header -->
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-white">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Edit Procurement</h2>
                    <p class="text-sm text-zinc-500 mt-1">Update the details of the selected procurement activity.</p>
                </div>
                <button onclick="toggleModal('editActivityModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <form action="" method="POST" id="editProcurementForm" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="edit_procurement" value="1">
                <input type="hidden" name="procurement_id" id="edit_procurement_id">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                    <div class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Activity / Requirement Name</label>
                            <input type="text" name="activity_name" id="edit_activity_name" required class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Estimated Budget (ABC)</label>
                                <div class="relative">
                                    <span class="absolute left-5 top-1/2 -translate-y-1/2 text-zinc-400 font-bold">₱</span>
                                    <input type="number" step="0.01" name="abc" id="edit_abc" required class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl pl-10 pr-5 py-4 text-sm font-bold focus:bg-white focus:border-black transition-all outline-none">
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Fiscal Year</label>
                                <select name="fiscal_year" id="edit_fiscal_year" onchange="filterProjectsByFiscalYear('edit')" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="2025">2025</option>
                                    <option value="2026">2026</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Procurement Category</label>
                                <select name="procurement_category" id="edit_procurement_category" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="Goods">Goods</option>
                                    <option value="Services">Services (Consultancy)</option>
                                    <option value="Infrastructure">Infrastructure (Civil Works)</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Procurement Mode</label>
                                <select name="procurement_mode" id="edit_procurement_mode" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="Small Value Procurement">Small Value Procurement</option>
                                    <option value="Shopping">Shopping</option>
                                    <option value="Public Bidding">Public Bidding</option>
                                    <option value="Direct Contracting">Direct Contracting</option>
                                    <option value="Repeat Order">Repeat Order</option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">PAP Title / Program Reference</label>
                            <input type="text" name="pap_title" id="edit_pap_title" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none px-5 py-4">
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Project</label>
                                <select name="project_id" id="edit_project_id" onchange="updateAppReferenceEdit(this)" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="">Select Project (Optional)</option>
                                    <?php foreach ($budget_projects_list as $bp): ?>
                                    <option value="<?php echo $bp['project_id']; ?>" data-app-ref="<?php echo htmlspecialchars($bp['app_reference']); ?>" data-fiscal-year="<?php echo htmlspecialchars($bp['fiscal_year']); ?>">
                                        <?php echo htmlspecialchars($bp['project_name']); ?> (<?php echo htmlspecialchars($bp['app_reference']); ?>) - FY <?php echo htmlspecialchars($bp['fiscal_year']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">APP Reference</label>
                                <input type="text" name="app_reference" id="edit_app_reference" placeholder="Auto-filled from project" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('editActivityModal')" class="px-6 py-2.5 rounded-full text-sm font-medium text-zinc-500 hover:text-zinc-900 transition">Cancel</button>
                    <button type="submit" class="px-10 py-3 rounded-full bg-black text-white text-sm font-bold hover:bg-zinc-800 transition-all flex items-center gap-2 group">
                        Save Changes
                        <i data-lucide="check" class="w-4 h-4 group-hover:scale-110 transition-transform"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Upload Files Modal -->
    <div id="uploadFilesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300 max-h-[90vh]">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Manage Files</h2>
                    <p class="text-sm text-zinc-500 mt-1">View existing attachments or upload new ones.</p>
                </div>
                <button onclick="toggleModal('uploadFilesModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-8">
                <!-- Existing Files Section -->
                <div class="space-y-4">
                    <h3 class="text-sm font-semibold text-zinc-900 uppercase tracking-wider flex items-center gap-2">
                        <i data-lucide="folder-open" class="w-4 h-4 text-zinc-400"></i>
                        Attached Files
                    </h3>
                    <div id="uploadModalFileList" class="space-y-3">
                        <!-- File list injected via JS -->
                        <p class="text-sm text-zinc-500 italic">No files attached yet.</p>
                    </div>
                </div>

                <!-- Upload Section -->
                <form onsubmit="handleFileUpload(event)" method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="upload_file" value="1">
                    <input type="hidden" name="upload_procurement_id" id="upload_procurement_id">
                    <input type="hidden" name="upload_procurement_ids" id="upload_procurement_ids">
                    
                    <h3 class="text-sm font-semibold text-zinc-900 uppercase tracking-wider flex items-center gap-2">
                        <i data-lucide="upload-cloud" class="w-4 h-4 text-zinc-400"></i>
                        Upload New
                    </h3>

                    <div class="border-2 border-dashed border-zinc-200 rounded-2xl p-8 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-zinc-50 hover:border-zinc-300 transition relative group">
                        <input type="file" name="files[]" id="fileInput" multiple required class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                        <div class="w-16 h-16 rounded-full bg-zinc-100 group-hover:bg-zinc-200 flex items-center justify-center mb-4 text-zinc-400 group-hover:text-zinc-600 transition">
                            <i data-lucide="plus" class="w-8 h-8"></i>
                        </div>
                        <p class="text-sm font-medium text-zinc-900">Click to browse or drag files here</p>
                        <p class="text-xs text-zinc-500 mt-1">Supports PDF, PNG, JPG, DOCX (Max 10MB)</p>
                    </div>


                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" onclick="toggleModal('uploadFilesModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Done</button>
                        <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                            <i data-lucide="upload" class="w-4 h-4"></i>
                            Upload Files
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Files Modal -->
    <div id="viewFilesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[80vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Attached Files</h2>
                    <p class="text-sm text-zinc-500 mt-1">View or download activity attachments.</p>
                </div>
                <button onclick="toggleModal('viewFilesModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="fileListContainer" class="flex-1 overflow-y-auto p-8 custom-scrollbar">
                <!-- Content injected via JS -->
                <p class="text-center text-zinc-500 py-8">Loading files...</p>
            </div>
            <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end bg-zinc-50/50">
                <button type="button" onclick="toggleModal('viewFilesModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Close</button>
            </div>
        </div>
    </div>



    <!-- Credentials Modal -->
    <div id="credentialsModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-3xl rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300 max-h-[90vh]">
            <div class="px-8 py-6 border-b border-zinc-100 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">User Credentials</h2>
                    <p class="text-sm text-zinc-500 mt-1">Directory of authorized administrators and users.</p>
                </div>
                <div class="relative w-full md:w-64">
                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400"></i>
                    <input type="text" id="userSearch" placeholder="Search directory..." oninput="filterUserDirectory()" 
                        class="w-full bg-white border border-zinc-200 rounded-xl py-2 pl-9 pr-4 text-sm focus:outline-none focus:border-black transition-all">
                </div>
            </div>
            
            <div class="p-8 overflow-y-auto custom-scrollbar flex-1">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4" id="usersDirectory">
                    <?php foreach ($all_users as $user): ?>
                        <div class="p-4 rounded-2xl border border-zinc-100 bg-zinc-50/50 flex items-center justify-between group user-card" data-search-name="<?php echo strtolower(htmlspecialchars($user['full_name'])); ?>" data-search-email="<?php echo strtolower(htmlspecialchars($user['email'])); ?>">
                            <div class="flex items-center gap-4 min-w-0">
                                <div class="w-12 h-12 rounded-xl bg-white border border-zinc-200 overflow-hidden shrink-0">
                                    <?php 
                                        if (!empty($user['profile_picture']) && $user['profile_picture'] !== 'default_avatar.png') {
                                            $profilePath = $user['profile_picture'];
                                            // If it's a full URL (http/https), use it as is
                                            if (strpos($profilePath, 'http') === 0 || strpos($profilePath, '//') === 0) {
                                                $avatar = $profilePath;
                                            } 
                                            // If it starts with uploads/, prepend ../../ to make it accessible from modules
                                            elseif (strpos($profilePath, 'uploads/') === 0) {
                                                $avatar = '../../' . $profilePath;
                                            }
                                            // If it already has ../, use it as is
                                            elseif (strpos($profilePath, '../') === 0) {
                                                $avatar = $profilePath;
                                            }
                                            // Otherwise, assume it's relative to web root and prepend ../
                                            else {
                                                $avatar = '../../' . ltrim($profilePath, '/');
                                            }
                                        } else {
                                            $avatar = 'https://ui-avatars.com/api/?name=' . urlencode($user['full_name']) . '&background=random&color=fff';
                                        }
                                    ?>
                                    <img src="<?php echo htmlspecialchars($avatar); ?>" alt="" class="w-full h-full object-cover">
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-semibold text-zinc-900 truncate"><?php echo htmlspecialchars($user['full_name']); ?></h3>
                                        <?php if ($user['role'] === 'admin'): ?>
                                            <span class="px-1.5 py-0.5 rounded-md bg-zinc-900 text-[10px] font-bold text-white uppercase tracking-wider">Admin</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-xs text-zinc-500 truncate"><?php echo htmlspecialchars($user['email']); ?></p>
                                </div>
                            </div>
                            
                            <?php if ($current_user_role === 'admin' && $user['id'] != $_SESSION['user_id']): ?>
                            <div class="flex items-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                <form action="../users/manage_users.php" method="POST" onsubmit="return confirm('Change user role?')">
                                    <?php require_once '../../includes/csrf.php'; echo csrfField(); ?>
                                    <input type="hidden" name="user_action" value="toggle_role">
                                    <input type="hidden" name="target_user_id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="p-2 rounded-lg bg-white border border-zinc-200 text-zinc-500 hover:text-black hover:border-zinc-400 transition" title="<?php echo $user['role'] === 'admin' ? 'Demote to User' : 'Promote to Admin'; ?>">
                                        <i data-lucide="<?php echo $user['role'] === 'admin' ? 'user-minus' : 'user-plus'; ?>" class="w-4 h-4"></i>
                                    </button>
                                </form>
                                <form action="../users/manage_users.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this user? This action cannot be undone.')">
                                    <?php require_once '../../includes/csrf.php'; echo csrfField(); ?>
                                    <input type="hidden" name="user_action" value="delete">
                                    <input type="hidden" name="target_user_id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="p-2 rounded-lg bg-white border border-zinc-200 text-rose-500 hover:bg-rose-50 hover:border-rose-200 transition" title="Delete User">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between">
                <p class="text-xs text-zinc-400 font-medium" id="userDirectoryCount">Total: <?php echo count($all_users); ?> authorized accounts</p>
                <div class="flex items-center gap-3">
                    <button onclick="toggleModal('credentialsModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Close Directory</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function filterUserDirectory() {
            const query = document.getElementById('userSearch').value.toLowerCase();
            const cards = document.querySelectorAll('.user-card');
            let visibleCount = 0;
            
            cards.forEach(card => {
                const name = card.getAttribute('data-search-name');
                const email = card.getAttribute('data-search-email');
                if (name.includes(query) || email.includes(query)) {
                    card.classList.remove('hidden');
                    visibleCount++;
                } else {
                    card.classList.add('hidden');
                }
            });
            
            document.getElementById('userDirectoryCount').textContent = `Showing: ${visibleCount} authorized account${visibleCount !== 1 ? 's' : ''}`;
        }
    </script>

    <!-- Add/Edit Budget Project Modal -->
    <div id="addBudgetProjectModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <!-- Modal Header -->
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-white">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight" id="budgetModalTitle">Add Budget Project</h2>
                    <p class="text-sm text-zinc-500 mt-1">Create a new project to track budget utilization based on APP reference.</p>
                </div>
                <button onclick="toggleModal('addBudgetProjectModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <form id="budgetProjectForm" onsubmit="saveBudgetProject(event)" class="flex-1 overflow-y-auto">
                <div class="px-8 py-6 space-y-6">
                    <input type="hidden" id="budget_project_id" name="project_id">
                    
                    <div>
                        <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Project Name</label>
                        <input type="text" id="budget_project_name" name="project_name" required 
                            placeholder="e.g., Cybersecurity Enhancement Program" 
                            class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Fiscal Year</label>
                            <select id="budget_fiscal_year" name="fiscal_year" required 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                <?php 
                                $current_year = date('Y');
                                for ($i = $current_year - 2; $i <= $current_year + 2; $i++): 
                                ?>
                                <option value="<?php echo $i; ?>" <?php echo $i == $current_year ? 'selected' : ''; ?>><?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div>
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Estimated Budget (₱)</label>
                            <div class="relative">
                                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-zinc-400 font-bold">₱</span>
                                <input type="number" step="0.01" id="budget_estimated_budget" name="estimated_budget" required 
                                    placeholder="0.00" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl pl-10 pr-5 py-4 text-sm font-bold focus:bg-white focus:border-black transition-all outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">PPMP Reference</label>
                            <input type="text" id="budget_ppmp_reference" name="ppmp_reference" 
                                placeholder="PPMP-2025-001" 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                        </div>
                        <div>
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">APP Reference <span class="text-rose-500">*</span></label>
                            <input type="text" id="budget_app_reference" name="app_reference" required 
                                placeholder="APP-2025-001" 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            <p class="text-[10px] text-zinc-400 mt-1">Used to link procurement activities to this project</p>
                        </div>
                    </div>

                    <div>
                        <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Description</label>
                        <textarea id="budget_description" name="description" rows="3" 
                            placeholder="Brief description of the project..." 
                            class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium resize-none"></textarea>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-end gap-3">
                    <button type="button" onclick="toggleModal('addBudgetProjectModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-6 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition">Save Project</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add/Edit Supplier Modal -->
    <div id="addSupplierModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <!-- Modal Header -->
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight" id="supplierModalTitle">Add Supplier</h2>
                    <p class="text-sm text-zinc-500 mt-1">Register a new supplier to your database for procurement activities.</p>
                </div>
                <button onclick="toggleModal('addSupplierModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <!-- Modal Body -->
            <form id="supplierForm" onsubmit="saveSupplier(event)" class="flex-1 flex flex-col overflow-hidden">
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar pt-6">
                    <input type="hidden" id="supplier_id" name="supplier_id">
                    
                    <!-- All Fields in 2-Column Grid -->
                    <div class="space-y-4">
                        <!-- Row 1 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Company / Supplier Name <span class="text-rose-500">*</span></label>
                                <input type="text" id="supplier_company_name" name="company_name" required 
                                    placeholder="e.g., ABC Trading Corporation" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Business Type <span class="text-rose-500">*</span></label>
                                <select id="supplier_business_type" name="business_type" required 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="">Select Business Type</option>
                                    <option value="Sole Proprietorship">Sole Proprietorship</option>
                                    <option value="Partnership">Partnership</option>
                                    <option value="Corporation">Corporation</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Row 2 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Business Address <span class="text-rose-500">*</span></label>
                                <input type="text" id="supplier_business_address" name="business_address" required 
                                    placeholder="Complete business address" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Barangay</label>
                                <input type="text" id="supplier_barangay" name="barangay" 
                                    placeholder="Barangay" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 3 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">City / Municipality</label>
                                <input type="text" id="supplier_city_municipality" name="city_municipality" 
                                    placeholder="City/Municipality" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Province</label>
                                <input type="text" id="supplier_province" name="province" 
                                    placeholder="Province" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 4 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Contact Person <span class="text-rose-500">*</span></label>
                                <input type="text" id="supplier_contact_person" name="contact_person" required 
                                    placeholder="Full name" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Mobile Number <span class="text-rose-500">*</span></label>
                                <input type="tel" id="supplier_mobile_number" name="mobile_number" required 
                                    placeholder="09XX XXX XXXX" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 5 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Email Address</label>
                                <input type="email" id="supplier_email_address" name="email_address" 
                                    placeholder="supplier@email.com" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">TIN (Tax Identification Number) <span class="text-rose-500">*</span></label>
                                <input type="text" id="supplier_tin" name="tin" required 
                                    placeholder="XXX-XXX-XXX-XXX" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium font-mono">
                            </div>
                        </div>
                        
                        <!-- Row 6 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">PhilGEPS Registered? <span class="text-rose-500">*</span></label>
                                <select id="supplier_philgeps_registered" name="philgeps_registered" required onchange="togglePhilGEPSNumber(this.value)"
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="no">No</option>
                                    <option value="yes">Yes</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">PhilGEPS Number</label>
                                <input type="text" id="supplier_philgeps_number" name="philgeps_number" 
                                    placeholder="Required if registered" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 7 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">VAT Registered?</label>
                                <select id="supplier_vat_registered" name="vat_registered" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="no">No</option>
                                    <option value="yes">Yes</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Status</label>
                                <select id="supplier_status" name="status" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Row 8 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Line of Business</label>
                                <input type="text" id="supplier_line_of_business" name="line_of_business" 
                                    placeholder="Goods / Services offered" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Bank Name</label>
                                <input type="text" id="supplier_bank_name" name="bank_name" 
                                    placeholder="Bank name" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 9 -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Bank Account Number</label>
                                <input type="text" id="supplier_bank_account_no" name="bank_account_no" 
                                    placeholder="Account number" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium font-mono">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Years in Business</label>
                                <input type="number" id="supplier_years_in_business" name="years_in_business" min="0"
                                    placeholder="Number of years" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                            </div>
                        </div>
                        
                        <!-- Row 10 (Remarks - full width) -->
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Remarks</label>
                            <input type="text" id="supplier_remarks" name="remarks" 
                                placeholder="Additional notes" 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none font-medium">
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-end gap-3">
                    <button type="button" onclick="toggleModal('addSupplierModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-10 py-3 rounded-full bg-black text-white text-sm font-bold hover:bg-zinc-800 transition-all flex items-center gap-2 group">
                        Save Supplier
                        <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Supplier Upload Files Modal -->
    <div id="uploadSupplierFilesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Upload Supplier Documents</h2>
                    <p class="text-sm text-zinc-500 mt-1">Upload registration documents and certifications.</p>
                </div>
                <button onclick="toggleModal('uploadSupplierFilesModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                <!-- Existing Files Section -->
                <div>
                    <h3 class="text-sm font-semibold text-zinc-900 uppercase tracking-wider flex items-center gap-2 mb-3">
                        <i data-lucide="folder-open" class="w-4 h-4 text-zinc-400"></i>
                        Attached Files
                    </h3>
                    <div id="uploadSupplierFileList" class="space-y-3">
                        <!-- File list injected via JS -->
                        <p class="text-sm text-zinc-500 italic">No files attached yet.</p>
                    </div>
                </div>

                <!-- Upload Section -->
                <form onsubmit="handleSupplierFileUpload(event)" method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="upload_supplier_files" value="1">
                    <input type="hidden" name="upload_supplier_id" id="upload_supplier_id">
                    <input type="hidden" name="upload_supplier_ids" id="upload_supplier_ids">
                    
                    <h3 class="text-sm font-semibold text-zinc-900 uppercase tracking-wider flex items-center gap-2">
                        <i data-lucide="upload-cloud" class="w-4 h-4 text-zinc-400"></i>
                        Upload New
                    </h3>

                    <div class="space-y-1.5">
                        <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Document Type</label>
                        <select name="document_type" id="supplier_document_type" class="w-full bg-zinc-50 border border-zinc-200 rounded-2xl px-5 py-4 text-sm focus:bg-white focus:border-black transition-all outline-none appearance-none font-medium">
                            <option value="BIR Registration">BIR Registration</option>
                            <option value="DTI Registration">DTI Registration</option>
                            <option value="SEC Registration">SEC Registration</option>
                            <option value="Mayor's Permit">Mayor's Permit</option>
                            <option value="PhilGEPS Certificate">PhilGEPS Certificate</option>
                            <option value="Valid ID">Valid ID</option>
                            <option value="Business Permit">Business Permit</option>
                            <option value="Tax Clearance">Tax Clearance</option>
                            <option value="Other">Other</option>
                            <option value="General">General</option>
                        </select>
                    </div>

                    <div class="border-2 border-dashed border-zinc-200 rounded-2xl p-8 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-zinc-50 hover:border-zinc-300 transition relative group">
                        <input type="file" name="files[]" id="supplierFileInput" multiple required class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                        <div class="w-16 h-16 rounded-full bg-zinc-100 group-hover:bg-zinc-200 flex items-center justify-center mb-4 text-zinc-400 group-hover:text-zinc-600 transition">
                            <i data-lucide="plus" class="w-8 h-8"></i>
                        </div>
                        <p class="text-sm font-medium text-zinc-900">Click to browse or drag files here</p>
                        <p class="text-xs text-zinc-500 mt-1">Supports PDF, PNG, JPG, DOCX (Max 10MB)</p>
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" onclick="closeUploadSupplierModal()" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Done</button>
                        <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                            <i data-lucide="upload" class="w-4 h-4"></i>
                            Upload Files
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Supplier View Files Modal -->
    <div id="viewSupplierFilesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[80vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Supplier Documents</h2>
                    <p class="text-sm text-zinc-500 mt-1">View or download supplier registration documents.</p>
                </div>
                <button onclick="toggleModal('viewSupplierFilesModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="supplierFileListContainer" class="flex-1 overflow-y-auto p-8 custom-scrollbar">
                <!-- Content injected via JS -->
                <p class="text-center text-zinc-500 py-8">Loading files...</p>
            </div>
            <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end bg-zinc-50/50">
                <button type="button" onclick="toggleModal('viewSupplierFilesModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Close</button>
            </div>
        </div>
    </div>

    <!-- Account Settings Modal -->
    <div id="accountSettingsModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-xl max-h-[85vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Account Settings</h2>
                    <p class="text-sm text-zinc-500 mt-1">Manage your profile and security settings.</p>
                </div>
                <button onclick="toggleModal('accountSettingsModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form action="../users/update_profile.php" method="POST" enctype="multipart/form-data" class="flex-1 flex flex-col overflow-hidden">
                <?php require_once '../../includes/csrf.php'; echo csrfField(); ?>
                <input type="hidden" name="update_profile" value="1">
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                    <!-- Profile Picture Section -->
                    <div class="flex items-center gap-6 pb-6 border-b border-zinc-100">
                        <div class="relative group">
                            <div class="w-20 h-20 rounded-2xl bg-zinc-100 overflow-hidden border border-zinc-200">
                                <img id="profilePreview" src="<?php echo htmlspecialchars($current_user_avatar); ?>" alt="Profile" class="w-full h-full object-cover">
                            </div>
                            <label for="profile_pic" class="absolute -bottom-2 -right-2 w-8 h-8 rounded-lg bg-black text-white flex items-center justify-center cursor-pointer hover:bg-zinc-800 transition-all">
                                <i data-lucide="camera" class="w-4 h-4"></i>
                                <input type="file" name="profile_pic" id="profile_pic" accept="image/*" class="hidden" onchange="previewImage(this)">
                            </label>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900">Profile Picture</h3>
                            <p class="text-xs text-zinc-500 mt-1">JPG, WebP or PNG. Max 2MB.</p>
                        </div>
                    </div>

                    <!-- Personal Info -->
                    <div class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Full Name</label>
                            <input type="text" name="full_name" value="<?php echo htmlspecialchars($current_user_name); ?>" required 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-black transition-all">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Email Address</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($current_user_email); ?>" required 
                                class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-black transition-all">
                        </div>
                    </div>

                    <!-- Security -->
                    <div class="pt-2 space-y-4">
                        <h3 class="text-sm font-semibold text-zinc-900 flex items-center gap-2">
                            <i data-lucide="shield" class="w-4 h-4 text-zinc-400"></i>
                            Change Password
                        </h3>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">New Password</label>
                                <input type="password" name="new_password" placeholder="••••••••" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-black transition-all">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Confirm</label>
                                <input type="password" name="confirm_password" placeholder="••••••••" 
                                    class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-black transition-all">
                            </div>
                        </div>
                    </div>

                    <!-- User Directory -->
                    <?php if (is_admin()): ?>
                    <div class="pt-4 border-t border-zinc-100">
                        <h3 class="text-sm font-semibold text-zinc-900 flex items-center gap-2 mb-3">
                            <i data-lucide="users" class="w-4 h-4 text-zinc-400"></i>
                            User Directory
                        </h3>
                        <button type="button" onclick="toggleModal('accountSettingsModal'); toggleModal('credentialsModal');" class="w-full px-4 py-3 rounded-xl border border-zinc-200 bg-zinc-50 hover:bg-white hover:border-zinc-300 transition-all flex items-center gap-3 text-sm text-zinc-700 hover:text-zinc-900">
                            <i data-lucide="key" class="w-4 h-4 text-zinc-400"></i>
                            <span>View User Credentials</span>
                            <i data-lucide="chevron-right" class="w-4 h-4 text-zinc-400 ml-auto"></i>
                        </button>
                        <p class="text-xs text-zinc-500 mt-2 ml-1">Directory of authorized administrators and users.</p>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-end gap-3">
                    <button type="button" onclick="toggleModal('accountSettingsModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                        <i data-lucide="save" class="w-4 h-4"></i>
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Logout Confirmation Modal -->
    <div id="logoutConfirmationModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-rose-50 flex items-center justify-center text-rose-500">
                        <i data-lucide="log-out" class="w-6 h-6"></i>
                </div>
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Confirm Logout</h2>
                        <p class="text-sm text-zinc-500 mt-1">Are you sure you want to log out?</p>
            </div>
                </div>
                <button onclick="toggleModal('logoutConfirmationModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-8">
                <p class="text-sm text-zinc-600 text-center leading-relaxed">You will be signed out of your account and redirected to the login page.</p>
            </div>
            <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between gap-3">
                <button onclick="toggleModal('logoutConfirmationModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                <a href="../../logout.php" class="px-8 py-2.5 rounded-full bg-rose-600 text-white text-sm font-medium hover:bg-rose-700 transition shadow-lg shadow-rose-200 flex items-center gap-2">
                    <i data-lucide="log-out" class="w-4 h-4"></i>
                    Yes, Logout
                </a>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteConfirmationModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-rose-50 flex items-center justify-center text-rose-500">
                        <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                </div>
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Delete Activity?</h2>
                        <p class="text-sm text-zinc-500 mt-1">This action cannot be undone</p>
            </div>
                </div>
                <button onclick="toggleModal('deleteConfirmationModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-8">
                <p id="deleteModalMessage" class="text-sm text-zinc-600 text-center leading-relaxed">Are you sure you want to delete the selected procurement activity? All associated files will be permanently removed.</p>
            </div>
            <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between gap-3">
                <button onclick="toggleModal('deleteConfirmationModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                <button onclick="confirmDeleteProcurement()" class="px-8 py-2.5 rounded-full bg-rose-600 text-white text-sm font-medium hover:bg-rose-700 transition shadow-lg shadow-rose-200 flex items-center gap-2">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                    Yes, Delete
                </button>
            </div>
        </div>
    </div>

    <!-- Supplier Delete Confirmation Modal -->
    <div id="deleteSupplierConfirmationModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-rose-50 flex items-center justify-center text-rose-500">
                        <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                </div>
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Delete Supplier?</h2>
                        <p class="text-sm text-zinc-500 mt-1">This action cannot be undone</p>
            </div>
                </div>
                <button onclick="toggleModal('deleteSupplierConfirmationModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-8">
                <p id="deleteSupplierModalMessage" class="text-sm text-zinc-600 text-center leading-relaxed">Are you sure you want to delete the selected supplier? All associated data will be permanently removed.</p>
            </div>
            <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between gap-3">
                <button onclick="toggleModal('deleteSupplierConfirmationModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                <button onclick="confirmDeleteSuppliers()" class="px-8 py-2.5 rounded-full bg-rose-600 text-white text-sm font-medium hover:bg-rose-700 transition shadow-lg shadow-rose-200 flex items-center gap-2">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                    Yes, Delete
                </button>
            </div>
        </div>
    </div>

    <!-- Import Data Modal -->
    <div id="viewImportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Import Data</h2>
                    <p class="text-sm text-zinc-500 mt-1">Upload a CSV or Excel file to import activities.</p>
                </div>
                <button onclick="toggleModal('viewImportModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form action="actions/import.php" method="POST" enctype="multipart/form-data" class="p-8 space-y-6">
                <input type="hidden" name="redirect_to" value="<?php echo basename($_SERVER['PHP_SELF']); ?>">
                <div class="border-2 border-dashed border-zinc-200 rounded-2xl p-10 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-zinc-50 hover:border-zinc-300 transition relative group">
                    <input type="file" id="importFileInput" name="csv_file" accept=".csv, .xlsx, .xls" required class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                    <div class="w-16 h-16 rounded-full bg-emerald-50 group-hover:bg-emerald-100 flex items-center justify-center mb-4 text-emerald-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="upload-cloud" class="w-8 h-8"></i>
                    </div>
                    <p class="text-sm font-medium text-zinc-900" id="importFilePlaceholder">Click to browse or drag file here</p>
                    <p class="text-xs text-zinc-500 mt-1" id="importFileDetail">Supports CSV and Excel (Max 10MB)</p>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button" onclick="toggleModal('viewImportModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                        <i data-lucide="upload" class="w-4 h-4"></i>
                        Import Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Procurement Journey Modal (New Workflow) -->
    <div id="procurementJourneyModal" class="fixed inset-0 bg-black/60 backdrop-blur-md z-[150] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-7xl h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-500">
            <!-- Modal Header -->
            <div class="px-8 py-5 border-b border-zinc-100 flex items-center justify-between bg-white">
                <div>
                    <div class="flex items-center gap-3 mb-0.5">
                         <h2 id="journeyPRNumber" class="text-2xl font-bold text-zinc-900 tracking-tight leading-none uppercase">Supplier Name</h2>
                         <span id="journeyPhaseBadge" class="px-2 py-0.5 rounded-md bg-zinc-100 text-zinc-600 text-[9px] font-bold uppercase tracking-widest">Planning</span>
                    </div>
                    <p id="journeyActivityTitle" class="text-zinc-500 text-sm font-medium">Activity Name</p>
                </div>
                <div class="flex items-center gap-6">
                    <div class="text-right hidden md:block">
                        <p class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest mb-1.5">Overall Progress</p>
                        <div class="flex items-center gap-3 bg-zinc-50 px-3 py-2 rounded-xl border border-zinc-100">
                            <div class="w-32 bg-zinc-200 h-1.5 rounded-full overflow-hidden">
                                <div id="journeyProgressBar" class="bg-black h-full transition-all duration-1000" style="width: 10%"></div>
                            </div>
                            <span id="journeyProgressPercent" class="text-sm font-black text-zinc-900">10%</span>
                        </div>
                    </div>
                    <button onclick="toggleModal('procurementJourneyModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>

            <!-- Modal Body Container -->
            <div class="flex-1 overflow-hidden flex flex-col md:flex-row bg-zinc-50/30">
                <!-- Left Sidebar: Step Navigation (Visual Journey) -->
                <div class="w-full md:w-80 border-r border-zinc-100 bg-white overflow-y-auto no-scrollbar p-6">
                    <div class="space-y-1" id="journeyStepList">
                        <!-- Steps injected via JS -->
                    </div>
                </div>

                <!-- Main Content Area: Step Details & File Management -->
                <div class="flex-1 overflow-y-auto p-6 custom-scrollbar bg-white/50 backdrop-blur-sm">
                    <div id="journeyStepDetails" class="max-w-3xl mx-auto space-y-6">
                        <!-- Step Details injected via JS -->
                        <div class="flex flex-col items-center justify-center h-full text-center py-20">
                            <i data-lucide="loader-2" class="w-12 h-12 animate-spin text-zinc-300 mb-4"></i>
                            <p class="text-zinc-500 font-medium">Loading Journey Details...</p>
                        </div>
                    </div>
                </div>

                <!-- Right Sidebar: Audit Trail & Summary -->
                <div class="w-80 border-l border-zinc-100 bg-white overflow-y-auto no-scrollbar p-6 hidden lg:block">
                    <div class="space-y-6">
                        <div>
                            <h4 class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest mb-4">Activity Summary</h4>
                            <dl class="space-y-4">
                                <div>
                                    <dt class="text-[10px] text-zinc-400 uppercase font-semibold">ABC Amount</dt>
                                    <dd id="summaryABC" class="text-sm font-bold text-zinc-900">PhP 0.00</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] text-zinc-400 uppercase font-semibold">Procurement Mode</dt>
                                    <dd id="summaryMode" class="text-sm font-bold text-zinc-900">SVP</dd>
                                </div>
                                <div>
                                    <dt class="text-[10px] text-zinc-400 uppercase font-semibold">Category</dt>
                                    <dd id="summaryCategory" class="text-sm font-bold text-zinc-900">Goods</dd>
                                </div>
                            </dl>
                        </div>
                        
                        <div class="pt-6 border-t border-zinc-100">
                            <h4 class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest mb-4">Audit Trail</h4>
                            <div id="journeyAuditTrail" class="space-y-6">
                                <!-- Logs injected via JS -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Edit Technical Specification Modal -->
    <div id="editTechSpecsModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[250] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-4xl max-h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-white">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Technical Specifications</h2>
                    <p class="text-sm text-zinc-500 mt-1">Define the technical requirements for this procurement.</p>
                </div>
                <button onclick="toggleModal('editTechSpecsModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-black">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-8">
                <!-- 1. Agency & Project Overview -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-blue-500 pl-3 uppercase tracking-wider">1. Basic Information</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5 col-span-2">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">End-User/Implementing Unit</label>
                            <input type="text" id="ts_end_user_unit" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5 col-span-2">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Project/Activity Name</label>
                            <input type="text" id="ts_project_name" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                    </div>
                </section>

                <!-- 2. Technical Requirements -->
                <section class="space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-blue-500 pl-3 uppercase tracking-wider">2. Technical Requirements</h3>
                        <button type="button" onclick="addTechSpecRow()" class="text-[10px] font-bold text-blue-600 hover:text-blue-700 flex items-center gap-1">
                            <i data-lucide="plus" class="w-3 h-3"></i> Add Row
                        </button>
                    </div>
                    <div class="overflow-x-auto border border-zinc-100 rounded-2xl">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-zinc-50/50">
                                    <th class="p-4 text-[10px] font-bold text-zinc-500 uppercase tracking-wider border-b border-zinc-100">Item Description</th>
                                    <th class="p-4 text-[10px] font-bold text-zinc-500 uppercase tracking-wider border-b border-zinc-100">Statement of Compliance</th>
                                    <th class="p-4 w-12 border-b border-zinc-100"></th>
                                </tr>
                            </thead>
                            <tbody id="techSpecTableBody" class="divide-y divide-zinc-100">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 3. Other Terms & Conditions -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-blue-500 pl-3 uppercase tracking-wider">3. Terms & Conditions</h3>
                    <div class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Delivery Period</label>
                            <input type="text" id="ts_delivery_period" placeholder="e.g. 30 calendar days from receipt of PO" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Warranty</label>
                            <input type="text" id="ts_warranty" placeholder="e.g. 1 Year on parts and services" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Other Requirements</label>
                            <textarea id="ts_others" placeholder="Enter other specific requirements..." class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-3 text-sm focus:bg-white focus:border-black transition-all outline-none h-32 resize-none"></textarea>
                        </div>
                    </div>
                </section>

                <!-- 4. Signatures -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-blue-500 pl-3 uppercase tracking-wider">4. Signatures</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Prepared By</label>
                            <input type="text" id="ts_prepared_by" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Approved By</label>
                            <input type="text" id="ts_approved_by" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                    </div>
                </section>
            </div>

            <div class="px-8 py-6 bg-zinc-50 border-t border-zinc-100 flex items-center justify-end gap-3">
                <button onclick="toggleModal('editTechSpecsModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                <button onclick="saveTechSpecsData()" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                    <i data-lucide="check" class="w-4 h-4"></i> Save Specification
                </button>
            </div>
        </div>
    </div>

    <!-- Edit Market Scoping Data Modal -->
    <div id="editMarketScopingModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[250] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-4xl max-h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-white">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Market Scoping Form</h2>
                    <p class="text-sm text-zinc-500 mt-1">Fill out the details for the procurement market analysis.</p>
                </div>
                <button onclick="toggleModal('editMarketScopingModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-black">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-8">
                <!-- 1. Agency Information -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-purple-500 pl-3 uppercase tracking-wider">1. Agency Information</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5 col-span-2">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Name of Procuring Entity</label>
                            <input type="text" id="ms_agency_name" value="Department of Information and Communications Technology" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">End-User/Implementing Unit</label>
                            <input type="text" id="ms_end_user_unit" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Representative Name & Designation</label>
                            <input type="text" id="ms_rep_name" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                    </div>
                </section>

                <!-- 2. Project Overview -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-purple-500 pl-3 uppercase tracking-wider">2. Project Overview</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5 col-span-2">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Procurement Title</label>
                            <input type="text" id="ms_proc_title" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Estimated Budget (ABC)</label>
                            <input type="text" id="ms_est_budget" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Expected Delivery Date</label>
                            <input type="text" id="ms_delivery_date" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none" placeholder="e.g. 30 Days after PO">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Scoping Period From</label>
                            <input type="month" id="ms_period_from" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Scoping Period To</label>
                            <input type="month" id="ms_period_to" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                    </div>
                </section>

                <!-- 3. Activities -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-purple-500 pl-3 uppercase tracking-wider">3. Activities Conducted</h3>
                    <p class="text-[10px] text-zinc-500 italic">This confirms that market scoping activities were conducted in accordance with Section 10 of Republic Act No. 12009.</p>
                    
                    <div class="overflow-x-auto border border-zinc-200 rounded-xl">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-zinc-50 text-[10px] uppercase font-bold text-zinc-600 border-b border-zinc-200">
                                    <th class="p-3 text-center w-16 border-r border-zinc-200">Check</th>
                                    <th class="p-3 border-r border-zinc-200 w-1/3">Activity/ies Conducted</th>
                                    <th class="p-3 w-1/2">Documentation (as may be applicable)</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs divide-y divide-zinc-200">
                                <?php 
                                $ms_activities_full = [
                                    [
                                        "Participation in summits, fora, or conferences",
                                        "Highlights of consultations or meetings/ Proof of Attendance/ Reports"
                                    ],
                                    [
                                        "Review of technical, financial, or market/scientific reports",
                                        "Reports / Summaries/ Screenshots / Brochures / Publications, Market Analysis Report or similar document/ Online Product Reviews"
                                    ],
                                    [
                                        "Review of product or service brochures, marketing materials, industry journals and publications or related materials",
                                        "Reports / Summaries/ Screenshots / Brochures / Publications/ Online Product Reviews"
                                    ],
                                    [
                                        "Price sourcing for quotations or cost estimates from suppliers, contractors, or consultants",
                                        "Price quotations/ Canvass sheets/ Online Product Reviews"
                                    ],
                                    [
                                        "Use of data from PhilGEPS or agency websites",
                                        "Reports / Summaries/ Screenshots, Price quotations/ Canvass sheets/ PhilGEPS Postings/ Online Product Reviews"
                                    ],
                                    [
                                        "Other analogous market scoping activity/ies undertaken:",
                                        ""
                                    ]
                                ];
                                foreach($ms_activities_full as $i => $row):
                                ?>
                                <tr class="hover:bg-zinc-50/50">
                                    <td class="p-3 text-center border-r border-zinc-200">
                                        <input type="checkbox" id="ms_act_<?php echo $i+1; ?>" class="ms-activity-check w-4 h-4 rounded border-zinc-300 accent-black">
                                    </td>
                                    <td class="p-3 border-r border-zinc-200 text-zinc-700 font-medium">
                                        <?php echo $row[0]; ?>
                                        <?php if ($i === 5): // "Other" input ?>
                                            <input type="text" id="ms_act_other_val" class="mt-1 w-full border-b border-zinc-300 text-xs focus:border-black outline-none px-1 py-0.5 bg-transparent" placeholder="Specify...">
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-3 text-zinc-500 italic text-[11px]">
                                        <?php echo $row[1]; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="bg-blue-50/50 p-4 rounded-xl border border-blue-100 text-[10px] text-zinc-600 space-y-2">
                        <p><strong>Notes:</strong></p>
                        <p>i. The market scoping activities shall be identified and undertaken at the option of the End-User or Implementing Unit based on its needs and objectives.</p>
                        <p>ii. The list of supporting documents in the Documentation column is not exclusive and may include other documents that may be gathered by the End-User or Implementing Unit pertinent to the activity/ies conducted.</p>
                    </div>
                </section>

                <!-- 4. Results -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-purple-500 pl-3 uppercase tracking-wider">4. Market Scoping Results</h3>
                    <p class="text-[10px] text-zinc-500 italic text-justify">Indicate recommendations in the column provided based on the results of the market scoping activities undertaken. These recommendations shall be considered in the development of a comprehensive and realistic PPMP.</p>

                    <div class="overflow-x-auto border border-zinc-200 rounded-xl">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-zinc-50 text-[10px] uppercase font-bold text-zinc-600 border-b border-zinc-200">
                                    <th class="p-3 w-1/3 border-r border-zinc-200">Parameters</th>
                                    <th class="p-3 w-1/6 border-r border-zinc-200 text-center">Considered?<br><span class="text-[9px] font-normal lowercase">(Yes/No/ NA)</span></th>
                                    <th class="p-3 w-1/2 text-center">Recommendations based on the Market Scoping<br><span class="text-[9px] font-normal lowercase">(Attach additional documents if necessary)</span></th>
                                </tr>
                            </thead>
                            <tbody class="text-xs divide-y divide-zinc-200">
                                <?php 
                                $ms_params = [
                                    "a" => ["title" => "Project Cost Estimate", "desc" => "[Does the cost estimate align with current market prices?]"],
                                    "b" => ["title" => "Project Design and Specification", "desc" => "[Does available supplier/s meet technical and financial requirements?]"],
                                    "c" => ["title" => "Technical Criteria", "desc" => "[Does the market support the proposed technical requirements?]"],
                                    "d" => ["title" => "Delivery Lead Time", "desc" => "[Are the timelines for delivery feasible?]"],
                                    "e" => ["title" => "Storage and Warehousing Requirements", "desc" => "[Can the storage/warehousing needs be met considering specific conditions like temperature, humidity, and handling?]"],
                                    "f" => ["title" => "Identified Risk/s", "desc" => "[Were there any market risks identified? (e.g., limited suppliers, price volatility)]"]
                                ];
                                foreach($ms_params as $key => $param):
                                ?>
                                <tr class="group hover:bg-zinc-50/50">
                                    <td class="p-3 border-r border-zinc-200 align-top">
                                        <p class="font-bold text-zinc-800"><?php echo $key; ?>. <?php echo $param['title']; ?></p>
                                        <p class="text-[10px] text-zinc-500 italic mt-1"><?php echo $param['desc']; ?></p>
                                    </td>
                                    <td class="p-3 border-r border-zinc-200 align-top">
                                        <select id="ms_res_<?php echo $key; ?>_cons" class="w-full bg-zinc-50 border border-zinc-200 rounded px-2 py-1.5 text-xs font-semibold focus:border-black outline-none transition-all cursor-pointer">
                                            <option value="Yes">Yes</option>
                                            <option value="No">No</option>
                                            <option value="Not Applicable">N/A</option>
                                        </select>
                                    </td>
                                    <td class="p-3 align-top">
                                        <textarea id="ms_res_<?php echo $key; ?>_rec" class="w-full bg-transparent border border-zinc-200 rounded-lg p-2 text-xs focus:border-black focus:bg-white outline-none resize-none h-24 transition-colors" placeholder="Type recommendation here..."></textarea>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 5. Signatures -->
                <section class="space-y-4">
                    <h3 class="text-sm font-bold text-zinc-900 border-l-4 border-purple-500 pl-3 uppercase tracking-wider">5. Signatures</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Prepared By (Name & Designation)</label>
                            <input type="text" id="ms_prepared_by" value="JAYKEE M. ABA-A (Project Development Officer I)" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest ml-1">Approved By (Name & Designation)</label>
                            <input type="text" id="ms_approved_by" value="ENGR. ELIZALDE S. RAMOS, JR. (SDS-Provincial Officer)" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:bg-white focus:border-black transition-all outline-none">
                        </div>
                    </div>
                </section>
            </div>

            <div class="px-8 py-6 bg-zinc-50 border-t border-zinc-100 flex items-center justify-end gap-3">
                <button onclick="toggleModal('editMarketScopingModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                <button onclick="saveMarketScopingData()" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition flex items-center gap-2">
                    <i data-lucide="check" class="w-4 h-4"></i> Save Template Data
                </button>
            </div>
        </div>
    </div>

    <!-- Market Scoping Template Modal -->
    <div id="marketScopingTemplateModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-5xl h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-4 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50 relative z-10">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-50 flex items-center justify-center text-purple-600">
                        <i data-lucide="file-text" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-zinc-900 leading-tight">Market Scoping Template</h2>
                        <p class="text-[10px] text-zinc-500 font-medium uppercase tracking-wider">Preview Mode</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="document.getElementById('marketScopingFrame').contentWindow.print()" class="px-4 py-2 bg-zinc-900 text-white rounded-full text-xs font-bold hover:bg-black transition flex items-center gap-2 shadow-lg shadow-zinc-200">
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print / Save as PDF
                    </button>
                    <button onclick="toggleModal('marketScopingTemplateModal')" class="p-2 transition-all text-zinc-400 hover:text-zinc-900">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>
            <div class="flex-1 bg-zinc-100 overflow-hidden relative">
                <iframe id="marketScopingFrame" src="actions/market_scoping_print.php" class="w-full h-full border-none"></iframe>
            </div>
        </div>
    </div>

    <script>
        const isAdmin = <?php echo is_admin() ? 'true' : 'false'; ?>;
        const visibleActivities = <?php echo json_encode($rows); ?>;
        // Checkbox Logic
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.row-checkbox');
        const actionBar = document.getElementById('actionBar');
        const selectedCount = document.getElementById('selectedCount');
        const STORAGE_KEY = 'spark_selected_activities';

        // Load selection on page load (only if tracker table exists)
        if (selectAll && actionBar && selectedCount && checkboxes.length > 0) {
            window.addEventListener('load', () => {
                const stored = localStorage.getItem(STORAGE_KEY);
                if (stored) {
                    const ids = JSON.parse(stored);
                    let hasChecked = false;
                    checkboxes.forEach(cb => {
                        if (ids.includes(cb.value)) {
                            cb.checked = true;
                            hasChecked = true;
                        }
                    });
                    if (hasChecked) {
                        updateActionBar(false); // Don't save inside restore to prevent loops/redundancy checks
                    }
                }
            });
        }

        function saveSelection() {
            const checked = Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
            if (checked.length > 0) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(checked));
            } else {
                localStorage.removeItem(STORAGE_KEY);
            }
        }

        function updateActionBar(shouldSave = true) {
            if (!actionBar || !selectedCount) return;
            const checked = document.querySelectorAll('.row-checkbox:checked');
            if (checked.length > 0) {
                actionBar.classList.remove('hidden');
                actionBar.classList.add('flex');
                selectedCount.textContent = checked.length;
            } else {
                actionBar.classList.add('hidden');
                actionBar.classList.remove('flex');
            }
            
            if (shouldSave) saveSelection();
        }

        if (selectAll && checkboxes.length > 0) {
            selectAll.addEventListener('change', () => {
                checkboxes.forEach(cb => cb.checked = selectAll.checked);
                updateActionBar();
            });
    
            checkboxes.forEach(cb => {
                cb.addEventListener('change', () => {
                    const checked = document.querySelectorAll('.row-checkbox:checked');
                    selectAll.checked = checked.length === checkboxes.length;
                    updateActionBar();
                });
            });
        }

        function deselectAll() {
            if (!selectAll || !checkboxes.length) return;
            checkboxes.forEach(cb => cb.checked = false);
            selectAll.checked = false;
            updateActionBar();
            localStorage.removeItem(STORAGE_KEY); // Explicitly clear
        }

        // Dropdown Logic
        function toggleDropdown(id) {
            const dropdown = document.getElementById(id);
            const allDropdowns = ['filterDropdown', 'importExportDropdown'];
            
            allDropdowns.forEach(d => {
                if (d !== id) document.getElementById(d).classList.add('hidden');
            });
            
            if (dropdown) dropdown.classList.toggle('hidden');
        }

        // Modal Logic
        function toggleModal(id) {
            const modal = document.getElementById(id);
            if (!modal) return;
            
            if (modal.classList.contains('hidden')) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.body.style.overflow = 'hidden';
            } else {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                document.body.style.overflow = 'auto';

                // Refresh table if journey was closed (might have updated step)
                if (id === 'procurementJourneyModal' && window.needsRefresh) {
                    window.location.reload();
                }
            }
        }

        async function openJourneyModal(specificId = null) {
            let id = specificId;
            if (!id) {
                const ids = getSelectedIds();
                if (ids.length !== 1) {
                    alert('Please select exactly one procurement to view journey.');
                    return;
                }
                id = ids[0];
            }

            toggleModal('procurementJourneyModal');
            document.getElementById('journeyStepDetails').innerHTML = `
                <div class="flex flex-col items-center justify-center h-full text-center py-20">
                    <i data-lucide="loader-2" class="w-12 h-12 animate-spin text-zinc-300 mb-4"></i>
                    <p class="text-zinc-500 font-medium">Loading Journey Details...</p>
                </div>
            `;
            lucide.createIcons();

            try {
                const res = await fetch(`index.php?get_procurement_details=${id}`);
                const data = await res.json();
                if (data.error) throw new Error(data.error);

                renderJourney(data);
            } catch (err) {
                console.error(err);
                document.getElementById('journeyStepDetails').innerHTML = `<p class="text-rose-500 p-8 text-center font-medium">Error loading data: ${err.message}</p>`;
            }
        }

        function renderJourney(data) {
            const { procurement, files, logs, workflow } = data;
            const currentStep = parseInt(procurement.current_step);
            
            // Header Info
            document.getElementById('journeyPRNumber').textContent = procurement.supplier_name || procurement.pr_number;
            document.getElementById('journeyActivityTitle').textContent = procurement.activity_name;
            document.getElementById('journeyPhaseBadge').textContent = procurement.phase;
            
            // If it's the PR-number shown instead of supplier, let's keep it clean
            if (!procurement.supplier_name) {
                 document.getElementById('journeyPRNumber').classList.remove('uppercase');
            } else {
                 document.getElementById('journeyPRNumber').classList.add('uppercase');
            }
            
            const progress = Math.min(Math.round((currentStep / 13) * 100), 100);
            document.getElementById('journeyProgressBar').style.width = progress + '%';
            document.getElementById('journeyProgressPercent').textContent = progress + '%';

            // Sidebar Summary
            document.getElementById('summaryABC').textContent = 'PhP ' + parseFloat(procurement.abc).toLocaleString();
            document.getElementById('summaryMode').textContent = procurement.procurement_mode;
            document.getElementById('summaryCategory').textContent = procurement.procurement_category;

            // Audit Trail
            const trailContainer = document.getElementById('journeyAuditTrail');
            trailContainer.innerHTML = logs.map(log => `
                <div class="relative pl-6 pb-2 border-l border-zinc-100 last:border-0 last:pb-0">
                    <div class="absolute -left-1.5 top-0 w-3 h-3 rounded-full bg-zinc-200 border-2 border-white"></div>
                    <p class="text-[10px] font-bold text-zinc-900">${log.action}</p>
                    <p class="text-[10px] text-zinc-400 mt-0.5">${new Date(log.created_at).toLocaleString()}</p>
                </div>
            `).join('') || '<p class="text-[10px] text-zinc-400 italic">No activity logs yet.</p>';

            // Step List Navigation
            const stepList = document.getElementById('journeyStepList');
            stepList.innerHTML = Object.entries(workflow).map(([num, step]) => {
                const n = parseInt(num);
                let stateClass = "text-zinc-400 hover:bg-zinc-50";
                let icon = `<span class="w-6 h-6 rounded-full border border-zinc-200 flex items-center justify-center text-[10px] font-bold group-hover:border-zinc-400">${n}</span>`;
                
                // If currentStep is 14, step 13 is completed
                const isCompleted = n < currentStep || (n === 13 && currentStep === 14);
                const isCurrent = n === currentStep && currentStep <= 13;
                
                if (isCompleted) {
                    stateClass = "text-emerald-600 bg-emerald-50/30 font-semibold";
                    icon = `<div class="w-6 h-6 rounded-full bg-emerald-500 text-white flex items-center justify-center"><i data-lucide="check" class="w-3 h-3"></i></div>`;
                } else if (isCurrent) {
                    stateClass = "text-black bg-zinc-100 font-bold shadow-sm";
                    icon = `<span class="w-6 h-6 rounded-full bg-black text-white flex items-center justify-center text-[10px] font-bold">${n}</span>`;
                }

                return `
                    <button onclick="renderStepDetails(${n}, ${JSON.stringify(data).replace(/"/g, '&quot;')})" class="w-full flex items-center gap-4 px-4 py-3.5 rounded-2xl group transition-all duration-300 text-left ${stateClass}">
                        ${icon}
                        <div class="flex-1 min-w-0">
                            <p class="text-xs truncate transition-all leading-tight">${step.name}</p>
                            <p class="text-[9px] font-medium opacity-60 uppercase tracking-wider mt-0.5">${step.phase}</p>
                        </div>
                        ${n === currentStep ? '<i data-lucide="chevron-right" class="w-4 h-4 text-black"></i>' : ''}
                    </button>
                `;
            }).join('');

            // Render Current Step Details by default
            // If currentStep is 14 (step 13 completed), render step 13 instead
            renderStepDetails(Math.min(currentStep, 13), data);
            lucide.createIcons();
        }

        function renderStepDetails(stepNum, data) {
            const { procurement, files, workflow } = data;
            const step = workflow[stepNum];
            const currentStep = parseInt(procurement.current_step);
            const stepFiles = files.filter(f => parseInt(f.step_number) === stepNum);
            
            // If currentStep is 14, step 13 is completed
            const isCompleted = stepNum < currentStep || (stepNum === 13 && currentStep === 14);
            const isCurrent = stepNum === currentStep || (stepNum === 13 && currentStep === 14 && procurement.status === 'Completed');
            const isLocked = stepNum > currentStep && currentStep <= 13;
            let html = `
                <div class="animate-in fade-in slide-in-from-right-4 duration-500 h-full flex flex-col">
                    <div class="flex-1 space-y-5">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h3 class="text-xl font-bold text-zinc-900 tracking-tight">${step.name}</h3>
                                <p class="text-xs text-zinc-500 mt-0.5">${step.phase}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                ${isCompleted ? '<span class="px-3 py-1 bg-blue-50 text-blue-600 text-[10px] font-bold rounded-full uppercase tracking-widest flex items-center gap-1.5"><i data-lucide="check" class="w-3 h-3"></i> Step Completed</span>' : 
                                  isCurrent ? '<span class="px-3 py-1 bg-blue-50 text-blue-600 text-[10px] font-bold rounded-full uppercase tracking-widest flex items-center gap-1.5 animate-pulse"><i data-lucide="info" class="w-3 h-3"></i> Action Required</span>' : 
                                  '<span class="px-3 py-1 bg-zinc-50 text-zinc-400 text-[10px] font-bold rounded-full uppercase tracking-widest flex items-center gap-1.5"><i data-lucide="lock" class="w-3 h-3"></i> Locked</span>'}
                            </div>
                        </div>

                        <div class="p-5 bg-zinc-50/50 rounded-2xl border border-zinc-100/50 mb-6 space-y-4">
                            <h4 class="text-xs font-bold text-zinc-900 flex items-center gap-2">
                                <i data-lucide="paperclip" class="w-4 h-4 text-zinc-400"></i>
                                ${step.files.some(f => f.required) ? 'Required File Attachments' : 'File Attachments (Optional)'}
                            </h4>
                            
                            ${isCurrent ? `
                            <div class="space-y-4">
                                ${isAdmin ? `
                                <div id="step${stepNum}DropZone" class="border-2 border-dashed border-zinc-200 rounded-xl p-6 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-zinc-50 hover:border-zinc-300 transition relative group" 
                                     data-step-files='${JSON.stringify(step.files)}'
                                     onclick="document.getElementById('step${stepNum}FileInput').click()"
                                     ondrop="handleStepFileDrop(event, ${stepNum}, ${procurement.procurement_id})" 
                                     ondragover="event.preventDefault(); this.classList.add('border-blue-300', 'bg-blue-50/50');" 
                                     ondragleave="this.classList.remove('border-blue-300', 'bg-blue-50/50');">
                                    <div class="w-12 h-12 rounded-full bg-zinc-100 group-hover:bg-zinc-200 flex items-center justify-center mb-3 text-zinc-400 group-hover:text-zinc-600 transition">
                                        <i data-lucide="upload-cloud" class="w-6 h-6"></i>
                                    </div>
                                    <p class="text-sm font-medium text-zinc-900">Click to browse or drag files here</p>
                                    <p class="text-xs text-zinc-500 mt-1">Upload ${step.files.map(f => f.name).join(', ')} (Supports PDF, PNG, JPG, DOCX - Max 10MB)</p>
                                </div>
                                
                                <input type="file" id="step${stepNum}FileInput" name="files[]" multiple accept=".pdf,.png,.jpg,.jpeg,.docx" 
                                       class="hidden" onchange="handleStepFileUpload(${stepNum}, ${procurement.procurement_id}, this.files, ${JSON.stringify(step.files).replace(/"/g, '&quot;')})">
                                ` : `
                                <div class="border-2 border-dashed border-zinc-200 rounded-xl p-6 flex flex-col items-center justify-center text-center cursor-not-allowed opacity-50" 
                                     title="Only admins can upload files.">
                                    <div class="w-12 h-12 rounded-full bg-zinc-100 flex items-center justify-center mb-3 text-zinc-300">
                                        <i data-lucide="upload-cloud" class="w-6 h-6"></i>
                                    </div>
                                    <p class="text-sm font-medium text-zinc-400">Click to browse or drag files here</p>
                                    <p class="text-xs text-zinc-300 mt-1">Upload ${step.files.map(f => f.name).join(', ')} (Supports PDF, PNG, JPG, DOCX - Max 10MB)</p>
                                </div>
                                `}
                                
                                <div id="step${stepNum}UploadedFiles" class="space-y-2">
                                    ${stepFiles.length > 0 ? stepFiles.map(file => `
                                        <div class="flex items-center justify-between p-3 bg-white rounded-xl border border-blue-100">
                                            <div class="flex items-center gap-3 min-w-0">
                                                <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                                                    <i data-lucide="file-check" class="w-4 h-4"></i>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-bold text-zinc-900 truncate">${file.file_category}</p>
                                                    <p class="text-[10px] text-blue-500 mt-0.5">Uploaded: ${new Date(file.uploaded_at).toLocaleDateString()}</p>
                                                </div>
                                            </div>
                                            <a href="${file.filepath}" target="_blank" class="p-2 rounded-lg text-zinc-400 hover:text-black hover:bg-zinc-50 transition" title="Download File">
                                                        <i data-lucide="download" class="w-4 h-4"></i>
                                                    </a>
                                                    </div>
                                    `).join('') : '<p class="text-xs text-zinc-400 italic text-center py-2">No files uploaded yet</p>'}
                                            </div>
                                        </div>
                            ` : `
                            <div class="space-y-2">
                                ${stepFiles.length > 0 ? stepFiles.map(file => `
                                    <div class="flex items-center justify-between p-3 bg-white rounded-xl border border-blue-100">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                                                <i data-lucide="file-check" class="w-4 h-4"></i>
                            </div>
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-zinc-900 truncate">${file.file_category}</p>
                                                <p class="text-[10px] text-blue-500 mt-0.5">Uploaded: ${new Date(file.uploaded_at).toLocaleDateString()}</p>
                                            </div>
                                        </div>
                                        <a href="${file.filepath}" target="_blank" class="p-2 rounded-lg text-zinc-400 hover:text-black hover:bg-zinc-50 transition" title="Download File">
                                            <i data-lucide="download" class="w-4 h-4"></i>
                                        </a>
                                    </div>
                                `).join('') : '<p class="text-xs text-zinc-400 italic text-center py-2">No files uploaded</p>'}
                            </div>
                            `}
                        </div>

                        ${stepNum === 1 ? `
                        <div class="p-5 bg-amber-50/30 rounded-2xl border border-amber-100/50 mb-6 space-y-4">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-bold text-amber-900 flex items-center gap-2">
                                    <i data-lucide="check-circle-2" class="w-4 h-4 text-amber-600"></i>
                                    PPMP/APP Alignment Confirmation
                                </h4>
                            </div>
                            ${(() => {
                                const hasPPMP = stepFiles.find(f => f.file_category === 'PPMP File');
                                const hasAPP = stepFiles.find(f => f.file_category === 'APP File');
                                const hasFiles = hasPPMP || hasAPP;
                                const isConfirmed = procurement.ppmp_app_alignment_confirmed == 1;
                                
                                if (!hasFiles) {
                                    return '<p class="text-[10px] text-amber-700/70">No PPMP or APP files uploaded. Confirmation not required.</p>';
                                }
                                
                                return `
                                    <div class="space-y-3">
                                        <p class="text-[10px] text-amber-800 font-medium">
                                            ${hasPPMP && hasAPP ? 'Both PPMP and APP files are uploaded.' : hasPPMP ? 'PPMP file is uploaded.' : 'APP file is uploaded.'}
                                            Please confirm that the procurement items align with the uploaded ${hasPPMP && hasAPP ? 'PPMP/APP' : hasPPMP ? 'PPMP' : 'APP'} before proceeding.
                                        </p>
                                        <label class="flex items-center gap-3 cursor-pointer group">
                                            <input type="checkbox" id="alignmentConfirmationCheckbox" 
                                                ${isConfirmed ? 'checked' : ''}
                                                ${isCurrent ? 'onchange="saveAlignmentConfirmation(' + procurement.procurement_id + ', this.checked)"' : 'disabled'}
                                                class="w-4 h-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500 focus:ring-2 cursor-pointer ${isCurrent ? '' : 'opacity-50 cursor-not-allowed'}">
                                            <span class="text-xs font-medium text-amber-900 ${isCurrent ? 'group-hover:text-amber-700' : 'opacity-70'}">
                                                I confirm that the procurement items align with the uploaded ${hasPPMP && hasAPP ? 'PPMP/APP documents' : hasPPMP ? 'PPMP document' : 'APP document'}.
                                            </span>
                                        </label>
                                        ${isConfirmed ? '<p class="text-[10px] text-emerald-600 font-medium flex items-center gap-1.5"><i data-lucide="check-circle" class="w-3 h-3"></i> Alignment confirmed</p>' : ''}
                                    </div>
                                `;
                            })()}
                        </div>
                        ` : ''}

                        ${stepNum === 5 ? `
                        <div class="p-5 bg-blue-50/30 rounded-2xl border border-blue-100/50 mb-6 space-y-4">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-bold text-blue-900 flex items-center gap-2">
                                    <i data-lucide="hash" class="w-4 h-4 text-blue-500"></i>
                                    Enter PR Number
                                </h4>
                                ${procurement.pr_number && procurement.pr_number !== 'Waiting for numbered PR' ? '<span class="px-2 py-1 bg-blue-100 text-blue-600 text-[9px] font-bold rounded-lg uppercase tracking-widest">PR Numbered</span>' : ''}
                            </div>
                            <div class="flex gap-3">
                                <input type="text" id="stepPRNumberInput" placeholder="PR-YYYY-XXXX" 
                                    value="${procurement.pr_number === 'Waiting for numbered PR' ? '' : procurement.pr_number}"
                                    class="flex-1 bg-white border border-blue-100 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 transition-all">
                                <button onclick="saveProcurementField(${procurement.procurement_id}, 'pr_number', 'stepPRNumberInput', 5)" 
                                    class="px-5 py-2.5 bg-blue-600 text-white text-[10px] font-bold rounded-full hover:bg-blue-700 transition-all flex items-center gap-2 shadow-sm shadow-blue-100">
                                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                    Save
                                </button>
                            </div>
                        </div>
                        ` : ''}

                        ${stepNum === 7 ? `
                        <div class="p-5 bg-blue-50/30 rounded-2xl border border-blue-100/50 mb-6 space-y-4">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-bold text-blue-900 flex items-center gap-2">
                                    <i data-lucide="award" class="w-4 h-4 text-blue-500"></i>
                                    Identify Winner & Abstract
                                </h4>
                                ${procurement.supplier_name && procurement.abstract_number ? '<span class="px-2 py-1 bg-blue-100 text-blue-600 text-[9px] font-bold rounded-lg uppercase tracking-widest">Completed</span>' : ''}
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="space-y-2">
                                    <label class="text-[10px] font-bold text-blue-700 uppercase ml-1">Winning Supplier</label>
                                    <div class="relative">
                                        <select id="winningSupplierInput" 
                                            class="w-full bg-white border border-blue-100 rounded-xl pl-4 pr-10 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 transition-all appearance-none cursor-pointer">
                                            <option value="">Select a supplier...</option>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-blue-400 pointer-events-none"></i>
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <label class="text-[10px] font-bold text-blue-700 uppercase ml-1">Abstract Number</label>
                                    <input type="text" id="abstractNumberInput" placeholder="Abstract..." 
                                        value="${procurement.abstract_number || ''}"
                                        class="w-full bg-white border border-blue-100 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20 transition-all">
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button onclick="saveStep7Data(${procurement.procurement_id})" 
                                    class="px-5 py-2.5 bg-blue-600 text-white text-[10px] font-bold rounded-full hover:bg-blue-700 transition-all flex items-center gap-2 shadow-sm shadow-blue-100">
                                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                    Save
                                </button>
                            </div>
                        </div>
                        ` : ''}

                        ${stepNum === 8 ? `
                        <div class="p-5 bg-purple-50/30 rounded-2xl border border-purple-100/50 mb-6 space-y-4">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-bold text-purple-900 flex items-center gap-2">
                                    <i data-lucide="file-text" class="w-4 h-4 text-purple-500"></i>
                                    Enter JO / PO Number
                                </h4>
                                ${procurement.jo_po_number ? '<span class="px-2 py-1 bg-purple-100 text-purple-600 text-[9px] font-bold rounded-lg uppercase tracking-widest">Numbered</span>' : ''}
                            </div>
                            <div class="flex gap-3">
                                <input type="text" id="joPoNumberInput" placeholder="JO# or PO#..." 
                                    value="${procurement.jo_po_number || ''}"
                                    class="flex-1 bg-white border border-purple-100 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500/20 transition-all">
                                <button onclick="saveProcurementField(${procurement.procurement_id}, 'jo_po_number', 'joPoNumberInput', 8)" 
                                    class="px-5 py-2.5 bg-purple-600 text-white text-[10px] font-bold rounded-full hover:bg-purple-700 transition-all flex items-center gap-2 shadow-sm shadow-purple-100">
                                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                    Save
                                </button>
                            </div>
                        </div>
                        ` : ''}

                        <div class="flex flex-col items-center text-center gap-4 pt-6 pb-4 mt-auto">
                             <p class="text-[11px] text-zinc-400 max-w-sm leading-relaxed">
                                 ${isLocked ? 'Complete previous steps to unlock this stage.' : 
                                   isCompleted || procurement.status === 'Completed' ? 'This stage is completed and logged. Documents are archived.' : 
                                   stepNum === 13 ? 'Attach all mandatory documents above to complete the procurement process.' :
                                   'Attach all mandatory documents above to advance to the next step.'}
                             </p>
                             ${isCurrent && procurement.status !== 'Completed' ? `
                                 ${isAdmin ? `
                                 <button id="advanceBtn" onclick="advanceStep(${procurement.procurement_id}, ${stepNum}, ${JSON.stringify(step.files).replace(/"/g, '&quot;')}, ${JSON.stringify(stepFiles).replace(/"/g, '&quot;')})" 
                                     class="px-8 py-3 rounded-full bg-black text-white text-xs font-bold hover:bg-zinc-800 transition-all flex items-center gap-2.5 group">
                                     ${stepNum === 13 ? 'Done' : 'Next Step'}
                                     <i data-lucide="${stepNum === 13 ? 'check' : 'arrow-right'}" class="w-4 h-4 ${stepNum === 13 ? '' : 'group-hover:translate-x-1 transition-transform'}"></i>
                                 </button>
                                 ` : `
                                 <button type="button" disabled class="px-8 py-3 rounded-full bg-zinc-200 text-zinc-400 text-xs font-bold cursor-not-allowed flex items-center gap-2.5" title="Only admins can advance to the next step.">
                                     ${stepNum === 13 ? 'Done' : 'Next Step'}
                                     <i data-lucide="${stepNum === 13 ? 'check' : 'arrow-right'}" class="w-4 h-4"></i>
                                 </button>
                                 `}
                             ` : ''}
                        </div>
                    </div>

                    <!-- Hidden File Input for Journey Upload -->
                    <form id="journeyUploadForm" class="hidden">
                        <input type="file" id="journeyFileInput" name="files[]" onchange="handleJourneyFileSelected()">
                        <input type="hidden" name="upload_file" value="1">
                        <input type="hidden" id="journeyUploadStep" name="step_number">
                        <input type="hidden" id="journeyUploadCategory" name="file_category">
                        <input type="hidden" id="journeyUploadId" name="upload_procurement_id">
                        <input type="hidden" name="ajax" value="1">
                    </form>
                </div>
            `;
            
            document.getElementById('journeyStepDetails').innerHTML = html;
            lucide.createIcons();
            
            // Load suppliers for dropdown if step 7 is visible
            if (currentStep >= 7) {
                loadSuppliersForDropdown(procurement.supplier_name || '');
            }
        }

        let pendingAdvanceCheck = false;

        async function triggerJourneyUpload(step, category, id) {
            document.getElementById('journeyUploadStep').value = step;
            document.getElementById('journeyUploadCategory').value = category;
            document.getElementById('journeyUploadId').value = id;
            document.getElementById('journeyFileInput').click();
        }

        async function handleJourneyFileSelected() {
            const form = document.getElementById('journeyUploadForm');
            const formData = new FormData(form);
            const id = document.getElementById('journeyUploadId').value;

            try {
                // Show a mini loader in the UI if possible, or just standard alert
                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    window.needsRefresh = true;
                    // Re-fetch details to update UI
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Upload failed: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred during upload.');
            }
        }

        function handleStepFileDrop(e, stepNum, id) {
            e.preventDefault();
            if (!isAdmin) {
                alert('Only admins can upload files.');
                return;
            }
            const dropZone = document.getElementById(`step${stepNum}DropZone`);
            if (dropZone) {
                dropZone.classList.remove('border-blue-300', 'bg-blue-50/50');
            }
            
            const files = e.dataTransfer.files;
            if (files && files.length > 0) {
                // Get step file requirements from data attribute
                const stepFilesData = dropZone.getAttribute('data-step-files');
                if (stepFilesData) {
                    try {
                        const stepFiles = JSON.parse(stepFilesData);
                        handleStepFileUpload(stepNum, id, files, stepFiles);
                    } catch (err) {
                        console.error('Error parsing step files:', err);
                        alert('Error loading file requirements. Please try again.');
                    }
                } else {
                    // Fallback: fetch from server
                    fetch(`index.php?get_procurement_details=${id}`)
                        .then(res => res.json())
                        .then(data => {
                            if (data.workflow && data.workflow[stepNum] && data.workflow[stepNum].files) {
                                handleStepFileUpload(stepNum, id, files, data.workflow[stepNum].files);
                            }
                        })
                        .catch(err => {
                            console.error('Error fetching workflow:', err);
                            alert('Error loading file requirements. Please try again.');
                        });
                }
            }
        }

        async function handleStepFileUpload(stepNum, id, files, stepFileRequirements) {
            if (!isAdmin) {
                alert('Only admins can upload files.');
                return;
            }
            if (!files || files.length === 0) return;
            if (!stepFileRequirements || stepFileRequirements.length === 0) return;

            try {
                const uploadedFiles = [];
                const existingFiles = [];
                
                // First, get existing files to check which categories are already uploaded
                try {
                    const checkRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const checkData = await checkRes.json();
                    if (checkData.files) {
                        checkData.files.filter(f => parseInt(f.step_number) === stepNum).forEach(f => {
                            existingFiles.push(f.file_category);
                        });
                    }
                } catch (err) {
                    console.error('Error checking existing files:', err);
                }
                
                // Create a mapping of file requirements
                const fileRequirements = stepFileRequirements.map(f => f.name);
                const fileArray = Array.from(files);
                
                // Check if this is a step with multiple files that can be merged (Technical Specs, Canvass, Inspection, Delivery)
                const isSupplierStep = stepNum === 3 || stepNum === 6;
                const isMultiFileStep = stepNum === 9 || stepNum === 10; // Inspection, Delivery & Billing
                // Filter requirements that contain "supplier" or are part of supplier-related steps
                // Sort to ensure Supplier 1, 2, 3 order
                const supplierRequirements = isSupplierStep ? fileRequirements.filter(r => {
                    const rLower = r.toLowerCase();
                    return rLower.includes('supplier') || rLower.includes('canvass') || rLower.includes('quotation') || rLower.includes('technical');
                }).sort((a, b) => {
                    // Sort by supplier number: Supplier 1, 2, 3
                    const aLower = a.toLowerCase();
                    const bLower = b.toLowerCase();
                    const aNum = aLower.includes('supplier 1') || aLower.includes('supplier1') ? 1 : 
                                 aLower.includes('supplier 2') || aLower.includes('supplier2') ? 2 : 
                                 aLower.includes('supplier 3') || aLower.includes('supplier3') ? 3 : 0;
                    const bNum = bLower.includes('supplier 1') || bLower.includes('supplier1') ? 1 : 
                                 bLower.includes('supplier 2') || bLower.includes('supplier2') ? 2 : 
                                 bLower.includes('supplier 3') || bLower.includes('supplier3') ? 3 : 0;
                    return aNum - bNum;
                }) : [];
                
                // Track categories assigned in this batch to prevent duplicates
                const assignedCategoriesInBatch = [];
                // Track assigned supplier numbers for easier checking
                const assignedSupplierNums = [];
                
                // Upload each file and detect category based on filename or assign to missing categories
                for (let i = 0; i < fileArray.length; i++) {
                    const file = fileArray[i];
                    const fileName = file.name.toLowerCase();
                    let category = null;
                    
                    // Special handling for supplier steps (Technical Specs or Canvass)
                    if (isSupplierStep && supplierRequirements.length > 0) {
                        // For supplier steps, assign files in order: Supplier 1, 2, 3
                        // First check if filename already indicates supplier number
                        let supplierNum = null;
                        if (fileName.includes('supplier1') || fileName.includes('supplier 1') || (fileName.includes('1') && !fileName.includes('10') && !fileName.includes('11') && !fileName.includes('12'))) {
                            supplierNum = 1;
                        } else if (fileName.includes('supplier2') || fileName.includes('supplier 2') || (fileName.includes('2') && !fileName.includes('12') && !fileName.includes('20'))) {
                            supplierNum = 2;
                        } else if (fileName.includes('supplier3') || fileName.includes('supplier 3') || (fileName.includes('3') && !fileName.includes('13') && !fileName.includes('30'))) {
                            supplierNum = 3;
                        }
                        
                        if (supplierNum && !assignedSupplierNums.includes(supplierNum)) {
                            // Use the detected supplier number if not already assigned
                            category = supplierRequirements[supplierNum - 1] || supplierRequirements[0];
                            assignedSupplierNums.push(supplierNum);
                        } else if (!supplierNum) {
                            // Auto-assign based on available suppliers
                            // Find which supplier numbers are already taken (in database or in batch)
                            const takenSupplierNums = new Set();
                            
                            // Check existing files in database
                            existingFiles.forEach(existing => {
                                const existingLower = existing.toLowerCase();
                                if (existingLower.includes('supplier 1') || existingLower.includes('supplier1')) takenSupplierNums.add(1);
                                else if (existingLower.includes('supplier 2') || existingLower.includes('supplier2')) takenSupplierNums.add(2);
                                else if (existingLower.includes('supplier 3') || existingLower.includes('supplier3')) takenSupplierNums.add(3);
                            });
                            
                            // Add supplier numbers assigned in this batch
                            assignedSupplierNums.forEach(num => takenSupplierNums.add(num));
                            
                            // Find first available supplier number (1, 2, or 3)
                            let nextSupplierNum = null;
                            for (let num = 1; num <= 3; num++) {
                                if (!takenSupplierNums.has(num) && num <= supplierRequirements.length) {
                                    nextSupplierNum = num;
                                    break;
                                }
                            }
                            
                            if (nextSupplierNum) {
                                category = supplierRequirements[nextSupplierNum - 1];
                                assignedSupplierNums.push(nextSupplierNum);
                            } else {
                                // All slots taken, assign based on file index (cycle through)
                                const assignIndex = i % supplierRequirements.length;
                                category = supplierRequirements[assignIndex];
                            }
                        } else {
                            // Supplier number detected but already assigned, fall back to auto-assign
                            const takenSupplierNums = new Set(assignedSupplierNums);
                            existingFiles.forEach(existing => {
                                const existingLower = existing.toLowerCase();
                                if (existingLower.includes('supplier 1') || existingLower.includes('supplier1')) takenSupplierNums.add(1);
                                else if (existingLower.includes('supplier 2') || existingLower.includes('supplier2')) takenSupplierNums.add(2);
                                else if (existingLower.includes('supplier 3') || existingLower.includes('supplier3')) takenSupplierNums.add(3);
                            });
                            
                            let nextSupplierNum = null;
                            for (let num = 1; num <= 3; num++) {
                                if (!takenSupplierNums.has(num) && num <= supplierRequirements.length) {
                                    nextSupplierNum = num;
                                    break;
                                }
                            }
                            
                            if (nextSupplierNum) {
                                category = supplierRequirements[nextSupplierNum - 1];
                                assignedSupplierNums.push(nextSupplierNum);
                            } else {
                                const assignIndex = i % supplierRequirements.length;
                                category = supplierRequirements[assignIndex];
                            }
                        }
                        
                        // Track this category as assigned in the current batch (if not already tracked)
                        if (category && !assignedCategoriesInBatch.some(assigned => assigned.toLowerCase() === category.toLowerCase())) {
                            assignedCategoriesInBatch.push(category);
                        }
                    } else if (isMultiFileStep && fileRequirements.length > 0) {
                        // Special handling for multi-file steps (Inspection, Delivery & Billing)
                        // These steps have 2 files that can be merged into one
                        // Try to detect from filename first
                        let matched = false;
                        for (let req of fileRequirements) {
                            const reqLower = req.toLowerCase();
                            if (reqLower.includes('inspection') && fileName.includes('inspection')) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('iar') && fileName.includes('iar')) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('photo') && (fileName.includes('photo') || fileName.includes('image') || fileName.includes('img'))) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('delivery') && fileName.includes('delivery')) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('billing') && fileName.includes('billing')) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('invoice') && fileName.includes('invoice')) {
                                category = req;
                                matched = true;
                                break;
                            } else if (reqLower.includes('receipt') && fileName.includes('receipt') && !reqLower.includes('official')) {
                                category = req;
                                matched = true;
                                break;
                            }
                        }
                        
                        // If no match found, assign in order: first file to first requirement, second file to second requirement
                        if (!matched) {
                            // Find which requirements are available (not in database and not assigned in this batch)
                            const availableReqs = [];
                            for (let j = 0; j < fileRequirements.length; j++) {
                                const req = fileRequirements[j];
                                if (!existingFiles.includes(req) && !assignedCategoriesInBatch.includes(req)) {
                                    availableReqs.push({ index: j, name: req });
                                }
                            }
                            
                            // Assign to next available requirement, or use index if all are taken
                            if (availableReqs.length > 0) {
                                const assignIndex = Math.min(i, availableReqs.length - 1);
                                category = availableReqs[assignIndex].name;
                            } else {
                                // All slots taken, assign based on file index (cycle through)
                                const assignIndex = i % fileRequirements.length;
                                category = fileRequirements[assignIndex];
                            }
                            
                            // Track this category as assigned in the current batch
                            if (category) {
                                assignedCategoriesInBatch.push(category);
                            }
                        }
                    } else {
                        // Regular file matching logic for other steps
                        // Try to match filename with file requirements
                        for (let req of fileRequirements) {
                            const reqLower = req.toLowerCase();
                            // Check if filename contains key words from requirement
                            if (reqLower.includes('ppmp') && fileName.includes('ppmp')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('app') && fileName.includes('app')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('supplier 1') && (fileName.includes('supplier1') || fileName.includes('supplier 1') || (fileName.includes('1') && !fileName.includes('10') && !fileName.includes('11') && !fileName.includes('12')))) {
                                category = req;
                                break;
                            } else if (reqLower.includes('supplier 2') && (fileName.includes('supplier2') || fileName.includes('supplier 2') || (fileName.includes('2') && !fileName.includes('12') && !fileName.includes('20')))) {
                                category = req;
                                break;
                            } else if (reqLower.includes('supplier 3') && (fileName.includes('supplier3') || fileName.includes('supplier 3') || (fileName.includes('3') && !fileName.includes('13') && !fileName.includes('30')))) {
                                category = req;
                                break;
                            } else if (reqLower.includes('quotation') && fileName.includes('quotation')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('canvass') && fileName.includes('canvass')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('abstract') && fileName.includes('abstract')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('inspection') && fileName.includes('inspection')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('delivery') && fileName.includes('delivery')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('billing') && fileName.includes('billing')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('disbursement') && fileName.includes('disbursement')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('receipt') && fileName.includes('receipt')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('activity design') && fileName.includes('activity')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('technical') && fileName.includes('technical')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('market scoping') && fileName.includes('scoping')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('purchase request') && fileName.includes('purchase')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('job order') && fileName.includes('job')) {
                                category = req;
                                break;
                            } else if (reqLower.includes('post-activity') && fileName.includes('post')) {
                                category = req;
                                break;
                            }
                        }
                        
                        // If no match found, assign to first missing requirement
                        if (!category) {
                            for (let req of fileRequirements) {
                                if (!existingFiles.includes(req) && !uploadedFiles.find(f => f.category === req)) {
                                    category = req;
                                    break;
                                }
                            }
                            // If all requirements are filled, assign to first requirement
                            if (!category) {
                                category = fileRequirements[0];
                            }
                        }
                    }
                    
                    const formData = new FormData();
                    formData.append('upload_file', '1');
                    formData.append('upload_procurement_id', id);
                    formData.append('step_number', stepNum.toString());
                    formData.append('file_category', category);
                    formData.append('files[]', file);
                    formData.append('ajax', '1');
                    
                    const res = await fetch('index.php', { method: 'POST', body: formData });
                    const result = await res.json();
                    
                    if (result.success) {
                        uploadedFiles.push({ name: file.name, category: category, success: true });
                    } else {
                        uploadedFiles.push({ name: file.name, category: category, success: false, error: result.error });
                    }
                }
                
                // Show success/error messages
                const successCount = uploadedFiles.filter(f => f.success).length;
                const failCount = uploadedFiles.filter(f => !f.success).length;
                
                if (successCount > 0) {
                    window.needsRefresh = true;
                    // Re-fetch details to update UI
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                    
                    if (failCount > 0) {
                        alert(`${successCount} file(s) uploaded successfully. ${failCount} file(s) failed to upload.`);
                    }
                } else {
                    alert('Upload failed. Please try again.');
                }
                
                // Clear the file input
                const fileInput = document.getElementById(`step${stepNum}FileInput`);
                if (fileInput) {
                    fileInput.value = '';
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred during upload.');
            }
        }

        async function saveProcurementField(id, field, inputId, step) {
            const val = document.getElementById(inputId).value.trim();
            if (!val) {
                alert('Please enter a value.');
                return;
            }

            try {
                const formData = new FormData();
                formData.append('update_procurement_field', '1');
                formData.append('procurement_id', id);
                formData.append('field', field);
                formData.append('value', val);
                formData.append('step_number', step);

                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    window.needsRefresh = true;
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Failed to save: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred during save.');
            }
        }

        async function saveAlignmentConfirmation(id, confirmed) {
            try {
                const formData = new FormData();
                formData.append('update_alignment_confirmation', '1');
                formData.append('procurement_id', id);
                formData.append('confirmed', confirmed ? '1' : '0');

                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    window.needsRefresh = true;
                    // Reload the journey to update the UI
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Failed to save confirmation: ' + (result.error || 'Unknown error'));
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred while saving confirmation.');
            }
        }

        async function loadSuppliersForDropdown(selectedSupplierName = '') {
            try {
                const response = await fetch('index.php?get_all_suppliers=1');
                const result = await response.json();
                
                if (result.success && result.suppliers) {
                    const dropdown = document.getElementById('winningSupplierInput');
                    if (dropdown) {
                        // Clear existing options except the first one
                        dropdown.innerHTML = '<option value="">Select a supplier...</option>';
                        
                        // Add suppliers
                        result.suppliers.forEach(supplier => {
                            const option = document.createElement('option');
                            option.value = supplier.company_name;
                            option.textContent = supplier.company_name;
                            if (selectedSupplierName && supplier.company_name === selectedSupplierName) {
                                option.selected = true;
                            }
                            dropdown.appendChild(option);
                        });
                        
                        // If selectedSupplierName doesn't match any option, add it as a custom option
                        if (selectedSupplierName && !result.suppliers.find(s => s.company_name === selectedSupplierName)) {
                            const option = document.createElement('option');
                            option.value = selectedSupplierName;
                            option.textContent = selectedSupplierName + ' (not in list)';
                            option.selected = true;
                            dropdown.appendChild(option);
                        }
                    }
                }
            } catch (err) {
                console.error('Error loading suppliers:', err);
            }
        }

        async function saveStep7Data(id) {
            const supplier = document.getElementById('winningSupplierInput').value.trim();
            const abstract = document.getElementById('abstractNumberInput').value.trim();
            
            if (!supplier || !abstract) {
                alert('Please select a supplier and enter abstract number.');
                return;
            }

            try {
                // Save Supplier
                const formData1 = new FormData();
                formData1.append('update_procurement_field', '1');
                formData1.append('procurement_id', id);
                formData1.append('field', 'supplier_name');
                formData1.append('value', supplier);
                formData1.append('step_number', 7);
                await fetch('index.php', { method: 'POST', body: formData1 });

                // Save Abstract Number
                const formData2 = new FormData();
                formData2.append('update_procurement_field', '1');
                formData2.append('procurement_id', id);
                formData2.append('field', 'abstract_number');
                formData2.append('value', abstract);
                formData2.append('step_number', 7);
                const res = await fetch('index.php', { method: 'POST', body: formData2 });
                const result = await res.json();

                if (result.success) {
                    window.needsRefresh = true;
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Failed to save data.');
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred.');
            }
        }

        async function saveWinningSupplier(id) {
            const supplier = document.getElementById('winningSupplierInput').value.trim();
            if (!supplier) {
                alert('Please enter a supplier name.');
                return;
            }

            try {
                const formData = new FormData();
                formData.append('update_procurement_field', '1');
                formData.append('procurement_id', id);
                formData.append('field', 'supplier_name');
                formData.append('value', supplier);
                formData.append('step_number', 7);

                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    window.needsRefresh = true;
                    // Re-fetch details to update UI
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Failed to save supplier: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred during save.');
            }
        }

        async function advanceStep(id, currentStep, requiredFiles, uploadedFiles) {
            if (!isAdmin) {
                alert('Only admins can advance to the next step.');
                return;
            }
            // Validation: Check if all mandatory files are present
            const missing = requiredFiles.filter(req => req.required && !uploadedFiles.find(up => up.file_category === req.name));
            
            if (missing.length > 0) {
                alert('Cannot proceed. Missing mandatory files:\n' + missing.map(m => '- ' + m.name).join('\n'));
                return;
            }

            // Special validation for step 1: Check alignment confirmation if PPMP/APP files are uploaded
            if (currentStep === 1) {
                const hasPPMP = uploadedFiles.find(f => f.file_category === 'PPMP File');
                const hasAPP = uploadedFiles.find(f => f.file_category === 'APP File');
                const hasFiles = hasPPMP || hasAPP;
                
                if (hasFiles) {
                    // Fetch current procurement data to check confirmation status
                    try {
                        const res = await fetch(`index.php?get_procurement_details=${id}`);
                        const data = await res.json();
                        const isConfirmed = data.procurement.ppmp_app_alignment_confirmed == 1;
                        
                        if (!isConfirmed) {
                            alert('Cannot proceed. Please confirm that the procurement items align with the uploaded PPMP/APP documents before proceeding to the next step.');
                            return;
                        }
                    } catch (err) {
                        console.error('Error checking confirmation:', err);
                        alert('Error validating confirmation. Please try again.');
                        return;
                    }
                }
            }

            // Removed browser confirmation

            const btn = document.getElementById('advanceBtn');
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Processing...';
            lucide.createIcons();

            try {
                const formData = new FormData();
                formData.append('advance_procurement_step', '1');
                formData.append('procurement_id', id);
                formData.append('current_step', currentStep);

                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    window.needsRefresh = true;
                    // Update state and re-render
                    const updatedRes = await fetch(`index.php?get_procurement_details=${id}`);
                    const updatedData = await updatedRes.json();
                    renderJourney(updatedData);
                } else {
                    alert('Failed to advance: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = original;
                lucide.createIcons();
            }
        }

        function calculateTotal() {
            const male = parseInt(document.getElementById('male_count').value) || 0;
            const female = parseInt(document.getElementById('female_count').value) || 0;
            document.getElementById('total_participants').value = male + female;
        }

        function calculateEditTotal() {
            const male = parseInt(document.getElementById('edit_male_count').value) || 0;
            const female = parseInt(document.getElementById('edit_female_count').value) || 0;
            document.getElementById('edit_total_participants').value = male + female;
        }

        function getSelectedIds() {
            return Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
        }

        function updateAppReference(selectElement) {
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            const appRef = selectedOption.getAttribute('data-app-ref') || '';
            document.getElementById('add_app_reference').value = appRef;
        }

        function updateAppReferenceEdit(selectElement) {
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            const appRef = selectedOption.getAttribute('data-app-ref') || '';
            document.getElementById('edit_app_reference').value = appRef;
        }

        function filterProjectsByFiscalYear(formType) {
            const fiscalYearSelect = document.getElementById(formType === 'add' ? 'add_fiscal_year' : 'edit_fiscal_year');
            const projectSelect = document.getElementById(formType === 'add' ? 'add_project_id' : 'edit_project_id');
            const selectedFiscalYear = fiscalYearSelect.value;
            
            // Store current selection
            const currentValue = projectSelect.value;
            const currentAppRef = projectSelect.options[projectSelect.selectedIndex]?.getAttribute('data-app-ref') || '';
            
            // Filter options based on fiscal year
            for (let i = 1; i < projectSelect.options.length; i++) {
                const option = projectSelect.options[i];
                const optionFiscalYear = option.getAttribute('data-fiscal-year');
                
                if (optionFiscalYear === selectedFiscalYear) {
                    option.style.display = '';
                } else {
                    option.style.display = 'none';
                }
            }
            
            // Reset selection if current selection doesn't match fiscal year
            if (currentValue) {
                const selectedOption = projectSelect.options[projectSelect.selectedIndex];
                const selectedOptionFiscalYear = selectedOption?.getAttribute('data-fiscal-year');
                
                if (selectedOptionFiscalYear !== selectedFiscalYear) {
                    projectSelect.value = '';
                    if (formType === 'add') {
                        document.getElementById('add_app_reference').value = '';
                    } else {
                        document.getElementById('edit_app_reference').value = '';
                    }
                }
            }
        }

        function openEditModal() {
            const ids = getSelectedIds();
            if (ids.length !== 1) {
                alert('Please select exactly one procurement to edit.');
                return;
            }
            const id = ids[0];
            const activity = visibleActivities.find(a => a.procurement_id == id);
            
            if (activity) {
                document.getElementById('edit_procurement_id').value = activity.procurement_id;
                document.getElementById('edit_activity_name').value = activity.activity_name;
                document.getElementById('edit_abc').value = activity.abc;
                document.getElementById('edit_fiscal_year').value = activity.fiscal_year;
                document.getElementById('edit_procurement_category').value = activity.procurement_category;
                document.getElementById('edit_procurement_mode').value = activity.procurement_mode;
                document.getElementById('edit_pap_title').value = activity.pap_title;
                document.getElementById('edit_app_reference').value = activity.app_reference || '';

                // Filter projects by fiscal year first
                filterProjectsByFiscalYear('edit');

                // Set project dropdown based on app_reference
                const projectSelect = document.getElementById('edit_project_id');
                if (activity.app_reference) {
                    // Find matching project by app_reference
                    for (let i = 0; i < projectSelect.options.length; i++) {
                        const option = projectSelect.options[i];
                        if (option.getAttribute('data-app-ref') === activity.app_reference) {
                            projectSelect.value = option.value;
                            break;
                        }
                    }
                } else {
                    projectSelect.value = '';
                }

                toggleModal('editActivityModal');
            }
        }

        async function deleteProcurement() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;

            const msg = ids.length === 1 
                ? "Are you sure you want to delete this procurement? All associated files and logs will be permanently removed."
                : `Are you sure you want to delete these ${ids.length} procurements? This action cannot be undone and all data will be lost.`;

            document.getElementById('deleteModalMessage').textContent = msg;
            toggleModal('deleteConfirmationModal');
        }

        async function confirmDeleteProcurement() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;

            const btn = document.querySelector('#deleteConfirmationModal button[onclick="confirmDeleteProcurement()"]');
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Deleting...';
            lucide.createIcons();

            try {
                const formData = new FormData();
                formData.append('delete_procurement', '1');
                formData.append('procurement_ids', ids.join(','));

                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();

                if (result.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + result.error);
                    btn.disabled = false;
                    btn.innerHTML = original;
                    lucide.createIcons();
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred while deleting.');
                btn.disabled = false;
                btn.innerHTML = original;
                lucide.createIcons();
            }
        }

        window.currentServerFiles = [];

        function renderCombinedFiles() {
            const container = document.getElementById('uploadModalFileList');
            container.innerHTML = '';
            
            const fileInput = document.getElementById('fileInput');
            const pendingFiles = fileInput.files ? Array.from(fileInput.files) : [];
            
            if (window.currentServerFiles.length === 0 && pendingFiles.length === 0) {
                container.innerHTML = '<p class="text-sm text-zinc-500 italic">No files attached yet.</p>';
                return;
            }

            let html = '';
            
            // Render Server Files
            window.currentServerFiles.forEach(file => {
                html += `
                    <div class="flex items-center justify-between p-3 bg-zinc-50 rounded-lg border border-zinc-100 group">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-md bg-white border border-zinc-200 flex items-center justify-center text-zinc-500">
                                <i data-lucide="file" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-zinc-900 truncate max-w-[250px]">${file.filename}</p>
                                <p class="text-xs text-zinc-400">Uploaded: ${new Date(file.uploaded_at).toLocaleDateString()}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="${file.filepath}" target="_blank" download class="p-2 rounded-lg text-zinc-400 hover:text-black hover:bg-white transition" title="Download">
                                <i data-lucide="download" class="w-4 h-4"></i>
                            </a>
                            <button onclick="deleteFile(${file.id}, this)" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-white transition" title="Delete">
                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>
                `;
            });

            // Render Pending Files
            pendingFiles.forEach(file => {
                html += `
                    <div class="flex items-center justify-between p-3 bg-white border border-blue-100 ring-1 ring-blue-50 rounded-lg group animate-in fade-in slide-in-from-top-1">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-md bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-500">
                                <i data-lucide="upload" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-zinc-900 truncate max-w-[250px]">${file.name}</p>
                                <p class="text-xs text-blue-500 font-medium">Ready to Upload (${(file.size / 1024 / 1024).toFixed(2)} MB)</p>
                            </div>
                        </div>
                        <div class="p-2 text-blue-400">
                            <i data-lucide="hourglass" class="w-4 h-4"></i>
                        </div>
                    </div>
                `;
            });

            container.innerHTML = html;
            lucide.createIcons();
        }

        function openUploadModal() {
            const ids = getSelectedIds();
            if (ids.length === 0) {
                alert('Please select at least one procurement to upload files.');
                return;
            }

            // Set IDs
            document.getElementById('upload_procurement_id').value = ids[0];
            document.getElementById('upload_procurement_ids').value = ids.join(',');

            // Clear previous selection
            document.getElementById('fileInput').value = '';
            window.currentServerFiles = [];
            
            // Fetch existing files for these IDs
            fetch(`index.php?get_files=1&procurement_ids=${ids.join(',')}`)
                .then(res => res.json())
                .then(data => {
                    // Data is grouped by ID, flatten it for list
                    const flattened = [];
                    Object.values(data).forEach(group => {
                        if (group.files) flattened.push(...group.files);
                    });
                    window.currentServerFiles = flattened;
                    renderCombinedFiles();
                });

            toggleModal('uploadFilesModal');
        }

        async function handleFileUpload(e) {
            e.preventDefault();
            const form = e.target;
            const btn = form.querySelector('button[type="submit"]');
            const originalContent = btn.innerHTML;
            
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Uploading...';
            lucide.createIcons();

            const formData = new FormData(form);
            formData.append('ajax', '1');

            try {
                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    // Reset form
                    form.reset();
                    document.getElementById('fileInput').value = '';
                    
                    // Reset list to blank after upload
                    window.currentServerFiles = [];
                    renderCombinedFiles();
                    
                    // Add a tiny success animation/notification if wanted, 
                    // Refresh the list
                    const ids = getSelectedIds();
                    if (ids.length > 0) {
                        const response = await fetch(`index.php?get_files=1&procurement_ids=${ids.join(',')}`);
                        const data = await response.json();
                        const flattened = [];
                        Object.values(data).forEach(group => {
                            if (group.files) flattened.push(...group.files);
                        });
                        window.currentServerFiles = flattened;
                        renderCombinedFiles();
                    }
                } else {
                    alert('Upload failed: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred during upload.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalContent;
                lucide.createIcons();
            }
        }

        async function deleteFile(fileId, btn) {
            if (!confirm('Are you sure you want to delete this file?')) return;
            
            const formData = new FormData();
            formData.append('delete_file_id', fileId);
            formData.append('ajax', '1');

            try {
                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    // Update Manage Files list if it's open
                    const ids = getSelectedIds();
                    if (ids.length > 0) {
                        const response = await fetch(`index.php?get_files=1&procurement_ids=${ids.join(',')}`);
                        const data = await response.json();
                        const flattened = [];
                        Object.values(data).forEach(group => {
                            if (group.files) flattened.push(...group.files);
                        });
                        window.currentServerFiles = flattened;
                        renderCombinedFiles();
                    }
                    
                    // Update View Modal if open
                    const viewModal = document.getElementById('viewFilesModal');
                    if (!viewModal.classList.contains('hidden')) {
                        openViewModal();
                    }
                } else {
                    alert('Delete failed: ' + result.error);
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred while deleting the file.');
            }
        }

        function openViewModal() {
            const ids = getSelectedIds();
            if (ids.length === 0) {
                alert('Please select at least one procurement to view files.');
                return;
            }
            
            toggleModal('viewFilesModal');
            
            // Fetch files
            const container = document.getElementById('fileListContainer');
            container.innerHTML = '<p class="text-center text-zinc-500 py-8">Loading files...</p>';
            
            const params = ids.length > 1 ? `activity_ids=${ids.join(',')}` : `activity_id=${ids[0]}`;

            fetch(`?get_files=1&${params}`)
                .then(res => res.json())
                .then(data => {
                    if (Array.isArray(data) && data.length === 0) {
                        // Empty array (no files)
                        container.innerHTML = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
                        lucide.createIcons();
                        return;
                    }
                    
                    // Check if grouped response (for multiple IDs) or flat response (for single)
                    // My backend logic: if activity_ids is passed, returns Object { id: {activity_name, files: [] ...} }
                    // if activity_id is passed, returns Array [file, file]
                    
                    let html = '<div class="space-y-4">';
                    
                    if (ids.length > 1) {
                         // Grouped Response
                         const groups = Object.values(data); // Convert to array of group objects
                         if (groups.length === 0) {
                             container.innerHTML = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
                             return;
                         }

                         groups.forEach(group => {
                             html += `
                                <details class="group border border-zinc-200 rounded-xl overflow-hidden bg-white open:ring-2 open:ring-zinc-100 open:shadow-sm transition-all duration-300">
                                    <summary class="flex items-center justify-between p-4 cursor-pointer bg-zinc-50 hover:bg-zinc-100 transition">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-white border border-zinc-200 flex items-center justify-center text-zinc-500 shadow-sm">
                                                <i data-lucide="folder" class="w-4 h-4"></i>
                                            </div>
                                            <span class="font-medium text-zinc-900">${group.activity_name}</span>
                                        </div>
                                        <span class="text-xs font-semibold bg-zinc-200 text-zinc-600 px-2 py-1 rounded-full">${group.files ? group.files.length : 0} Files</span>
                                    </summary>
                                    <div class="p-4 bg-white border-t border-zinc-100 space-y-3">
                             `;
                             
                             if (group.files && group.files.length > 0) {
                                group.files.forEach(file => {
                                    html += renderFileItem(file);
                                });
                             } else {
                                 html += '<p class="text-sm text-zinc-400 italic">No files in this activity.</p>';
                             }

                             html += `</div></details>`;
                         });
                    } else {
                        // Single Response (Flat Array)
                        if (data.length === 0) {
                            html = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
                        } else {
                            data.forEach(file => {
                                html += renderFileItem(file);
                            });
                        }
                    }

                    html += '</div>';
                    container.innerHTML = html;
                    lucide.createIcons();
                })
                .catch(err => {
                    console.error(err);
                    container.innerHTML = '<p class="text-center text-rose-500 py-8">Error loading files.</p>';
                });
        }
        
        function renderFileItem(file) {
            return `
                <div class="flex items-center justify-between p-3 bg-zinc-50 rounded-lg border border-zinc-100 hover:border-zinc-300 transition group hover:shadow-sm">
                    <div class="flex items-center gap-3 overflow-hidden">
                        <div class="w-10 h-10 rounded-lg bg-white border border-zinc-200 flex items-center justify-center text-zinc-500 shrink-0">
                            <i data-lucide="file" class="w-5 h-5"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-zinc-900 truncate max-w-[200px] sm:max-w-xs" title="${file.filename}">${file.filename}</p>
                            <p class="text-xs text-zinc-400">${new Date(file.uploaded_at).toLocaleDateString()}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                         <a href="${file.filepath}" target="_blank" download class="p-2 rounded-lg text-zinc-400 hover:text-black hover:bg-white transition" title="Download">
                            <i data-lucide="download" class="w-4 h-4"></i>
                        </a>
                        <button onclick="deleteFile(${file.id}, this)" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 transition" title="Delete">
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                        </button>
                    </div>
                </div>
            `;
        }

        // Removed legacy wizard navigation logic as it is replaced by the 13-step visual journey
        function toggleTemplate(id, show) {
            const el = document.getElementById(id);
            if (!el) return;
            if (show) {
                el.classList.remove('hidden');
                el.classList.add('flex');
            } else {
                el.classList.add('hidden');
                el.classList.remove('flex');
            }
        }

        let tsMode = 'add';

        function addTechSpecRow(data = { description: '', compliance: 'Comply' }) {
            const tbody = document.getElementById('techSpecTableBody');
            const rowIdx = tbody.children.length;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="p-2">
                    <input type="text" class="ts-desc-input w-full bg-transparent border-none text-xs focus:ring-0" placeholder="e.g. 1 unit of Laptop..." value="${data.description}">
                </td>
                <td class="p-2">
                    <select class="ts-comp-input bg-transparent border-none text-xs font-bold focus:ring-0 outline-none w-full">
                        <option value="Comply" ${data.compliance === 'Comply' ? 'selected' : ''}>Comply</option>
                        <option value="Not Comply" ${data.compliance === 'Not Comply' ? 'selected' : ''}>Not Comply</option>
                    </select>
                </td>
                <td class="p-2 text-center">
                    <button type="button" onclick="this.closest('tr').remove()" class="text-zinc-300 hover:text-rose-500 transition">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);
            lucide.createIcons();
        }

        function editTechSpecs() {
            tsMode = 'add';
            const jsonStr = document.getElementById('add_tech_specs_json').value;
            loadTSDataToModal(jsonStr);
            toggleModal('editTechSpecsModal');
        }



        function loadTSDataToModal(jsonStr) {
            // Reset fields
            document.getElementById('techSpecTableBody').innerHTML = '';
            const fields = ['ts_end_user_unit', 'ts_project_name', 'ts_delivery_period', 'ts_warranty', 'ts_others', 'ts_prepared_by', 'ts_approved_by'];
            fields.forEach(id => {
                const el = document.getElementById(id);
                if(el) el.value = el.defaultValue || '';
            });

            if (jsonStr) {
                try {
                    const data = typeof jsonStr === 'string' ? JSON.parse(jsonStr) : jsonStr;
                    if(document.getElementById('ts_end_user_unit')) document.getElementById('ts_end_user_unit').value = data.end_user_unit || '';
                    if(document.getElementById('ts_project_name')) document.getElementById('ts_project_name').value = data.project_name || '';
                    if(document.getElementById('ts_delivery_period')) document.getElementById('ts_delivery_period').value = data.delivery_period || '';
                    if(document.getElementById('ts_warranty')) document.getElementById('ts_warranty').value = data.warranty || '';
                    if(document.getElementById('ts_others')) document.getElementById('ts_others').value = data.others || '';
                    if(document.getElementById('ts_prepared_by')) document.getElementById('ts_prepared_by').value = data.prepared_by || '';
                    if(document.getElementById('ts_approved_by')) document.getElementById('ts_approved_by').value = data.approved_by || '';
                    
                    if(data.requirements && Array.isArray(data.requirements)) {
                        data.requirements.forEach(req => addTechSpecRow(req));
                    }
                } catch(e) { console.error("TS JSON parse error", e); }
            } else {
                // Pre-fill
                const addName = document.getElementById('add_activity_name');
                if(document.getElementById('ts_project_name') && addName) document.getElementById('ts_project_name').value = addName.value || '';
                // Add one empty row
                addTechSpecRow();
            }
        }

        function saveTechSpecsData() {
            const requirements = [];
            const rows = document.getElementById('techSpecTableBody').querySelectorAll('tr');
            rows.forEach(row => {
                const desc = row.querySelector('.ts-desc-input').value;
                const comp = row.querySelector('.ts-comp-input').value;
                if(desc) requirements.push({ description: desc, compliance: comp });
            });

            const data = {
                end_user_unit: document.getElementById('ts_end_user_unit').value,
                project_name: document.getElementById('ts_project_name').value,
                delivery_period: document.getElementById('ts_delivery_period').value,
                warranty: document.getElementById('ts_warranty').value,
                others: document.getElementById('ts_others').value,
                prepared_by: document.getElementById('ts_prepared_by').value,
                approved_by: document.getElementById('ts_approved_by').value,
                requirements: requirements
            };

            const jsonStr = JSON.stringify(data);

            document.getElementById('add_tech_specs_json').value = jsonStr;
            const cb = document.querySelector('[name="technical_specs_done"]');
            cb.checked = true;
            toggleTemplate('techSpecsTemplate', true);
            toggleModal('editTechSpecsModal');
        }

        function downloadTechSpecs() {
            printTSData(document.getElementById('add_tech_specs_json').value);
        }



        function printTSData(jsonStr) {
            if (!jsonStr) {
                alert('Please edit and save the technical specifications first.');
                return;
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'actions/tech_specs_print.php';
            form.target = '_blank';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'data';
            input.value = typeof jsonStr === 'string' ? jsonStr : JSON.stringify(jsonStr);
            form.appendChild(input);

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }

        let msMode = 'add';

        function editMarketScoping() {
            msMode = 'add';
            const jsonStr = document.getElementById('add_market_scoping_json').value;
            loadMSDataToModal(jsonStr);
            toggleModal('editMarketScopingModal');
        }



        function loadMSDataToModal(jsonStr) {
            // Reset all fields first to prevent carryover
            const fields = [
                'ms_agency_name', 'ms_end_user_unit', 'ms_rep_name', 'ms_proc_title', 
                'ms_est_budget', 'ms_delivery_date', 'ms_period_from', 'ms_period_to', 
                'ms_prepared_by', 'ms_approved_by'
            ];
            fields.forEach(id => {
                const el = document.getElementById(id);
                if(el) el.value = el.defaultValue || '';
            });

            if (jsonStr) {
                try {
                    const data = typeof jsonStr === 'string' ? JSON.parse(jsonStr) : jsonStr;
                    if(document.getElementById('ms_agency_name')) document.getElementById('ms_agency_name').value = data.agency_name || '';
                    if(document.getElementById('ms_end_user_unit')) document.getElementById('ms_end_user_unit').value = data.end_user_unit || '';
                    if(document.getElementById('ms_rep_name')) document.getElementById('ms_rep_name').value = data.rep_name || '';
                    if(document.getElementById('ms_proc_title')) document.getElementById('ms_proc_title').value = data.proc_title || '';
                    if(document.getElementById('ms_est_budget')) document.getElementById('ms_est_budget').value = data.est_budget || '';
                    if(document.getElementById('ms_delivery_date')) document.getElementById('ms_delivery_date').value = data.delivery_date || '';
                    if(document.getElementById('ms_period_from')) document.getElementById('ms_period_from').value = data.period_from || '';
                    if(document.getElementById('ms_period_to')) document.getElementById('ms_period_to').value = data.period_to || '';
                    if(document.getElementById('ms_prepared_by')) document.getElementById('ms_prepared_by').value = data.prepared_by || '';
                    if(document.getElementById('ms_approved_by')) document.getElementById('ms_approved_by').value = data.approved_by || '';
                    
                    for(let i=1; i<=6; i++) {
                        const cb = document.getElementById('ms_act_' + i);
                        if(cb) cb.checked = data.activities?.[i-1] || false;
                    }
                    if(document.getElementById('ms_act_other_val')) document.getElementById('ms_act_other_val').value = data.activities_other || '';
                    
                    ['a','b','c','d','e','f'].forEach(key => {
                        const cons = document.getElementById('ms_res_' + key + '_cons');
                        const rec = document.getElementById('ms_res_' + key + '_rec');
                        if(data.results?.[key]) {
                            if(cons) cons.value = data.results[key].considered || 'Yes';
                            if(rec) rec.value = data.results[key].recommendations || '';
                        }
                    });
                } catch(e) { console.error("JSON parse error", e); }
            } else {
                // Pre-fill fields
                const addName = document.getElementById('add_activity_name');
                const addAbc = document.getElementById('add_abc');
                if(document.getElementById('ms_proc_title') && addName) document.getElementById('ms_proc_title').value = addName.value || '';
                if(document.getElementById('ms_est_budget') && addAbc) document.getElementById('ms_est_budget').value = addAbc.value || '';
            }
        }

        function saveMarketScopingData() {
            const data = {
                agency_name: document.getElementById('ms_agency_name').value,
                end_user_unit: document.getElementById('ms_end_user_unit').value,
                rep_name: document.getElementById('ms_rep_name').value,
                proc_title: document.getElementById('ms_proc_title').value,
                est_budget: document.getElementById('ms_est_budget').value,
                delivery_date: document.getElementById('ms_delivery_date').value,
                period_from: document.getElementById('ms_period_from').value,
                period_to: document.getElementById('ms_period_to').value,
                prepared_by: document.getElementById('ms_prepared_by').value,
                approved_by: document.getElementById('ms_approved_by').value,
                activities: Array.from(document.querySelectorAll('.ms-activity-check')).map(cb => cb.checked),
                activities_other: document.getElementById('ms_act_other_val') ? document.getElementById('ms_act_other_val').value : '',
                results: {}
            };
            
            ['a','b','c','d','e','f'].forEach(key => {
                data.results[key] = {
                    considered: document.getElementById('ms_res_' + key + '_cons').value,
                    recommendations: document.getElementById('ms_res_' + key + '_rec').value
                };
            });

            const jsonStr = JSON.stringify(data);

            document.getElementById('add_market_scoping_json').value = jsonStr;
            const cb = document.querySelector('[name="market_scoping_done"]');
            cb.checked = true;
            toggleTemplate('marketScopingTemplate', true);
            toggleModal('editMarketScopingModal');
        }

        function downloadMarketScoping() {
            printMSData(document.getElementById('add_market_scoping_json').value);
        }



        function printMSData(jsonStr) {
            if (!jsonStr) {
                alert('Please edit and save the template data first.');
                return;
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'actions/market_scoping_print.php';
            form.target = '_blank';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'data';
            input.value = typeof jsonStr === 'string' ? jsonStr : JSON.stringify(jsonStr);
            form.appendChild(input);

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }
        // openViewModal replaced below



        function exportData(type) {
            // currently type is 'csv' or 'excel', but since we use same export.php, we just pass params
            // if we need different handling later, we can check 'type'
            const params = new URLSearchParams(window.location.search);
            if(type) params.append('type', type); 
            window.location.href = 'actions/export.php?' + params.toString();
        }

        // Close dropdowns on outside click
        window.addEventListener('click', (e) => {
            if (!e.target.closest('#filterDropdownContainer') && 
                !e.target.closest('#importExportDropdownContainer') && 
                !e.target.closest('#notificationDropdownContainer') && 
                !e.target.closest('#profileDropdownContainer')) {
                document.getElementById('filterDropdown').classList.add('hidden');
                document.getElementById('importExportDropdown').classList.add('hidden');
                document.getElementById('notificationDropdown').classList.add('hidden');
                document.getElementById('profileDropdown')?.classList.add('hidden');
            }
        });

        function toggleNotifications() {
            const dropdown = document.getElementById('notificationDropdown');
            const isHidden = dropdown.classList.contains('hidden');
            
            // Close other dropdowns
            document.getElementById('profileDropdown')?.classList.add('hidden');
            document.getElementById('filterDropdown')?.classList.add('hidden');
            document.getElementById('importExportDropdown')?.classList.add('hidden');
            
            if (isHidden) {
                dropdown.classList.remove('hidden');
                loadNotifications();
            } else {
                dropdown.classList.add('hidden');
            }
        }

        function toggleDropdown(id) {
            const dropdown = document.getElementById(id);
            const allDropdowns = ['filterDropdown', 'importExportDropdown', 'notificationDropdown', 'profileDropdown'];
            
            allDropdowns.forEach(d => {
                const el = document.getElementById(d);
                if (d !== id && el) el.classList.add('hidden');
            });
            
            if (dropdown) dropdown.classList.toggle('hidden');
        }

        function loadNotifications() {
            const list = document.getElementById('notificationList');
            fetch('index.php?get_notifications=1')
                .then(res => res.json())
                .then(data => {
                    if (data.length === 0) {
                        list.innerHTML = `
                            <div class="p-8 text-center text-zinc-400">
                                <i data-lucide="bell-off" class="w-8 h-8 mx-auto mb-2 opacity-20"></i>
                                <p class="text-xs">No notifications yet</p>
                            </div>`;
                        lucide.createIcons();
                        return;
                    }

                    list.innerHTML = data.map(n => `
                        <div class="px-5 py-4 hover:bg-zinc-50 transition cursor-pointer relative ${n.is_read == 0 ? 'bg-blue-50/30' : ''}" onclick="markNotificationAsRead(${n.id})">
                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 ${getNotificationColor(n.type)}">
                                    <i data-lucide="${getNotificationIcon(n.type)}" class="w-4 h-4"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-2 mb-0.5">
                                        <p class="text-[13px] font-semibold text-zinc-900 truncate">${n.title}</p>
                                        <span class="text-[10px] text-zinc-400 whitespace-nowrap">${formatTime(n.created_at)}</span>
                                    </div>
                                    <p class="text-xs text-zinc-500 leading-relaxed">${n.message}</p>
                                </div>
                                ${n.is_read == 0 ? '<div class="w-1.5 h-1.5 bg-blue-600 rounded-full shrink-0 mt-1.5"></div>' : ''}
                            </div>
                        </div>
                    `).join('');
                    lucide.createIcons();
                });
        }

        function getNotificationIcon(type) {
            switch(type) {
                case 'success': return 'check-circle';
                case 'warning': return 'alert-triangle';
                case 'error': return 'x-circle';
                default: return 'info';
            }
        }

        function getNotificationColor(type) {
            switch(type) {
                case 'success': return 'bg-emerald-50 text-emerald-600';
                case 'warning': return 'bg-amber-50 text-amber-600';
                case 'error': return 'bg-rose-50 text-rose-600';
                default: return 'bg-blue-50 text-blue-600';
            }
        }

        function formatTime(timestamp) {
            const date = new Date(timestamp);
            const now = new Date();
            const diffInSeconds = Math.floor((now - date) / 1000);
            
            if (diffInSeconds < 60) return 'Just now';
            if (diffInSeconds < 3600) return Math.floor(diffInSeconds / 60) + 'm ago';
            if (diffInSeconds < 86400) return Math.floor(diffInSeconds / 3600) + 'h ago';
            return date.toLocaleDateString();
        }

        function markNotificationAsRead(id) {
            const formData = new FormData();
            formData.append('mark_as_read', '1');
            formData.append('id', id);
            
            fetch('index.php', { method: 'POST', body: formData })
                .then(() => {
                    loadNotifications();
                    updateBadge();
                });
        }

        function markAllNotificationsAsRead() {
            const formData = new FormData();
            formData.append('mark_as_read', 'all');
            
            fetch('index.php', { method: 'POST', body: formData })
                .then(() => {
                    loadNotifications();
                    updateBadge();
                });
        }

        function updateBadge() {
            fetch('index.php?get_notifications=1')
                .then(res => res.json())
                .then(data => {
                    const unread = data.filter(n => n.is_read == 0).length;
                    const badge = document.getElementById('notificationBadge');
                    if (unread > 0) {
                        if (!badge) {
                            const btn = document.querySelector('[onclick="toggleNotifications()"]');
                            const span = document.createElement('span');
                            span.id = 'notificationBadge';
                            span.className = 'absolute top-2 right-2.5 w-2 h-2 bg-red-500 rounded-full border border-black';
                            btn.appendChild(span);
                        } else {
                            badge.classList.remove('hidden');
                        }
                    } else if (badge) {
                        badge.remove();
                    }
                });
        }

        // File Input Change Listener
        const fileInput = document.getElementById('fileInput');

        if (fileInput) {
            fileInput.addEventListener('change', function(e) {
                renderCombinedFiles();
            });
        }

        // Supplier File Input Change Listener
        const supplierFileInput = document.getElementById('supplierFileInput');

        if (supplierFileInput) {
            supplierFileInput.addEventListener('change', function(e) {
                renderSupplierFiles();
            });
        }

        const importFileInput = document.getElementById('importFileInput');
        if (importFileInput) {
            importFileInput.addEventListener('change', function(e) {
                const placeholder = document.getElementById('importFilePlaceholder');
                const detail = document.getElementById('importFileDetail');
                if (this.files && this.files.length > 0) {
                    const file = this.files[0];
                    placeholder.textContent = file.name;
                    detail.textContent = (file.size / 1024).toFixed(2) + ' KB';
                    placeholder.classList.add('text-emerald-600');
                } else {
                    placeholder.textContent = 'Click to browse or drag file here';
                    detail.textContent = 'Supports CSV and Excel (Max 10MB)';
                    placeholder.classList.remove('text-emerald-600');
                }
            });
        }

        function toggleProfile() {
            const dropdown = document.getElementById('profileDropdown');
            const isHidden = dropdown.classList.contains('hidden');
            
            // Close other dropdowns
            document.getElementById('notificationDropdown')?.classList.add('hidden');
            document.getElementById('filterDropdown')?.classList.add('hidden');
            document.getElementById('importExportDropdown')?.classList.add('hidden');
            
            if (isHidden) {
                dropdown.classList.remove('hidden');
            } else {
                dropdown.classList.add('hidden');
            }
        }

        function previewImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('profilePreview').src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Budget Project Functions
        function editBudgetProject(project) {
            document.getElementById('budgetModalTitle').textContent = 'Edit Budget Project';
            document.getElementById('budget_project_id').value = project.project_id;
            document.getElementById('budget_project_name').value = project.project_name || '';
            document.getElementById('budget_fiscal_year').value = project.fiscal_year || new Date().getFullYear();
            document.getElementById('budget_estimated_budget').value = project.estimated_budget || '';
            document.getElementById('budget_ppmp_reference').value = project.ppmp_reference || '';
            document.getElementById('budget_app_reference').value = project.app_reference || '';
            document.getElementById('budget_description').value = project.description || '';
            toggleModal('addBudgetProjectModal');
        }

        function deleteBudgetProject(projectId) {
            if (!confirm('Are you sure you want to delete this project? This action cannot be undone.')) {
                return;
            }

            const formData = new FormData();
            formData.append('delete_budget_project', '1');
            formData.append('project_id', projectId);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Failed to delete project'));
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
            });
        }

        function saveBudgetProject(event) {
            event.preventDefault();
            
            const formData = new FormData(event.target);
            const projectId = document.getElementById('budget_project_id').value;
            
            if (projectId) {
                formData.append('update_budget_project', '1');
            } else {
                formData.append('add_budget_project', '1');
            }

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Failed to save project'));
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
            });
        }

        // Reset budget modal when opening for new project
        document.addEventListener('DOMContentLoaded', function() {
            const budgetModal = document.getElementById('addBudgetProjectModal');
            if (budgetModal) {
                const openButton = document.querySelector('[onclick*="addBudgetProjectModal"]');
                if (openButton) {
                    openButton.addEventListener('click', function() {
                        // Reset form for new project
                        document.getElementById('budgetModalTitle').textContent = 'Add Budget Project';
                        document.getElementById('budgetProjectForm').reset();
                        document.getElementById('budget_project_id').value = '';
                        document.getElementById('budget_fiscal_year').value = new Date().getFullYear();
                    });
                }
            }
        });

        // Supplier Functions
        function editSupplier(supplier) {
            document.getElementById('supplierModalTitle').textContent = 'Edit Supplier';
            document.getElementById('supplier_id').value = supplier.supplier_id;
            document.getElementById('supplier_company_name').value = supplier.company_name || '';
            document.getElementById('supplier_business_address').value = supplier.business_address || '';
            document.getElementById('supplier_barangay').value = supplier.barangay || '';
            document.getElementById('supplier_city_municipality').value = supplier.city_municipality || '';
            document.getElementById('supplier_province').value = supplier.province || '';
            document.getElementById('supplier_contact_person').value = supplier.contact_person || '';
            document.getElementById('supplier_mobile_number').value = supplier.mobile_number || '';
            document.getElementById('supplier_email_address').value = supplier.email_address || '';
            document.getElementById('supplier_tin').value = supplier.tin || '';
            document.getElementById('supplier_philgeps_registered').value = supplier.philgeps_registered == 1 ? 'yes' : 'no';
            document.getElementById('supplier_philgeps_number').value = supplier.philgeps_number || '';
            document.getElementById('supplier_business_type').value = supplier.business_type || '';
            document.getElementById('supplier_line_of_business').value = supplier.line_of_business || '';
            document.getElementById('supplier_status').value = supplier.status || 'Active';
            document.getElementById('supplier_vat_registered').value = supplier.vat_registered == 1 ? 'yes' : 'no';
            document.getElementById('supplier_bank_name').value = supplier.bank_name || '';
            document.getElementById('supplier_bank_account_no').value = supplier.bank_account_no || '';
            document.getElementById('supplier_years_in_business').value = supplier.years_in_business || '';
            document.getElementById('supplier_remarks').value = supplier.remarks || '';
            
            togglePhilGEPSNumber(supplier.philgeps_registered == 1 ? 'yes' : 'no');
            toggleModal('addSupplierModal');
        }

        function deleteSupplier(supplierId, companyName) {
            if (!confirm(`Are you sure you want to delete "${companyName}"? This action cannot be undone.`)) {
                return;
            }

            const formData = new FormData();
            formData.append('delete_supplier', '1');
            formData.append('supplier_id', supplierId);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Failed to delete supplier'));
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
            });
        }

        function saveSupplier(event) {
            event.preventDefault();
            
            const formData = new FormData(event.target);
            const supplierId = document.getElementById('supplier_id').value;
            
            if (supplierId) {
                formData.append('update_supplier', '1');
            } else {
                formData.append('add_supplier', '1');
            }

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Failed to save supplier'));
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
            });
        }

        function togglePhilGEPSNumber(value) {
            const philgepsNumberField = document.getElementById('supplier_philgeps_number');
            if (value === 'yes') {
                philgepsNumberField.setAttribute('required', 'required');
                philgepsNumberField.classList.remove('bg-zinc-50');
                philgepsNumberField.classList.add('bg-white');
            } else {
                philgepsNumberField.removeAttribute('required');
                philgepsNumberField.value = '';
                philgepsNumberField.classList.remove('bg-white');
                philgepsNumberField.classList.add('bg-zinc-50');
            }
        }

        // Reset supplier modal when opening for new supplier
        document.addEventListener('DOMContentLoaded', function() {
            const supplierModal = document.getElementById('addSupplierModal');
            if (supplierModal) {
                const openButton = document.querySelector('[onclick*="addSupplierModal"]');
                if (openButton) {
                    openButton.addEventListener('click', function() {
                        // Reset form for new supplier
                        document.getElementById('supplierModalTitle').textContent = 'Add Supplier';
                        document.getElementById('supplierForm').reset();
                        document.getElementById('supplier_id').value = '';
                        document.getElementById('supplier_philgeps_registered').value = 'no';
                        document.getElementById('supplier_status').value = 'Active';
                        document.getElementById('supplier_vat_registered').value = 'no';
                        togglePhilGEPSNumber('no');
                    });
                }
            }
        });

        // Supplier Checkbox Logic
        const selectAllSuppliers = document.getElementById('selectAllSuppliers');
        const supplierCheckboxes = document.querySelectorAll('.supplier-checkbox');
        const supplierActionBar = document.getElementById('supplierActionBar');
        const supplierSelectedCount = document.getElementById('supplierSelectedCount');

        function updateSupplierActionBar() {
            if (!supplierActionBar || !supplierSelectedCount) return;
            const checked = document.querySelectorAll('.supplier-checkbox:checked');
            if (checked.length > 0) {
                supplierActionBar.classList.remove('hidden');
                supplierActionBar.classList.add('flex');
                supplierSelectedCount.textContent = checked.length;
            } else {
                supplierActionBar.classList.add('hidden');
                supplierActionBar.classList.remove('flex');
            }
        }

        if (selectAllSuppliers && supplierCheckboxes.length > 0) {
            selectAllSuppliers.addEventListener('change', () => {
                supplierCheckboxes.forEach(cb => cb.checked = selectAllSuppliers.checked);
                updateSupplierActionBar();
            });

            supplierCheckboxes.forEach(cb => {
                cb.addEventListener('change', () => {
                    const checked = document.querySelectorAll('.supplier-checkbox:checked');
                    selectAllSuppliers.checked = checked.length === supplierCheckboxes.length;
                    updateSupplierActionBar();
                });
            });
        }

        function deselectAllSuppliers() {
            if (!selectAllSuppliers || !supplierCheckboxes.length) return;
            supplierCheckboxes.forEach(cb => cb.checked = false);
            selectAllSuppliers.checked = false;
            updateSupplierActionBar();
        }

        function getSelectedSupplierIds() {
            return Array.from(document.querySelectorAll('.supplier-checkbox:checked')).map(cb => cb.value);
        }

        function openEditSupplierModal() {
            const selectedIds = getSelectedSupplierIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one supplier to edit.');
                return;
            }
            if (selectedIds.length > 1) {
                alert('Please select only one supplier to edit.');
                return;
            }
            // Get supplier data from row data attribute
            const supplierId = selectedIds[0];
            const supplierRow = document.querySelector(`.supplier-checkbox[value="${supplierId}"]`).closest('tr');
            const supplierData = supplierRow.getAttribute('data-supplier');
            
            if (supplierData) {
                try {
                    const supplier = JSON.parse(supplierData);
                    editSupplier(supplier);
                } catch (e) {
                    console.error('Error parsing supplier data:', e);
                    alert('Error loading supplier data');
                }
            } else {
                alert('Supplier data not found');
            }
        }

        function openUploadSupplierModal() {
            const selectedIds = getSelectedSupplierIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one supplier to upload documents for.');
                return;
            }

            // Set IDs
            document.getElementById('upload_supplier_id').value = selectedIds[0];
            document.getElementById('upload_supplier_ids').value = selectedIds.join(',');

            // Clear previous selection and file list
            const fileInput = document.getElementById('supplierFileInput');
            if (fileInput) {
                fileInput.value = '';
                // Trigger change event to clear the display
                fileInput.dispatchEvent(new Event('change'));
            }
            document.getElementById('supplier_document_type').value = 'General';
            window.currentSupplierFiles = [];
            renderSupplierFiles();

            toggleModal('uploadSupplierFilesModal');
        }

        function openViewSupplierModal() {
            const selectedIds = getSelectedSupplierIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one supplier to view documents.');
                return;
            }
            
            toggleModal('viewSupplierFilesModal');
            
            // Fetch files
            const container = document.getElementById('supplierFileListContainer');
            container.innerHTML = '<p class="text-center text-zinc-500 py-8">Loading files...</p>';
            
            const params = selectedIds.length > 1 ? `supplier_ids=${selectedIds.join(',')}` : `supplier_id=${selectedIds[0]}`;

            fetch(`index.php?get_supplier_files=1&${params}`)
                .then(res => res.json())
                .then(data => {
                    if (Array.isArray(data) && data.length === 0) {
                        container.innerHTML = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
        lucide.createIcons();
                        return;
                    }
                    
                    let html = '<div class="space-y-4">';
                    
                    if (selectedIds.length > 1) {
                        // Grouped Response
                        const groups = Object.values(data);
                        if (groups.length === 0) {
                            container.innerHTML = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
                            lucide.createIcons();
                            return;
                        }

                        groups.forEach(group => {
                            html += `
                                <details class="group border border-zinc-200 rounded-xl overflow-hidden bg-white open:ring-2 open:ring-zinc-100 open:shadow-sm transition-all duration-300">
                                    <summary class="flex items-center justify-between p-4 cursor-pointer bg-zinc-50 hover:bg-zinc-100 transition">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-white border border-zinc-200 flex items-center justify-center text-zinc-500 shadow-sm">
                                                <i data-lucide="folder" class="w-4 h-4"></i>
                                            </div>
                                            <span class="font-medium text-zinc-900">${group.company_name || 'Supplier'}</span>
                                        </div>
                                        <span class="text-xs font-semibold bg-zinc-200 text-zinc-600 px-2 py-1 rounded-full">${group.files ? group.files.length : 0} Files</span>
                                    </summary>
                                    <div class="p-4 bg-white border-t border-zinc-100 space-y-3">
                             `;
                             
                             if (group.files && group.files.length > 0) {
                                group.files.forEach(file => {
                                    html += renderSupplierFileItem(file);
                                });
                             } else {
                                 html += '<p class="text-sm text-zinc-400 italic">No files for this supplier.</p>';
                             }

                             html += `</div></details>`;
                        });
                    } else {
                        // Single Response (Flat Array)
                        if (data.length === 0) {
                            html = '<div class="text-center py-8"><i data-lucide="file-x" class="w-12 h-12 text-zinc-300 mx-auto mb-3"></i><p class="text-zinc-500">No files attached.</p></div>';
                        } else {
                            data.forEach(file => {
                                html += renderSupplierFileItem(file);
                            });
                        }
                    }

                    html += '</div>';
                    container.innerHTML = html;
                    lucide.createIcons();
                })
                .catch(err => {
                    console.error(err);
                    container.innerHTML = '<div class="text-center py-8"><p class="text-rose-500">Error loading files.</p></div>';
                });
        }

        function renderSupplierFileItem(file) {
            const fileIcon = getFileIcon(file.file_type);
            const fileSize = file.file_size ? formatFileSize(file.file_size) : '';
            const uploadDate = file.uploaded_at ? new Date(file.uploaded_at).toLocaleDateString() : '';
            
            return `
                <div class="flex items-center justify-between p-3 bg-zinc-50 rounded-xl border border-zinc-100 hover:bg-white hover:border-zinc-200 transition">
                    <div class="flex items-center gap-3 flex-1 min-w-0">
                        <div class="w-10 h-10 rounded-lg bg-white border border-zinc-200 flex items-center justify-center shrink-0 text-zinc-500">
                            <i data-lucide="${fileIcon}" class="w-5 h-5"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-zinc-900 truncate">${file.filename || 'Unknown'}</p>
                            <div class="flex items-center gap-2 mt-0.5">
                                ${file.document_type ? `<span class="text-[10px] font-semibold text-zinc-400 uppercase">${file.document_type}</span>` : ''}
                                ${fileSize ? `<span class="text-[10px] text-zinc-400">${fileSize}</span>` : ''}
                                ${uploadDate ? `<span class="text-[10px] text-zinc-400">${uploadDate}</span>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="${file.filepath}" target="_blank" class="p-2 rounded-lg text-zinc-400 hover:text-blue-600 hover:bg-blue-50 transition" title="Download">
                            <i data-lucide="download" class="w-4 h-4"></i>
                        </a>
                        <button onclick="deleteSupplierFile(${file.id}, this)" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 transition" title="Delete">
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                        </button>
                    </div>
                </div>
            `;
        }

        function renderSupplierFiles() {
            const container = document.getElementById('uploadSupplierFileList');
            if (!container) return;
            
            const fileInput = document.getElementById('supplierFileInput');
            const pendingFiles = fileInput && fileInput.files ? Array.from(fileInput.files) : [];
            
            if (pendingFiles.length === 0) {
                container.innerHTML = '<p class="text-sm text-zinc-500 italic">No files attached yet.</p>';
                return;
            }

            let html = '';
            
            // Render Pending Files (files selected for upload)
            pendingFiles.forEach((file, index) => {
                const fileIcon = getFileIcon(file.name.split('.').pop());
                const fileSize = formatFileSize(file.size);
                const documentType = document.getElementById('supplier_document_type')?.value || 'General';
                
                html += `
                    <div class="flex items-center justify-between p-3 bg-white border border-blue-100 ring-1 ring-blue-50 rounded-xl group animate-in fade-in slide-in-from-top-1">
                        <div class="flex items-center gap-3 flex-1 min-w-0">
                            <div class="w-10 h-10 rounded-lg bg-blue-50 border border-blue-100 flex items-center justify-center shrink-0 text-blue-500">
                                <i data-lucide="upload" class="w-5 h-5"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-zinc-900 truncate">${file.name}</p>
                                <div class="flex items-center gap-2 mt-0.5">
                                    <span class="text-[10px] font-semibold text-zinc-400 uppercase">${documentType}</span>
                                    ${fileSize ? `<span class="text-[10px] text-zinc-400">${fileSize}</span>` : ''}
                                    <span class="text-[10px] text-blue-500 font-medium">Ready to upload</span>
                                </div>
                            </div>
                        </div>
                        <button onclick="removeSupplierFileFromList(${index})" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 transition shrink-0" title="Remove">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </button>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            lucide.createIcons();
        }

        function removeSupplierFileFromList(index) {
            const fileInput = document.getElementById('supplierFileInput');
            if (!fileInput || !fileInput.files) return;
            
            const dt = new DataTransfer();
            const files = Array.from(fileInput.files);
            
            files.forEach((file, i) => {
                if (i !== index) {
                    dt.items.add(file);
                }
            });
            
            fileInput.files = dt.files;
            renderSupplierFiles();
        }

        function closeUploadSupplierModal() {
            // Clear file input before closing
            const fileInput = document.getElementById('supplierFileInput');
            if (fileInput) {
                fileInput.value = '';
                fileInput.dispatchEvent(new Event('change'));
            }
            document.getElementById('supplier_document_type').value = 'General';
            toggleModal('uploadSupplierFilesModal');
        }

        function getFileIcon(fileType) {
            const type = fileType ? fileType.toLowerCase() : '';
            if (['pdf'].includes(type)) return 'file-text';
            if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(type)) return 'image';
            if (['doc', 'docx'].includes(type)) return 'file-text';
            if (['xls', 'xlsx'].includes(type)) return 'file-spreadsheet';
            return 'file';
        }

        function formatFileSize(bytes) {
            if (!bytes) return '';
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        async function handleSupplierFileUpload(e) {
            e.preventDefault();
            const form = e.target;
            const btn = form.querySelector('button[type="submit"]');
            const originalContent = btn.innerHTML;
            
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Uploading...';
            lucide.createIcons();

            const formData = new FormData(form);

            try {
                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    // Reset form
                    form.reset();
                    const fileInput = document.getElementById('supplierFileInput');
                    if (fileInput) {
                        fileInput.value = '';
                        // Trigger change event to clear the display
                        fileInput.dispatchEvent(new Event('change'));
                    }
                    
                    // Clear the file list in upload modal (don't show uploaded files)
                    window.currentSupplierFiles = [];
                    renderSupplierFiles();
                } else {
                    console.error('Upload failed:', result.error || 'Unknown error');
                    if (result.errors && result.errors.length > 0) {
                        console.error('Upload errors:', result.errors);
                    }
                }
            } catch (err) {
                console.error('An error occurred during upload:', err);
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalContent;
                lucide.createIcons();
            }
        }

        async function deleteSupplierFile(fileId, btn) {
            if (!confirm('Are you sure you want to delete this file?')) return;
            
            const originalHTML = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i>';
            lucide.createIcons();
            
            const formData = new FormData();
            formData.append('delete_supplier_file', '1');
            formData.append('file_id', fileId);

            try {
                const res = await fetch('index.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    // Update file lists
                    const selectedIds = getSelectedSupplierIds();
                    if (selectedIds.length > 0) {
                        const response = await fetch(`index.php?get_supplier_files=1&supplier_ids=${selectedIds.join(',')}`);
                        const data = await response.json();
                        const flattened = [];
                        Object.values(data).forEach(group => {
                            if (group.files) flattened.push(...group.files);
                        });
                        window.currentSupplierFiles = flattened;
                        renderSupplierFiles();
                    }
                    
                    // Update view modal if open
                    const viewModal = document.getElementById('viewSupplierFilesModal');
                    if (!viewModal.classList.contains('hidden')) {
                        openViewSupplierModal();
                    }
                } else {
                    alert('Failed to delete file: ' + (result.error || 'Unknown error'));
                }
            } catch (err) {
                console.error(err);
                alert('An error occurred.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHTML;
                lucide.createIcons();
            }
        }

        async function deleteSelectedSuppliers() {
            const selectedIds = getSelectedSupplierIds();
            if (selectedIds.length === 0) {
                alert('Please select at least one supplier to delete.');
                return;
            }

            const supplierNames = [];
            selectedIds.forEach(id => {
                const row = document.querySelector(`.supplier-checkbox[value="${id}"]`).closest('tr');
                const nameCell = row.querySelector('td:nth-child(2) .font-semibold');
                if (nameCell) {
                    supplierNames.push(nameCell.textContent.trim());
                }
            });

            const msg = selectedIds.length === 1 
                ? `Are you sure you want to delete "${supplierNames[0]}"? This action cannot be undone and all associated files will be permanently removed.`
                : `Are you sure you want to delete ${selectedIds.length} suppliers? This action cannot be undone and all associated data will be permanently removed.`;

            document.getElementById('deleteSupplierModalMessage').textContent = msg;
            toggleModal('deleteSupplierConfirmationModal');
        }

        async function confirmDeleteSuppliers() {
            const selectedIds = getSelectedSupplierIds();
            if (selectedIds.length === 0) return;

            const btn = document.querySelector('#deleteSupplierConfirmationModal button[onclick="confirmDeleteSuppliers()"]');
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Deleting...';
            lucide.createIcons();

            try {
                for (const id of selectedIds) {
                    const formData = new FormData();
                    formData.append('delete_supplier', '1');
                    formData.append('supplier_id', id);

                    const response = await fetch('index.php', {
                        method: 'POST',
                        body: formData
                    });

                    const data = await response.json();
                    if (!data.success) {
                        throw new Error(data.error || 'Failed to delete supplier');
                    }
                }

                window.location.reload();
            } catch (err) {
                alert('Error: ' + err.message);
                btn.disabled = false;
                btn.innerHTML = original;
                lucide.createIcons();
            }
        }

        lucide.createIcons();


    </script>

    <?php if (isset($_SESSION['show_welcome']) && $_SESSION['show_welcome']): ?>
    <!-- Welcome & Privacy Modal -->
    <div id="welcomeModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-[200] flex items-center justify-center p-4 animate-in fade-in duration-500">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden animate-in zoom-in slide-in-from-bottom-8 duration-700 delay-100">
            <div class="p-8 text-center">
                <h2 class="text-3xl font-bold text-zinc-900 mb-2">Welcome, <?php echo htmlspecialchars(explode(' ', $current_user_name)[0]); ?>!</h2>
                <p class="text-zinc-500 text-sm leading-relaxed mb-8">
                    You have successfully logged into the DICT SDS Monitoring System. 
                    Please review our data privacy policy to proceed.
                </p>
                
                <div class="bg-zinc-50 rounded-2xl p-6 mb-8 text-left border border-zinc-100">
                    <div class="flex items-center gap-2 mb-3">
                        <i data-lucide="shield-check" class="w-5 h-5 text-emerald-500"></i>
                        <span class="text-[10px] font-bold text-zinc-400 uppercase tracking-[0.2em]">Data Privacy Act Notice</span>
                    </div>
                    <div class="max-h-40 overflow-y-auto pr-2 custom-scrollbar">
                        <p class="text-[12px] text-zinc-600 leading-relaxed italic">
                            In compliance with <strong>Republic Act No. 10173</strong>, also known as the <strong>Data Privacy Act of 2012</strong>, 
                            the Department of Information and Communications Technology (DICT) is committed to protecting and respecting your personal data privacy.
                            <br><br>
                            By accessing and using this monitoring system, you acknowledge and agree that any personal information collected will be processed solely 
                            for official project monitoring, evaluation, and reporting purposes. We implement strict security measures to ensure that your 
                            data remains confidential and protected from unauthorized access or disclosure.
                            <br><br>
                            Your continued use of this platform signifies your agreement to these terms.
                        </p>
                    </div>
                </div>

                <button onclick="closeWelcomeModal()" class="w-full bg-black text-white rounded-2xl py-4 font-bold text-sm shadow-xl shadow-black/10 hover:bg-zinc-800 transition-all active:scale-[0.98] flex items-center justify-center gap-2 group">
                    Agree and Continue
                    <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
                </button>
            </div>
        </div>
    </div>
    <script>
        function closeWelcomeModal() {
            const modal = document.getElementById('welcomeModal');
            modal.classList.add('animate-out', 'fade-out', 'zoom-out', 'duration-500');
            setTimeout(() => {
                modal.remove();
            }, 500);
        }

        // Initialize project filtering on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Filter projects for add form based on default fiscal year
            if (document.getElementById('add_fiscal_year')) {
                filterProjectsByFiscalYear('add');
            }
        });
    </script>
    <?php $_SESSION['show_welcome'] = false; ?>
    <?php endif; ?>

</body>
</html>
