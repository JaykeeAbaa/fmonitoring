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
        if (isset($_GET['activity_ids'])) {
            // Bulk fetch for View Modal
            $ids = explode(',', $_GET['activity_ids']);
            $placeholders = str_repeat('?,', count($ids) - 1) . '?';
            $sql = "SELECT f.*, a.activity_name 
                    FROM activity_files f 
                    JOIN activities a ON f.activity_id = a.id 
                    WHERE a.id IN ($placeholders) 
                    ORDER BY a.activity_name ASC, f.uploaded_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($ids);
            $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Group by activity
            $grouped = [];
            foreach ($files as $file) {
                $grouped[$file['activity_id']]['activity_name'] = $file['activity_name'];
                $grouped[$file['activity_id']]['files'][] = $file;
            }
            echo json_encode($grouped);
        } else if (isset($_GET['activity_id'])) {
            // Single fetch (kept for backward compatibility or direct single upload modal usage)
            $stmt = $pdo->prepare("SELECT * FROM activity_files WHERE activity_id = ? ORDER BY uploaded_at DESC");
            $stmt->execute([$_GET['activity_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only admins can create, update, delete, upload or import records
    require_admin();
    // Add Activity
    if (isset($_POST['add_activity'])) {
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $project = $_POST['project'];
        $project_indicators = $_POST['project_indicators'];
        $activity_name = $_POST['activity_name'];
        $location = $_POST['location'];
        $target_sectors = $_POST['target_sectors'] ?? '';
        $mode = $_POST['mode'];
        $resource_person = $_POST['resource_person'] ?? '';
        $partner_institution = $_POST['partner_institution'] ?? '';
        $status = $_POST['status'];
        $participants = (int)$_POST['participants'];
        $male = (int)$_POST['male'];
        $female = (int)$_POST['female'];
        $district = $_POST['district'];
        $remarks = $_POST['remarks'] ?? '';
        $movs = $_POST['movs'] ?? '';
        $accumulated_earnings = isset($_POST['accumulated_earnings']) ? (float)$_POST['accumulated_earnings'] : 0;

        try {
            $stmt = $pdo->prepare("INSERT INTO activities (start_date, end_date, project, project_indicators, activity_name, location, target_sectors, mode, resource_person, partner_institution, status, participants, male, female, district, remarks, movs, accumulated_earnings) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$start_date, $end_date, $project, $project_indicators, $activity_name, $location, $target_sectors, $mode, $resource_person, $partner_institution, $status, $participants, $male, $female, $district, $remarks, $movs, $accumulated_earnings]);
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Activity Created', "Activity '$activity_name' has been successfully created.", 'success']);
            
            header("Location: index.php?add=success");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to add activity: " . $e->getMessage();
        }
    }

    // Edit Activity
    if (isset($_POST['edit_activity'])) {
        $id = $_POST['activity_id'];
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $project = $_POST['project'];
        $project_indicators = $_POST['project_indicators'];
        $activity_name = $_POST['activity_name'];
        $location = $_POST['location'];
        $target_sectors = $_POST['target_sectors'];
        $mode = $_POST['mode'];
        $resource_person = $_POST['resource_person'];
        $partner_institution = $_POST['partner_institution'];
        $status = $_POST['status'];
        $participants = (int)$_POST['participants'];
        $male = (int)$_POST['male'];
        $female = (int)$_POST['female'];
        $district = $_POST['district'];
        $remarks = $_POST['remarks'];
        $movs = $_POST['movs'];
        $accumulated_earnings = isset($_POST['accumulated_earnings']) ? (float)$_POST['accumulated_earnings'] : 0;

        try {
            $sql = "UPDATE activities SET start_date=?, end_date=?, project=?, project_indicators=?, activity_name=?, location=?, target_sectors=?, mode=?, resource_person=?, partner_institution=?, status=?, participants=?, male=?, female=?, district=?, remarks=?, movs=?, accumulated_earnings=? WHERE id=?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$start_date, $end_date, $project, $project_indicators, $activity_name, $location, $target_sectors, $mode, $resource_person, $partner_institution, $status, $participants, $male, $female, $district, $remarks, $movs, $accumulated_earnings, $id]);
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Activity Updated', "Activity '$activity_name' has been updated.", 'info']);

            header("Location: index.php?edit=success");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to update activity: " . $e->getMessage();
        }
    }

    // Delete Activity
    if (isset($_POST['delete_activity'])) {
        $ids = explode(',', $_POST['activity_ids']);
        if (!empty($ids)) {
            try {
                // Delete files from disk first
                $placeholders = str_repeat('?,', count($ids) - 1) . '?';
                $stmt = $pdo->prepare("SELECT filepath FROM activity_files WHERE activity_id IN ($placeholders)");
                $stmt->execute($ids);
                $files = $stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($files as $file) {
                    if (file_exists($file)) unlink($file);
                }

                // Delete records (cascade deletes file records)
                $stmt = $pdo->prepare("DELETE FROM activities WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                
                // Add notification
                $count = count($ids);
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
                $stmt_notif->execute(['Activities Deleted', "$count activities have been permanently deleted.", 'warning']);

                header("Location: index.php?delete=success");
                exit;
            } catch (PDOException $e) {
                $error = "Failed to delete activity: " . $e->getMessage();
            }
        }
    }

    // Delete File (Individual)
    if (isset($_POST['delete_file_id'])) {
        $file_id = $_POST['delete_file_id'];
        $is_ajax = isset($_POST['ajax']);
        try {
            // Get file path first
            $stmt = $pdo->prepare("SELECT filepath FROM activity_files WHERE id = ?");
            $stmt->execute([$file_id]);
            $file_path = $stmt->fetchColumn();

            if ($file_path && file_exists($file_path)) {
                @unlink($file_path);
            }

            // Delete record
            $stmt = $pdo->prepare("DELETE FROM activity_files WHERE id = ?");
            $stmt->execute([$file_id]);
            
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['File Deleted', "A file has been removed from an activity.", 'info']);

            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            }

            header("Location: index.php?file_delete=success");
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
        $activity_ids = [];
        if (!empty($_POST['upload_activity_ids'])) {
            $activity_ids = explode(',', $_POST['upload_activity_ids']);
        } elseif (!empty($_POST['upload_activity_id'])) {
            $activity_ids[] = $_POST['upload_activity_id'];
        }

        // Determine project folder
        $project_folder = 'spark'; // Default
        if (!empty($activity_ids)) {
            $stmt = $pdo->prepare("SELECT project FROM activities WHERE id = ?");
            $stmt->execute([$activity_ids[0]]);
            $proj_name = $stmt->fetchColumn();
            if ($proj_name) {
                // Map names to folder names
                $map = [
                    'SPARK' => 'spark',
                    'TMD' => 'tmd',
                    'Tech4ED/DTC' => 'tech4ed',
                    'EPMD' => 'epmd',
                    'Competency' => 'competency',
                    'CLICK' => 'click'
                ];
                if (isset($map[$proj_name])) {
                    $project_folder = $map[$proj_name];
                } else {
                    $project_folder = strtolower(str_replace(['/', ' '], ['_', '_'], $proj_name));
                }
            }
        }
        $uploadDir = "../../uploads/$project_folder/activities/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $successCount = 0;
        if (!empty($_FILES['files']['name'][0]) && !empty($activity_ids)) {
            // Iterate over each file
            foreach ($_FILES['files']['name'] as $key => $name) {
                $tmpName = $_FILES['files']['tmp_name'][$key];
                $originalFileName = basename($name);
                $fileType = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
                
                // Upload file once per unique file (physically, or we could copy it for each activity. 
                // For simplicity and to avoid file duplication on disk if it's the same file content, we could just reuse path, but filenames might collision.
                // Better approach for "Bulk Upload": The user uploads File A. File A gets associated with Activity 1, 2, 3.
                // We physically save it once but insert 3 DB records pointing to it? OR we physically copy it 3 times?
                // Physically copying 3 times is safer if one activity deletes it later.
                
                // Let's iterate activites first? No, we iterate files first, then for each file, we copy/link to each activity.
                // Actually, standard PHP upload moves the tmp file. It disappears after move.
                // So we must read the tmp file content or copy it.
                
                // Strategy: Move to a temp permanent location, then copy to final names for each activity.
                // OR: Just upload it once as "timestamp_filename.ext", and have multiple activities point to the SAME physical file.
                // But if Activity A deletes the file, file_exists check + unlink will break Activity B's reference.
                // Solution: We should probably just do 1 physical file per record to be safe and simple 
                // BUT move_uploaded_file only works once.
                
                $uniquePrefix = time() . '_' . uniqid(); 
                $masterPath = $uploadDir . $uniquePrefix . '_master_' . $originalFileName;
                
                if (move_uploaded_file($tmpName, $masterPath)) {
                    // Now copy/link for each activity
                    foreach ($activity_ids as $act_id) {
                        // Create a specific record for this activity
                        // For simplicity, we can have them all point to the master path, 
                        // BUT we need to handle deletion carefully (only delete if no other record points to it).
                        // Easier: Copy the master file for each activity so they are independent.
                        
                        $activitySpecificName = time() . '_' . uniqid() . '_' . $act_id . '_' . $originalFileName;
                        $finalPath = $uploadDir . $activitySpecificName;
                        
                        if (copy($masterPath, $finalPath)) {
                            try {
                                $stmt = $pdo->prepare("INSERT INTO activity_files (activity_id, filename, filepath, file_type) VALUES (?, ?, ?, ?)");
                                $stmt->execute([$act_id, $originalFileName, $finalPath, $fileType]);
                                $successCount++;
                            } catch (PDOException $e) {
                                // Log error
                            }
                        }
                    }
                    // Remove master if we copied it to everyone.
                    unlink($masterPath); 
                }
            }
        }
        
        if ($successCount > 0) {
            // Add notification
            $stmt_notif = $pdo->prepare("INSERT INTO notifications (title, message, type) VALUES (?, ?, ?)");
            $stmt_notif->execute(['Files Uploaded', "$successCount files have been successfully uploaded.", 'success']);

            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $successCount]);
                exit;
            }

            header("Location: index.php?upload=success");
            exit;
        } else {
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'No files uploaded or invalid request.']);
                exit;
            }
            $error = "Failed to upload files.";
        }
    }
}

// Pagination settings
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Sorting
$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'start_date';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'DESC';

// Search and Filter Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_project = isset($_GET['filter_project']) ? $_GET['filter_project'] : 'SPARK';
$filter_district = isset($_GET['filter_district']) ? $_GET['filter_district'] : '';
$filter_mode = isset($_GET['filter_mode']) ? $_GET['filter_mode'] : '';

$where_clauses = [];
$params = [];

if (!empty($search)) {
    $where_clauses[] = "(activity_name LIKE ? OR project LIKE ? OR location LIKE ? OR target_sectors LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%"]);
}

if (!empty($filter_project)) {
    $where_clauses[] = "project = ?";
    $params[] = $filter_project;
}

if (!empty($filter_district)) {
    $where_clauses[] = "district = ?";
    $params[] = $filter_district;
}

if (!empty($filter_mode)) {
    $where_clauses[] = "mode = ?";
    $params[] = $filter_mode;
}

$search_query = "";
if (!empty($where_clauses)) {
    $search_query = " WHERE " . implode(" AND ", $where_clauses);
}

// Metrics
try {
    $total_activities = $pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();
} catch (PDOException $e) {
    echo "Query failed: " . $e->getMessage();
}

// Statistics/KPI Queries (with filters applied)
$stats_query = "SELECT * FROM activities" . $search_query;

// Total Activities (filtered)
try {
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(*) FROM activities" . $search_query;
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $stats_total_activities = (int)$count_stmt->fetchColumn();
    } else {
        $stats_total_activities = (int)$total_activities;
    }
} catch (PDOException $e) {
    $stats_total_activities = 0;
}

// Total Participants (filtered)
try {
    if (!empty($search_query)) {
        $sql = "SELECT COALESCE(SUM(participants), 0) FROM activities" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats_total_participants = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->query("SELECT COALESCE(SUM(participants), 0) FROM activities");
        $stats_total_participants = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $stats_total_participants = 0;
}

// Total Male Participants (filtered)
try {
    if (!empty($search_query)) {
        $sql = "SELECT COALESCE(SUM(male), 0) FROM activities" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats_total_male = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->query("SELECT COALESCE(SUM(male), 0) FROM activities");
        $stats_total_male = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $stats_total_male = 0;
}

// Total Female Participants (filtered)
try {
    if (!empty($search_query)) {
        $sql = "SELECT COALESCE(SUM(female), 0) FROM activities" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats_total_female = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->query("SELECT COALESCE(SUM(female), 0) FROM activities");
        $stats_total_female = (int)$stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $stats_total_female = 0;
}

// Activities by Status (filtered)
$stats_by_status = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT status, COUNT(*) as cnt FROM activities" . $search_query . " GROUP BY status";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM activities GROUP BY status");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_status[$row['status']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_status = [];
}

// Accumulated Earnings (filtered)
$stats_total_earnings = 0;
try {
    if (!empty($search_query)) {
        $sql = "SELECT SUM(accumulated_earnings) AS total_earnings FROM activities" . $search_query;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT SUM(accumulated_earnings) AS total_earnings FROM activities");
    }
    $stats_total_earnings = (float)($stmt->fetchColumn() ?? 0);
} catch (PDOException $e) {
    $stats_total_earnings = 0;
}

// Activities by Mode (filtered) - kept for potential future use
$stats_by_mode = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT mode, COUNT(*) as cnt FROM activities" . $search_query . " GROUP BY mode";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT mode, COUNT(*) as cnt FROM activities GROUP BY mode");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_mode[$row['mode']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_mode = [];
}

// Activities by District (filtered)
$stats_by_district = [];
try {
    if (!empty($search_query)) {
        $sql = "SELECT district, COUNT(*) as cnt FROM activities" . $search_query . " GROUP BY district";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->query("SELECT district, COUNT(*) as cnt FROM activities GROUP BY district");
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stats_by_district[$row['district']] = (int)$row['cnt'];
    }
} catch (PDOException $e) {
    $stats_by_district = [];
}

// Completed Activities (filtered)
$stats_completed = $stats_by_status['Completed'] ?? 0;
$stats_ongoing = $stats_by_status['Ongoing'] ?? 0;
$stats_planned = $stats_by_status['Planned'] ?? 0;

// Table Data
try {
    $sql = "SELECT * FROM activities $search_query ORDER BY $sort_col $sort_dir LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total for pagination with search/filter
    if (!empty($search_query)) {
        $count_sql = "SELECT COUNT(*) FROM activities $search_query";
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute($params);
        $total_filtered = $count_stmt->fetchColumn();
    } else {
        $total_filtered = $total_activities;
    }
    
    $total_pages = ceil($total_filtered / $limit);
} catch (PDOException $e) {
    echo "Query failed: " . $e->getMessage();
}

// Helper to getting distinct values
function getDistinctValues($pdo, $table, $column, $filters = []) {
    $where = ["$column IS NOT NULL", "$column != ''"];
    $params = [];
    
    foreach ($filters as $col => $val) {
        if (!empty($val) && $col !== $column) {
            $where[] = "$col = ?";
            $params[] = $val;
        }
    }
    
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT $column FROM $table WHERE " . implode(" AND ", $where) . " ORDER BY $column ASC");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

$filter_params = [
    'project' => $filter_project,
    'district' => $filter_district,
    'mode' => $filter_mode
];

$projects = getDistinctValues($pdo, 'activities', 'project', $filter_params);
$districts = getDistinctValues($pdo, 'activities', 'district', $filter_params);
$modes = getDistinctValues($pdo, 'activities', 'mode', $filter_params);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DICT SDS Office - SPARK</title>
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
        
        /* Modal Animation */
        .modal-enter { opacity: 0; transform: scale(0.95); }
        .modal-enter-active { opacity: 1; transform: scale(1); transition: all 0.3s ease-out; }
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
                <h1 class="text-3xl md:text-4xl font-medium tracking-tight mb-2">SPARK</h1>
                <p class="text-zinc-400 text-xs md:text-sm">Last update, <?php echo date('d M Y'); ?></p>
            </div>
            <div class="w-full md:w-auto flex-1 flex flex-col md:flex-row items-start md:items-end justify-between gap-4 md:gap-6">
                <div class="flex items-center gap-4 md:gap-6 text-sm overflow-x-auto no-scrollbar w-full md:w-auto -mb-[1px] pb-2 md:pb-0">
                    <a href="index.php" class="pb-3 border-b border-white text-white font-medium whitespace-nowrap">Activities Conducted</a>
                    <a href="participants.php" class="pb-3 border-b border-transparent text-zinc-400 hover:text-white transition-colors whitespace-nowrap">Activity Participants</a>
                </div>
                <form action="" method="GET" class="relative w-full md:w-80">
                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search activities..." class="w-full bg-zinc-900 border border-zinc-800 rounded-full py-2.5 pl-10 pr-4 text-sm text-white focus:outline-none focus:border-zinc-700 placeholder:text-zinc-600">
                    <?php if($limit != 10): ?><input type="hidden" name="limit" value="<?php echo $limit; ?>"><?php endif; ?>
                </form>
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

        <div class="flex flex-col md:flex-row items-start md:items-end justify-between gap-6 mb-6">
            <div class="flex items-center gap-2 flex-wrap w-full md:w-auto">
                <span class="text-xs md:text-sm text-zinc-500 font-medium">Rows per page:</span>
                <div class="relative">
                    <select onchange="window.location.href='?limit='+this.value+'<?php echo !empty($search) ? "&search=".urlencode($search) : ""; ?><?php echo !empty($filter_project) ? "&filter_project=".urlencode($filter_project) : ""; ?><?php echo !empty($filter_district) ? "&filter_district=".urlencode($filter_district) : ""; ?><?php echo !empty($filter_mode) ? "&filter_mode=".urlencode($filter_mode) : ""; ?>'" class="bg-white border border-zinc-200 rounded-full text-sm pl-4 pr-10 py-2.5 outline-none focus:border-zinc-400 transition cursor-pointer appearance-none">
                        <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10</option>
                        <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50</option>
                        <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100</option>
                    </select>
                    <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                </div>
            </div>
            <div class="flex flex-col md:flex-row items-stretch md:items-center gap-2 md:gap-3 w-full md:w-auto">

                <!-- Filter Dropdown -->
                <div class="relative inline-block text-left w-full md:w-auto" id="filterDropdownContainer">
                    <button onclick="toggleDropdown('filterDropdown')" class="flex items-center justify-center md:justify-start gap-2 px-4 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition w-full md:w-auto">
                        <i data-lucide="list-filter" class="w-4 h-4"></i>
                        Filter
                    </button>
                    <div id="filterDropdown" class="absolute left-0 md:right-0 right-0 mt-2 w-full md:w-72 origin-top-left md:origin-top-right rounded-2xl bg-white shadow-xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-50">
                        <div class="p-5 space-y-4">
                            <form action="" method="GET" id="filterForm">
                                <?php if(!empty($search)): ?><input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>"><?php endif; ?>
                                <?php if($limit != 10): ?><input type="hidden" name="limit" value="<?php echo $limit; ?>"><?php endif; ?>
                                
                                <div class="space-y-1.5">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Project</label>
                                    <div class="relative">
                                        <select name="filter_project" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Projects</option>
                                            <?php foreach ($projects as $proj): ?>
                                                <option value="<?php echo htmlspecialchars($proj); ?>" <?php echo $filter_project == $proj ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($proj); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <i data-lucide="chevron-down" class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-500 pointer-events-none"></i>
                                    </div>
                                </div>
                                <div class="space-y-1.5 mt-3">
                                    <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">District</label>
                                    <div class="relative">
                                        <select name="filter_district" class="w-full bg-zinc-50 border border-zinc-200 rounded-xl pl-3 pr-10 py-2 text-sm outline-none focus:border-black transition appearance-none cursor-pointer">
                                            <option value="">All Districts</option>
                                            <?php foreach ($districts as $dist): ?>
                                                <option value="<?php echo htmlspecialchars($dist); ?>" <?php echo @$_GET['filter_district'] == $dist ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($dist); ?>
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
                                            <?php foreach ($modes as $m): ?>
                                                <option value="<?php echo htmlspecialchars($m); ?>" <?php echo @$_GET['filter_mode'] == $m ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($m); ?>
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

                <!-- Import / Export Dropdown -->
                <div class="relative inline-block text-left w-full md:w-auto" id="importExportDropdownContainer">
                    <button onclick="toggleDropdown('importExportDropdown')" class="flex items-center justify-center md:justify-start gap-2 px-4 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-700 hover:bg-zinc-50 transition w-full md:w-auto">
                        <i data-lucide="download" class="w-4 h-4"></i>
                        <span class="whitespace-nowrap">Import / Export</span>
                        <i data-lucide="chevron-down" class="w-4 h-4"></i>
                    </button>
                    <div id="importExportDropdown" class="absolute left-0 md:right-0 right-0 mt-2 w-full md:w-48 origin-top-left md:origin-top-right rounded-2xl bg-white shadow-xl border border-zinc-100 ring-1 ring-black ring-opacity-5 focus:outline-none hidden z-50 overflow-hidden">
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
                <button onclick="toggleModal('addActivityModal')" class="flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 w-full md:w-auto">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span class="whitespace-nowrap">Add Activity</span>
                </button>
                <?php else: ?>
                <button type="button" disabled class="flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-zinc-200 text-zinc-400 text-sm font-medium cursor-not-allowed w-full md:w-auto" title="Only admins can add activities.">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span class="whitespace-nowrap">Add Activity</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Statistics KPI Cards -->
        <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
            <!-- Total Activities -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Total Activities</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-zinc-500">
                        <i data-lucide="calendar-range" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-zinc-900"><?php echo number_format($stats_total_activities); ?></p>
                <p class="text-xs text-zinc-500 mt-1">
                    <?php 
                    if (!empty($filter_project)) {
                        echo "For " . htmlspecialchars($filter_project);
                    } else {
                        echo "Across all projects";
                    }
                    ?>
                </p>
            </div>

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
                    $male_pct = $stats_total_participants > 0 ? round(($stats_total_male / $stats_total_participants) * 100, 1) : 0;
                    $female_pct = $stats_total_participants > 0 ? round(($stats_total_female / $stats_total_participants) * 100, 1) : 0;
                    echo "{$male_pct}% Male · {$female_pct}% Female";
                    ?>
                </p>
            </div>

            <!-- Accumulated Earnings -->
            <div class="bg-zinc-50 border border-zinc-100 rounded-2xl p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-zinc-400">Accumulated Earnings</p>
                    <div class="w-8 h-8 rounded-full bg-zinc-100 flex items-center justify-center text-emerald-600">
                        <i data-lucide="wallet" class="w-4 h-4"></i>
                    </div>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-emerald-600">
                    ₱ <?php echo number_format($stats_total_earnings, 2); ?>
                </p>
                <p class="text-xs text-zinc-500 mt-1">
                    Total earnings from recorded SPARK activities.
                </p>
            </div>

            <!-- Activities by Status -->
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
                </div>
            </div>
        </section>

        <!-- Data Table Container -->
            <div class="overflow-x-auto no-scrollbar">
                <table class="w-full text-left text-sm border-collapse">
                    <thead>
                        <tr class="bg-zinc-50 border-b border-zinc-100">
                            <th class="py-4 px-6 w-1"><input type="checkbox" id="selectAll" class="rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Start Date</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">End Date</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Project</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Activity Name</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Location</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Target Sectors</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">Mode</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Resource Person</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Status</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-right">Accumulated Earnings</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center">Participants</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center text-blue-500">Male</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap text-center text-rose-500">Female</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">Remarks</th>
                            <th class="py-4 px-6 font-bold text-zinc-500 uppercase text-[11px] tracking-wider whitespace-nowrap">MOVs</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 text-zinc-600">
                        <?php foreach ($rows as $row): ?>
                        <tr class="hover:bg-zinc-50 transition-colors">
                            <td class="py-4 px-6"><input type="checkbox" name="row-check" value="<?php echo $row['id']; ?>" class="row-checkbox rounded border-zinc-300 w-3.5 h-3.5 accent-black cursor-pointer"></td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm"><?php echo $row['start_date']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-900 text-sm"><?php echo $row['end_date']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span class="font-semibold text-zinc-900 text-sm"><?php echo htmlspecialchars($row['project']); ?></span>
                                    <?php if (!empty($row['project_indicators'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($row['project_indicators']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span class="font-semibold text-zinc-900 text-sm"><?php echo htmlspecialchars($row['activity_name']); ?></span>
                                    <?php if (!empty($row['partner_institution'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($row['partner_institution']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span class="font-semibold text-zinc-900 text-sm"><?php echo htmlspecialchars($row['location']); ?></span>
                                    <?php if (!empty($row['district'])): ?>
                                    <span class="text-[10px] text-zinc-400 font-normal"><?php echo htmlspecialchars($row['district']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-600 text-sm"><?php echo $row['target_sectors']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $row['mode'] == 'Online' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'; ?>">
                                    <?php echo $row['mode']; ?>
                                </span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-zinc-600 text-sm"><?php echo htmlspecialchars($row['resource_person'] ?: '-'); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $row['status'] == 'Completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-100 text-zinc-600'; ?>">
                                    <?php echo $row['status']; ?>
                                </span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-right font-semibold text-sm text-emerald-700">
                                <?php 
                                    $earnings = isset($row['accumulated_earnings']) ? (float)$row['accumulated_earnings'] : 0;
                                    echo $earnings > 0 ? '₱ ' . number_format($earnings, 2) : '—';
                                ?>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center font-bold text-zinc-900 text-sm"><?php echo $row['participants']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-center text-blue-600 font-bold text-sm"><?php echo $row['male']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-center text-rose-600 font-bold text-sm"><?php echo $row['female']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-zinc-600 text-sm truncate max-w-[200px]"><?php echo $row['remarks']; ?></td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <?php if(!empty($row['movs'])): ?>
                                    <a href="<?php echo $row['movs']; ?>" target="_blank" class="w-8 h-8 flex items-center justify-center rounded-full bg-zinc-50 border border-zinc-100 text-zinc-400 hover:text-black hover:border-zinc-200 transition" title="View MOV">
                                        <i data-lucide="external-link" class="w-4 h-4"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="text-zinc-300 italic text-xs">No link</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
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
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can edit activities.">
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
            <button type="button" disabled class="flex items-center gap-2 text-zinc-300 cursor-not-allowed text-sm" title="Only admins can delete activities.">
                <i data-lucide="trash-2" class="w-4 h-4"></i> Delete
            </button>
            <?php endif; ?>
        </div>
        <button onclick="deselectAll()" class="ml-2 w-8 h-8 flex items-center justify-center rounded-full bg-zinc-50 border border-zinc-100 hover:bg-zinc-100 text-zinc-400 hover:text-black transition">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- Add Activity Modal Overlay -->
    <div id="addActivityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <!-- Modal Header -->
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Add New Activity</h2>
                    <p class="text-sm text-zinc-500 mt-1">Fill in the details to track a new spark activity.</p>
                </div>
                <button onclick="toggleModal('addActivityModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Modal Body (Form) -->
            <form action="" method="POST" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="add_activity" value="1">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Start Date</label>
                            <input type="date" name="start_date" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">End Date</label>
                            <input type="date" name="end_date" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Project</label>
                            <div class="relative">
                                <select name="project" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="">Select Project</option>
                                    <option value="SPARK" selected>SPARK</option>
                                    <option value="TMD">TMD</option>
                                    <option value="Tech4ED/DTC">Tech4ED/DTC</option>
                                    <option value="EPMD">EPMD</option>
                                    <option value="Competency">Competency</option>
                                    <option value="CLICK">CLICK</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Project Indicators</label>
                            <input type="text" name="project_indicators" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition" placeholder="Enter indicators...">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Activity Name</label>
                            <input type="text" name="activity_name" required placeholder="e.g. Digital Marketing Workshop" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Location</label>
                            <input type="text" name="location" required placeholder="e.g. Provincial Capitol" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Mode</label>
                            <div class="relative">
                                <select name="mode" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Face-to-Face">Face-to-Face</option>
                                    <option value="Online">Online</option>
                                    <option value="Hybrid">Hybrid</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">District</label>
                            <div class="relative">
                                <select name="district" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="District 1">District 1</option>
                                    <option value="District 2">District 2</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Resource Person</label>
                            <input type="text" name="resource_person" placeholder="e.g. Engr. Juan Dela Cruz" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Partner Institution</label>
                            <input type="text" name="partner_institution" placeholder="e.g. LGU Butuan, DICT" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Target Sectors</label>
                        <input type="text" name="target_sectors" placeholder="e.g. Education, Youth, PWDs" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                    </div>

                    <div class="grid grid-cols-3 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider font-bold">Total</label>
                            <input type="number" name="participants" id="total_participants" readonly value="0" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm font-bold text-zinc-900 outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider text-blue-500">Male</label>
                            <input type="number" name="male" id="male_count" value="0" oninput="calculateTotal()" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500 transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider text-rose-500">Female</label>
                            <input type="number" name="female" id="female_count" value="0" oninput="calculateTotal()" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-rose-500 transition">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Status</label>
                            <div class="relative">
                                <select name="status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Completed">Completed</option>
                                    <option value="Ongoing">Ongoing</option>
                                    <option value="Planned">Planned</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Accumulated Earnings (₱)</label>
                            <input type="number" step="0.01" min="0" name="accumulated_earnings" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition" placeholder="0.00">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Remarks</label>
                            <input type="text" name="remarks" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition" placeholder="Additional notes...">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">MOV Link</label>
                            <input type="url" name="movs" placeholder="https://..." class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                </div>

                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('addActivityModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        Save Activity
                    </button>
                </div>
            </form>
        </div>
    </div>



    <!-- Edit Activity Modal -->
    <div id="editActivityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[95vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-2xl font-semibold text-zinc-900 leading-tight">Edit Activity</h2>
                    <p class="text-sm text-zinc-500 mt-1">Update the details of the selected activity.</p>
                </div>
                <button onclick="toggleModal('editActivityModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form action="" method="POST" class="flex-1 flex flex-col overflow-hidden">
                <input type="hidden" name="edit_activity" value="1">
                <input type="hidden" name="activity_id" id="edit_activity_id">
                
                <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Start Date</label>
                            <input type="date" name="start_date" id="edit_start_date" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">End Date</label>
                            <input type="date" name="end_date" id="edit_end_date" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Project</label>
                            <div class="relative">
                                <select name="project" id="edit_project" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="">Select Project</option>
                                    <option value="SPARK">SPARK</option>
                                    <option value="TMD">TMD</option>
                                    <option value="Tech4ED/DTC">Tech4ED/DTC</option>
                                    <option value="EPMD">EPMD</option>
                                    <option value="Competency">Competency</option>
                                    <option value="CLICK">CLICK</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Project Indicators</label>
                            <input type="text" name="project_indicators" id="edit_project_indicators" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition" placeholder="Enter indicators...">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Activity Name</label>
                            <input type="text" name="activity_name" id="edit_activity_name" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Location</label>
                            <input type="text" name="location" id="edit_location" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Mode</label>
                            <div class="relative">
                                <select name="mode" id="edit_mode" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Face-to-Face">Face-to-Face</option>
                                    <option value="Online">Online</option>
                                    <option value="Hybrid">Hybrid</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">District</label>
                            <div class="relative">
                                <select name="district" id="edit_district" required class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="District 1">District 1</option>
                                    <option value="District 2">District 2</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Resource Person</label>
                            <input type="text" name="resource_person" id="edit_resource_person" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Partner Institution</label>
                            <input type="text" name="partner_institution" id="edit_partner_institution" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Target Sectors</label>
                        <input type="text" name="target_sectors" id="edit_target_sectors" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider font-bold">Total</label>
                            <input type="number" name="participants" id="edit_total_participants" readonly class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm font-bold text-zinc-900 outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider text-blue-500">Male</label>
                            <input type="number" name="male" id="edit_male_count" oninput="calculateEditTotal()" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-blue-500 transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider text-rose-500">Female</label>
                            <input type="number" name="female" id="edit_female_count" oninput="calculateEditTotal()" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-rose-500 transition">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Status</label>
                            <div class="relative">
                                <select name="status" id="edit_status" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition appearance-none">
                                    <option value="Completed">Completed</option>
                                    <option value="Ongoing">Ongoing</option>
                                    <option value="Planned">Planned</option>
                                </select>
                                <i data-lucide="chevron-down" class="absolute right-4 top-1/2 -translate-y-1/2 w-4 h-4 text-zinc-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Accumulated Earnings (₱)</label>
                            <input type="number" step="0.01" min="0" name="accumulated_earnings" id="edit_accumulated_earnings" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition" placeholder="0.00">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">Remarks</label>
                            <input type="text" name="remarks" id="edit_remarks" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-zinc-500 uppercase tracking-wider">MOV Link</label>
                            <input type="url" name="movs" id="edit_movs" class="w-full bg-white border border-zinc-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-black transition">
                        </div>
                    </div>
                </div>
                <div class="px-8 py-6 border-t border-zinc-100 flex items-center justify-end gap-3 bg-zinc-50/50">
                    <button type="button" onclick="toggleModal('editActivityModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-black text-white text-sm font-medium hover:bg-zinc-800 transition shadow-lg shadow-zinc-200 flex items-center gap-2">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        Update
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
                        <!-- File list injected via JS -->
                        <p class="text-sm text-zinc-500 italic">No files attached yet.</p>
                    </div>
                </div>

                <!-- Upload Section -->
                <form onsubmit="handleFileUpload(event)" method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="upload_file" value="1">
                    <input type="hidden" name="upload_activity_id" id="upload_activity_id">
                    <input type="hidden" name="upload_activity_ids" id="upload_activity_ids">
                    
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

    <!-- Delete Confirmation Modal -->
    <div id="deleteActivityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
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
                <button onclick="toggleModal('deleteActivityModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <form action="" method="POST" class="flex flex-col">
                <input type="hidden" name="delete_activity" value="1">
                <input type="hidden" name="activity_ids" id="delete_activity_ids">
                <div class="p-8">
                    <p class="text-sm text-zinc-600 text-center leading-relaxed">Are you sure you want to delete the selected activity(ies)? All associated files will be permanently removed.</p>
                </div>
                <div class="px-8 py-6 bg-zinc-50/50 border-t border-zinc-100 flex items-center justify-between gap-3">
                    <button type="button" onclick="toggleModal('deleteActivityModal')" class="px-6 py-2.5 rounded-full border border-zinc-200 text-sm font-medium text-zinc-600 hover:bg-white transition">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 rounded-full bg-rose-600 text-white text-sm font-medium hover:bg-rose-700 transition shadow-lg shadow-rose-200 flex items-center gap-2">
                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                        Yes, Delete
                    </button>
                </div>
            </form>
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
                            <label for="profile_pic" class="absolute -bottom-2 -right-2 w-8 h-8 rounded-lg bg-black text-white flex items-center justify-center cursor-pointer hover:bg-zinc-800 transition-all shadow-lg">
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

    <!-- Import Data Modal -->
    <div id="viewImportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] hidden items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-300">
            <div class="px-8 py-6 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50">
                <div>
                    <h2 class="text-xl font-semibold text-zinc-900 leading-tight">Import Data</h2>
                    <p class="text-sm text-zinc-500 mt-1">Upload a CSV or Excel file to import activities.</p>
                </div>
                <button onclick="toggleModal('viewImportModal')" class="w-10 h-10 rounded-full border border-zinc-200 flex items-center justify-center hover:bg-white hover:border-zinc-300 transition-all text-zinc-400 hover:text-zinc-600">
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
                <button onclick="exportData('csv')" class="flex flex-col items-center justify-center p-6 rounded-2xl border border-zinc-200 hover:border-emerald-500 hover:bg-emerald-50/50 transition group file-type-card">
                    <div class="w-14 h-14 rounded-xl bg-zinc-100 group-hover:bg-emerald-100 flex items-center justify-center mb-3 text-zinc-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="file-spreadsheet" class="w-7 h-7"></i>
                    </div>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-emerald-700">CSV Format</span>
                    <span class="text-xs text-zinc-500 mt-1">Best for compatibility</span>
                </button>

                <button onclick="exportData('excel')" class="flex flex-col items-center justify-center p-6 rounded-2xl border border-zinc-200 hover:border-emerald-500 hover:bg-emerald-50/50 transition group file-type-card">
                    <div class="w-14 h-14 rounded-xl bg-zinc-100 group-hover:bg-emerald-100 flex items-center justify-center mb-3 text-zinc-500 group-hover:text-emerald-600 transition">
                        <i data-lucide="table" class="w-7 h-7"></i>
                    </div>
                    <span class="text-sm font-semibold text-zinc-900 group-hover:text-emerald-700">Excel Format</span>
                    <span class="text-xs text-zinc-500 mt-1">Formatted spreadsheet</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        const visibleActivities = <?php echo json_encode($rows); ?>;
        // Checkbox Logic
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.row-checkbox');
        const actionBar = document.getElementById('actionBar');
        const selectedCount = document.getElementById('selectedCount');
        const STORAGE_KEY = 'spark_selected_activities';

        // Load selection on page load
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

        function saveSelection() {
            const checked = Array.from(document.querySelectorAll('.row-checkbox:checked')).map(cb => cb.value);
            if (checked.length > 0) {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(checked));
            } else {
                localStorage.removeItem(STORAGE_KEY);
            }
        }

        function updateActionBar(shouldSave = true) {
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

        function deselectAll() {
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

                // Reset Import Modal on close
                if (id === 'viewImportModal') {
                    const input = document.getElementById('importFileInput');
                    const placeholder = document.getElementById('importFilePlaceholder');
                    const detail = document.getElementById('importFileDetail');
                    if (input) input.value = '';
                    if (placeholder) {
                        placeholder.textContent = 'Click to browse or drag file here';
                        placeholder.classList.remove('text-emerald-600');
                    }
                    if (detail) detail.textContent = 'Supports CSV and Excel (Max 10MB)';
                }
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

        function openEditModal() {
            const ids = getSelectedIds();
            if (ids.length !== 1) {
                alert('Please select exactly one activity to edit.');
                return;
            }
            const id = ids[0];
            const activity = visibleActivities.find(a => a.id == id);
            
            if (activity) {
                document.getElementById('edit_activity_id').value = activity.id;
                document.getElementById('edit_start_date').value = activity.start_date;
                document.getElementById('edit_end_date').value = activity.end_date;
                document.getElementById('edit_project').value = activity.project;
                document.getElementById('edit_project_indicators').value = activity.project_indicators;
                document.getElementById('edit_activity_name').value = activity.activity_name;
                document.getElementById('edit_location').value = activity.location;
                // document.getElementById('edit_target_sectors').value = activity.target_sectors;
                // Fixed target sectors selector logic or distinct input
                document.getElementById('edit_target_sectors').value = activity.target_sectors;
                document.getElementById('edit_mode').value = activity.mode;
                document.getElementById('edit_resource_person').value = activity.resource_person;
                document.getElementById('edit_partner_institution').value = activity.partner_institution;
                document.getElementById('edit_status').value = activity.status;
                document.getElementById('edit_total_participants').value = activity.participants;
                document.getElementById('edit_male_count').value = activity.male;
                document.getElementById('edit_female_count').value = activity.female;
                document.getElementById('edit_district').value = activity.district;
                document.getElementById('edit_remarks').value = activity.remarks;
                document.getElementById('edit_movs').value = activity.movs;
                // Accumulated earnings (default to 0.00 if null/empty)
                const earnings = activity.accumulated_earnings !== null && activity.accumulated_earnings !== '' 
                    ? parseFloat(activity.accumulated_earnings) 
                    : 0;
                document.getElementById('edit_accumulated_earnings').value = earnings.toFixed(2);

                toggleModal('editActivityModal');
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
                alert('Please select at least one activity to upload files.');
                return;
            }

            // Set IDs
            document.getElementById('upload_activity_id').value = ids[0]; // Fallback/Single
            document.getElementById('upload_activity_ids').value = ids.join(',');

            // Clear previous selection
            document.getElementById('fileInput').value = '';
            window.currentServerFiles = [];
            renderCombinedFiles();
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
                    // but the user wants it to NOT exit, so we just stay.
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
                        const r = await fetch(`?get_files=1&activity_id=${ids[0]}`);
                        window.currentServerFiles = await r.json();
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
                alert('Please select at least one activity to view files.');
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

        // openViewModal replaced below

        function openDeleteModal() {
            const ids = getSelectedIds();
            if (ids.length === 0) return;
            document.getElementById('delete_activity_ids').value = ids.join(',');
            toggleModal('deleteActivityModal');
        }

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
            fetch('?get_notifications=1')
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
            fetch('?get_notifications=1')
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
    </script>
    <?php $_SESSION['show_welcome'] = false; ?>
    <?php endif; ?>

</body>
</html>
