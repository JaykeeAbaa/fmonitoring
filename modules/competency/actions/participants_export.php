<?php
require '../../../includes/auth.php';
require '../../../config/config.php';

// Search and Filter Logic
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_sex = isset($_GET['filter_sex']) ? $_GET['filter_sex'] : '';
$filter_employment = isset($_GET['filter_employment']) ? $_GET['filter_employment'] : '';
$format = isset($_GET['format']) ? $_GET['format'] : 'csv';

$where_clauses = [];
$params = [];

if (!empty($search)) {
    $where_clauses[] = "(first_name LIKE ? OR last_name LIKE ? OR middle_name LIKE ? OR email_address LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%"]);
}

if (!empty($filter_sex)) {
    $where_clauses[] = "sex = ?";
    $params[] = $filter_sex;
}

if (!empty($filter_employment)) {
    $where_clauses[] = "employment_status = ?";
    $params[] = $filter_employment;
}

$search_query = "";
if (!empty($where_clauses)) {
    $search_query = " WHERE " . implode(" AND ", $where_clauses);
}

$sort_col = isset($_GET['sort']) ? $_GET['sort'] : 'last_name';
$sort_dir = isset($_GET['dir']) ? $_GET['dir'] : 'ASC';

try {
    $sql = "SELECT email_address, last_name, first_name, middle_name, extension_name, sex, birthdate, age, permanent_address, mobile_number, baccalaureate_degree, employment_status, diagnostic_exam_taken, examination_date, examination_venue FROM competency_participants $search_query ORDER BY $sort_col $sort_dir";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        header("Location: ../participants.php?error=No data to export.");
        exit;
    }

    $filename = 'competency_participants_' . date('Y-m-d');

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
