<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Search and Filter Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_project = isset($_GET['filter_project']) ? $_GET['filter_project'] : '';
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

// Sorting
$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'start_date';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'DESC';

try {
    $sql = "SELECT * FROM activities $search_query ORDER BY $sort_col $sort_dir";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        header("Location: ../index.php?error=No data to export.");
        exit;
    }

    // Set headers for download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=competency_activities_' . date('Y-m-d') . '.csv');

    $output = fopen('php://output', 'w');
    if (!empty($rows)) {
        fputcsv($output, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
    }
    fclose($output);
    exit;

} catch (PDOException $e) {
    die("Export failed: " . $e->getMessage());
}
?>
