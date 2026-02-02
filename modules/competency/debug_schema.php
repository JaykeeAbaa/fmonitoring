<?php
require '../../includes/auth.php';
require '../../config/config.php';

try {
    $stmt = $pdo->query("DESCRIBE competency_participants");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "Columns in competency_participants table:<br>";
    echo "<pre>";
    print_r($columns);
    echo "</pre>";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
