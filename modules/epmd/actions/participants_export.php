<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Search and Filter Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_region = isset($_GET['filter_region']) ? $_GET['filter_region'] : '';
$filter_sex_gender = isset($_GET['filter_sex_gender']) ? $_GET['filter_sex_gender'] : '';
$format = isset($_GET['format']) ? $_GET['format'] : 'csv';

$where_clauses = [];
$params = [];

if (!empty($search)) {
    $where_clauses[] = "(first_name LIKE ? OR last_name LIKE ? OR middle_name LIKE ? OR email_address LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%"]);
}

if (!empty($filter_region)) {
    $where_clauses[] = "region = ?";
    $params[] = $filter_region;
}

if (!empty($filter_sex_gender)) {
    $where_clauses[] = "sex_gender = ?";
    $params[] = $filter_sex_gender;
}

$search_query = "";
if (!empty($where_clauses)) {
    $search_query = " WHERE " . implode(" AND ", $where_clauses);
}

$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'last_name';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'ASC';

try {
    $sql = "SELECT id, school, type, school_address, school_email_address, practicum_coordinator, pc_email_address, pc_contact_number, mode, no_of_hours, office_assignment, onboarding_date, estimated_completion, completion_date, name_of_intern, email_address, course, sex_gender, age, civil_status, indigenous, pwd, solo_parent, completed, created_at FROM epmd_participants $search_query ORDER BY $sort_col $sort_dir";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        header("Location: ../participants.php?error=No data to export.");
        exit;
    }

    $filename = 'epmd_participants_' . date('Y-m-d');

    if ($format === 'excel') {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
        header('Cache-Control: max-age=0');

        echo '<table border="1">';
        echo '<thead><tr>';
        foreach (array_keys($rows[0]) as $column) {
            echo '<th style="background-color: #f4f4f4;">' . htmlspecialchars(ucwords(str_replace('_', ' ', $column))) . '</th>';
        }
        echo '</tr></thead>';
        echo '<tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $value) {
                echo '<td>' . htmlspecialchars($value) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    } else {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        fclose($output);
    }
    exit;

} catch (PDOException $e) {
    die("Export failed: " . $e->getMessage());
}
?>
