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
if (isset($_GET['get_participant_files'])) {
    header('Content-Type: application/json');
    try {
        if (isset($_GET['participant_ids'])) {
            $ids = explode(',', $_GET['participant_ids']);
            $placeholders = str_repeat('?,', count($ids) - 1) . '?';
            $sql = "SELECT f.*, p.first_name, p.last_name 
                    FROM participant_files f 
                    JOIN participants p ON f.participant_id = p.id 
                    WHERE p.id IN ($placeholders) 
                    ORDER BY p.last_name ASC, f.uploaded_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($ids);
            $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $grouped = [];
            foreach ($files as $file) {
                $p_id = $file['participant_id'];
                if (!isset($grouped[$p_id])) {
                    $grouped[$p_id] = [
                        'participant_name' => $file['first_name'] . ' ' . $file['last_name'],
                        'files' => []
                    ];
                }
                $grouped[$p_id]['files'][] = $file;
            }
            echo json_encode($grouped);
        } else if (isset($_GET['participant_id'])) {
            $stmt = $pdo->prepare("SELECT * FROM participant_files WHERE participant_id = ? ORDER BY uploaded_at DESC");
            $stmt->execute([$_GET['participant_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Helper: Try to match participant by filename (e.g., Abaa_Jaykee_Certificate.pdf)
// Handles filenames with dashes, commas, spaces, underscores, etc.
// Supports double/multiple word names (e.g., "Bagnol, Ian Raymund.pdf")
// Works with both LastName FirstName and FirstName LastName formats
function matchParticipantByFilename(PDO $pdo, string $filename) {
    // Remove extension
    $base = pathinfo($filename, PATHINFO_FILENAME);

    // Normalize separators (dashes, commas, underscores, dots, spaces) to spaces and lowercase
    $normalized = strtolower($base);
    // Replace commas, dashes, underscores, dots, and multiple spaces with single space
    $normalized = preg_replace('/[,\-_\.\s]+/', ' ', $normalized);
    $normalized = trim($normalized);

    if ($normalized === '') return null;

    // Split into parts
    $parts = array_filter(explode(' ', $normalized), function($part) {
        return trim($part) !== '';
    });
    $parts = array_values($parts); // Re-index array

    if (count($parts) < 2) {
        return null; // Need at least lastname and firstname
    }

    try {
        // ===== STRATEGIES FOR "LastName FirstName" FORMAT =====
        
        // Strategy 1: First part as last name, rest as first name (handles "Bagnol, Ian Raymund")
        $last = $parts[0];
        $first = implode(' ', array_slice($parts, 1));
        $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
        $stmt->execute([$last, $first]);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;

        // Strategy 2: Last part as first name, previous parts as last name (handles "Certificate-Bagnol-Ian Raymund")
        if (count($parts) >= 2) {
            $last = implode(' ', array_slice($parts, 0, -1));
            $first = $parts[count($parts) - 1];
            $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
            $stmt->execute([$last, $first]);
            $id = $stmt->fetchColumn();
            if ($id) return (int)$id;
        }

        // Strategy 3: Try first two parts as LastName FirstName (single word each)
        if (count($parts) >= 2) {
            $last = $parts[0];
            $first = $parts[1];
            $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
            $stmt->execute([$last, $first]);
            $id = $stmt->fetchColumn();
            if ($id) return (int)$id;
        }

        // ===== STRATEGIES FOR "FirstName LastName" FORMAT =====
        
        // Strategy 4: First part(s) as first name, last part as last name (handles "Jhon Cedric Delos Reyes")
        if (count($parts) >= 2) {
            $first = implode(' ', array_slice($parts, 0, -1));
            $last = $parts[count($parts) - 1];
            $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
            $stmt->execute([$last, $first]);
            $id = $stmt->fetchColumn();
            if ($id) return (int)$id;
        }

        // Strategy 5: First part as first name, rest as last name (handles "Jhon Delos Reyes")
        if (count($parts) >= 2) {
            $first = $parts[0];
            $last = implode(' ', array_slice($parts, 1));
            $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
            $stmt->execute([$last, $first]);
            $id = $stmt->fetchColumn();
            if ($id) return (int)$id;
        }

        // Strategy 6: Try first two parts as FirstName LastName (single word each)
        if (count($parts) >= 2) {
            $first = $parts[0];
            $last = $parts[1];
            $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
            $stmt->execute([$last, $first]);
            $id = $stmt->fetchColumn();
            if ($id) return (int)$id;
        }

        // ===== EXHAUSTIVE SEARCH FOR BOTH ORDERS =====
        
        // Strategy 7: Try all combinations for LastName FirstName order (skip already tried)
        for ($lastWords = 1; $lastWords < count($parts); $lastWords++) {
            for ($firstWords = 1; $firstWords <= count($parts) - $lastWords; $firstWords++) {
                // Skip combinations we already tried
                if ($lastWords == 1 && $firstWords == count($parts) - 1) continue; // Strategy 1
                if ($lastWords == count($parts) - 1 && $firstWords == 1) continue; // Strategy 2  
                if ($lastWords == 1 && $firstWords == 1) continue; // Strategy 3
                
                $last = implode(' ', array_slice($parts, 0, $lastWords));
                $first = implode(' ', array_slice($parts, $lastWords, $firstWords));
                
                $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
                $stmt->execute([$last, $first]);
                $id = $stmt->fetchColumn();
                if ($id) return (int)$id;
            }
        }

        // Strategy 8: Try all combinations for FirstName LastName order (skip already tried)
        for ($firstWords = 1; $firstWords < count($parts); $firstWords++) {
            for ($lastWords = 1; $lastWords <= count($parts) - $firstWords; $lastWords++) {
                // Skip combinations we already tried
                if ($firstWords == count($parts) - 1 && $lastWords == 1) continue; // Strategy 4
                if ($firstWords == 1 && $lastWords == count($parts) - 1) continue; // Strategy 5
                if ($firstWords == 1 && $lastWords == 1) continue; // Strategy 6
                
                $first = implode(' ', array_slice($parts, 0, $firstWords));
                $last = implode(' ', array_slice($parts, $firstWords, $lastWords));
                
                $stmt = $pdo->prepare("SELECT id FROM participants WHERE LOWER(TRIM(last_name)) = ? AND LOWER(TRIM(first_name)) = ? LIMIT 1");
                $stmt->execute([$last, $first]);
                $id = $stmt->fetchColumn();
                if ($id) return (int)$id;
            }
        }

        return null;
    } catch (PDOException $e) {
        return null;
    }
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only admins can create, update, delete, upload or import participant records
    require_admin();
    // Add Participant
    if (isset($_POST['add_participant'])) {
        $course_attended = $_POST['course_attended'];
        $last_name = $_POST['last_name'];
        $first_name = $_POST['first_name'];
        $age = (int)$_POST['age'];
        $middle_initial = $_POST['middle_initial'];
        $sex = $_POST['sex'];
        $gender = $_POST['gender'];
        $civil_status = $_POST['civil_status'];
        $mobile_number = $_POST['mobile_number'];
        $email_address = $_POST['email_address'];
        $complete_address = $_POST['complete_address'];
        $province = $_POST['province'];
        $educational_attainment = $_POST['educational_attainment'];
        $employment_status = $_POST['employment_status'];
        $sectors = $_POST['sectors'] ?? '';
        $belonging_group = $_POST['belonging_group'];

        try {
            $stmt = $pdo->prepare("INSERT INTO participants (course_attended, last_name, first_name, age, middle_initial, sex, gender, civil_status, mobile_number, email_address, complete_address, province, educational_attainment, employment_status, sectors, belonging_group) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$course_attended, $last_name, $first_name, $age, $middle_initial, $sex, $gender, $civil_status, $mobile_number, $email_address, $complete_address, $province, $educational_attainment, $employment_status, $sectors, $belonging_group]);
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Participant Added', "Participant '$first_name $last_name' has been successfully added.", 'success']);
            
            header("Location: participants.php?add=success");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to add participant: " . $e->getMessage();
        }
    }

    // Edit Participant
    if (isset($_POST['edit_participant'])) {
        $id = $_POST['participant_id'];
        $course_attended = $_POST['course_attended'];
        $last_name = $_POST['last_name'];
        $first_name = $_POST['first_name'];
        $age = (int)$_POST['age'];
        $middle_initial = $_POST['middle_initial'];
        $sex = $_POST['sex'];
        $gender = $_POST['gender'];
        $civil_status = $_POST['civil_status'];
        $mobile_number = $_POST['mobile_number'];
        $email_address = $_POST['email_address'];
        $complete_address = $_POST['complete_address'];
        $province = $_POST['province'];
        $educational_attainment = $_POST['educational_attainment'];
        $employment_status = $_POST['employment_status'];
        $sectors = $_POST['sectors'] ?? '';
        $belonging_group = $_POST['belonging_group'];

        try {
            $sql = "UPDATE participants SET course_attended=?, last_name=?, first_name=?, age=?, middle_initial=?, sex=?, gender=?, civil_status=?, mobile_number=?, email_address=?, complete_address=?, province=?, educational_attainment=?, employment_status=?, sectors=?, belonging_group=? WHERE id=?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$course_attended, $last_name, $first_name, $age, $middle_initial, $sex, $gender, $civil_status, $mobile_number, $email_address, $complete_address, $province, $educational_attainment, $employment_status, $sectors, $belonging_group, $id]);
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Participant Updated', "Participant '$first_name $last_name' has been updated.", 'info']);

            header("Location: participants.php?edit=success");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to update participant: " . $e->getMessage();
        }
    }

    // Delete Participant
    if (isset($_POST['delete_participant'])) {
        $ids = explode(',', $_POST['participant_ids']);
        if (!empty($ids)) {
            try {
                // Delete files from disk first
                $placeholders = str_repeat('?,', count($ids) - 1) . '?';
                $stmt = $pdo->prepare("SELECT filepath FROM participant_files WHERE participant_id IN ($placeholders)");
                $stmt->execute($ids);
                $files = $stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($files as $file) {
                    if (file_exists($file)) unlink($file);
                }

                // Delete records
                $stmt = $pdo->prepare("DELETE FROM participants WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                
                $count = count($ids);
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
                $stmt_notif->execute(['Participants Deleted', "$count participants have been permanently deleted.", 'warning']);

                header("Location: participants.php?delete=success");
                exit;
            } catch (PDOException $e) {
                $error = "Failed to delete participant: " . $e->getMessage();
            }
        }
    }

    // Delete File (Individual)
    if (isset($_POST['delete_file_id'])) {
        $file_id = $_POST['delete_file_id'];
        $is_ajax = isset($_POST['ajax']);
        try {
            $stmt = $pdo->prepare("SELECT filepath FROM participant_files WHERE id = ?");
            $stmt->execute([$file_id]);
            $file_path = $stmt->fetchColumn();

            if ($file_path && file_exists($file_path)) {
                @unlink($file_path);
            }

            $stmt = $pdo->prepare("DELETE FROM participant_files WHERE id = ?");
            $stmt->execute([$file_id]);
            
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['File Deleted', "A file has been removed from a participant.", 'info']);

            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            }

            header("Location: participants.php?file_delete=success");
            exit;
        } catch (PDOException $e) {
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['error' => $e->getMessage()]);
                exit;
            }
            $error = "Failed to delete file: " . $e->getMessage();
        }
    }

    // Upload Files
    if (isset($_POST['upload_file'])) {
        $participant_ids = [];
        // If bulk auto-match is enabled, ignore participant IDs
        if (isset($_POST['bulk_auto_match']) && $_POST['bulk_auto_match']) {
            $participant_ids = []; // Force empty to trigger auto-match
        } elseif (!empty($_POST['upload_participant_ids'])) {
            $participant_ids = explode(',', $_POST['upload_participant_ids']);
        } elseif (!empty($_POST['upload_participant_id'])) {
            $participant_ids[] = $_POST['upload_participant_id'];
        }

        $uploadDir = '../../uploads/spark/participants/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $successCount = 0;
        $unmatchedCount = 0;

        if (!empty($_FILES['files']['name'][0])) {
            foreach ($_FILES['files']['name'] as $key => $name) {
                $tmpName = $_FILES['files']['tmp_name'][$key];
                $originalFileName = basename($name);
                $fileType = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));

                // Case 1: specific participants selected -> copy file to each
                if (!empty($participant_ids)) {
                    $uniquePrefix = time() . '_' . uniqid(); 
                    $masterPath = $uploadDir . $uniquePrefix . '_master_' . $originalFileName;
                    
                    if (move_uploaded_file($tmpName, $masterPath)) {
                        foreach ($participant_ids as $p_id) {
                            $pSpecificName = time() . '_' . uniqid() . '_' . $p_id . '_' . $originalFileName;
                            $finalPath = $uploadDir . $pSpecificName;
                            
                            if (copy($masterPath, $finalPath)) {
                                try {
                                    $stmt = $pdo->prepare("INSERT INTO participant_files (participant_id, filename, filepath, file_type) VALUES (?, ?, ?, ?)");
                                    $stmt->execute([$p_id, $originalFileName, $finalPath, $fileType]);
                                    $successCount++;
                                } catch (PDOException $e) { }
                            }
                        }
                        @unlink($masterPath); 
                    }
                } else {
                    // Case 2: no participants selected -> auto-match by filename (Last_First_*)
                    $matchedId = matchParticipantByFilename($pdo, $originalFileName);
                    if ($matchedId) {
                        $pSpecificName = time() . '_' . uniqid() . '_' . $matchedId . '_' . $originalFileName;
                        $finalPath = $uploadDir . $pSpecificName;
                        if (move_uploaded_file($tmpName, $finalPath)) {
                            try {
                                $stmt = $pdo->prepare("INSERT INTO participant_files (participant_id, filename, filepath, file_type) VALUES (?, ?, ?, ?)");
                                $stmt->execute([$matchedId, $originalFileName, $finalPath, $fileType]);
                                $successCount++;
                            } catch (PDOException $e) { }
                        }
                    } else {
                        // No matching participant for this file
                        $unmatchedCount++;
                        @unlink($tmpName);
                    }
                }
            }
        }
        
        if ($successCount > 0) {
            $message = "$successCount files have been successfully uploaded.";
            if ($unmatchedCount > 0) {
                $message .= " $unmatchedCount files could not be matched to any participant.";
            }
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Files Uploaded', $message, $unmatchedCount > 0 ? 'warning' : 'success']);
            
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $successCount, 'unmatched' => $unmatchedCount]);
                exit;
            }

            header("Location: participants.php?upload=success");
            exit;
        } else {
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'No files uploaded or no participants matched.']);
                exit;
            }
            $error = "Failed to upload files or match them to participants.";
        }
    }
}

// Check for errors from redirects
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

// Pagination settings
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Sorting
$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'last_name';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'ASC';

// Search and Filter Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_province = isset($_GET['filter_province']) ? $_GET['filter_province'] : '';
$filter_gender = isset($_GET['filter_gender']) ? $_GET['filter_gender'] : '';

$where_clauses = [];
$params = [];

if (!empty($search)) {
    $where_clauses[] = "(first_name LIKE ? OR last_name LIKE ? OR course_attended LIKE ? OR email_address LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%"]);
}

if (!empty($filter_province)) {
    $where_clauses[] = "province = ?";
    $params[] = $filter_province;
}

if (!empty($filter_gender)) {
    $where_clauses[] = "gender = ?";
    $params[] = $filter_gender;
}

$search_query = "";
if (!empty($where_clauses)) {
    $search_query = " WHERE " . implode(" AND ", $where_clauses);
}

// Metrics
try {
    $total_participants = $pdo->query("SELECT COUNT(*) FROM participants")->fetchColumn();
} catch (PDOException $e) {
    echo "Query failed: " . $e->getMessage();
}

// Statistics/KPI Queries (with filters applied)
// Total Participants (filtered)
try {
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(*) FROM participants" . $search_query;
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $stats_total_participants = (int)$count_stmt->fetchColumn();
    } else {
        $stats_total_participants = (int)$total_participants;
    }
} catch (PDOException $e) {
    $stats_total_participants = 0;
}

// Gender Distribution (using sex field)
$stats_by_sex = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT sex, COUNT(*) as cnt FROM participants" . $search_query . " GROUP BY sex";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT sex, COUNT(*) as cnt FROM participants GROUP BY sex");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_sex[$row['sex']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_sex = [];
}

$stats_male = $stats_by_sex['Male'] ?? 0;
$stats_female = $stats_by_sex['Female'] ?? 0;

// Employment Status Distribution
$stats_by_employment = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT employment_status, COUNT(*) as cnt FROM participants" . $search_query . " GROUP BY employment_status";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT employment_status, COUNT(*) as cnt FROM participants GROUP BY employment_status");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_employment[$row['employment_status']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_employment = [];
}

// Average Age
try {
    if (!empty($search_query)) {
        $sql = "SELECT AVG(age) FROM participants" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats_avg_age = round($stmt->fetchColumn(), 1);
    } else {
        $stmt = $pdo->query("SELECT AVG(age) FROM participants");
        $stats_avg_age = round($stmt->fetchColumn(), 1);
    }
} catch (PDOException $e) {
    $stats_avg_age = 0;
}

// Table Data
try {
    $sql = "SELECT * FROM participants $search_query ORDER BY $sort_col $sort_dir LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total for pagination with search/filter
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(*) FROM participants $search_query";
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $total_filtered = $count_stmt->fetchColumn();
    } else {
        $total_filtered = $total_participants;
    }
    
    $total_pages = ceil($total_filtered / $limit);
// Helper to getting distinct values
function getDistinctValues($pdo, $column) {
    try {
        $stmt = $pdo->query("SELECT DISTINCT $column FROM participants ORDER BY $column ASC");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

$provinces = getDistinctValues($pdo, 'province');
$genders = getDistinctValues($pdo, 'gender');

// Fetch Activities for Dropdown
$activity_choices = [];
try {
    $stmt_act = $pdo->query("SELECT DISTINCT activity_name FROM activities ORDER BY activity_name ASC");
    $activity_choices = $stmt_act->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {}

} catch (PDOException $e) {
    echo "Query failed: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICT SDS Office - Activity Participants</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&amp;display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="../../assets/css/mobile-responsive.css">
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #e4e4e7; border-radius: 3px; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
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
                    <a href="index.php" class="text-white font-medium border-b border-white pb-1">SPARK</a>
                    <a href="../tmd/index.php" class="hover:text-white transition-colors">TMD</a>
                    <a href="../tech4ed/index.php" class="hover:text-white transition-colors">Tech4ED</a>
                    <a href="../epmd/index.php" class="hover:text-white transition-colors">EPMD</a>
                    <a href="../competency/index.php" class="hover:text-white transition-colors">Competency</a>
                    <a href="../click/index.php" class="hover:text-white transition-colors">CLICK</a>
                    </nav>
            </div>
            <div class="flex items-center gap-2 md:gap-4">
                <?php require_once __DIR__ . '/../../includes/mobile-nav.php'; ?>
                <button onclick="window.location.href='../procurement/index.php'" class="w-10 h-10 rounded-full bg-zinc-900 flex items-center justify-center hover:bg-zinc-800 transition" title="Procurement">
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
                            <div class="p-8 text-center text-zinc-400">
                                <i data-lucide="bell-off" class="w-8 h-8 mx-auto mb-2 opacity-20"></i>
                                <p class="text-xs">No new notifications</p>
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
                <h1 class="text-3xl md:text-4xl font-medium tracking-tight mb-2">SPARK</h1>
                <p class="text-zinc-400 text-xs md:text-sm">Last update, <?php echo date('d M Y'); ?></p>
            </div>
            <div class="w-full md:w-auto flex-1 flex flex-col md:flex-row items-start md:items-end justify-between gap-4 md:gap-6">
                <div class="flex items-center gap-4 md:gap-6 text-sm overflow-x-auto no-scrollbar w-full md:w-auto -mb-[1px] pb-2 md:pb-0">
                    <a href="index.php" class="pb-3 border-b border-transparent text-zinc-400 hover:text-white transition-colors whitespace-nowrap">Activities Conducted</a>
                    <a href="participants.php" class="pb-3 border-b border-white text-white font-medium whitespace-nowrap">Activity Participants</a>
                </div>
                <form action="" method="GET" class="relative w-full md:w-80">
                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search participants..." class="w-full bg-zinc-900 border border-zinc-800 rounded-full py-2.5 pl-10 pr-4 text-sm text-white focus:outline-none focus:border-zinc-700 placeholder:text-zinc-600">
                </form>
            </div>
        </div>
    </header>

    <main class="flex-1 bg-white w-full rounded-t-[32px] -mt-4 px-6 lg:px-10 py-8 shadow-[0_-10px_40px_rgba(0,0,0,0.1)] z-10">
        
        <?php if(isset($error)): ?>
        <div class="mb-6 p-4 bg-rose-50 border border-rose-100 rounded-2xl flex items-center gap-3 text-rose-700">
            <i data-lucide="alert-circle" class="w-5 h-5"></i>
            <span class="text-sm font-medium"><?php echo htmlspecialchars($error); ?></span>
        </div>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row items-start md:items-end justify-between gap-6 mb-6">
            <div class="flex items-center gap-2">
                <span class="text-sm text-zinc-500 font-medium">Rows per page:</span>
                <div class="relative">
                    <select onchange="window.location.href='?limit='+this.value+'<?php echo !empty($search) ? "&search=".urlencode($search) : ""; ?><?php echo !empty($filter_province) ? "&filter_province=".urlencode($filter_province) : ""; ?><?php echo !empty($filter_gender) ? "&filter_gender=".urlencode($filter_gender) : ""; ?>'" class="bg-white border border-zinc-200 rounded-full text-sm pl-4 pr-10 py-2.5 outline-none focus:border-zinc-400 transition cursor-pointer appearance-none">
                        <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10</option>
                        <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50</option>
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
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Province</label>
                                    <div class="relative">
                                        <select name="filter_province" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Provinces</option>
                                            <?php foreach ($provinces as $prov): ?>
                                                <?php if(!empty($prov)): ?>
                                                <option value="<?php echo htmlspecialchars($prov); ?>" <?php echo @$_GET['filter_province'] == $prov ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($prov); ?>
                                                </option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>
                                <div class="space-y-1.5 mt-3">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Sex</label>
                                    <div class="relative">
                                        <select name="filter_gender" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All</option>
                                            <?php foreach ($genders as $gen): ?>
                                                <?php if(!empty($gen)): ?>
                                                <option value="<?php echo htmlspecialchars($gen); ?>" <?php echo @$_GET['filter_gender'] == $gen ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($gen); ?>
                                                </option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-3 mt-6">
                                    <a href="participants.php" class="text-xs text-zinc-500 hover:text-black transition font-medium">Clear All</a>
                                    <button type="submit" class="px-4 py-2 rounded-full bg-black text-white text-xs font-medium hover:bg-zinc-800 transition">Apply Filters</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Import / Export Dropdown -->
                <div class="relative inline-block text-left" id="importExportDropdownContainer">
                    <button onclick="toggleDropdown('importExportDropdown')" class="flex items-center gap-2 px-4 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition">
                        <i data-lucide="download" class="w-4 h-4"></i>
                        Import / Export
                        <i data-lucide="chevron-down" class="w-4 h-4"></i>
                    </button>
                    <div id="importExportDropdown" class="absolute right-0 mt-2 w-48 origin-top-right rounded-2xl bg-white shadow-xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-50 overflow-hidden">
                        <div class="py-1">
                            <button onclick="toggleModal('viewExportModal')" class="flex items-center gap-2 px-4 py-3 text-sm text-zinc-700 hover:bg-zinc-50 w-full text-left transition">
                                <i data-lucide="file-text" class="w-4 h-4 text-zinc-400"></i>
                                Export Data
                            </button>
                            <?php if (is_admin()): ?>
                            <button onclick="toggleModal('viewImportModal')" class="flex items-center gap-2 px-4 py-3 text-sm text-zinc-700 hover:bg-zinc-50 w-full text-left transition">
                                <i data-lucide="upload-cloud" class="w-4 h-4 text-zinc-400"></i>
                                Import Data
                            </button>
                            <?php else: ?>
                            <button type="button" disabled class="flex items-center gap-2 px-4 py-3 text-sm text-zinc-300 cursor-not-allowed w-full text-left" title="Only admins can import data.">
                                <i data-lucide="upload-cloud" class="w-4 h-4 text-zinc-300"></i>
                                Import Data
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (is_admin()): ?>
                <button onclick="openBulkUploadModal()" class="flex items-center gap-2 px-5 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                    Bulk Upload Certificates
                </button>

                <button onclick="toggleModal('addParticipantModal')" class="flex items-center gap-2 px-5 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Participant
                </button>
                <?php else: ?>
                <button type="button" disabled class="flex items-center gap-2 px-5 py-2.5 rounded-full border border-zinc-100 text-sm font-medium text-zinc-300 cursor-not-allowed" title="Only admins can upload certificates.">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                    Bulk Upload Certificates
                </button>

                <button type="button" disabled class="flex items-center gap-2 px-5 py-2.5 rounded-full bg-zinc-200 text-zinc-400 text-sm font-medium cursor-not-allowed" title="Only admins can add participants.">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Add Participant
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Statistics KPI Cards -->
        <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
            <!-- Total Participants -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Participants</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-emerald-600">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($stats_total_participants); ?></p>
                <p class="text-xs text-zinc-500 mt-1">
                    <?php 
                    if (!empty($filter_province)) {
                        echo "From " . htmlspecialchars($filter_province);
                    } else {
                        echo "Across all provinces";
                    }
                    ?>
                </p>
            </div>

            <!-- Gender Distribution -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Gender Distribution</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-indigo-600">
                        <i data-lucide="user-check" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-sm text-zinc-600 mb-1">
                    <span class="font-semibold text-blue-600"><?php echo number_format($stats_male); ?></span> male · 
                    <span class="font-semibold text-rose-600"><?php echo number_format($stats_female); ?></span> female
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    <?php 
                    $male_pct = $stats_total_participants > 0 ? round(($stats_male / $stats_total_participants) * 100, 1) : 0;
                    $female_pct = $stats_total_participants > 0 ? round(($stats_female / $stats_total_participants) * 100, 1) : 0;
                    echo "{$male_pct}% Male · {$female_pct}% Female";
                    ?>
                </p>
            </div>

            <!-- Average Age -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Average Age</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-blue-600">
                        <i data-lucide="calendar" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($stats_avg_age, 1); ?></p>
                <p class="text-xs text-zinc-500 mt-1">Years old</p>
            </div>

            <!-- Employment Status -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Employment Status</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-purple-600">
                        <i data-lucide="briefcase" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-sm text-zinc-600 mb-1">
                    <?php
                    $employed = $stats_by_employment['Employed'] ?? 0;
                    $unemployed = $stats_by_employment['Unemployed'] ?? 0;
                    $student = $stats_by_employment['Student'] ?? 0;
                    $self_employed = $stats_by_employment['Self-Employed'] ?? 0;
                    $total_employment = $employed + $unemployed + $student + $self_employed;
                    ?>
                    <?php if ($employed > 0): ?>
                        <span class="font-semibold text-emerald-600"><?php echo number_format($employed); ?></span> employed
                    <?php endif; ?>
                    <?php if ($unemployed > 0): ?>
                        <?php echo $employed > 0 ? ' · ' : ''; ?><span class="font-semibold text-zinc-900"><?php echo number_format($unemployed); ?></span> unemployed
                    <?php endif; ?>
                    <?php if ($student > 0): ?>
                        <?php echo ($employed > 0 || $unemployed > 0) ? ' · ' : ''; ?><span class="font-semibold text-blue-600"><?php echo number_format($student); ?></span> student
                    <?php endif; ?>
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    <?php 
                    if ($stats_total_participants > 0 && $total_employment > 0) {
                        $employment_pct = round(($total_employment / $stats_total_participants) * 100, 1);
                        echo "{$employment_pct}% with status";
                    } else {
                        echo "No data available";
                    }
                    ?>
                </p>
            </div>
        </section>

        <div class="overflow-x-auto no-scrollbar">
            <table class="w-full text-left text-sm border-collapse">
                <thead>
                    <tr class="bg-zinc-50 border-b border-zinc-100">
                        <th class="py-4 px-6 w-1"><input type="checkbox" id="selectAll" class="rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Course Attended</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Last Name</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">First Name</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">Age</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">M.I.</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Sex</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Gender</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Civil Status</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Mobile Number</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Email Address</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Complete Address</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Province</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Highest Education</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Employment Status</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Sectors</th>
                        <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Belonging Group</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 text-zinc-600">
                    <?php foreach ($rows as $row): ?>
                    <tr class="hover:bg-zinc-50 transition-colors">
                        <td class="py-4 px-6"><input type="checkbox" name="row-check" value="<?php echo $row['id']; ?>" class="row-checkbox rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></td>
                        <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900"><?php echo htmlspecialchars($row['course_attended']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900"><?php echo htmlspecialchars($row['last_name']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900"><?php echo htmlspecialchars($row['first_name']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap text-center"><?php echo $row['age']; ?></td>
                        <td class="py-4 px-6 whitespace-nowrap text-center"><?php echo htmlspecialchars($row['middle_initial']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap text-center">
                             <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase <?php echo $row['sex'] == 'Male' ? 'bg-blue-100 text-blue-700' : 'bg-rose-100 text-rose-700'; ?>">
                                <?php echo $row['sex']; ?>
                            </span>
                        </td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['gender']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['civil_status']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['mobile_number']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap font-medium text-blue-600"><?php echo htmlspecialchars($row['email_address']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap truncate max-w-[200px]"><?php echo htmlspecialchars($row['complete_address']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['province']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['educational_attainment']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase <?php echo $row['employment_status'] == 'Employed' ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-100 text-zinc-600'; ?>">
                                <?php echo $row['employment_status']; ?>
                            </span>
                        </td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['sectors']); ?></td>
                        <td class="py-4 px-6 whitespace-nowrap"><?php echo htmlspecialchars($row['belonging_group']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        <div class="bg-zinc-50 px-6 py-4 flex items-center justify-between border-t border-zinc-100 uppercase font-semibold text-xs tracking-wider">
            <div class="text-zinc-500">
                Showing <span class="text-zinc-900"><?php echo $offset + 1; ?></span> to 
                <span class="text-zinc-900"><?php echo min($offset + $limit, $total_filtered); ?></span> of 
                <span class="text-zinc-900"><?php echo $total_filtered; ?></span> results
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
                            if ($i <= 3 || $i == $total_pages):
                                $page_params = $query_params;
                                $page_params['page'] = $i;
                        ?>
                            <a href="?<?php echo http_build_query($page_params); ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border <?php echo $i == $page ? 'bg-black text-white border-black' : 'border-zinc-200 hover:bg-white text-zinc-600'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php 
                            elseif ($i == 4 && $total_pages > 4): 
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
    </main>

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
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can edit participants.">
                <i data-lucide="edit-3" class="w-4 h-4"></i> Edit
            </button>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can upload files.">
                <i data-lucide="upload" class="w-4 h-4"></i> Upload
            </button>
            <?php endif; ?>

            <button onclick="openViewModal()" class="flex items-center gap-2 text-zinc-600 hover:text-black transition-colors text-sm">
                <i data-lucide="eye" class="w-4 h-4"></i> View
            </button>

            <?php if (is_admin()): ?>
            <button onclick="openDeleteModal()" class="flex items-center gap-2 text-rose-500 hover:text-rose-600 transition-colors text-sm">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php else: ?>
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can delete participants.">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php endif; ?>
        </div>
        <button onclick="deselectAll()" class="ml-2 w-8 h-8 flex items-center justify-center rounded-full bg-zinc-50 border border-zinc-100 hover:bg-zinc-100 text-zinc-400 hover:text-black transition">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- Add Participant Modal -->
    <div id="addParticipantModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Add New Participant</h2>
                    <p class="text-sm text-zinc-500 mt-1">Fill in the details to track a new participant.</p>
                </div>
                <button onclick="toggleModal('addParticipantModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form action="" method="POST" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="add_participant" value="1">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
                    <div class="grid grid-cols-2 gap-x-6 gap-y-5">
                        <div class="col-span-2 space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Course Attended</label>
                            <div class="relative">
                                <select name="course_attended" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none cursor-pointer">
                                    <option value="" disabled selected>Select an activity / course</option>
                                    <?php foreach ($activity_choices as $act): ?>
                                        <option value="<?php echo htmlspecialchars($act); ?>"><?php echo htmlspecialchars($act); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>

                        <div class="col-span-2 grid grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Last Name</label>
                                <input type="text" name="last_name" required placeholder="Last Name" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">First Name</label>
                                <input type="text" name="first_name" required placeholder="First Name" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">M.I.</label>
                                <input type="text" name="middle_initial" maxlength="2" placeholder="M.I." class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition text-center uppercase">
                            </div>
                        </div>

                        <div class="col-span-2 grid grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Age</label>
                                <input type="number" name="age" required placeholder="0" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Sex</label>
                                <div class="relative">
                                    <select name="sex" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                    <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Gender</label>
                                <input type="text" name="gender" placeholder="e.g. Man, Woman" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Civil Status</label>
                            <div class="relative">
                                <select name="civil_status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Single">Single</option>
                                    <option value="Married">Married</option>
                                    <option value="Widowed">Widowed</option>
                                    <option value="Separated">Separated</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Mobile Number</label>
                            <input type="text" name="mobile_number" required placeholder="e.g. 09123456789" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Email Address</label>
                            <input type="email" name="email_address" required placeholder="email@example.com" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Province</label>
                            <input type="text" name="province" required placeholder="e.g. Agusan del Norte" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Complete Address</label>
                            <input type="text" name="complete_address" required placeholder="Street, Barangay, City/Municipality" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Educational Attainment</label>
                            <input type="text" name="educational_attainment" placeholder="e.g. College Graduate" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Employment Status</label>
                            <div class="relative">
                                <select name="employment_status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Employed">Employed</option>
                                    <option value="Unemployed">Unemployed</option>
                                    <option value="Freelancer">Freelancer</option>
                                    <option value="Self-Employed">Self-Employed</option>
                                    <option value="Student">Student</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Sectors (If employed)</label>
                            <input type="text" name="sectors" placeholder="e.g. Government, ICT" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="col-span-2 space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Where do you belong?</label>
                            <input type="text" name="belonging_group" placeholder="e.g. Youth, PWD, Senior" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                </div>

                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('addParticipantModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        Save Participant
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Participant Modal -->
    <div id="editParticipantModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Edit Participant</h2>
                    <p class="text-sm text-zinc-500 mt-1">Update the details of the selected participant.</p>
                </div>
                <button onclick="toggleModal('editParticipantModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form action="" method="POST" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="edit_participant" value="1">
                <input type="hidden" name="participant_id" id="edit_participant_id">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
                    <div class="grid grid-cols-2 gap-x-6 gap-y-5">
                        <div class="col-span-2 space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Course Attended</label>
                            <div class="relative">
                                <select name="course_attended" id="edit_course_attended" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none cursor-pointer">
                                    <option value="" disabled selected>Select an activity / course</option>
                                    <?php foreach ($activity_choices as $act): ?>
                                        <option value="<?php echo htmlspecialchars($act); ?>"><?php echo htmlspecialchars($act); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>

                        <div class="col-span-2 grid grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Last Name</label>
                                <input type="text" name="last_name" id="edit_last_name" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">First Name</label>
                                <input type="text" name="first_name" id="edit_first_name" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">M.I.</label>
                                <input type="text" name="middle_initial" id="edit_middle_initial" maxlength="2" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition text-center uppercase">
                            </div>
                        </div>

                        <div class="col-span-2 grid grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Age</label>
                                <input type="number" name="age" id="edit_age" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Sex</label>
                                <div class="relative">
                                    <select name="sex" id="edit_sex" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                    </select>
                                    <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Gender</label>
                                <input type="text" name="gender" id="edit_gender" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Civil Status</label>
                            <div class="relative">
                                <select name="civil_status" id="edit_civil_status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Single">Single</option>
                                    <option value="Married">Married</option>
                                    <option value="Widowed">Widowed</option>
                                    <option value="Separated">Separated</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Mobile Number</label>
                            <input type="text" name="mobile_number" id="edit_mobile_number" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Email Address</label>
                            <input type="email" name="email_address" id="edit_email_address" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Province</label>
                            <input type="text" name="province" id="edit_province" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Complete Address</label>
                            <input type="text" name="complete_address" id="edit_complete_address" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Educational Attainment</label>
                            <input type="text" name="educational_attainment" id="edit_educational_attainment" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Employment Status</label>
                            <div class="relative">
                                <select name="employment_status" id="edit_employment_status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Employed">Employed</option>
                                    <option value="Unemployed">Unemployed</option>
                                    <option value="Freelancer">Freelancer</option>
                                    <option value="Self-Employed">Self-Employed</option>
                                    <option value="Student">Student</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Sectors (If employed)</label>
                            <input type="text" name="sectors" id="edit_sectors" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>

                        <div class="col-span-2 space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Where do you belong?</label>
                            <input type="text" name="belonging_group" id="edit_belonging_group" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                </div>

                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('editParticipantModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        Update Participant
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Manage Files Modal (Upload + Attached List) -->
    <div id="uploadFilesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[90vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Manage Files</h2>
                    <p class="text-sm text-zinc-500 mt-1">View existing attachments or upload new ones.</p>
                </div>
                <button onclick="toggleModal('uploadFilesModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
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
                        <p class="text-sm text-zinc-500 italic">No files attached yet.</p>
                    </div>
                </div>

                <!-- Upload Section -->
                <form onsubmit="handleFileUpload(event)" method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="upload_file" value="1">
                    <input type="hidden" name="upload_participant_id" id="upload_participant_id">
                    <input type="hidden" name="upload_participant_ids" id="upload_participant_ids">
                    
                    <h3 class="text-sm font-semibold text-zinc-900 uppercase tracking-wider flex items-center gap-2">
                        <i data-lucide="upload-cloud" class="w-4 h-4 text-zinc-400"></i>
                        Upload New
                    </h3>

                    <!-- Bulk Auto-Match Option -->
                    <div id="bulkUploadOption" class="hidden p-4 bg-blue-50/50 border border-blue-100 rounded-xl">
                        <div class="flex items-start gap-3">
                            <input type="checkbox" id="bulkAutoMatch" name="bulk_auto_match" class="mt-1 rounded border-zinc-300 w-4 h-4 accent-blue-600 cursor-pointer" onchange="toggleBulkMode()">
                            <div class="flex-1">
                                <label for="bulkAutoMatch" class="text-sm font-semibold text-blue-900 cursor-pointer">Auto-match by filename</label>
                                <p class="text-xs text-blue-700 mt-1">Files will be automatically matched to participants based on filename. Supports separators like dashes (-), commas (,), spaces, underscores (_), or dots (.). Works with both "LastName FirstName" and "FirstName LastName" formats, and handles multi-word names.</p>
                                <p class="text-xs text-blue-600 mt-1">Examples: <code class="bg-blue-100 px-1 rounded">Abaa_Jaykee.pdf</code>, <code class="bg-blue-100 px-1 rounded">Jaykee-Abaa.pdf</code>, <code class="bg-blue-100 px-1 rounded">Bagnol, Ian Raymund.pdf</code>, <code class="bg-blue-100 px-1 rounded">Jhon Cedric Delos Reyes.pdf</code> will all match correctly regardless of order.</p>
                            </div>
                        </div>
                    </div>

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
                        <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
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
                    <p class="text-sm text-zinc-500 mt-1">View or download participant attachments.</p>
                </div>
                <button onclick="toggleModal('viewFilesModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div id="fileListContainer" class="flex-1 overflow-y-auto p-8 custom-scrollbar">
                <p class="text-center text-zinc-500 py-8">Loading files...</p>
            </div>
            <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end bg-zinc-50/50">
                <button type="button" onclick="toggleModal('viewFilesModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Close</button>
            </div>
        </div>
    </div>

    <!-- Import Data Modal -->
    <div id="viewImportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Import Data</h2>
                    <p class="text-sm text-zinc-500 mt-1">Upload a CSV file to import participants.</p>
                </div>
                <button onclick="toggleModal('viewImportModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <form action="actions/participants_import.php" method="POST" enctype="multipart/form-data" class="p-8 space-y-6">
                <div class="border-2 border-dashed border-zinc-200 rounded-2xl p-10 flex flex-col items-center justify-center text-center cursor-pointer hover:bg-zinc-50 hover:border-zinc-300 transition relative group">
                    <input type="file" name="csv_file" id="importFileInput" accept=".csv" required class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                    <div class="w-16 h-16 rounded-full bg-emerald-50 group-hover:bg-emerald-100 flex items-center justify-center mb-4 text-emerald-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="upload-cloud" class="w-8 h-8"></i>
                    </div>
                    <p class="text-sm font-medium text-zinc-900" id="importFilePlaceholder">Click to browse or drag file here</p>
                    <p class="text-xs text-zinc-500 mt-1" id="importFileDetail">Supports CSV (Max 10MB)</p>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button" onclick="toggleModal('viewImportModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                        <i data-lucide="upload" class="w-4 h-4"></i>
                        Import Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Export Data Modal -->
    <div id="viewExportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Export Data</h2>
                    <p class="text-sm text-zinc-500 mt-1">Choose a format to export your data.</p>
                </div>
                <button onclick="toggleModal('viewExportModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <div class="p-8 grid grid-cols-2 gap-4">
                <button onclick="exportData('csv')" class="flex flex-col items-center justify-center p-6 rounded-2xl border border-zinc-200 hover:border-emerald-500 hover:bg-emerald-50/50 transition group">
                    <div class="w-14 h-14 rounded-xl bg-zinc-100 group-hover:bg-emerald-100 flex items-center justify-center mb-3 text-zinc-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="file-spreadsheet" class="w-7 h-7"></i>
                    </div>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-emerald-700">CSV Format</span>
                    <span class="text-xs text-zinc-500 mt-1">Best for compatibility</span>
                </button>
                <button onclick="exportData('excel')" class="flex flex-col items-center justify-center p-6 rounded-2xl border border-zinc-200 hover:border-emerald-500 hover:bg-emerald-50/50 transition group">
                    <div class="w-14 h-14 rounded-xl bg-zinc-100 group-hover:bg-emerald-100 flex items-center justify-center mb-3 text-zinc-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="table" class="w-7 h-7"></i>
                    </div>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-emerald-700">Excel Format</span>
                    <span class="text-xs text-zinc-500 mt-1">Formatted spreadsheet</span>
                </button>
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

    <!-- Account Settings Modal -->
    <div id="accountSettingsModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[200] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-xl max-h-[85vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Account Settings</h2>
                    <p class="text-sm text-zinc-500 mt-1">Manage your profile and security settings.</p>
                </div>
                <button onclick="toggleModal('accountSettingsModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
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
                            <label for="profile_pic_p" class="absolute -bottom-2 -right-2 w-8 h-8 rounded-lg bg-black text-white flex items-center justify-center cursor-pointer hover:bg-zinc-800 transition-all shadow-lg">
                                <i data-lucide="camera" class="w-4 h-4"></i>
                                <input type="file" name="profile_pic" id="profile_pic_p" accept="image/*" class="hidden" onchange="previewImage(this)">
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
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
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

    <!-- Delete Modal -->
    <div id="deleteParticipantModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-rose-50 flex items-center justify-center text-rose-500">
                        <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                </div>
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Delete Participants?</h2>
                        <p class="text-sm text-zinc-500 mt-1">This action cannot be undone</p>
            </div>
                </div>
                <button onclick="toggleModal('deleteParticipantModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form action="" method="POST" class="flex flex-col">
                <input type="hidden" name="delete_participant" value="1">
                <input type="hidden" name="participant_ids" id="delete_participant_ids">
                <div class="p-8">
                    <p class="text-sm text-zinc-600 text-center leading-relaxed">Are you sure you want to delete the selected participant(s)? All associated data will be permanently removed.</p>
                </div>
                <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between gap-3">
                    <button type="button" onclick="toggleModal('deleteParticipantModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-rose-600 text-white text-sm font-medium hover:bg-rose-700 transition shadow-lg shadow-rose-200 flex items-center gap-2">
                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                        Yes, Delete
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const participants = <?php echo json_encode($rows); ?>;
        
        // Multi-select Logic
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.row-checkbox');
        const actionBar = document.getElementById('actionBar');
        const selectedCountLabel = document.getElementById('selectedCount');

        function updateActionBar() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            if (checked.length > 0) {
                actionBar.classList.remove('hidden');
                actionBar.classList.add('flex');
                selectedCountLabel.textContent = checked.length;
            } else {
                actionBar.classList.add('hidden');
                actionBar.classList.remove('flex');
            }
        }

        selectAll?.addEventListener('change', () => {
            checkboxes.forEach(cb => cb.checked = selectAll.checked);
            updateActionBar();
        });

        checkboxes.forEach(cb => {
            cb.addEventListener('change', () => {
                updateActionBar();
                if(selectAll) selectAll.checked = (document.querySelectorAll('.row-checkbox:checked').length === checkboxes.length);
            });
        });

        function deselectAll() {
            checkboxes.forEach(cb => cb.checked = false);
            if(selectAll) selectAll.checked = false;
            updateActionBar();
        }

        function toggleModal(id) {
            const modal = document.getElementById(id);
            if (modal.classList.contains('hidden')) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            } else {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        function setSelectValue(id, value) {
            const el = document.getElementById(id);
            if (!el) return;
            
            // Try direct match
            el.value = value;
            
            // If no match (common with imported data), try case-insensitive match or add dynamically
            if (el.selectedIndex === -1 && value) {
                let found = false;
                const searchVal = value.toString().toLowerCase();
                for (let i = 0; i < el.options.length; i++) {
                    if (el.options[i].value.toLowerCase() === searchVal) {
                        el.selectedIndex = i;
                        found = true;
                        break;
                    }
                }
                
                if (!found) {
                    const opt = new Option(value, value);
                    el.add(opt);
                    el.value = value;
                }
            }
        }

        function openEditModal() {
            const checked = document.querySelectorAll('.row-checkbox:checked');
            if (checked.length !== 1) {
                alert('Please select exactly one participant to edit.');
                return;
            }
            const id = checked[0].value;
            const p = participants.find(item => item.id == id);
            
            if (p) {
                document.getElementById('edit_participant_id').value = p.id;
                setSelectValue('edit_course_attended', p.course_attended);
                document.getElementById('edit_last_name').value = p.last_name;
                document.getElementById('edit_first_name').value = p.first_name;
                document.getElementById('edit_middle_initial').value = p.middle_initial;
                document.getElementById('edit_age').value = p.age;
                
                setSelectValue('edit_sex', p.sex);
                setSelectValue('edit_civil_status', p.civil_status);
                setSelectValue('edit_employment_status', p.employment_status);

                document.getElementById('edit_gender').value = p.gender;
                document.getElementById('edit_mobile_number').value = p.mobile_number;
                document.getElementById('edit_email_address').value = p.email_address;
                document.getElementById('edit_province').value = p.province;
                document.getElementById('edit_complete_address').value = p.complete_address;
                document.getElementById('edit_educational_attainment').value = p.educational_attainment;
                document.getElementById('edit_sectors').value = p.sectors;
                document.getElementById('edit_belonging_group').value = p.belonging_group;
                
                toggleModal('editParticipantModal');
            }
        }

        function openDeleteModal() {
            const checked = Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
            if (checked.length === 0) return;
            document.getElementById('delete_participant_ids').value = checked.join(',');
            toggleModal('deleteParticipantModal');
        }

        function exportData(type) {
            const params = new URLSearchParams(window.location.search);
            params.set('format', type);
            window.location.href = 'actions/participants_export.php?' + params.toString();
        }

        function getSelectedIds() {
            return Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
        }

        // File Management Logic
        window.currentServerFiles = [];

        function renderCombinedFiles() {
            const container = document.getElementById('uploadModalFileList');
            if (!container) return;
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
                alert('Please select at least one participant to upload files.');
                return;
            }

            document.getElementById('upload_participant_id').value = ids[0];
            document.getElementById('upload_participant_ids').value = ids.join(',');
            
            // Hide bulk upload option for regular upload
            document.getElementById('bulkUploadOption').classList.add('hidden');
            document.getElementById('bulkAutoMatch').checked = false;

            // Reset file input and list
            const fileInput = document.getElementById('fileInput');
            if (fileInput) fileInput.value = '';
            
            window.currentServerFiles = [];
            renderCombinedFiles();
            toggleModal('uploadFilesModal');
        }

        function openBulkUploadModal() {
            // Clear participant IDs for bulk upload
            document.getElementById('upload_participant_id').value = '';
            document.getElementById('upload_participant_ids').value = '';
            
            // Show bulk upload option
            document.getElementById('bulkUploadOption').classList.remove('hidden');
            document.getElementById('bulkAutoMatch').checked = true;

            // Reset file input and list
            const fileInput = document.getElementById('fileInput');
            if (fileInput) fileInput.value = '';
            
            window.currentServerFiles = [];
            renderCombinedFiles();
            toggleModal('uploadFilesModal');
        }

        function toggleBulkMode() {
            const isBulk = document.getElementById('bulkAutoMatch').checked;
            if (isBulk) {
                // Clear participant IDs when bulk mode is enabled
                document.getElementById('upload_participant_id').value = '';
                document.getElementById('upload_participant_ids').value = '';
            }
        }

        async function openViewModal() {
            const ids = getSelectedIds();
            if (ids.length === 0) {
                alert('Please select at least one participant to view files.');
                return;
            }

            const container = document.getElementById('fileListContainer');
            container.innerHTML = '<p class="text-center text-zinc-500 py-8 italic tracking-wider">Loading files...</p>';
            toggleModal('viewFilesModal');

            try {
                const response = await fetch(`participants.php?get_participant_files=1&participant_ids=${ids.join(',')}`);
                const data = await response.json();

                if (Object.keys(data).length === 0) {
                    container.innerHTML = `
                        <div class="flex flex-col items-center justify-center py-12 text-zinc-400">
                            <i data-lucide="folder-x" class="w-12 h-12 mb-4 opacity-20"></i>
                            <p class="text-sm">No files attached to selected participant(s).</p>
                        </div>
                    `;
                } else {
                    let html = '<div class="space-y-4">';
                    for (const pid in data) {
                        const group = data[pid];
                        html += `
                            <details class="group border border-zinc-200 rounded-xl overflow-hidden bg-white open:ring-1 open:ring-zinc-200 transition-all duration-300">
                                <summary class="flex items-center justify-between p-4 cursor-pointer bg-zinc-50 hover:bg-zinc-100 transition list-none">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-white border border-zinc-200 flex items-center justify-center text-zinc-500 shadow-sm">
                                            <i data-lucide="folder" class="w-4 h-4"></i>
                                        </div>
                                        <span class="font-medium text-zinc-900">${group.participant_name}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[10px] font-bold bg-zinc-200 text-zinc-600 px-2 py-1 rounded-full uppercase tracking-tighter">${group.files.length} Files</span>
                                        <i data-lucide="chevron-down" class="w-4 h-4 text-zinc-400 group-open:rotate-180 transition-transform"></i>
                                    </div>
                                </summary>
                                <div class="p-4 bg-white border-t border-zinc-100 space-y-3">
                                    ${group.files.map(file => `
                                        <div class="flex items-center justify-between p-3 bg-zinc-50 rounded-lg border border-zinc-100 hover:border-zinc-300 transition group/item">
                                            <div class="flex items-center gap-3 min-w-0">
                                                <div class="w-10 h-10 rounded-lg bg-white border border-zinc-200 flex items-center justify-center text-zinc-400">
                                                    <i data-lucide="file-text" class="w-5 h-5"></i>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-sm font-medium text-zinc-900 truncate" title="${file.filename}">${file.filename}</p>
                                                    <p class="text-[10px] text-zinc-400 uppercase tracking-widest mt-0.5">${new Date(file.uploaded_at).toLocaleDateString()}</p>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <a href="${file.filepath}" target="_blank" download class="p-2 rounded-lg text-zinc-400 hover:text-black hover:bg-white transition">
                                                    <i data-lucide="download" class="w-4 h-4"></i>
                                                </a>
                                                 <button onclick="deleteFile(${file.id}, this)" class="p-2 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 transition">
                                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                                </button>
                                            </div>
                                        </div>
                                    `).join('')}
                                </div>
                            </details>
                        `;
                    }
                    html += '</div>';
                    container.innerHTML = html;
                }
                lucide.createIcons();
            } catch (error) {
                container.innerHTML = '<p class="text-center text-rose-500 py-8">Error loading files.</p>';
            }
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
                const res = await fetch('participants.php', { method: 'POST', body: formData });
                const result = await res.json();
                
                if (result.success) {
                    form.reset();
                    document.getElementById('fileInput').value = '';
                    
                    // Reset list to blank after upload
                    window.currentServerFiles = [];
                    renderCombinedFiles();
                } else {
                    alert('Upload failed: ' + result.error);
                }
            } catch (err) {
                alert('Connection error.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalContent;
                lucide.createIcons();
            }
        }

        async function deleteFile(fileId, btn) {
            if (!confirm('Are you sure?')) return;
            const formData = new FormData();
            formData.append('delete_file_id', fileId);
            formData.append('ajax', '1');

            try {
                const res = await fetch('participants.php', { method: 'POST', body: formData });
                const result = await res.json();
                if (result.success) {
                    const ids = getSelectedIds();
                    if (ids.length > 0) {
                        const r = await fetch(`participants.php?get_participant_files=1&participant_id=${ids[0]}`);
                        window.currentServerFiles = await r.json();
                        renderCombinedFiles();
                    }
                    if (!document.getElementById('viewFilesModal').classList.contains('hidden')) {
                        openViewModal();
                    }
                }
            } catch (err) { }
        }

        // File upload interactivity
        const fileInput = document.getElementById('fileInput');
        fileInput?.addEventListener('change', renderCombinedFiles);

        const dropzone = fileInput?.parentElement;
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropzone?.addEventListener(eventName, e => {
                e.preventDefault();
                e.stopPropagation();
            }, false);
        });

        dropzone?.addEventListener('dragover', () => dropzone.classList.add('bg-zinc-100', 'border-zinc-400'));
        dropzone?.addEventListener('dragleave', () => dropzone.classList.remove('bg-zinc-100', 'border-zinc-400'));
        dropzone?.addEventListener('drop', (e) => {
            dropzone.classList.remove('bg-zinc-100', 'border-zinc-400');
            const dt = e.dataTransfer;
            const files = dt.files;
            if (fileInput) {
                fileInput.files = files;
                renderCombinedFiles();
            }
        });

        // Import file interactivity
        const importFileInput = document.getElementById('importFileInput');
        importFileInput?.addEventListener('change', function() {
            const placeholder = document.getElementById('importFilePlaceholder');
            const detail = document.getElementById('importFileDetail');
            if (this.files && this.files.length > 0) {
                placeholder.textContent = this.files[0].name;
                placeholder.classList.add('text-emerald-600', 'font-bold');
                detail.textContent = (this.files[0].size / 1024 / 1024).toFixed(2) + ' MB';
            }
        });

        const importDropzone = importFileInput?.parentElement;
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            importDropzone?.addEventListener(eventName, e => {
                e.preventDefault();
                e.stopPropagation();
            }, false);
        });

        importDropzone?.addEventListener('dragover', () => importDropzone.classList.add('bg-zinc-100', 'border-zinc-400'));
        importDropzone?.addEventListener('dragleave', () => importDropzone.classList.remove('bg-zinc-100', 'border-zinc-400'));
        importDropzone?.addEventListener('drop', (e) => {
            importDropzone.classList.remove('bg-zinc-100', 'border-zinc-400');
            const dt = e.dataTransfer;
            const files = dt.files;
            if (importFileInput && files.length > 0) {
                importFileInput.files = files;
                importFileInput.dispatchEvent(new Event('change'));
            }
        });

        // Close dropdowns on outside click
        window.addEventListener('click', (e) => {
            if (!e.target.closest('#filterDropdownContainer') && 
                !e.target.closest('#importExportDropdownContainer') && 
                !e.target.closest('#notificationDropdownContainer') && 
                !e.target.closest('#profileDropdownContainer')) {
                document.getElementById('filterDropdown')?.classList.add('hidden');
                document.getElementById('importExportDropdown')?.classList.add('hidden');
                document.getElementById('notificationDropdown')?.classList.add('hidden');
                document.getElementById('profileDropdown')?.classList.add('hidden');
            }
        });

        function toggleDropdown(id) {
            const dropdown = document.getElementById(id);
            const allDropdowns = ['filterDropdown', 'importExportDropdown', 'notificationDropdown', 'profileDropdown'];
            
            allDropdowns.forEach(d => {
                if (d !== id) document.getElementById(d)?.classList.add('hidden');
            });
            
            if (dropdown) dropdown.classList.toggle('hidden');
        }


        // Initialize Lucide Icons
        lucide.createIcons();
        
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

        function loadNotifications() {
            const list = document.getElementById('notificationList');
            fetch('participants.php?get_notifications=1')
                .then(res => res.json())
                .then(data => {
                    if (data.length === 0) {
                        list.innerHTML = `
                            <div class="p-8 text-center text-zinc-400">
                                <i data-lucide="bell-off" class="w-8 h-8 mx-auto mb-2 opacity-20"></i>
                                <p class="text-xs">No notifications yet</p>
                            </div>
                        `;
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
            
            fetch('participants.php', { method: 'POST', body: formData })
                .then(() => {
                    loadNotifications();
                    updateBadge();
                });
        }

        function markAllNotificationsAsRead() {
            const formData = new FormData();
            formData.append('mark_as_read', 'all');
            fetch('participants.php', { method: 'POST', body: formData })
                .then(() => {
                    loadNotifications();
                    updateBadge();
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

        function updateBadge() {
            fetch('participants.php?get_notifications=1')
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
                        }
                    } else if (badge) {
                        badge.remove();
                    }
                });
        }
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
    </script>
    <?php $_SESSION['show_welcome'] = false; ?>
    <?php endif; ?>

</body>
</html>
